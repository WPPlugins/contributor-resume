<?php
/**
 * Stats module: the competitors of each plugin or theme.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which competitors each of the author's plugins or themes has (1.6.0).
 *
 * The choice lives in a site option and not in the stats tables, because
 * «Delete the collected data» (Cresume_Stats::purge()) drops every table and a
 * choice of the user is not collected data. It is kept by slug, not by item id,
 * for the same reason: the ids go with the tables.
 *
 * Shape of the option, read back through closed lists only (all()):
 *
 *     '1:vigilante' => array(
 *         'r' => array( 'ninjafirewall', … ),   // competitors, at most MAX_PER_ITEM
 *         'l' => array( 'wordfence' ),           // the ones marked as leader, a subset of r
 *         'h' => array( 'jetpack', … ),          // suggestions the user hid
 *     )
 *
 * The key is «type:slug» of the own item. The option is not autoloaded: only
 * the collection, the Stats screen, the widget, the emails and WP-CLI read it,
 * never a public page.
 *
 * Competitors are per site, shared by its administrators (Fernando, 6 Nov 2026:
 * «de momento»), like the collection itself.
 */
class Cresume_Stats_Rivals {

	/**
	 * Site option holding the choice.
	 *
	 * @var string
	 */
	const OPTION = 'cresume_stats_rivals';

	/**
	 * Competitors per plugin or theme, leaders included (Fernando, 6 Nov 2026).
	 * There is no cap per site: the real ceiling is the cap of own items times
	 * this, read in requests of Cresume_Stats_Fetcher::INFO_MAX.
	 *
	 * @var int
	 */
	const MAX_PER_ITEM = 10;

	/**
	 * Hidden suggestions kept per plugin or theme.
	 *
	 * @var int
	 */
	const MAX_HIDDEN = 100;

	/**
	 * Suggestions shown per plugin or theme, and leaders shown apart.
	 *
	 * @var int
	 */
	const SUGGESTIONS = 12;
	const LEADERS     = 3;

	/**
	 * Suggestions drawn in all (1.6.1): SUGGESTIONS show, and the rest wait
	 * behind «Show more», a batch of SUGGESTIONS at a time. Measured on Testing
	 * on 7 Nov 2026: 160 to 750 candidates per plugin; the 12th has half the
	 * points of the first, the 36th about a third.
	 *
	 * @var int
	 */
	const SUGGESTIONS_MAX = 48;

	/**
	 * Weight of a keyword in the suggestions: the searches the user chose say
	 * more than the tags of the readme (Fernando, 6 Nov 2026).
	 *
	 * @var int
	 */
	const WEIGHT_SEARCH = 2;
	const WEIGHT_TAG    = 1;

	/**
	 * A WordPress.org slug: lower case letters, digits and hyphens.
	 *
	 * @var string
	 */
	const SLUG_PATTERN = '/^[a-z0-9-]{1,191}$/';

	/**
	 * Key of an own item in the option.
	 *
	 * @var string
	 */
	const KEY_PATTERN = '/^[12]:[a-z0-9_-]{1,191}$/';

	/**
	 * Lock of the choice (1.6.0): a row of its own in the options table, taken
	 * with Cresume_Stats_Lock. Deleted by uninstall.php.
	 *
	 * @var string
	 */
	const LOCK_OPTION = 'cresume_stats_rivals_lock';

	/**
	 * Seconds the lock outlives a request that died holding it.
	 *
	 * @var int
	 */
	const LOCK_TTL = 30;

	/**
	 * Seconds a change waits for another one in progress.
	 *
	 * @var int
	 */
	const LOCK_WAIT = 2;

	/**
	 * Key of an own item.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug of the own item.
	 * @return string
	 */
	public static function key( $type, $slug ) {
		return ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN ) . ':' . (string) $slug;
	}

	/**
	 * The whole choice, read through closed lists: keys and slugs that do not
	 * match their pattern are dropped, leaders must be competitors, hidden
	 * suggestions must not be, and each list is cut to its cap.
	 *
	 * @return array key => ['r' => string[], 'l' => string[], 'h' => string[]].
	 */
	public static function all() {
		$raw = get_option( self::OPTION, array() );
		$out = array();

		if ( ! is_array( $raw ) ) {
			return $out;
		}

		foreach ( $raw as $key => $lists ) {
			if ( ! is_string( $key ) || ! preg_match( self::KEY_PATTERN, $key ) || ! is_array( $lists ) ) {
				continue;
			}

			$own = (string) substr( $key, 2 );
			$r   = array_values( array_diff( self::slugs( isset( $lists['r'] ) ? $lists['r'] : array() ), array( $own ) ) );
			$r   = array_slice( $r, 0, self::MAX_PER_ITEM );
			$l   = array_values( array_intersect( self::slugs( isset( $lists['l'] ) ? $lists['l'] : array() ), $r ) );
			$h   = array_slice( array_values( array_diff( self::slugs( isset( $lists['h'] ) ? $lists['h'] : array() ), $r ) ), 0, self::MAX_HIDDEN );

			if ( $r || $h ) {
				$out[ $key ] = array(
					'r' => $r,
					'l' => $l,
					'h' => $h,
				);
			}
		}

		return $out;
	}

	/**
	 * The choice for one own item.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug of the own item.
	 * @return array ['r' => string[], 'l' => string[], 'h' => string[]].
	 */
	public static function of( $type, $own_slug ) {
		$all = self::all();
		$key = self::key( $type, $own_slug );

		return isset( $all[ $key ] ) ? $all[ $key ] : array(
			'r' => array(),
			'l' => array(),
			'h' => array(),
		);
	}

	/**
	 * Slugs of the competitors to read today for one type: those of the own
	 * items tracked today, once each, without the author's own (they are read
	 * as theirs already), sorted so that the requests of the collection are the
	 * same in every step of a run.
	 *
	 * @param int $type Type constant.
	 * @return string[]
	 */
	public static function slugs_to_collect( $type ) {
		$all   = self::all();
		$own   = array();
		$slugs = array();

		foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
			$own[ (string) $item->slug ] = true;
		}

		foreach ( array_keys( $own ) as $own_slug ) {
			$key = self::key( $type, $own_slug );

			if ( isset( $all[ $key ] ) ) {
				foreach ( $all[ $key ]['r'] as $slug ) {
					$slugs[ $slug ] = true;
				}
			}
		}

		$slugs = array_keys( array_diff_key( $slugs, $own ) );
		sort( $slugs );

		return $slugs;
	}

	/**
	 * Competitors of every own item tracked today, as item ids: own item id =>
	 * [rival item id => slug]. A competitor that is also one of the author's
	 * items is included (its positions are in `positions` too). Slugs without
	 * an item row yet (a competitor added today whose reading failed) are left
	 * out until they have one.
	 *
	 * @param int $type Type constant.
	 * @return array
	 */
	public static function map( $type ) {
		$all   = self::all();
		$known = Cresume_Stats_Store::known_items_by_slug( $type );
		$map   = array();

		foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
			$key = self::key( $type, $item->slug );

			if ( ! isset( $all[ $key ] ) ) {
				continue;
			}

			foreach ( $all[ $key ]['r'] as $slug ) {
				if ( isset( $known[ $slug ] ) ) {
					$map[ (int) $item->id ][ $known[ $slug ][0] ] = $slug;
				}
			}
		}

		return $map;
	}

	/**
	 * Own items of both types that have at least one competitor chosen, as
	 * ints (their overtakes are told as competitor alerts, see
	 * Cresume_Stats_Mail::filter()). None without the option, and one query
	 * (the tracked items) with it.
	 *
	 * @return int[]
	 */
	public static function item_ids_with_rivals() {
		$all = self::all();
		$ids = array();

		if ( ! $all ) {
			return $ids;
		}

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$key = self::key( (int) $item->type, (string) $item->slug );

			if ( ! empty( $all[ $key ]['r'] ) ) {
				$ids[] = (int) $item->id;
			}
		}

		return $ids;
	}

	/**
	 * How many competitors the own items of a type have, each counted once.
	 *
	 * @param int $type Type constant.
	 * @return int
	 */
	public static function count_for_type( $type ) {
		$all   = self::all();
		$slugs = array();

		foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
			$key = self::key( $type, $item->slug );

			if ( isset( $all[ $key ] ) ) {
				foreach ( $all[ $key ]['r'] as $slug ) {
					$slugs[ $slug ] = true;
				}
			}
		}

		return count( $slugs );
	}

	/**
	 * Competitors of each own item of a type: own slug => how many.
	 *
	 * @param int $type Type constant.
	 * @return array
	 */
	public static function counts_by_item( $type ) {
		$out = array();

		foreach ( self::all() as $key => $lists ) {
			if ( 0 === strpos( $key, (int) $type . ':' ) ) {
				$out[ (string) substr( $key, 2 ) ] = count( $lists['r'] );
			}
		}

		return $out;
	}

	/**
	 * The competitors of an own item as the views show them: in the order they
	 * were added, each with its row (when it has one), its latest reading and
	 * whether it is a leader.
	 *
	 * @param object $item Own item row.
	 * @return array[] slug, name, icon, id, own (one of the author's), leader,
	 *                 status (null, 0 listed, 1 closed, 2 not found),
	 *                 closed_on, reason and reading (object|null).
	 */
	public static function rows( $item ) {
		$type   = (int) $item->type;
		$choice = self::of( $type, $item->slug );
		$known  = Cresume_Stats_Store::known_items_by_slug( $type );
		$status = array();
		$rows   = array();

		foreach ( Cresume_Stats_Store::rival_items( $type ) as $row ) {
			$status[ (string) $row->slug ] = $row;
		}

		foreach ( $choice['r'] as $slug ) {
			$id   = isset( $known[ $slug ] ) ? (int) $known[ $slug ][0] : 0;
			$own  = isset( $known[ $slug ] ) && 1 === $known[ $slug ][1];
			$meta = isset( $status[ $slug ] ) ? $status[ $slug ] : ( $id ? Cresume_Stats_Store::item( $id ) : null );

			$rows[] = array(
				'slug'      => $slug,
				'name'      => $meta && '' !== (string) $meta->name ? (string) $meta->name : $slug,
				'icon'      => $meta ? (string) $meta->icon : '',
				'id'        => $id,
				'own'       => $own,
				'leader'    => in_array( $slug, $choice['l'], true ),
				'status'    => isset( $status[ $slug ] ) && null !== $status[ $slug ]->wporg_status ? (int) $status[ $slug ]->wporg_status : null,
				'closed_on' => isset( $status[ $slug ] ) ? (string) $status[ $slug ]->closed_on : '',
				'reason'    => isset( $status[ $slug ] ) ? (string) $status[ $slug ]->closed_reason : '',
				'reading'   => $id ? Cresume_Stats_Store::latest_reading( $id ) : null,
			);
		}

		return $rows;
	}

	/**
	 * Competitors to suggest for an own item, from what the collection already
	 * stored: no request to WordPress.org.
	 *
	 * For each keyword of the item (searches weigh WEIGHT_SEARCH, tags
	 * WEIGHT_TAG) it reads the whole list of the last reading, or the top and
	 * the neighbours of the last ranking when there is no list yet. Every other
	 * plugin there adds the weight of the keyword times how close it is to the
	 * item (closeness()). The sum is
	 * multiplied by how close in size it is: 1 between a tenth and ten times the
	 * active installs of the item, 0.5 up to a hundred times, 0.2 beyond.
	 * The author's own plugins, the competitors already chosen and the hidden
	 * suggestions are left out. A leader (number 1 in half of the keywords or
	 * more, with twenty times the installs or more) goes apart: it can be added,
	 * and does not count in the duels.
	 *
	 * Measured on 6 Nov 2026 with the data of Testing: good for Vigilant, EU
	 * Withdrawal, WPO Tweaks and VigIA; mixed for No Gutenberg (the search
	 * «gutenberg» brings block builders) and poor for Show Only Lowest Prices
	 * (its keywords «product prefix» and «product suffix»). Hence every
	 * suggestion shows why it is there, and none is added on its own.
	 *
	 * With `$only` (1.6.1, the results of the search) it reads the same lists
	 * for those slugs alone, leaving out only the item itself: a chosen
	 * competitor, a hidden suggestion or another own plugin still shows where
	 * it ranks.
	 *
	 * @param int           $item_id Own item id.
	 * @param int           $limit   Suggestions that are not leaders.
	 * @param string[]|null $only    Slugs to read, or null for the suggestions.
	 * @return array ['of' => keywords with data, 'list' => rows, 'leaders' => rows].
	 *               Each row: slug, name, installs, keywords, above, first, best,
	 *               best_label, passed_on, score.
	 */
	public static function suggest( $item_id, $limit = self::SUGGESTIONS, $only = null ) {
		$empty = array(
			'of'      => 0,
			'list'    => array(),
			'leaders' => array(),
		);
		$item  = Cresume_Stats_Store::item( (int) $item_id );

		if ( ! $item || 1 !== (int) $item->role ) {
			return $empty;
		}

		$item_id = (int) $item->id;
		$type    = (int) $item->type;
		$own     = (string) $item->slug;
		$choice  = self::of( $type, $own );
		$want    = is_array( $only ) ? array_fill_keys( array_map( 'strval', $only ), true ) : null;
		$skip    = array( $own => true );

		if ( null === $want ) {
			$skip = array_fill_keys( array_merge( array( $own ), $choice['r'], $choice['h'] ), true );

			foreach ( Cresume_Stats_Store::known_items_by_slug( $type ) as $slug => $known ) {
				if ( 1 === $known[1] ) {
					$skip[ $slug ] = true;
				}
			}
		}

		$reading  = Cresume_Stats_Store::latest_reading( $item_id );
		$installs = $reading ? max( 1, (int) $reading->installs ) : 1;
		$cands    = array();
		$with     = 0;

		foreach ( array( Cresume_Stats_Store::KIND_SEARCH => self::WEIGHT_SEARCH, Cresume_Stats_Store::KIND_TAG => self::WEIGHT_TAG ) as $kind => $weight ) {
			foreach ( Cresume_Stats_Store::item_keywords( $item_id, $kind ) as $keyword ) {
				$read    = self::entries( (int) $keyword->id, $item_id, $own );
				$entries = $read['entries'];
				$at      = $read['own'];

				if ( ! $entries ) {
					continue;
				}

				++$with;

				foreach ( $entries as $slug => $entry ) {
					if ( isset( $skip[ $slug ] ) || ( null !== $want && ! isset( $want[ (string) $slug ] ) ) ) {
						continue;
					}

					if ( ! isset( $cands[ $slug ] ) ) {
						$cands[ $slug ] = array(
							'slug'       => $slug,
							'name'       => '',
							'installs'   => 0,
							'keywords'   => 0,
							'above'      => 0,
							'first'      => 0,
							'best'       => 0,
							'best_label' => '',
							'passed_on'  => '',
							'score'      => 0.0,
						);
					}

					$position = $entry[0];
					$above    = 0 === $at || $position < $at;

					++$cands[ $slug ]['keywords'];
					$cands[ $slug ]['above'] += $above ? 1 : 0;
					$cands[ $slug ]['first'] += 1 === $position ? 1 : 0;
					$cands[ $slug ]['score'] += $weight * self::closeness( $position, $at );
					$cands[ $slug ]['installs'] = max( $cands[ $slug ]['installs'], $entry[1] );

					if ( '' === $cands[ $slug ]['name'] && '' !== $entry[2] ) {
						$cands[ $slug ]['name'] = $entry[2];
					}

					if ( ! $cands[ $slug ]['best'] || $position < $cands[ $slug ]['best'] ) {
						$cands[ $slug ]['best']       = $position;
						$cands[ $slug ]['best_label'] = (string) $keyword->label;
					}
				}
			}
		}

		$passed  = Cresume_Stats_Store::overtaken_by( $item_id, gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ) );
		$list    = array();
		$leaders = array();

		foreach ( $cands as $slug => $cand ) {
			$theirs = max( 1, $cand['installs'] );
			$ratio  = max( $theirs, $installs ) / min( $theirs, $installs );
			$size   = $ratio <= 10 ? 1 : ( $ratio <= 100 ? 0.5 : 0.2 );

			$cand['score']     = round( $cand['score'] * $size, 2 );
			$cand['passed_on'] = isset( $passed[ $slug ] ) ? $passed[ $slug ] : '';

			if ( $cand['first'] * 2 >= $with && $theirs >= 20 * $installs ) {
				$leaders[] = $cand;
			} else {
				$list[] = $cand;
			}
		}

		$order = function ( $a, $b ) {
			if ( $a['score'] !== $b['score'] ) {
				return $b['score'] < $a['score'] ? -1 : 1;
			}

			return 0 !== ( $b['installs'] <=> $a['installs'] ) ? $b['installs'] <=> $a['installs'] : strcmp( $a['slug'], $b['slug'] );
		};

		usort( $list, $order );
		usort( $leaders, $order );

		// For the results of the search, every slug asked for, uncut.
		if ( null !== $want ) {
			return array(
				'of'      => $with,
				'list'    => $list,
				'leaders' => $leaders,
			);
		}

		return array(
			'of'      => $with,
			'list'    => array_slice( $list, 0, max( 0, (int) $limit ) ),
			'leaders' => array_slice( $leaders, 0, self::LEADERS ),
		);
	}

	/**
	 * Why each of these plugins or themes competes with an own item (1.6.1):
	 * the reasons of a suggestion, for the results of the search.
	 *
	 * @param int      $item_id Own item id.
	 * @param string[] $slugs   Slugs of the results.
	 * @return array ['of' => keywords with data, 'by' => slug => row of suggest()
	 *               with 'leader' => bool]. A slug missing from 'by' does not
	 *               rank in any keyword of the item.
	 */
	public static function reasons( $item_id, array $slugs ) {
		$read = self::suggest( $item_id, PHP_INT_MAX, $slugs );
		$by   = array();

		foreach ( array( 'list' => false, 'leaders' => true ) as $part => $leader ) {
			foreach ( $read[ $part ] as $row ) {
				$by[ (string) $row['slug'] ] = $row + array( 'leader' => $leader );
			}
		}

		return array(
			'of' => (int) $read['of'],
			'by' => $by,
		);
	}

	/**
	 * How much a place in a keyword says about competing (6 Nov 2026, measured
	 * on Testing: with the whole list of 100, plugins far below the item piled
	 * up points just for showing up in many lists). Above the item, 1.5; up to
	 * ten places below, 1; further below, 0.25. When the item is not in the
	 * first 100, the top 20 count 1.5 and the rest 0.5. Pure; public so that the
	 * test harness can call it.
	 *
	 * @param int $position Place of the other plugin.
	 * @param int $at       Place of the own item (0 = not in the first 100).
	 * @return float
	 */
	public static function closeness( $position, $at ) {
		$position = (int) $position;
		$at       = (int) $at;

		if ( 0 === $at ) {
			return $position <= 20 ? 1.5 : 0.5;
		}

		if ( $position < $at ) {
			return 1.5;
		}

		return $position - $at <= 10 ? 1.0 : 0.25;
	}

	/**
	 * What a keyword says about the plugins around an own item: its whole
	 * list of the last reading or, without one, the top and the neighbours of
	 * its last ranking.
	 *
	 * @param int    $keyword_id Keyword id.
	 * @param int    $item_id    Own item id.
	 * @param string $own        Own item slug.
	 * @return array ['own' => position of the item (0 = not in the first 100),
	 *               'entries' => slug => [position, installs, name]].
	 */
	private static function entries( $keyword_id, $item_id, $own ) {
		$entries = array();
		$at      = 0;
		$listing = Cresume_Stats_Store::keyword_listing( $keyword_id );

		if ( $listing['list'] ) {
			foreach ( $listing['list'] as $index => $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry[0] ) || ! is_string( $entry[0] ) ) {
					continue;
				}

				if ( $own === $entry[0] ) {
					$at = $index + 1;
				} elseif ( ! isset( $entries[ $entry[0] ] ) ) {
					$entries[ $entry[0] ] = array( $index + 1, isset( $entry[1] ) ? (int) $entry[1] : 0, isset( $entry[3] ) && is_string( $entry[3] ) ? $entry[3] : '' );
				}
			}

			return array(
				'own'     => $at,
				'entries' => $entries,
			);
		}

		$row = Cresume_Stats_Store::latest_ranking_row( $keyword_id );

		if ( ! $row ) {
			return array(
				'own'     => 0,
				'entries' => array(),
			);
		}

		$positions = json_decode( (string) $row->positions, true );
		$at        = is_array( $positions ) && isset( $positions[ $item_id ] ) ? (int) $positions[ $item_id ] : 0;
		$top       = json_decode( (string) $row->top, true );
		$near      = json_decode( (string) $row->neighbors, true );

		foreach ( is_array( $top ) ? $top : array() as $index => $entry ) {
			if ( is_array( $entry ) && isset( $entry[0] ) && is_string( $entry[0] ) && $own !== $entry[0] && ! isset( $entries[ $entry[0] ] ) ) {
				$entries[ $entry[0] ] = array( $index + 1, isset( $entry[1] ) ? (int) $entry[1] : 0, '' );
			}
		}

		foreach ( is_array( $near ) && isset( $near[ $item_id ] ) && is_array( $near[ $item_id ] ) ? $near[ $item_id ] : array() as $entry ) {
			if ( is_array( $entry ) && isset( $entry[0], $entry[1] ) && is_string( $entry[1] ) && $own !== $entry[1] && ! isset( $entries[ $entry[1] ] ) ) {
				$entries[ $entry[1] ] = array( (int) $entry[0], isset( $entry[2] ) ? (int) $entry[2] : 0, '' );
			}
		}

		return array(
			'own'     => $at,
			'entries' => $entries,
		);
	}

	/**
	 * Competitors that are nobody's competitor any more go back to role 0.
	 *
	 * @return int How many were released.
	 */
	public static function release_unused() {
		$keep = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			foreach ( self::map( $type ) as $rivals ) {
				foreach ( array_keys( $rivals ) as $rival_id ) {
					$keep[] = (int) $rival_id;
				}
			}
		}

		return Cresume_Stats_Store::release_rivals( $keep );
	}

	/**
	 * Add a competitor to an own item, checked against WordPress.org.
	 *
	 * The slug comes from a result of the search, a suggestion or WP-CLI, never
	 * typed in a field (1.6.0: the field for a slug or an address is gone), so it
	 * is only checked against SLUG_PATTERN. What can be decided without asking
	 * WordPress.org is decided first, and checked again under the lock before
	 * saving.
	 *
	 * @param int    $type     Type constant of the own item.
	 * @param string $own_slug Slug of the own item.
	 * @param mixed  $slug     Slug of the competitor.
	 * @param bool   $leader   Whether it is added as a leader.
	 * @return array|WP_Error ['slug' => string, 'info' => array] with the answer of
	 *                        Cresume_Stats_Fetcher::info() for it, ready for
	 *                        Cresume_Stats_Collector::rival_now().
	 */
	public static function add( $type, $own_slug, $slug, $leader = false ) {
		$type = Cresume_Stats_Store::TYPE_THEME === (int) $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$own  = self::tracked( $type, $own_slug );

		if ( ! $own ) {
			return self::error( 'cresume_rival_not_tracked' );
		}

		if ( ! is_string( $slug ) || ! preg_match( self::SLUG_PATTERN, $slug ) ) {
			return self::error( 'cresume_rival_missing' );
		}

		if ( $slug === (string) $own->slug ) {
			return self::error( 'cresume_rival_self' );
		}

		$mine = self::of( $type, $own->slug );

		if ( in_array( $slug, $mine['r'], true ) ) {
			return self::error( 'cresume_rival_exists' );
		}

		if ( count( $mine['r'] ) >= self::MAX_PER_ITEM ) {
			return self::error( 'cresume_rival_full' );
		}

		$fetcher = new Cresume_Stats_Fetcher();
		$answer  = $fetcher->info( $type, array( $slug ) );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		if ( ! isset( $answer[ $slug ] ) || 2 === $answer[ $slug ]['status'] ) {
			// A plugin slug looked for among themes, or the other way round, is not found either.
			return self::error( 'cresume_rival_missing' );
		}

		if ( 1 === $answer[ $slug ]['status'] ) {
			return self::error( 'cresume_rival_closed' );
		}

		$key   = self::key( $type, $own->slug );
		$saved = self::locked(
			function () use ( $type, $own, $key, $slug, $leader ) {
				// The own item may have stopped being followed while WordPress.org answered.
				if ( ! self::tracked( $type, (string) $own->slug ) ) {
					return self::error( 'cresume_rival_not_tracked' );
				}

				$all  = self::all();
				$mine = isset( $all[ $key ] ) ? $all[ $key ] : self::blank();

				// Another administrator may have added it, or filled the list, meanwhile.
				if ( in_array( $slug, $mine['r'], true ) ) {
					return self::error( 'cresume_rival_exists' );
				}

				if ( count( $mine['r'] ) >= self::MAX_PER_ITEM ) {
					return self::error( 'cresume_rival_full' );
				}

				$mine['r'][] = $slug;

				if ( $leader ) {
					$mine['l'][] = $slug;
				}

				$mine['h']   = array_values( array_diff( $mine['h'], array( $slug ) ) );
				$all[ $key ] = $mine;
				self::save( $all );

				return true;
			}
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'slug' => $slug,
			'info' => $answer[ $slug ],
		);
	}

	/**
	 * Remove a competitor from an own item. A competitor nobody else has goes
	 * back to role 0; its history stays.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug of the own item.
	 * @param string $slug     Competitor slug.
	 * @return true|WP_Error
	 */
	public static function remove( $type, $own_slug, $slug ) {
		$key   = self::key( $type, $own_slug );
		$saved = self::locked(
			function () use ( $key, $slug ) {
				$all = self::all();

				if ( ! isset( $all[ $key ] ) || ! in_array( $slug, $all[ $key ]['r'], true ) ) {
					return self::error( 'cresume_rival_unknown' );
				}

				$all[ $key ]['r'] = array_values( array_diff( $all[ $key ]['r'], array( $slug ) ) );
				$all[ $key ]['l'] = array_values( array_diff( $all[ $key ]['l'], array( $slug ) ) );
				self::save( $all );

				return true;
			}
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		self::release_unused();
		Cresume_Stats_Store::touch();

		return true;
	}

	/**
	 * Hide a suggestion for an own item. Only one of the suggestions it has now
	 * (1.6.0): a forged slug that nothing suggests is not stored.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug of the own item.
	 * @param string $slug     Suggested slug.
	 * @return true|WP_Error
	 */
	public static function hide( $type, $own_slug, $slug ) {
		$own = self::tracked( $type, $own_slug );

		if ( ! $own ) {
			return self::error( 'cresume_rival_not_tracked' );
		}

		$key  = self::key( $type, $own->slug );
		$mine = self::of( $type, $own->slug );

		if ( is_string( $slug ) && in_array( $slug, $mine['r'], true ) ) {
			return self::error( 'cresume_rival_exists' );
		}

		// Hidden already (a double click, or two administrators): nothing to do,
		// and no error either (low finding of the level 2 review of the search).
		if ( is_string( $slug ) && in_array( $slug, $mine['h'], true ) ) {
			return true;
		}

		if ( ! is_string( $slug ) || ! preg_match( self::SLUG_PATTERN, $slug ) || ! in_array( $slug, self::suggested( (int) $own->id ), true ) ) {
			return self::error( 'cresume_rival_not_suggested' );
		}

		return self::locked(
			function () use ( $key, $slug ) {
				$all  = self::all();
				$mine = isset( $all[ $key ] ) ? $all[ $key ] : self::blank();

				if ( in_array( $slug, $mine['r'], true ) ) {
					return self::error( 'cresume_rival_exists' );
				}

				if ( ! in_array( $slug, $mine['h'], true ) ) {
					array_unshift( $mine['h'], $slug );
					$mine['h'] = array_slice( $mine['h'], 0, self::MAX_HIDDEN );
				}

				$all[ $key ] = $mine;
				self::save( $all );

				return true;
			}
		);
	}

	/**
	 * Slugs suggested now for an own item, leaders included: what hide() takes.
	 *
	 * @param int $item_id Own item id.
	 * @return string[]
	 */
	private static function suggested( $item_id ) {
		$suggest = self::suggest( $item_id );
		$slugs   = array();

		foreach ( array_merge( $suggest['list'], $suggest['leaders'] ) as $cand ) {
			$slugs[] = (string) $cand['slug'];
		}

		return $slugs;
	}

	/**
	 * Show a hidden suggestion again.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug of the own item.
	 * @param string $slug     Hidden slug.
	 * @return true|WP_Error
	 */
	public static function unhide( $type, $own_slug, $slug ) {
		$key = self::key( $type, $own_slug );

		return self::locked(
			function () use ( $key, $slug ) {
				$all = self::all();

				if ( ! isset( $all[ $key ] ) || ! in_array( $slug, $all[ $key ]['h'], true ) ) {
					return self::error( 'cresume_rival_unknown' );
				}

				$all[ $key ]['h'] = array_values( array_diff( $all[ $key ]['h'], array( $slug ) ) );
				self::save( $all );

				return true;
			}
		);
	}

	/**
	 * Mark a competitor as a leader, or not. A leader is read like any other
	 * competitor and does not count in the duels.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug of the own item.
	 * @param string $slug     Competitor slug.
	 * @param bool   $leader   Leader or not.
	 * @return true|WP_Error
	 */
	public static function set_leader( $type, $own_slug, $slug, $leader ) {
		$key = self::key( $type, $own_slug );

		return self::locked(
			function () use ( $key, $slug, $leader ) {
				$all = self::all();

				if ( ! isset( $all[ $key ] ) || ! in_array( $slug, $all[ $key ]['r'], true ) ) {
					return self::error( 'cresume_rival_unknown' );
				}

				$l = array_values( array_diff( $all[ $key ]['l'], array( $slug ) ) );

				if ( $leader ) {
					$l[] = $slug;
				}

				$all[ $key ]['l'] = $l;
				self::save( $all );

				return true;
			}
		);
	}

	/**
	 * Run a change of the choice under its lock (1.6.0), with the option read
	 * again from the database. Two administrators saving at the same time no
	 * longer lose one of the changes (informative of the level 2 review of
	 * 1.6.0). It waits up to LOCK_WAIT seconds for a change in progress; the
	 * lock is the one of Cresume_Stats_Lock, with its expiry for a worker that
	 * died holding it.
	 *
	 * @param callable $change Reads all(), changes it and saves it; returns true or a WP_Error.
	 * @return true|WP_Error
	 */
	private static function locked( callable $change ) {
		$until = microtime( true ) + self::LOCK_WAIT;
		$token = Cresume_Stats_Lock::acquire( self::LOCK_OPTION, self::LOCK_TTL );

		while ( false === $token ) {
			if ( microtime( true ) >= $until ) {
				return self::error( 'cresume_rival_busy' );
			}

			usleep( 100000 );
			$token = Cresume_Stats_Lock::acquire( self::LOCK_OPTION, self::LOCK_TTL );
		}

		// What this request read before taking the lock may be behind. The option
		// is never autoloaded (save()), but a copy in `alloptions` would be read
		// first, so that goes too.
		Cresume_Stats_Lock::forget( self::OPTION );
		wp_cache_delete( 'alloptions', 'options' );

		try {
			return $change();
		} finally {
			Cresume_Stats_Lock::release( self::LOCK_OPTION, $token );
		}
	}

	/**
	 * An empty choice for one own item.
	 *
	 * @return array ['r' => [], 'l' => [], 'h' => []].
	 */
	private static function blank() {
		return array(
			'r' => array(),
			'l' => array(),
			'h' => array(),
		);
	}

	/**
	 * The own item, if the collection tracks it today.
	 *
	 * @param int    $type     Type constant.
	 * @param string $own_slug Slug.
	 * @return object|null
	 */
	private static function tracked( $type, $own_slug ) {
		if ( ! is_string( $own_slug ) || '' === $own_slug ) {
			return null;
		}

		$item = Cresume_Stats_Store::find_item( $type, sanitize_key( $own_slug ) );

		return ( $item && 1 === (int) $item->role ) ? $item : null;
	}

	/**
	 * Valid slugs of a list, once each and in their order.
	 *
	 * @param mixed $list Raw list.
	 * @return string[]
	 */
	private static function slugs( $list ) {
		$out = array();

		foreach ( is_array( $list ) ? $list : array() as $slug ) {
			if ( is_string( $slug ) && preg_match( self::SLUG_PATTERN, $slug ) ) {
				$out[ $slug ] = true;
			}
		}

		return array_keys( $out );
	}

	/**
	 * Write the choice. Empty entries are dropped, and an empty choice deletes
	 * the option. Never autoloaded.
	 *
	 * @param array $all Choice in the shape all() returns.
	 */
	private static function save( array $all ) {
		foreach ( $all as $key => $lists ) {
			if ( empty( $lists['r'] ) && empty( $lists['h'] ) ) {
				unset( $all[ $key ] );
			}
		}

		if ( ! $all ) {
			delete_option( self::OPTION );
			return;
		}

		update_option( self::OPTION, $all, false );
	}

	/**
	 * Why WordPress.org closed a plugin, in words: the `reason` keys it gives.
	 * Anything else is just «Closed».
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			'security-issue'                => __( 'Security issue', 'contributor-resume' ),
			'author-request'                => __( 'Author request', 'contributor-resume' ),
			'guideline-violation'           => __( 'Guideline violation', 'contributor-resume' ),
			'licensing-trademark-violation' => __( 'Licensing or trademark violation', 'contributor-resume' ),
			'merged-into-core'              => __( 'Merged into WordPress', 'contributor-resume' ),
			'unused'                        => __( 'Unused', 'contributor-resume' ),
		);

		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : __( 'Closed', 'contributor-resume' );
	}

	/**
	 * Error with a message the user can act on.
	 *
	 * @param string $code Error code.
	 * @return WP_Error
	 */
	public static function error( $code ) {
		$messages = array(
			'cresume_rival_not_tracked'   => __( 'That plugin or theme is not one of the ones the stats follow.', 'contributor-resume' ),
			'cresume_rival_self'          => __( 'A plugin or theme cannot be its own competitor.', 'contributor-resume' ),
			'cresume_rival_not_suggested' => __( 'That plugin or theme is not among the suggestions any more.', 'contributor-resume' ),
			'cresume_rival_busy'          => __( 'Someone else is changing these competitors right now. Try again in a moment.', 'contributor-resume' ),
			'cresume_rival_exists'      => __( 'It is already one of its competitors.', 'contributor-resume' ),
			/* translators: %d: maximum number of competitors */
			'cresume_rival_full'        => sprintf( __( 'Each plugin or theme can have up to %d competitors. Remove one first.', 'contributor-resume' ), self::MAX_PER_ITEM ),
			'cresume_rival_missing'     => __( 'WordPress.org has no plugin or theme with that slug in this directory.', 'contributor-resume' ),
			'cresume_rival_closed'      => __( 'That plugin or theme is closed on WordPress.org, so it cannot be followed.', 'contributor-resume' ),
			'cresume_rival_unknown'     => __( 'That is not one of its competitors.', 'contributor-resume' ),
		);

		return new WP_Error( $code, isset( $messages[ $code ] ) ? $messages[ $code ] : $code );
	}
}
