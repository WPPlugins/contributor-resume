<?php
/**
 * Stats module: read model.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the stats tables into what the screens show: items with their figures
 * for a period, rankings, totals and the «needs attention» notes. No HTML
 * here, so the Stats screen, the dashboard widget and a future frontend block
 * can share it. Reads are cached in the object cache and invalidated by
 * Cresume_Stats_Store::touch() after every write.
 *
 * Periods end yesterday (UTC): WordPress.org publishes the downloads of a day
 * once it is over.
 */
class Cresume_Stats_Query {

	/**
	 * Periods offered, in days.
	 *
	 * @var int[]
	 */
	const PERIODS = array( 7, 30, 90, 364, 729 );

	/**
	 * Change needed for a downloads note (%), and downloads the two periods
	 * must add up to, so tiny plugins do not raise notes for a handful.
	 */
	const ALERT_CHANGE    = 40;
	const ALERT_DOWNLOADS = 400;

	/**
	 * Human label of a period.
	 *
	 * @param int $days Period.
	 * @return string
	 */
	public static function period_label( $days ) {
		$labels = array(
			7   => __( '7 days', 'contributor-resume' ),
			30  => __( '30 days', 'contributor-resume' ),
			90  => __( '90 days', 'contributor-resume' ),
			364 => __( '12 months', 'contributor-resume' ),
			729 => __( '2 years', 'contributor-resume' ),
		);

		return isset( $labels[ $days ] ) ? $labels[ $days ] : $labels[30];
	}

	/**
	 * Bounds of a period and of the one before it (UTC days). The period ends
	 * yesterday, or earlier on the last day with downloads when one is given:
	 * WordPress.org publishes a day's downloads the next day, and until the
	 * collection reads them that day would count as zero.
	 *
	 * @param int    $days Period.
	 * @param string $last Last day with data (Y-m-d), or '' for yesterday.
	 * @return array from, to, prev_from, prev_to.
	 */
	public static function bounds( $days, $last = '' ) {
		$days = max( 1, (int) $days );
		$to   = strtotime( gmdate( 'Y-m-d' ) . ' 00:00:00 UTC' ) - DAY_IN_SECONDS;

		if ( is_string( $last ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $last ) ) {
			$to = min( $to, (int) strtotime( $last . ' 00:00:00 UTC' ) );
		}

		$from = $to - ( $days - 1 ) * DAY_IN_SECONDS;
		$prev = $from - DAY_IN_SECONDS;

		return array(
			'from'      => gmdate( 'Y-m-d', $from ),
			'to'        => gmdate( 'Y-m-d', $to ),
			'prev_from' => gmdate( 'Y-m-d', $prev - ( $days - 1 ) * DAY_IN_SECONDS ),
			'prev_to'   => gmdate( 'Y-m-d', $prev ),
		);
	}

	/**
	 * Last day with downloads stored on this site.
	 *
	 * @return string Y-m-d, or '' when there is none.
	 */
	public static function last_download_day() {
		return (string) self::cached(
			'last_download_day',
			function () {
				return Cresume_Stats_Store::last_download_day_of_site();
			}
		);
	}

	/**
	 * Cache a read until the next write of the collector.
	 *
	 * @param string   $key      Key.
	 * @param callable $callback Producer.
	 * @return mixed
	 */
	private static function cached( $key, $callback ) {
		$last = wp_cache_get( 'last_changed', Cresume_Stats_Store::CACHE_GROUP );

		if ( ! $last ) {
			$last = microtime();
			wp_cache_set( 'last_changed', $last, Cresume_Stats_Store::CACHE_GROUP );
		}

		$cache_key = $key . ':' . md5( (string) $last . get_current_blog_id() );
		$value     = wp_cache_get( $cache_key, Cresume_Stats_Store::CACHE_GROUP );

		if ( false === $value ) {
			$value = call_user_func( $callback );
			wp_cache_set( $cache_key, $value, Cresume_Stats_Store::CACHE_GROUP, DAY_IN_SECONDS );
		}

		return $value;
	}

	/**
	 * Tracked items of a type with their figures for a period.
	 *
	 * @param int $type Type constant.
	 * @param int $days Period.
	 * @return array[] Keyed by item id.
	 */
	public static function items( $type, $days ) {
		return self::cached(
			'items:' . (int) $type . ':' . (int) $days,
			function () use ( $type, $days ) {
				return self::build_items( (int) $type, (int) $days );
			}
		);
	}

	/**
	 * Build the items of a type for a period.
	 *
	 * @param int $type Type constant.
	 * @param int $days Period.
	 * @return array[]
	 */
	private static function build_items( $type, $days ) {
		$b      = self::bounds( $days, self::last_download_day() );
		$is_tpl = Cresume_Stats_Store::TYPE_THEME === $type;
		$items  = array();

		foreach ( Cresume_Stats_Store::latest_readings( $type ) as $row ) {
			$ratings = json_decode( (string) $row->ratings, true );

			$items[ (int) $row->id ] = array(
				'id'               => (int) $row->id,
				'type'             => $type,
				'slug'             => $row->slug,
				'name'             => $row->name,
				'icon'             => $row->icon,
				'url'              => ( $is_tpl ? 'https://wordpress.org/themes/' : 'https://wordpress.org/plugins/' ) . rawurlencode( $row->slug ) . '/',
				'support_url'      => 'https://wordpress.org/support/' . ( $is_tpl ? 'theme' : 'plugin' ) . '/' . rawurlencode( $row->slug ) . '/',
				'added'            => $row->added,
				'reading_day'      => $row->day,
				'version'          => (string) $row->version,
				'tested'           => (string) $row->tested,
				'last_updated'     => $row->last_updated,
				'installs'         => null !== $row->installs ? (int) $row->installs : null,
				'downloaded'       => null !== $row->downloaded ? (int) $row->downloaded : null,
				'rating'           => null !== $row->rating ? round( (int) $row->rating / 20, 2 ) : null,
				'num_ratings'      => null !== $row->num_ratings ? (int) $row->num_ratings : 0,
				'ratings'          => is_array( $ratings ) ? $ratings : array(),
				'support_threads'  => null !== $row->support_threads ? (int) $row->support_threads : null,
				'support_resolved' => null !== $row->support_resolved ? (int) $row->support_resolved : null,
				'packs'            => null !== $row->lang_packs ? (int) $row->lang_packs : null,
				'partial'          => null,
				'versions'         => array(),
				'latest'           => array(
					'state' => 'none',
					'key'   => '',
					'share' => null,
				),
				'reviews'          => self::decode_list( $row->reviews ),
				'tags'             => json_decode( (string) $row->tags, true ),
				'cur'              => 0,
				'prev'             => 0,
				'delta'            => null,
				'series'           => array(),
				'first_day'        => '',
				'releases'         => array(),
				'best'             => null,
			);
		}

		if ( ! $items ) {
			return array();
		}

		foreach ( Cresume_Stats_Store::latest_slow_fields( $type ) as $row ) {
			$id = (int) $row->item_id;

			if ( isset( $items[ $id ] ) ) {
				$versions                   = json_decode( (string) $row->versions, true );
				$items[ $id ]['versions']   = is_array( $versions ) ? $versions : array();
				$items[ $id ]['partial']    = null !== $row->lang_partial ? (int) $row->lang_partial : null;
				$items[ $id ]['latest']     = self::latest_share( $items[ $id ] );
			}
		}

		foreach ( Cresume_Stats_Store::first_download_days( $type ) as $row ) {
			$id = (int) $row->item_id;

			if ( isset( $items[ $id ] ) ) {
				$items[ $id ]['first_day'] = $row->first_day;

				// All-time downloads (`downloaded` of the directory API) lag
				// behind the daily stats, so a young plugin could show fewer
				// downloads «since ever» than in its last 12 months. The days
				// stored are a floor: never show less than their sum.
				if ( null !== $items[ $id ]['downloaded'] ) {
					$items[ $id ]['downloaded'] = max( $items[ $id ]['downloaded'], (int) $row->total );
				}
			}
		}

		foreach ( Cresume_Stats_Store::downloads_between( $type, $b['prev_from'], $b['to'] ) as $row ) {
			$id = (int) $row->item_id;

			if ( ! isset( $items[ $id ] ) ) {
				continue;
			}

			if ( $row->day >= $b['from'] ) {
				$items[ $id ]['cur']                += (int) $row->downloads;
				$items[ $id ]['series'][ $row->day ] = (int) $row->downloads;
			} else {
				$items[ $id ]['prev'] += (int) $row->downloads;
			}
		}

		// Release days: the date of the current version, plus every change of
		// version seen since tracking started.
		$last_version = array();

		foreach ( Cresume_Stats_Store::versions_between( $type, $b['prev_from'], $b['to'] ) as $row ) {
			$id = (int) $row->item_id;

			if ( isset( $last_version[ $id ] ) && $last_version[ $id ] !== $row->version && isset( $items[ $id ] ) ) {
				$items[ $id ]['releases'][ $row->day ] = $row->version;
			}

			$last_version[ $id ] = $row->version;
		}

		foreach ( $items as $id => $item ) {
			if ( $item['last_updated'] ) {
				$items[ $id ]['releases'][ substr( $item['last_updated'], 0, 10 ) ] = $item['version'];
			}

			// Zero-fill the period from the first day with data.
			$start = ( $item['first_day'] && $item['first_day'] > $b['from'] ) ? $item['first_day'] : $b['from'];
			$items[ $id ]['series'] = self::fill_days( $item['series'], $start, $b['to'] );

			// No change figure for items younger than the previous period.
			$young = ! $item['first_day'] || $item['first_day'] > $b['prev_from'];

			if ( ! $young && $item['prev'] > 0 ) {
				$items[ $id ]['delta'] = ( $item['cur'] - $item['prev'] ) / $item['prev'] * 100;
			}
		}

		foreach ( self::rankings( Cresume_Stats_Store::KIND_SEARCH, $type, $days ) as $ranking ) {
			$id = $ranking['item_id'];

			if ( isset( $items[ $id ] ) && $ranking['position'] > 0 && ( null === $items[ $id ]['best'] || $ranking['position'] < $items[ $id ]['best']['position'] ) ) {
				$items[ $id ]['best'] = array(
					'position' => $ranking['position'],
					'label'    => $ranking['label'],
				);
			}
		}

		return $items;
	}

	/**
	 * Share of sites on the current major.minor version.
	 *
	 * @param array $item Item.
	 * @return array state (ok|released|missing|none), key, share.
	 */
	private static function latest_share( array $item ) {
		$key = self::major_minor( $item['version'] );

		if ( ! $item['versions'] || '' === $key ) {
			return array(
				'state' => 'none',
				'key'   => $key,
				'share' => null,
			);
		}

		if ( isset( $item['versions'][ $key ] ) ) {
			return array(
				'state' => 'ok',
				'key'   => $key,
				'share' => (float) $item['versions'][ $key ],
			);
		}

		$recent = $item['last_updated'] && strtotime( $item['last_updated'] . ' UTC' ) > time() - 7 * DAY_IN_SECONDS;

		return array(
			'state' => $recent ? 'released' : 'missing',
			'key'   => $key,
			'share' => null,
		);
	}

	/**
	 * Totals of a set of items for the tiles.
	 *
	 * @param array[] $items    Items of one type.
	 * @param array[] $rankings Search rankings of that type.
	 * @return array
	 */
	public static function totals( array $items, array $rankings ) {
		$totals = array(
			'installs'         => 0,
			'cur'              => 0,
			'prev'             => 0,
			'delta'            => null,
			'series'           => array(),
			'num_ratings'      => 0,
			'rating'           => null,
			'support_threads'  => 0,
			'support_resolved' => 0,
			'packs'            => 0,
			'first'            => 0,
			'top10'            => 0,
			'keywords'         => 0,
			'young'            => false,
		);

		$weighted = 0;

		foreach ( $items as $item ) {
			$totals['installs'] += (int) $item['installs'];
			$totals['cur']      += $item['cur'];
			$totals['prev']     += $item['prev'];
			$totals['packs']    += (int) $item['packs'];

			if ( null === $item['delta'] ) {
				$totals['young'] = $totals['young'] || $item['prev'] <= 0;
			}

			if ( null !== $item['rating'] && $item['num_ratings'] > 0 ) {
				$weighted              += $item['rating'] * $item['num_ratings'];
				$totals['num_ratings'] += $item['num_ratings'];
			}

			if ( null !== $item['support_threads'] ) {
				$totals['support_threads']  += $item['support_threads'];
				$totals['support_resolved'] += (int) $item['support_resolved'];
			}

			foreach ( $item['series'] as $day => $downloads ) {
				$totals['series'][ $day ] = ( isset( $totals['series'][ $day ] ) ? $totals['series'][ $day ] : 0 ) + $downloads;
			}
		}

		ksort( $totals['series'] );

		if ( $totals['num_ratings'] ) {
			$totals['rating'] = $weighted / $totals['num_ratings'];
		}

		if ( $totals['prev'] > 0 && ! self::all_young( $items ) ) {
			$totals['delta'] = ( $totals['cur'] - $totals['prev'] ) / $totals['prev'] * 100;
		}

		foreach ( $rankings as $ranking ) {
			++$totals['keywords'];

			if ( 1 === $ranking['position'] ) {
				++$totals['first'];
			}

			if ( $ranking['position'] > 0 && $ranking['position'] <= 10 ) {
				++$totals['top10'];
			}
		}

		return $totals;
	}

	/**
	 * Whether no item has a previous period to compare with.
	 *
	 * @param array[] $items Items.
	 * @return bool
	 */
	private static function all_young( array $items ) {
		foreach ( $items as $item ) {
			if ( null !== $item['delta'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Rankings of a kind for a type: one row per keyword and tracked item.
	 *
	 * @param int $kind Kind constant.
	 * @param int $type Type constant.
	 * @param int $days Period (for the change column).
	 * @return array[]
	 */
	public static function rankings( $kind, $type, $days ) {
		return self::cached(
			'rankings:' . (int) $kind . ':' . (int) $type . ':' . (int) $days,
			function () use ( $kind, $type, $days ) {
				return self::build_rankings( (int) $kind, (int) $type, (int) $days );
			}
		);
	}

	/**
	 * Build the rankings.
	 *
	 * @param int $kind Kind constant.
	 * @param int $type Type constant.
	 * @param int $days Period.
	 * @return array[]
	 */
	private static function build_rankings( $kind, $type, $days ) {
		// The period of the downloads: positions are read in the same daily
		// collection, so until it runs the change still spans the whole period.
		$b      = self::bounds( $days, self::last_download_day() );
		$latest = array();
		$since  = array();
		$own    = array();

		foreach ( Cresume_Stats_Store::latest_rankings( $kind, $type ) as $row ) {
			$latest[ (int) $row->keyword_id ] = array(
				'day'       => $row->day,
				'results'   => (int) $row->results,
				'positions' => self::decode_map( $row->positions ),
				'top'       => self::decode_list( $row->top ),
			);
		}

		foreach ( Cresume_Stats_Store::first_rankings_since( $kind, $type, $b['from'] ) as $row ) {
			$since[ (int) $row->keyword_id ] = array(
				'day'       => $row->day,
				'positions' => self::decode_map( $row->positions ),
			);
		}

		foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
			$own[ $item->slug ] = (int) $item->id;
		}

		// Tag pages are read once a week, so a short period rarely holds two
		// readings: their change then starts at the reading before the latest.
		$previous = array();

		if ( Cresume_Stats_Store::KIND_TAG === $kind ) {
			foreach ( Cresume_Stats_Store::rankings_before_latest( $kind, $type ) as $row ) {
				$previous[ (int) $row->keyword_id ] = array(
					'day'       => $row->day,
					'positions' => self::decode_map( $row->positions ),
				);
			}
		}

		$rows = array();

		foreach ( Cresume_Stats_Store::keyword_links( $kind, $type ) as $link ) {
			$keyword_id = (int) $link->keyword_id;
			$item_id    = (int) $link->item_id;
			$now        = isset( $latest[ $keyword_id ] ) ? $latest[ $keyword_id ] : null;
			$position   = ( $now && isset( $now['positions'][ $item_id ] ) ) ? (int) $now['positions'][ $item_id ] : null;
			$before     = null;
			$start      = isset( $since[ $keyword_id ] ) ? $since[ $keyword_id ] : null;

			// No reading in the period before the latest one.
			if ( $now && ( ! $start || $start['day'] >= $now['day'] ) && isset( $previous[ $keyword_id ] ) ) {
				$start = $previous[ $keyword_id ];
			}

			if ( $now && $start && $start['day'] < $now['day'] && isset( $start['positions'][ $item_id ] ) ) {
				$before = (int) $start['positions'][ $item_id ];
			}

			$leader = ( $now && isset( $now['top'][0][0] ) ) ? (string) $now['top'][0][0] : '';
			$top    = $now ? $now['top'] : array();

			$rows[] = array(
				'keyword_id' => $keyword_id,
				'term'       => $link->term,
				'label'      => $link->label,
				'item_id'    => $item_id,
				'position'   => $position,
				'before'     => $before,
				'change'     => ( null !== $position && null !== $before && $position > 0 && $before > 0 ) ? $before - $position : null,
				'results'    => $now ? $now['results'] : null,
				'day'        => $now ? $now['day'] : '',
				'leader'     => $leader,
				'leader_own' => '' !== $leader && isset( $own[ $leader ] ),
				'top'        => $top,
				// Tag pages list 20 per page; page 1 is what search engines see.
				'page'       => ( null !== $position && $position > 0 ) ? (int) ceil( $position / 20 ) : null,
				'page_one'   => ( Cresume_Stats_Store::KIND_TAG === $kind && isset( $top[19][1] ) ) ? (int) $top[19][1] : null,
			);
		}

		return $rows;
	}

	/**
	 * Notes worth a look, from the data of the day and the period.
	 *
	 * @param array[]     $items Items of one type.
	 * @param int         $type  Type constant.
	 * @param int         $days  Period.
	 * @param string|null $last  Last day with downloads of these items, or null
	 *                           for this site's (a quick look passes its own).
	 * @return array[] kind (warn|info|good|bad), label, title, text, url.
	 */
	public static function alerts( array $items, $type, $days, $last = null ) {
		$alerts = array();
		$b      = self::bounds( $days, null === $last ? self::last_download_day() : $last );
		$period = self::period_label( $days );

		foreach ( $items as $item ) {
			if ( null === $item['support_threads'] ) {
				continue;
			}

			$open = $item['support_threads'] - (int) $item['support_resolved'];

			if ( $open > 0 ) {
				$alerts[] = array(
					'kind'  => 'warn',
					'topic' => 'support',
					'label' => __( 'Support', 'contributor-resume' ),
					/* translators: 1: plugin name, 2: number of open support threads */
					'title' => sprintf( _n( '%1$s: %2$d open thread', '%1$s: %2$d open threads', $open, 'contributor-resume' ), self::short_name( $item['name'] ), $open ),
					/* translators: 1: resolved threads, 2: total threads */
					'text'  => sprintf( __( '%1$d of %2$d resolved in the last two months.', 'contributor-resume' ), (int) $item['support_resolved'], $item['support_threads'] ),
					'url'   => $item['support_url'] . 'unresolved/',
				);
			}
		}

		foreach ( $items as $item ) {
			if ( 'released' === $item['latest']['state'] ) {
				$alerts[] = array(
					'kind'  => 'info',
					'topic' => 'release',
					'label' => __( 'Release', 'contributor-resume' ),
					/* translators: 1: plugin name, 2: version, 3: date */
					'title' => sprintf( __( '%1$s %2$s released on %3$s', 'contributor-resume' ), self::short_name( $item['name'] ), $item['version'], self::date( $item['last_updated'] ) ),
					/* translators: %s: major.minor version */
					'text'  => sprintf( __( 'WordPress.org version stats do not list %s yet. Adoption shows up here once they do.', 'contributor-resume' ), $item['latest']['key'] ),
					'url'   => '',
				);
			}
		}

		$movers = array();

		foreach ( $items as $item ) {
			$move = self::download_move( $item, $b );

			if ( ! $move ) {
				continue;
			}

			$in_cur = $move['release'];

			$text = sprintf(
				/* translators: 1: downloads in the period, 2: period, e.g. "30 days", 3: downloads in the previous period */
				__( '%1$s in the last %2$s, against %3$s in the previous %2$s.', 'contributor-resume' ),
				number_format_i18n( $item['cur'] ),
				$period,
				number_format_i18n( $item['prev'] )
			);

			if ( $in_cur ) {
				/* translators: 1: version, 2: date */
				$text .= ' ' . sprintf( __( 'Includes the %1$s release (%2$s).', 'contributor-resume' ), $in_cur[1], self::date( $in_cur[0] ) );
			}

			$movers[] = array(
				'weight' => abs( $item['delta'] ),
				'alert'  => array(
					'kind'  => 'up' === $move['dir'] ? 'good' : 'bad',
					'topic' => 'downloads',
					'label' => __( 'Downloads', 'contributor-resume' ),
					/* translators: 1: plugin name, 2: signed percentage, e.g. +146% */
					'title' => sprintf( __( '%1$s: %2$s downloads', 'contributor-resume' ), self::short_name( $item['name'] ), self::signed_percent( $item['delta'] ) ),
					'text'  => $text,
					'url'   => '',
				),
			);
		}

		usort(
			$movers,
			function ( $a, $b ) {
				return $b['weight'] <=> $a['weight'];
			}
		);

		foreach ( $movers as $mover ) {
			$alerts[] = $mover['alert'];
		}

		$since   = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$reviews = array();

		foreach ( $items as $item ) {
			foreach ( $item['reviews'] as $review ) {
				if ( isset( $review['date'], $review['stars'] ) && $review['date'] >= $since ) {
					$reviews[] = (int) $review['stars'];
				}
			}
		}

		if ( $reviews ) {
			$all_five = count( array_filter( $reviews, function ( $stars ) {
				return 5 === $stars;
			} ) ) === count( $reviews );

			$alerts[] = array(
				'kind'  => $all_five ? 'good' : 'info',
				'topic' => 'reviews',
				'label' => __( 'Reviews', 'contributor-resume' ),
				/* translators: %d: number of reviews */
				'title' => sprintf( _n( '%d new review in the last 30 days', '%d new reviews in the last 30 days', count( $reviews ), 'contributor-resume' ), count( $reviews ) ),
				'text'  => $all_five
					? __( 'All of them five stars.', 'contributor-resume' )
					/* translators: %s: average stars, e.g. 4.3 */
					: sprintf( __( 'Average %s stars.', 'contributor-resume' ), number_format_i18n( array_sum( $reviews ) / count( $reviews ), 1 ) ),
				'url'   => '',
			);
		}

		if ( Cresume_Stats_Store::TYPE_PLUGIN === (int) $type && $items ) {
			$current = self::current_wp_version();
			$behind  = array();

			foreach ( $items as $item ) {
				if ( '' !== $item['tested'] && version_compare( self::major_minor( $item['tested'] ), self::major_minor( $current ), '<' ) ) {
					$behind[] = self::short_name( $item['name'] );
				}
			}

			if ( $behind ) {
				$alerts[] = array(
					'kind'  => 'warn',
					'topic' => 'compatibility',
					'label' => __( 'Compatibility', 'contributor-resume' ),
					/* translators: 1: number of plugins, 2: WordPress version */
					'title' => sprintf( _n( '%1$d plugin not tested with WordPress %2$s', '%1$d plugins not tested with WordPress %2$s', count( $behind ), 'contributor-resume' ), count( $behind ), self::major_minor( $current ) ),
					'text'  => implode( ', ', $behind ),
					'url'   => '',
				);
			} else {
				$alerts[] = array(
					'kind'  => 'good',
					'topic' => 'compatibility',
					'label' => __( 'Compatibility', 'contributor-resume' ),
					/* translators: 1: number of plugins, 2: WordPress version */
					'title' => sprintf( _n( '%1$d plugin tested up to %2$s', 'All %1$d plugins tested up to %2$s', count( $items ), 'contributor-resume' ), count( $items ), $current ),
					'text'  => __( 'The current WordPress version.', 'contributor-resume' ),
					'url'   => '',
				);
			}
		}

		return $alerts;
	}

	/**
	 * Whether the downloads of an item moved enough to be worth a note: the
	 * rule of the «Downloads» notes of the panel, shared with the events.
	 *
	 * @param array $item Item of items() (needs delta, cur, prev, releases).
	 * @param array $b    Bounds of the period (see bounds()).
	 * @return array|null null when there is nothing to say; otherwise `dir`
	 *                    ('up' or 'down') and `release`, the release that falls
	 *                    in the period ([day, version]) or null.
	 */
	public static function download_move( array $item, array $b ) {
		if ( null === $item['delta'] || ( $item['cur'] + $item['prev'] ) < self::ALERT_DOWNLOADS || abs( $item['delta'] ) < self::ALERT_CHANGE ) {
			return null;
		}

		// A drop after a release in the previous period is what auto-updates
		// leave behind: updates count as downloads. Nothing to look at.
		if ( $item['delta'] < 0 && self::release_between( $item['releases'], $b['prev_from'], $b['prev_to'] ) ) {
			return null;
		}

		return array(
			'dir'     => $item['delta'] > 0 ? 'up' : 'down',
			'release' => self::release_between( $item['releases'], $b['from'], $b['to'] ),
		);
	}

	/**
	 * The first release that falls between two days, or null.
	 *
	 * @param array  $releases Y-m-d => version.
	 * @param string $from     First day.
	 * @param string $to       Last day.
	 * @return array|null [day, version]
	 */
	private static function release_between( array $releases, $from, $to ) {
		ksort( $releases );

		foreach ( $releases as $day => $version ) {
			if ( $day >= $from && $day <= $to ) {
				return array( $day, $version );
			}
		}

		return null;
	}

	/**
	 * The newest WordPress release this site knows about.
	 *
	 * @return string
	 */
	public static function current_wp_version() {
		$version = get_bloginfo( 'version' );
		$core    = get_site_transient( 'update_core' );

		if ( is_object( $core ) && ! empty( $core->updates ) && is_array( $core->updates ) ) {
			foreach ( $core->updates as $update ) {
				if ( isset( $update->current ) && version_compare( $update->current, $version, '>' ) ) {
					$version = $update->current;
				}
			}
		}

		return (string) preg_replace( '/-.*$/', '', (string) $version );
	}

	/**
	 * «7.1.2» → «7.1».
	 *
	 * @param string $version Version.
	 * @return string
	 */
	public static function major_minor( $version ) {
		$parts = explode( '.', (string) $version );

		return isset( $parts[1] ) ? $parts[0] . '.' . $parts[1] : (string) $parts[0];
	}

	/**
	 * «Vigilant – 100% Free Security Suite…» → «Vigilant».
	 *
	 * @param string $name Plugin name.
	 * @return string
	 */
	public static function short_name( $name ) {
		$short = preg_split( '/\s+[–—:|-]\s+/u', (string) $name );

		return is_array( $short ) && '' !== trim( $short[0] ) ? trim( $short[0] ) : (string) $name;
	}

	/**
	 * «+146%» or «−58%».
	 *
	 * @param float $delta Change in %.
	 * @return string
	 */
	public static function signed_percent( $delta ) {
		return ( $delta >= 0 ? '+' : '−' ) . number_format_i18n( abs( $delta ), abs( $delta ) < 10 ? 1 : 0 ) . '%';
	}

	/**
	 * A UTC date or datetime in the site's date format.
	 *
	 * @param string $date Y-m-d or Y-m-d H:i:s (UTC).
	 * @return string
	 */
	public static function date( $date ) {
		$time = strtotime( substr( (string) $date, 0, 10 ) . ' 12:00:00 UTC' );

		return $time ? wp_date( get_option( 'date_format' ), $time ) : '';
	}

	/**
	 * Every day between two days, with the given values and zero elsewhere.
	 *
	 * @param array  $values Y-m-d => value.
	 * @param string $from   First day.
	 * @param string $to     Last day.
	 * @return array
	 */
	public static function fill_days( array $values, $from, $to ) {
		$filled = array();
		$day    = strtotime( $from . ' 00:00:00 UTC' );
		$end    = strtotime( $to . ' 00:00:00 UTC' );

		while ( $day && $day <= $end ) {
			$key            = gmdate( 'Y-m-d', $day );
			$filled[ $key ] = isset( $values[ $key ] ) ? $values[ $key ] : 0;
			$day           += DAY_IN_SECONDS;
		}

		return $filled;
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

	/**
	 * JSON list to array.
	 *
	 * @param string|null $json JSON.
	 * @return array
	 */
	private static function decode_list( $json ) {
		$data = json_decode( (string) $json, true );

		return is_array( $data ) ? array_values( $data ) : array();
	}
}
