<?php
/**
 * Stats module: events, what changed between two readings.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares the readings of the day with the ones before them and stores what
 * changed as events (Cresume_Stats_Store::insert_event()). The mail of the
 * module reads them back with a cursor per schedule, and other code can listen
 * to `cresume_stats_events`.
 *
 * Two entry points. detect() runs once per collection, in its own unit of the
 * close phase, over what is already stored. reviews() runs when the reviews of
 * an item are read, because the stored list is replaced right after and the old
 * one is what tells which reviews are new.
 *
 * Detection is idempotent: the unique key of the table ignores the second
 * insert of an event of the same day, so repeating a collection adds nothing.
 * The day of an event is always the day of the collection, not the day the
 * change happened (readings are daily, and weekly for tags).
 *
 * Topics and codes:
 *
 * - installs:      up, down.
 * - rating:        up, down.
 * - support:       up (more threads open than in the previous reading).
 * - downloads:     up, down (the rule of the panel over 7 days, see
 *                  Cresume_Stats_Query::download_move()).
 * - compatibility: behind (a new WordPress version came out and the plugin is
 *                  not tested with it).
 * - reviews:       new_<12 hex of md5( link )>.
 * - searches:      first_in, first_out, top10_in, top10_out, listed_in,
 *                  listed_out, up, down, overtaken, overtook.
 * - tags:          page1_in, page1_out, listed_in, listed_out, page_up,
 *                  page_down, up, down, overtaken, overtook.
 * - competitors:   (1.6.0) passed_<id>, behind_<id>, top10in_<id>,
 *                  top10out_<id>, ranks_<id> (with a keyword), and
 *                  release_<id>, tested_<id>, tier_<id>, rating_<id>,
 *                  spike_<id>, stale_<id>, closed_<id> (without one). The
 *                  event belongs to the own item and the id is the
 *                  competitor's, so two competitors that move the same day do
 *                  not share a unique key, and a competitor of two own items
 *                  gives one event for each (each line says whose it is).
 */
class Cresume_Stats_Events {

	/**
	 * Topics an event can have (the mail lets each user pick among them).
	 *
	 * @var string[]
	 */
	const TOPICS = array( 'downloads', 'installs', 'searches', 'tags', 'reviews', 'rating', 'support', 'compatibility', 'competitors' );

	/**
	 * Places a position must move to be stored as a jump.
	 *
	 * @var int
	 */
	const MIN_JUMP = 3;

	/**
	 * Days an event is kept.
	 *
	 * @var int
	 */
	const KEEP_DAYS = 400;

	/**
	 * Days without repeating the same downloads event of an item.
	 *
	 * @var int
	 */
	const DOWNLOADS_COOLDOWN = 7;

	/**
	 * Option with the last WordPress major.minor the compatibility check saw.
	 *
	 * @var string
	 */
	const WP_SEEN_OPTION = 'cresume_stats_wp_seen';

	/**
	 * Last position of the top of a search, and entries of a page of a tag.
	 */
	const TOP_TEN  = 10;
	const TAG_PAGE = 20;

	/**
	 * Competitors: the downloads of the last 7 days against the median day of
	 * the 28 before (a release in those 7 days, or in the 3 before them, while
	 * the sites still update, is not a jump), and the months without an update
	 * that are told.
	 */
	const SPIKE_FACTOR = 2;
	const SPIKE_DAYS   = 7;
	const SPIKE_BASE   = 28;
	const SPIKE_SETTLE = 3;
	const STALE_MONTHS = array(
		12 => 365,
		6  => 182,
	);

	/**
	 * Value of `items.wporg_status` for a plugin or theme WordPress.org closed.
	 *
	 * @var int
	 */
	const CLOSED = 1;

	/**
	 * Find what changed in the collection of a day and store it.
	 *
	 * Never throws: a failure comes back as WP_Error and the collector retries
	 * the unit (up to its attempt limit), which is safe because storing an event
	 * twice does nothing.
	 *
	 * @param string $day UTC day (Y-m-d) of the collection.
	 * @return int|WP_Error Events stored by this call.
	 */
	public static function detect( $day ) {
		if ( ! is_string( $day ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return new WP_Error( 'cresume_events_bad_day', __( 'Events need a valid day.', 'contributor-resume' ) );
		}

		$events  = array();
		$failure = null;

		$detectors = array(
			function () use ( $day, &$events ) {
				self::detect_readings( $day, $events );
			},
			function () use ( $day, &$events ) {
				self::detect_downloads( $day, $events );
			},
			function () use ( $day, &$events ) {
				self::detect_compatibility( $day, $events );
			},
			function () use ( $day, &$events ) {
				self::detect_positions( $day, $events );
			},
			function () use ( $day, &$events ) {
				self::detect_rivals( $day, $events );
			},
		);

		// One detector failing does not stop the others, and what they stored
		// stays: the retry finds it already there.
		foreach ( $detectors as $detector ) {
			try {
				$detector();
			} catch ( \Throwable $e ) {
				$failure = $failure ? $failure : $e;
			}
		}

		try {
			if ( $events ) {
				/**
				 * Fires when a collection stores new events. It can fire more than
				 * once per collection: once for the new reviews of each plugin or
				 * theme, as they are read, and once for everything else when the
				 * collection closes. An event is passed only once.
				 *
				 * @since 1.5.0
				 *
				 * @param array[] $events Events just stored: id, day, topic, code,
				 *                        item_id, keyword_id and data (array).
				 * @param string  $day    UTC day (Y-m-d) of the collection.
				 */
				do_action( 'cresume_stats_events', $events, $day );
			}
		} catch ( \Throwable $e ) {
			$failure = $failure ? $failure : $e;
		}

		return $failure ? new WP_Error( 'cresume_events_failed', $failure->getMessage() ) : count( $events );
	}

	/**
	 * New reviews of an item: the ones whose link is not in the list stored
	 * until now and that are not older than its newest one (an old review that
	 * comes back into the window of the feed is not new). Nothing is new the
	 * first time the reviews are read.
	 *
	 * @param object $item Item row (needs id and reviews_seen).
	 * @param array  $old  Reviews stored until now.
	 * @param array  $new  Reviews just read: date, stars, title, link.
	 * @param string $day  UTC day (Y-m-d) of the collection.
	 * @return int Events stored.
	 */
	public static function reviews( $item, array $old, array $new, $day ) {
		if ( ! is_object( $item ) || ! isset( $item->id ) || null === $item->reviews_seen ) {
			return 0;
		}

		// No list stored for an item that had ratings: the list was lost (a feed
		// that came back empty), so there is nothing to tell new reviews from.
		if ( ! $old && (int) $item->reviews_seen > 0 ) {
			return 0;
		}

		$events = array();

		try {
			$seen   = array();
			$latest = '';

			foreach ( $old as $review ) {
				if ( ! is_array( $review ) || ! isset( $review['link'] ) || ! is_string( $review['link'] ) ) {
					continue;
				}

				$seen[ $review['link'] ] = true;

				if ( isset( $review['date'] ) && is_string( $review['date'] ) && $review['date'] > $latest ) {
					$latest = $review['date'];
				}
			}

			foreach ( $new as $review ) {
				if ( ! is_array( $review ) || ! isset( $review['link'], $review['date'] ) || ! is_string( $review['link'] ) || ! is_string( $review['date'] ) ) {
					continue;
				}

				if ( isset( $seen[ $review['link'] ] ) || $review['date'] < $latest ) {
					continue;
				}

				self::add(
					$events,
					$day,
					'reviews',
					'new_' . substr( md5( $review['link'] ), 0, 12 ),
					(int) $item->id,
					0,
					array(
						'stars' => isset( $review['stars'] ) ? (int) $review['stars'] : 0,
						'title' => isset( $review['title'] ) ? (string) $review['title'] : '',
						'link'  => $review['link'],
						'date'  => $review['date'],
					)
				);
			}

			if ( $events ) {
				/** This action is documented in includes/stats/class-cresume-stats-events.php */
				do_action( 'cresume_stats_events', $events, $day );
			}
		} catch ( \Throwable $e ) {
			// Events never get in the way of storing the reviews.
			return count( $events );
		}

		return count( $events );
	}

	/**
	 * The code of a change of position, or '' when it is not worth an event.
	 * Pure. The first rule that applies wins, so a keyword and an item give one
	 * code at most.
	 *
	 * Searches: first_in, first_out (the number one), top10_in, top10_out,
	 * listed_in, listed_out (the first 100), up, down (a jump of MIN_JUMP places
	 * or more). Tags (a page lists 20): page1_in, page1_out, listed_in,
	 * listed_out, page_up, page_down (another page after the first), up, down.
	 *
	 * @param int $kind Cresume_Stats_Store::KIND_SEARCH or KIND_TAG.
	 * @param int $from Position before, 0 when it was not in the first 100.
	 * @param int $to   Position now, 0 when it is not in the first 100.
	 * @return string
	 */
	public static function position_code( $kind, $from, $to ) {
		$kind = (int) $kind;
		$from = max( 0, (int) $from );
		$to   = max( 0, (int) $to );

		if ( Cresume_Stats_Store::KIND_TAG === $kind ) {
			$page_from = $from > 0 ? (int) ceil( $from / self::TAG_PAGE ) : 0;
			$page_to   = $to > 0 ? (int) ceil( $to / self::TAG_PAGE ) : 0;

			if ( 1 === $page_to && 1 !== $page_from ) {
				return 'page1_in';
			}

			if ( 1 === $page_from && 1 !== $page_to ) {
				return 'page1_out';
			}

			if ( 0 === $from && $to > 0 ) {
				return 'listed_in';
			}

			if ( $from > 0 && 0 === $to ) {
				return 'listed_out';
			}

			if ( $page_from > 1 && $page_to > 1 && $page_from !== $page_to ) {
				return $page_to < $page_from ? 'page_up' : 'page_down';
			}

			return self::jump_code( $from, $to );
		}

		if ( Cresume_Stats_Store::KIND_SEARCH !== $kind ) {
			return '';
		}

		if ( 1 === $to && 1 !== $from ) {
			return 'first_in';
		}

		if ( 1 === $from && 1 !== $to ) {
			return 'first_out';
		}

		if ( $to >= 1 && $to <= self::TOP_TEN && ( 0 === $from || $from > self::TOP_TEN ) ) {
			return 'top10_in';
		}

		if ( $from >= 1 && $from <= self::TOP_TEN && ( 0 === $to || $to > self::TOP_TEN ) ) {
			return 'top10_out';
		}

		if ( 0 === $from && $to > 0 ) {
			return 'listed_in';
		}

		if ( $from > 0 && 0 === $to ) {
			return 'listed_out';
		}

		return self::jump_code( $from, $to );
	}

	/**
	 * Who overtook the own item, or was overtaken by it, between two readings.
	 * Pure.
	 *
	 * `overtaken`: a slug that was below the item before and is above it now (the
	 * nearest one, if there are several). `overtook`: one that was above and is
	 * below now. A slug has to be among the neighbours of both readings to count,
	 * and nothing is said when either list is empty (a reading from before the
	 * neighbours were stored) or the item was not listed in both.
	 *
	 * @param int     $from   Position of the item before.
	 * @param int     $to     Position of the item now.
	 * @param array[] $before Neighbours before: [position, slug, installs].
	 * @param array[] $now    Neighbours now: [position, slug, installs].
	 * @return array[] At most one `overtaken` and one `overtook` (in that order),
	 *                 each with `code`, `slug`, `installs` and `pos` (the position
	 *                 of the other plugin or theme now).
	 */
	public static function overtakes( $from, $to, array $before, array $now ) {
		$from = (int) $from;
		$to   = (int) $to;

		if ( $from < 1 || $to < 1 || ! $before || ! $now ) {
			return array();
		}

		// Which side of the item each neighbour was on before.
		$was = array();

		foreach ( $before as $entry ) {
			if ( is_array( $entry ) && isset( $entry[0], $entry[1] ) && (int) $entry[0] > 0 && (int) $entry[0] !== $from ) {
				$was[ (string) $entry[1] ] = (int) $entry[0] < $from ? 'above' : 'below';
			}
		}

		$found = array(
			'overtaken' => null,
			'overtook'  => null,
		);

		foreach ( $now as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry[0], $entry[1] ) || (int) $entry[0] < 1 || (int) $entry[0] === $to || ! isset( $was[ (string) $entry[1] ] ) ) {
				continue;
			}

			$pos  = (int) $entry[0];
			$slug = (string) $entry[1];
			$side = $pos < $to ? 'above' : 'below';
			$over = array(
				'slug'     => $slug,
				'installs' => isset( $entry[2] ) ? (int) $entry[2] : 0,
				'pos'      => $pos,
			);

			if ( 'below' === $was[ $slug ] && 'above' === $side ) {
				// The nearest is the one closest above the item: the highest number.
				if ( null === $found['overtaken'] || $pos > $found['overtaken']['pos'] ) {
					$found['overtaken'] = array( 'code' => 'overtaken' ) + $over;
				}
			} elseif ( 'above' === $was[ $slug ] && 'below' === $side ) {
				if ( null === $found['overtook'] || $pos < $found['overtook']['pos'] ) {
					$found['overtook'] = array( 'code' => 'overtook' ) + $over;
				}
			}
		}

		return array_values( array_filter( $found ) );
	}

	/**
	 * Whether a competitor passed the own item in a keyword, or the own item
	 * passed it, between two readings. Pure. «Above» is a better place, and a
	 * competitor outside the first 100 is below. The own item has to be in the
	 * first 100 in both readings: when it enters or leaves, that is its own
	 * alert (listed_in, listed_out), not a duel.
	 *
	 * @param int $from  Place of the own item before.
	 * @param int $to    Place of the own item now.
	 * @param int $rfrom Place of the competitor before (0 = not in the first 100).
	 * @param int $rto   Place of the competitor now (0 = not in the first 100).
	 * @return string 'passed' (the competitor is above now), 'behind' (it is
	 *                below now) or ''.
	 */
	public static function cross_code( $from, $to, $rfrom, $rto ) {
		$from  = (int) $from;
		$to    = (int) $to;
		$rfrom = max( 0, (int) $rfrom );
		$rto   = max( 0, (int) $rto );

		if ( $from < 1 || $to < 1 ) {
			return '';
		}

		$was = $rfrom > 0 && $rfrom < $from;
		$is  = $rto > 0 && $rto < $to;

		if ( ! $was && $is ) {
			return 'passed';
		}

		return ( $was && ! $is ) ? 'behind' : '';
	}

	/**
	 * How a competitor moved in a keyword, whatever the own item did. Pure.
	 * Entering or leaving the top 10 is only for searches (a tag page lists
	 * 20); entering the first 100 is for both, and the detector tells it only
	 * the first time (see detect_rival_positions()).
	 *
	 * @param bool $is_search Whether the keyword is a search.
	 * @param int  $rfrom     Place before (0 = not in the first 100).
	 * @param int  $rto       Place now (0 = not in the first 100).
	 * @return string 'top10in', 'top10out', 'ranks' or ''.
	 */
	public static function rival_move_code( $is_search, $rfrom, $rto ) {
		$rfrom   = max( 0, (int) $rfrom );
		$rto     = max( 0, (int) $rto );
		$in_from = $rfrom >= 1 && $rfrom <= self::TOP_TEN;
		$in_to   = $rto >= 1 && $rto <= self::TOP_TEN;

		if ( $is_search && $in_to && ! $in_from ) {
			return 'top10in';
		}

		if ( $is_search && $in_from && ! $in_to ) {
			return 'top10out';
		}

		return ( 0 === $rfrom && $rto > 0 ) ? 'ranks' : '';
	}

	/**
	 * The rise of the downloads of the last SPIKE_DAYS days over the median
	 * day of the SPIKE_BASE before them, in whole percent, when the average day
	 * is more than SPIKE_FACTOR times that median; 0 otherwise (or without
	 * enough days, or with a median of 0). Pure.
	 *
	 * @param int[] $values Downloads per day, oldest first.
	 * @return int
	 */
	public static function spike_percent( array $values ) {
		$values = array_values( array_map( 'intval', $values ) );

		if ( count( $values ) < self::SPIKE_DAYS + self::SPIKE_BASE ) {
			return 0;
		}

		$recent = array_slice( $values, -self::SPIKE_DAYS );
		$base   = array_slice( $values, -( self::SPIKE_DAYS + self::SPIKE_BASE ), self::SPIKE_BASE );

		sort( $base );

		$m      = count( $base );
		$median = 0 === $m % 2 ? ( $base[ $m / 2 - 1 ] + $base[ $m / 2 ] ) / 2 : $base[ (int) floor( $m / 2 ) ];
		$avg    = array_sum( $recent ) / self::SPIKE_DAYS;

		if ( $median <= 0 || $avg <= self::SPIKE_FACTOR * $median ) {
			return 0;
		}

		return (int) round( ( $avg / $median - 1 ) * 100 );
	}

	/**
	 * The months without an update that a competitor reached between two
	 * readings (12 or 6, the larger when it crossed both), or 0. Pure. The day
	 * of the last update has to be the same in both readings: a new version
	 * starts the count again, and is told as a release.
	 *
	 * @param string $updated Day of its last update (Y-m-d, or a datetime).
	 * @param string $was_day Day of the reading before (Y-m-d).
	 * @param string $day     Day of the reading now (Y-m-d).
	 * @return int
	 */
	public static function stale_crossing( $updated, $was_day, $day ) {
		$then = strtotime( substr( (string) $updated, 0, 10 ) . ' 00:00:00 UTC' );
		$was  = strtotime( (string) $was_day . ' 00:00:00 UTC' );
		$now  = strtotime( (string) $day . ' 00:00:00 UTC' );

		if ( ! $then || ! $was || ! $now || $was >= $now ) {
			return 0;
		}

		foreach ( self::STALE_MONTHS as $months => $days ) {
			$limit = $then + $days * DAY_IN_SECONDS;

			if ( $now >= $limit && $was < $limit ) {
				return $months;
			}
		}

		return 0;
	}

	/**
	 * The kind and the competitor of a competitor code (`passed_123`), or null
	 * for a code of another topic.
	 *
	 * @param string $code Code.
	 * @return array|null [kind, competitor id].
	 */
	public static function rival_code( $code ) {
		if ( ! is_string( $code ) || 1 !== preg_match( '/^([a-z0-9]+)_(\d+)$/', $code, $m ) ) {
			return null;
		}

		return array( $m[1], (int) $m[2] );
	}

	/*
	 * Detectors. Each one reads what the collection stored and adds the events
	 * it finds to $events (those that were not already stored).
	 */

	/**
	 * Open threads of a reading as WordPress.org gave them. Rows from before
	 * 1.5.3 have no `support_api_resolved`, and their `support_resolved` is
	 * that figure.
	 *
	 * @param object $row Daily row with support figures.
	 * @return int
	 */
	private static function api_open( $row ) {
		$resolved = isset( $row->support_api_resolved ) ? $row->support_api_resolved : $row->support_resolved;

		return (int) $row->support_threads - (int) $resolved;
	}

	/**
	 * Installs, rating and open support threads: today's reading of every
	 * tracked item against the last one before it. Both need data, and an item
	 * without a reading today (its catalog failed) has nothing to compare.
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_readings( $day, array &$events ) {
		$previous = array();

		foreach ( Cresume_Stats_Store::previous_readings( $day ) as $row ) {
			$previous[ (int) $row->item_id ] = $row;
		}

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$id  = (int) $item->id;
			$now = Cresume_Stats_Store::daily_row( $id, $day );
			$was = isset( $previous[ $id ] ) ? $previous[ $id ] : null;

			if ( ! $now || null === $now->installs || ! $was ) {
				continue;
			}

			// No installs and no all-time downloads for an item that had installs
			// is WordPress.org leaving the figures out, not the item losing them:
			// all-time downloads never go back to zero. Nothing to compare.
			if ( 0 === (int) $now->installs && 0 === (int) $now->downloaded && (int) $was->installs > 0 ) {
				continue;
			}

			// `since` is the day of the reading compared with: the message says
			// it when the collection skipped days and the change is not of one day.
			$since = (string) $was->day;
			$from  = (int) $was->installs;
			$to    = (int) $now->installs;

			if ( $from !== $to ) {
				self::add( $events, $day, 'installs', $to > $from ? 'up' : 'down', $id, 0, array(
					'from'  => $from,
					'to'    => $to,
					'since' => $since,
				) );
			}

			// The rating is compared in tenths of a star, and only when both
			// readings have reviews behind it (without them it is a zero).
			if ( null !== $now->rating && null !== $was->rating && (int) $now->num_ratings > 0 && (int) $was->num_ratings > 0 ) {
				$from = (int) round( (int) $was->rating / 2 );
				$to   = (int) round( (int) $now->rating / 2 );

				// Stored as fixed one-decimal strings: json_encode() prints floats
				// with `serialize_precision`, which some hosts set to 17.
				if ( $from !== $to ) {
					self::add( $events, $day, 'rating', $to > $from ? 'up' : 'down', $id, 0, array(
						'from'  => number_format( $from / 10, 1, '.', '' ),
						'to'    => number_format( $to / 10, 1, '.', '' ),
						'num'   => (int) $now->num_ratings,
						'since' => $since,
					) );
				}
			}

			// Threads still open: only a rise is news. The open threads of a day may
			// be settled by the forum (Cresume_Stats_Collector::unit_support()),
			// while the figure of WordPress.org can be a day behind. When the last
			// reading was the forum's and today's is not (the feed failed or did
			// not settle it), the rise of WordPress.org's own figure is what counts:
			// comparing the two sources would read its delay as new threads.
			if ( null !== $now->support_threads && null !== $was->support_threads ) {
				$from = (int) $was->support_threads - (int) $was->support_resolved;
				$to   = (int) $now->support_threads - (int) $now->support_resolved;

				if ( ! empty( $was->support_checked ) && empty( $now->support_checked ) ) {
					$to = min( $to, $from + self::api_open( $now ) - self::api_open( $was ) );
				}

				if ( $to > $from ) {
					self::add( $events, $day, 'support', 'up', $id, 0, array(
						'from'  => $from,
						'to'    => $to,
						'since' => $since,
					) );
				}
			}
		}
	}

	/**
	 * Downloads: the rule of the panel over 7 days, and the same event of the
	 * same item not twice in DOWNLOADS_COOLDOWN days (the figures stay the same
	 * for days, and the day of the last reading does not move).
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_downloads( $day, array &$events ) {
		$since  = gmdate( 'Y-m-d', strtotime( $day . ' 00:00:00 UTC' ) - self::DOWNLOADS_COOLDOWN * DAY_IN_SECONDS );
		$bounds = Cresume_Stats_Query::bounds( 7, Cresume_Stats_Query::last_download_day() );

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			foreach ( Cresume_Stats_Query::items( $type, 7 ) as $item ) {
				$move = Cresume_Stats_Query::download_move( $item, $bounds );

				if ( ! $move || Cresume_Stats_Store::event_since( 'downloads', $move['dir'], $item['id'], $since ) ) {
					continue;
				}

				// The change is whole percent: a downloads move is 40 % or more, and
				// the panel prints no decimals from 10 % up. Stored as an int, it
				// also skips the 17-digit floats of hosts with serialize_precision 17.
				self::add( $events, $day, 'downloads', $move['dir'], $item['id'], 0, array(
					'cur'     => $item['cur'],
					'prev'    => $item['prev'],
					'delta'   => (int) round( $item['delta'] ),
					'from'    => $bounds['from'],
					'to'      => $bounds['to'],
					'release' => $move['release'],
				) );
			}
		}
	}

	/**
	 * Compatibility: when a WordPress version newer than the last one seen
	 * comes out, one event per plugin whose «tested up to» is behind. The first
	 * time it only remembers the version, so installing the module on a site
	 * does not raise an event for every plugin.
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_compatibility( $day, array &$events ) {
		$wp = Cresume_Stats_Query::major_minor( Cresume_Stats_Query::current_wp_version() );

		if ( '' === $wp ) {
			return;
		}

		$seen = (string) get_option( self::WP_SEEN_OPTION, '' );

		if ( '' === $seen ) {
			update_option( self::WP_SEEN_OPTION, $wp, false );
			return;
		}

		if ( ! version_compare( $wp, $seen, '>' ) ) {
			return;
		}

		foreach ( Cresume_Stats_Query::items( Cresume_Stats_Store::TYPE_PLUGIN, 7 ) as $item ) {
			$tested = Cresume_Stats_Query::major_minor( $item['tested'] );

			if ( '' !== $tested && version_compare( $tested, $wp, '<' ) ) {
				self::add( $events, $day, 'compatibility', 'behind', $item['id'], 0, array(
					'wp'     => $wp,
					'tested' => $tested,
				) );
			}
		}

		// After the events: if something failed before this line the next
		// attempt finds the same version newer and the same events already stored.
		update_option( self::WP_SEEN_OPTION, $wp, false );
	}

	/**
	 * Positions in searches and tags: the ranking of the day against the last
	 * one of the same keyword, for every tracked item the keyword is attached to
	 * that has a position in both, and who overtook whom from the neighbours of
	 * both readings. Another plugin or theme of the same author is not an
	 * overtake worth saying, so tracked items are left out of the neighbours.
	 *
	 * A ranking also holds the position of the other tracked items its listing
	 * shows (see Cresume_Stats_Collector::unit_rank()). Those are not events: the
	 * author did not ask to follow that keyword for them, and the panel does not
	 * show them either.
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_positions( $day, array &$events ) {
		$today = Cresume_Stats_Store::rankings_of_day( $day );

		if ( ! $today ) {
			return;
		}

		$previous = array();

		foreach ( Cresume_Stats_Store::previous_rankings( $day ) as $row ) {
			$previous[ (int) $row->keyword_id ] = $row;
		}

		$tracked = array();
		$own     = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$tracked[ (int) $item->type ][ (int) $item->id ]  = true;
			$own[ (int) $item->type ][ (string) $item->slug ] = true;
		}

		$linked = Cresume_Stats_Store::linked_pairs();

		// A change of position already told today: a collection repeated the same
		// day reads the positions again, and one that moved in between would give
		// another code for the same keyword and item. The first one stays.
		$told = Cresume_Stats_Store::position_events_of_day( $day );

		foreach ( $today as $row ) {
			$keyword_id = (int) $row->keyword_id;

			if ( ! isset( $previous[ $keyword_id ] ) ) {
				continue;
			}

			$type      = (int) $row->type;
			$kind      = (int) $row->kind;
			$topic     = Cresume_Stats_Store::KIND_TAG === $kind ? 'tags' : 'searches';
			$slugs     = isset( $own[ $type ] ) ? $own[ $type ] : array();
			$since     = (string) $previous[ $keyword_id ]->day;
			$positions = self::decode_map( $row->positions );
			$then      = self::decode_map( $previous[ $keyword_id ]->positions );
			$near_now  = self::decode_map( $row->neighbors );
			$near_then = self::decode_map( $previous[ $keyword_id ]->neighbors );

			foreach ( $positions as $item_id => $position ) {
				$item_id = (int) $item_id;

				if ( ! isset( $tracked[ $type ][ $item_id ], $linked[ $keyword_id ][ $item_id ], $then[ $item_id ] ) ) {
					continue;
				}

				$from = (int) $then[ $item_id ];
				$to   = (int) $position;
				$code = self::position_code( $kind, $from, $to );

				if ( '' !== $code && ! isset( $told[ $keyword_id ][ $item_id ] ) ) {
					self::add( $events, $day, $topic, $code, $item_id, $keyword_id, array(
						'from'  => $from,
						'to'    => $to,
						'since' => $since,
					) );
				}

				$overtakes = self::overtakes(
					$from,
					$to,
					self::neighbor_list( $near_then, $item_id, $slugs ),
					self::neighbor_list( $near_now, $item_id, $slugs )
				);

				foreach ( $overtakes as $overtake ) {
					self::add( $events, $day, $topic, $overtake['code'], $item_id, $keyword_id, array(
						'from'     => $from,
						'to'       => $to,
						'since'    => $since,
						'slug'     => $overtake['slug'],
						'installs' => $overtake['installs'],
						'pos'      => $overtake['pos'],
					) );
				}
			}
		}
	}

	/**
	 * Competitors (1.6.0): what the competitors of each own item did, from
	 * what the collection already stored (their positions in `rankings.rivals`
	 * and their daily readings). A competitor added today has no reading
	 * before to compare with, so it says nothing until tomorrow.
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_rivals( $day, array &$events ) {
		$maps = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			foreach ( Cresume_Stats_Rivals::map( $type ) as $item_id => $rivals ) {
				$maps[ (int) $item_id ] = $rivals;
			}
		}

		if ( ! $maps ) {
			return;
		}

		// Name and state of every competitor; an own item can be one too.
		$who = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $row ) {
			$who[ (int) $row->id ] = array(
				'name'   => (string) $row->name,
				'status' => 0,
				'on'     => '',
				'reason' => '',
			);
		}

		foreach ( Cresume_Stats_Store::rival_items() as $row ) {
			$who[ (int) $row->id ] = array(
				'name'   => (string) $row->name,
				'status' => (int) $row->wporg_status,
				'on'     => (string) $row->closed_on,
				'reason' => (string) $row->closed_reason,
			);
		}

		self::detect_rival_positions( $day, $maps, $who, $events );
		self::detect_rival_readings( $day, $maps, $who, $events );
	}

	/**
	 * Competitors in the keywords of each own item: who passed whom, and who
	 * entered or left the top 10 or the first 100. Only keywords attached to
	 * the own item, read today and before, with the competitor in both
	 * readings (one added in between has nothing to compare).
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $maps   Own item id => [competitor id => slug].
	 * @param array  $who    Competitor id => name, status, on, reason.
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_rival_positions( $day, array $maps, array $who, array &$events ) {
		$today = Cresume_Stats_Store::rival_rankings_of_day( $day );

		if ( ! $today ) {
			return;
		}

		$previous = array();

		foreach ( Cresume_Stats_Store::previous_rival_rankings( $day ) as $row ) {
			$previous[ (int) $row->keyword_id ] = $row;
		}

		$linked = Cresume_Stats_Store::linked_pairs();

		// How a competitor moved, already told today: a collection repeated the
		// same day reads the positions again, and one that moved in between could
		// give another code (top10in, then ranks). The first answer stays. A
		// cross needs no such guard: with the same reading before, a competitor
		// that was below can only pass, and one that was above can only fall
		// behind, and the unique key keeps the second insert of the same code out.
		$told = array();

		foreach ( Cresume_Stats_Store::competitor_events_of_day( $day ) as $row ) {
			$code = self::rival_code( (string) $row->code );

			if ( $code && ! in_array( $code[0], array( 'passed', 'behind' ), true ) ) {
				$told[ (int) $row->keyword_id ][ (int) $row->item_id ][ $code[1] ] = true;
			}
		}

		foreach ( $today as $row ) {
			$keyword_id = (int) $row->keyword_id;

			if ( ! isset( $previous[ $keyword_id ] ) ) {
				continue;
			}

			$is_search = Cresume_Stats_Store::KIND_SEARCH === (int) $row->kind;
			$since     = (string) $previous[ $keyword_id ]->day;
			$positions = self::decode_map( $row->positions );
			$then      = self::decode_map( $previous[ $keyword_id ]->positions );
			$rnow      = self::decode_map( $row->rivals );
			$rthen     = self::decode_map( $previous[ $keyword_id ]->rivals );

			if ( ! $rthen ) {
				continue;
			}

			foreach ( $positions as $item_id => $to ) {
				$item_id = (int) $item_id;

				if ( empty( $maps[ $item_id ] ) || ! isset( $linked[ $keyword_id ][ $item_id ], $then[ $item_id ] ) ) {
					continue;
				}

				$from = (int) $then[ $item_id ];
				$to   = (int) $to;

				foreach ( $maps[ $item_id ] as $rid => $slug ) {
					$rid = (int) $rid;

					if ( ! isset( $rnow[ $rid ], $rthen[ $rid ] ) ) {
						continue;
					}

					$data = array(
						'from'  => $from,
						'to'    => $to,
						'rfrom' => (int) $rthen[ $rid ],
						'rto'   => (int) $rnow[ $rid ],
						'slug'  => (string) $slug,
						'name'  => isset( $who[ $rid ] ) ? $who[ $rid ]['name'] : (string) $slug,
						'since' => $since,
					);

					$cross = self::cross_code( $from, $to, $data['rfrom'], $data['rto'] );

					if ( '' !== $cross ) {
						self::add( $events, $day, 'competitors', $cross . '_' . $rid, $item_id, $keyword_id, $data );
					}

					$move = self::rival_move_code( $is_search, $data['rfrom'], $data['rto'] );

					// Entering the first 100 is news once per keyword: near the end of
					// the list a plugin comes and goes every few days.
					if ( 'ranks' === $move && Cresume_Stats_Store::event_exists( 'competitors', 'ranks_' . $rid, $item_id, $keyword_id ) ) {
						$move = '';
					}

					if ( '' !== $move && ! isset( $told[ $keyword_id ][ $item_id ][ $rid ] ) ) {
						self::add( $events, $day, 'competitors', $move . '_' . $rid, $item_id, $keyword_id, $data );
					}
				}
			}
		}
	}

	/**
	 * Competitors' own figures: a new version, a newer Tested up to than the
	 * own item, a change of active installs or of the rating, a jump in
	 * downloads without a release, months without an update, and a closing.
	 * Today's reading of each against its last one before today.
	 *
	 * @param string $day    UTC day (Y-m-d).
	 * @param array  $maps   Own item id => [competitor id => slug].
	 * @param array  $who    Competitor id => name, status, on, reason.
	 * @param array  $events Events stored so far (appended to).
	 */
	private static function detect_rival_readings( $day, array $maps, array $who, array &$events ) {
		$previous = array();

		foreach ( Cresume_Stats_Store::previous_rival_readings( $day ) as $row ) {
			$previous[ (int) $row->item_id ] = $row;
		}

		$cooldown = gmdate( 'Y-m-d', strtotime( $day . ' 00:00:00 UTC' ) - self::DOWNLOADS_COOLDOWN * DAY_IN_SECONDS );
		$last     = Cresume_Stats_Query::last_download_day();
		$readings = array();
		$spikes   = array();

		foreach ( $maps as $item_id => $rivals ) {
			$own   = Cresume_Stats_Store::daily_row( $item_id, $day );
			$yours = $own ? Cresume_Stats_Query::major_minor( (string) $own->tested ) : '';

			foreach ( $rivals as $rid => $slug ) {
				$rid  = (int) $rid;
				$meta = isset( $who[ $rid ] ) ? $who[ $rid ] : array(
					'name'   => (string) $slug,
					'status' => 0,
					'on'     => '',
					'reason' => '',
				);
				$base = array(
					'slug' => (string) $slug,
					'name' => $meta['name'],
				);

				// Closed: once per day of closing (a plugin can be closed, reopened
				// and closed again). A closed plugin has no readings any more.
				if ( self::CLOSED === $meta['status'] ) {
					$told = Cresume_Stats_Store::last_event_data( 'competitors', 'closed_' . $rid, $item_id );

					if ( null === $told || ! isset( $told['on'] ) || (string) $told['on'] !== $meta['on'] ) {
						self::add( $events, $day, 'competitors', 'closed_' . $rid, $item_id, 0, $base + array(
							'on'     => $meta['on'],
							'reason' => $meta['reason'],
						) );
					}

					continue;
				}

				if ( ! array_key_exists( $rid, $readings ) ) {
					$readings[ $rid ] = Cresume_Stats_Store::daily_row( $rid, $day );
				}

				$now = $readings[ $rid ];
				$was = isset( $previous[ $rid ] ) ? $previous[ $rid ] : null;

				if ( ! $now || null === $now->installs || ! $was ) {
					continue;
				}

				$since = (string) $was->day;

				$v_from = (string) $was->version;
				$v_to   = (string) $now->version;

				if ( '' !== $v_from && '' !== $v_to && $v_from !== $v_to ) {
					self::add( $events, $day, 'competitors', 'release_' . $rid, $item_id, 0, $base + array(
						'from'  => $v_from,
						'to'    => $v_to,
						'since' => $since,
					) );
				}

				// The same guard as the own readings: no installs and no all-time
				// downloads is WordPress.org leaving the figures out.
				$blank = 0 === (int) $now->installs && 0 === (int) $now->downloaded && (int) $was->installs > 0;

				if ( ! $blank && null !== $was->installs && (int) $was->installs !== (int) $now->installs ) {
					self::add( $events, $day, 'competitors', 'tier_' . $rid, $item_id, 0, $base + array(
						'from'  => (int) $was->installs,
						'to'    => (int) $now->installs,
						'since' => $since,
					) );
				}

				if ( null !== $now->rating && null !== $was->rating && (int) $now->num_ratings > 0 && (int) $was->num_ratings > 0 ) {
					$from = (int) round( (int) $was->rating / 2 );
					$to   = (int) round( (int) $now->rating / 2 );

					if ( $from !== $to ) {
						self::add( $events, $day, 'competitors', 'rating_' . $rid, $item_id, 0, $base + array(
							'from'  => number_format( $from / 10, 1, '.', '' ),
							'to'    => number_format( $to / 10, 1, '.', '' ),
							'since' => $since,
						) );
					}
				}

				// A newer Tested up to than the own item's: once per version of theirs.
				$theirs = Cresume_Stats_Query::major_minor( (string) $now->tested );

				if ( '' !== $theirs && '' !== $yours && version_compare( $theirs, $yours, '>' ) ) {
					$told = Cresume_Stats_Store::last_event_data( 'competitors', 'tested_' . $rid, $item_id );

					if ( null === $told || ! isset( $told['theirs'] ) || (string) $told['theirs'] !== $theirs ) {
						self::add( $events, $day, 'competitors', 'tested_' . $rid, $item_id, 0, $base + array(
							'theirs' => $theirs,
							'yours'  => $yours,
						) );
					}
				}

				if ( $now->last_updated && (string) $now->last_updated === (string) $was->last_updated ) {
					$months = self::stale_crossing( (string) $now->last_updated, $since, $day );

					if ( $months ) {
						self::add( $events, $day, 'competitors', 'stale_' . $rid, $item_id, 0, $base + array(
							'months'  => $months,
							'updated' => substr( (string) $now->last_updated, 0, 10 ),
						) );
					}
				}

				// Downloads well above their usual day, with no release in the window
				// or just before it (a release brings the updates of every site, which
				// count as downloads, for some days), and not twice in
				// DOWNLOADS_COOLDOWN days.
				if ( '' !== $last ) {
					if ( ! array_key_exists( $rid, $spikes ) ) {
						$first   = gmdate( 'Y-m-d', strtotime( $last . ' 00:00:00 UTC' ) - ( self::SPIKE_DAYS + self::SPIKE_BASE - 1 ) * DAY_IN_SECONDS );
						$window  = gmdate( 'Y-m-d', strtotime( $last . ' 00:00:00 UTC' ) - ( self::SPIKE_DAYS - 1 + self::SPIKE_SETTLE ) * DAY_IN_SECONDS );
						$release = $now->last_updated && substr( (string) $now->last_updated, 0, 10 ) >= $window;

						$spikes[ $rid ] = $release ? 0 : self::spike_percent( Cresume_Stats_Store::item_downloads( $rid, $first, $last ) );
					}

					if ( $spikes[ $rid ] && ! Cresume_Stats_Store::event_since( 'competitors', 'spike_' . $rid, $item_id, $cooldown ) ) {
						self::add( $events, $day, 'competitors', 'spike_' . $rid, $item_id, 0, $base + array(
							'pct' => $spikes[ $rid ],
							'to'  => $last,
						) );
					}
				}
			}
		}
	}

	/*
	 * Internals.
	 */

	/**
	 * A jump of MIN_JUMP places or more between two positions in the list.
	 *
	 * @param int $from Position before (0 = not listed).
	 * @param int $to   Position now (0 = not listed).
	 * @return string 'up', 'down' or ''.
	 */
	private static function jump_code( $from, $to ) {
		if ( $from > 0 && $to > 0 && abs( $from - $to ) >= self::MIN_JUMP ) {
			return $to < $from ? 'up' : 'down';
		}

		return '';
	}

	/**
	 * Store an event and, when it is new, add it to the list.
	 *
	 * @param array  $events     List of events (appended to).
	 * @param string $day        UTC day (Y-m-d).
	 * @param string $topic      Topic.
	 * @param string $code       Code.
	 * @param int    $item_id    Item id.
	 * @param int    $keyword_id Keyword id (0 for none).
	 * @param array  $data       Figures of the event.
	 */
	private static function add( array &$events, $day, $topic, $code, $item_id, $keyword_id, array $data ) {
		$id = Cresume_Stats_Store::insert_event( $day, $topic, $code, $item_id, $keyword_id, $data );

		if ( $id ) {
			$events[] = array(
				'id'         => $id,
				'day'        => $day,
				'topic'      => $topic,
				'code'       => $code,
				'item_id'    => (int) $item_id,
				'keyword_id' => (int) $keyword_id,
				'data'       => $data,
			);
		}
	}

	/**
	 * The neighbours of an item in one reading, without the entries that are
	 * tracked items themselves.
	 *
	 * @param array $map     Neighbours of a reading: item_id => [[position, slug, installs], …].
	 * @param int   $item_id Item id.
	 * @param array $own     Slugs of the tracked items of the type (as keys).
	 * @return array[]
	 */
	private static function neighbor_list( array $map, $item_id, array $own ) {
		$list = array();

		if ( isset( $map[ $item_id ] ) && is_array( $map[ $item_id ] ) ) {
			foreach ( $map[ $item_id ] as $entry ) {
				if ( is_array( $entry ) && isset( $entry[0], $entry[1] ) && is_string( $entry[1] ) && ! isset( $own[ $entry[1] ] ) ) {
					$list[] = $entry;
				}
			}
		}

		return $list;
	}

	/**
	 * JSON object to array.
	 *
	 * @param string|null $json JSON.
	 * @return array
	 */
	private static function decode_map( $json ) {
		$data = json_decode( (string) $json, true );

		return is_array( $data ) ? $data : array();
	}
}
