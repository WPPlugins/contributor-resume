<?php
/**
 * Stats module: what the competitors view compares.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The figures of an own item against its competitors (1.6.0): the head to head
 * of the period, the duels in its keywords, its share of their top 10 and the
 * opportunities they show. Everything comes from what the collection stored;
 * nothing here asks WordPress.org.
 *
 * Positions come from the whole list of the last reading of each keyword
 * (`keywords.listing`), which covers any plugin, also a competitor added after
 * that reading. A keyword without that list yet (a tag read before 1.6.0)
 * falls back to its last ranking, whose `rivals` column has the competitors
 * that were chosen then.
 */
class Cresume_Stats_Rival_Board {

	/**
	 * A plugin in a top 10 that has not been updated for this long counts as
	 * abandoned.
	 *
	 * @var int Days.
	 */
	const ABANDONED_DAYS = 730;

	/**
	 * A competitor not updated for this long is worth a line in the
	 * opportunities.
	 *
	 * @var int Days.
	 */
	const STALE_DAYS = 182;

	/**
	 * Who wins a duel in one keyword. Pure; public so that the test harness can
	 * call it.
	 *
	 * @param int $own   Place of the own item (0 = not in the first 100).
	 * @param int $rival Place of the competitor (0 = not in the first 100).
	 * @return int 1 the own item wins, -1 the competitor wins, 0 no duel
	 *             (neither is in the first 100).
	 */
	public static function duel_result( $own, $rival ) {
		$own   = max( 0, (int) $own );
		$rival = max( 0, (int) $rival );

		if ( 0 === $own && 0 === $rival ) {
			return 0;
		}

		if ( 0 === $own ) {
			return -1;
		}

		if ( 0 === $rival ) {
			return 1;
		}

		return $own < $rival ? 1 : -1;
	}

	/**
	 * Everything the competitors view shows for an own item, cached until the
	 * next write of the collector.
	 *
	 * @param object $item Own item row.
	 * @param int    $days Period of the screen.
	 * @return array rows (the own item first), keywords, duels, share and
	 *               opportunities.
	 */
	public static function build( $item, $days ) {
		$key    = 'rival_board:' . (int) $item->id . ':' . (int) $days;
		$last   = (string) wp_cache_get( 'last_changed', Cresume_Stats_Store::CACHE_GROUP );
		$cached = wp_cache_get( $key . ':' . $last, Cresume_Stats_Store::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows     = self::rows( $item, $days );
		$keywords = self::keywords( $item, $rows );
		$duels    = self::duels( $keywords, $rows );
		$board    = array(
			'rows'          => $rows,
			'keywords'      => $keywords,
			'duels'         => $duels,
			'share'         => self::share_top10( $item, $keywords, $rows ),
			'opportunities' => self::opportunities( $item, $keywords, $rows ),
		);

		wp_cache_set( $key . ':' . $last, $board, Cresume_Stats_Store::CACHE_GROUP, HOUR_IN_SECONDS );

		return $board;
	}

	/**
	 * The own item and its competitors with their figures for the period.
	 *
	 * @param object $item Own item row.
	 * @param int    $days Period of the screen.
	 * @return array[] slug, name, icon, id, you, own, leader, status,
	 *                 closed_on, reason, installs, cur, prev, delta, rating,
	 *                 num_ratings, threads, resolved, updated, tested,
	 *                 version and series (Y-m-d => downloads of the period).
	 */
	public static function rows( $item, $days ) {
		$b    = Cresume_Stats_Query::bounds( $days, Cresume_Stats_Query::last_download_day() );
		$rows = array(
			self::row(
				array(
					'slug'      => (string) $item->slug,
					'name'      => (string) $item->name,
					'icon'      => (string) $item->icon,
					'id'        => (int) $item->id,
					'you'       => true,
					'own'       => true,
					'leader'    => false,
					'status'    => null,
					'closed_on' => '',
					'reason'    => '',
					'reading'   => Cresume_Stats_Store::latest_reading( (int) $item->id ),
				),
				$b
			),
		);

		foreach ( Cresume_Stats_Rivals::rows( $item ) as $rival ) {
			$rows[] = self::row( array( 'you' => false ) + $rival, $b );
		}

		return $rows;
	}

	/**
	 * One row of rows().
	 *
	 * @param array $r Row of Cresume_Stats_Rivals::rows() plus `you`.
	 * @param array $b Bounds of the period (Cresume_Stats_Query::bounds()).
	 * @return array
	 */
	private static function row( array $r, array $b ) {
		$reading = $r['reading'];
		$series  = $r['id'] ? Cresume_Stats_Store::item_downloads( (int) $r['id'], $b['prev_from'], $b['to'] ) : array();
		$cur     = 0;
		$prev    = 0;
		$plot    = array();

		foreach ( $series as $day => $downloads ) {
			if ( $day >= $b['from'] ) {
				$cur         += $downloads;
				$plot[ $day ] = $downloads;
			} else {
				$prev += $downloads;
			}
		}

		return array(
			'slug'        => $r['slug'],
			'name'        => $r['name'],
			'icon'        => $r['icon'],
			'id'          => (int) $r['id'],
			'you'         => (bool) $r['you'],
			'own'         => (bool) $r['own'],
			'leader'      => (bool) $r['leader'],
			'status'      => $r['status'],
			'closed_on'   => $r['closed_on'],
			'reason'      => $r['reason'],
			'installs'    => $reading ? (int) $reading->installs : null,
			'cur'         => $plot ? $cur : null,
			'prev'        => $prev,
			'delta'       => ( $plot && $prev > 0 ) ? ( $cur - $prev ) * 100 / $prev : null,
			'rating'      => $reading && (int) $reading->num_ratings > 0 ? round( (int) $reading->rating / 20, 1 ) : null,
			'num_ratings' => $reading ? (int) $reading->num_ratings : 0,
			'threads'     => $reading && null !== $reading->support_threads ? (int) $reading->support_threads : null,
			'resolved'    => $reading && null !== $reading->support_resolved ? (int) $reading->support_resolved : null,
			'updated'     => $reading && $reading->last_updated ? (int) strtotime( $reading->last_updated . ' UTC' ) : 0,
			'tested'      => $reading ? (string) $reading->tested : '',
			'version'     => $reading ? (string) $reading->version : '',
			'series'      => $plot,
		);
	}

	/**
	 * The keywords of the own item with its place and the place of every
	 * competitor, from the last reading of each.
	 *
	 * @param object  $item Own item row.
	 * @param array[] $rows rows().
	 * @return array[] id, label, kind, own, rivals (slug => place) and list (the
	 *                 whole list of the last reading, or an empty array).
	 */
	public static function keywords( $item, array $rows ) {
		$by_id = array();

		foreach ( $rows as $row ) {
			if ( ! $row['you'] && $row['id'] ) {
				$by_id[ $row['id'] ] = $row['slug'];
			}
		}

		$out = array();

		foreach ( array( Cresume_Stats_Store::KIND_SEARCH, Cresume_Stats_Store::KIND_TAG ) as $kind ) {
			foreach ( Cresume_Stats_Store::item_keywords( (int) $item->id, $kind ) as $keyword ) {
				$listing = Cresume_Stats_Store::keyword_listing( (int) $keyword->id );
				$entry   = array(
					'id'     => (int) $keyword->id,
					'label'  => (string) $keyword->label,
					'kind'   => $kind,
					'own'    => 0,
					'rivals' => array(),
					'list'   => array(),
				);

				if ( $listing['list'] ) {
					$at = array();

					foreach ( $listing['list'] as $index => $place ) {
						if ( is_array( $place ) && isset( $place[0] ) && is_string( $place[0] ) && ! isset( $at[ $place[0] ] ) ) {
							$at[ $place[0] ] = $index + 1;
						}
					}

					$entry['own']  = isset( $at[ (string) $item->slug ] ) ? $at[ (string) $item->slug ] : 0;
					$entry['list'] = $listing['list'];

					foreach ( $rows as $row ) {
						if ( ! $row['you'] ) {
							$entry['rivals'][ $row['slug'] ] = isset( $at[ $row['slug'] ] ) ? $at[ $row['slug'] ] : 0;
						}
					}

					$out[] = $entry;
					continue;
				}

				$last = Cresume_Stats_Store::latest_ranking_row( (int) $keyword->id );

				if ( ! $last ) {
					continue;
				}

				$positions = json_decode( (string) $last->positions, true );
				$rivals    = json_decode( (string) $last->rivals, true );

				// Without the place of the own item, or without the competitors
				// of that reading, there is nothing to compare.
				if ( ! is_array( $positions ) || ! isset( $positions[ (int) $item->id ] ) || ! is_array( $rivals ) ) {
					continue;
				}

				$entry['own'] = (int) $positions[ (int) $item->id ];

				foreach ( $rivals as $rival_id => $place ) {
					if ( isset( $by_id[ (int) $rival_id ] ) ) {
						$entry['rivals'][ $by_id[ (int) $rival_id ] ] = (int) $place;
					}
				}

				$out[] = $entry;
			}
		}

		return $out;
	}

	/**
	 * The duels of every competitor in the keywords of the own item. A duel
	 * counts when at least one of the two is in the first 100. Leaders are
	 * counted for themselves and left out of the total.
	 *
	 * @param array[] $keywords keywords().
	 * @param array[] $rows     rows().
	 * @return array record (slug => won, lost, shared), won and total.
	 */
	public static function duels( array $keywords, array $rows ) {
		$record  = array();
		$leaders = array();

		foreach ( $rows as $row ) {
			if ( ! $row['you'] ) {
				$record[ $row['slug'] ] = array(
					'won'    => 0,
					'lost'   => 0,
					'shared' => 0,
				);

				if ( $row['leader'] ) {
					$leaders[ $row['slug'] ] = true;
				}
			}
		}

		foreach ( $keywords as $keyword ) {
			foreach ( $keyword['rivals'] as $slug => $place ) {
				if ( ! isset( $record[ $slug ] ) ) {
					continue;
				}

				$record[ $slug ]['shared'] += $place > 0 ? 1 : 0;
				$result                     = self::duel_result( $keyword['own'], $place );

				if ( 1 === $result ) {
					++$record[ $slug ]['won'];
				} elseif ( -1 === $result ) {
					++$record[ $slug ]['lost'];
				}
			}
		}

		$won   = 0;
		$total = 0;

		foreach ( $record as $slug => $r ) {
			if ( ! isset( $leaders[ $slug ] ) ) {
				$won   += $r['won'];
				$total += $r['won'] + $r['lost'];
			}
		}

		return array(
			'record' => $record,
			'won'    => $won,
			'total'  => $total,
		);
	}

	/**
	 * How the places of the top 10 of the keywords with a whole list are
	 * shared between the own item, each competitor and everybody else.
	 *
	 * @param object  $item     Own item row.
	 * @param array[] $keywords keywords().
	 * @param array[] $rows     rows().
	 * @return array places, own, rivals (slug => places) and others.
	 */
	public static function share_top10( $item, array $keywords, array $rows ) {
		$share = array(
			'places' => 0,
			'own'    => 0,
			'rivals' => array(),
			'others' => 0,
		);

		foreach ( $rows as $row ) {
			if ( ! $row['you'] ) {
				$share['rivals'][ $row['slug'] ] = 0;
			}
		}

		foreach ( $keywords as $keyword ) {
			foreach ( array_slice( $keyword['list'], 0, 10 ) as $place ) {
				$slug = is_array( $place ) && isset( $place[0] ) ? (string) $place[0] : '';

				++$share['places'];

				if ( (string) $item->slug === $slug ) {
					++$share['own'];
				} elseif ( isset( $share['rivals'][ $slug ] ) ) {
					++$share['rivals'][ $slug ];
				} else {
					++$share['others'];
				}
			}
		}

		return $share;
	}

	/**
	 * Lines worth reading: abandoned plugins in a top 10 of the own keywords,
	 * competitors tested with a newer WordPress, with more unresolved support,
	 * closed or not updated for months, and the keywords where the own item
	 * leads every competitor.
	 *
	 * @param object  $item     Own item row.
	 * @param array[] $keywords keywords().
	 * @param array[] $rows     rows().
	 * @param int     $now      Time to measure from (for the test harness).
	 * @return array[] Each with `type` (abandoned, tested, support, closed,
	 *                 stale or lead) and its figures.
	 */
	public static function opportunities( $item, array $keywords, array $rows, $now = 0 ) {
		$now     = $now ? (int) $now : time();
		$out     = array();
		$you     = $rows[0];
		$leaders = array();

		foreach ( $rows as $row ) {
			if ( $row['leader'] ) {
				$leaders[ $row['slug'] ] = true;
			}
		}

		foreach ( $keywords as $keyword ) {
			$old = array();

			foreach ( array_slice( $keyword['list'], 0, 10 ) as $place ) {
				if ( ! is_array( $place ) || ! isset( $place[0], $place[2] ) || (string) $item->slug === $place[0] || ! is_string( $place[2] ) || '' === $place[2] ) {
					continue;
				}

				$updated = strtotime( $place[2] . ' 00:00:00 UTC' );

				if ( $updated && $now - $updated > self::ABANDONED_DAYS * DAY_IN_SECONDS ) {
					$old[] = array(
						'slug' => (string) $place[0],
						'name' => isset( $place[3] ) && is_string( $place[3] ) && '' !== $place[3] ? $place[3] : (string) $place[0],
						'year' => substr( $place[2], 0, 4 ),
					);
				}
			}

			if ( $old ) {
				$out[] = array(
					'type'    => 'abandoned',
					'keyword' => $keyword['label'],
					'kind'    => $keyword['kind'],
					'own'     => $keyword['own'],
					'plugins' => $old,
				);
			}
		}

		foreach ( $rows as $row ) {
			if ( $row['you'] ) {
				continue;
			}

			if ( '' !== $you['tested'] && '' !== $row['tested'] && version_compare( $row['tested'], $you['tested'], '>' ) ) {
				$out[] = array(
					'type'   => 'tested',
					'name'   => $row['name'],
					'theirs' => $row['tested'],
					'yours'  => $you['tested'],
				);
			}

			if ( null !== $row['threads'] && null !== $row['resolved'] && null !== $you['threads'] && null !== $you['resolved'] ) {
				$theirs = max( 0, $row['threads'] - $row['resolved'] );
				$yours  = max( 0, $you['threads'] - $you['resolved'] );

				if ( $theirs > $yours ) {
					$out[] = array(
						'type'  => 'support',
						'name'  => $row['name'],
						'open'  => $theirs,
						'yours' => $yours,
					);
				}
			}

			if ( 1 === $row['status'] ) {
				$out[] = array(
					'type'   => 'closed',
					'name'   => $row['name'],
					'on'     => $row['closed_on'],
					'reason' => $row['reason'],
				);
			} elseif ( $row['updated'] && $now - $row['updated'] > self::STALE_DAYS * DAY_IN_SECONDS ) {
				$out[] = array(
					'type'   => 'stale',
					'name'   => $row['name'],
					'months' => (int) floor( ( $now - $row['updated'] ) / ( 30 * DAY_IN_SECONDS ) ),
				);
			}
		}

		foreach ( $keywords as $keyword ) {
			if ( $keyword['own'] < 1 || $keyword['own'] > 10 ) {
				continue;
			}

			$any  = false;
			$lead = true;

			foreach ( $keyword['rivals'] as $slug => $place ) {
				if ( isset( $leaders[ $slug ] ) ) {
					continue;
				}

				$any = true;

				if ( 1 !== self::duel_result( $keyword['own'], $place ) ) {
					$lead = false;
					break;
				}
			}

			if ( $any && $lead ) {
				$out[] = array(
					'type'    => 'lead',
					'keyword' => $keyword['label'],
					'kind'    => $keyword['kind'],
					'own'     => $keyword['own'],
				);
			}
		}

		return $out;
	}
}
