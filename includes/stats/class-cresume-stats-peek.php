<?php
/**
 * Stats module: a quick look at another author.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A snapshot of the plugins and themes of another WordPress.org author: the
 * figures of today (installs, rating, support, version) and the downloads of
 * the last 90 days. It is not tracked and does not touch the stats of the
 * résumé author, whose daily collection goes on: every day not collected is
 * history lost, and looking at somebody else must not cost that.
 *
 * Limits, explained on screen (Fernando, 26 Sep 2026: seeing other authors is
 * fine, but the tab must not become a constant snooping tool before comparing
 * with competitors ships as its own feature):
 * - up to MAX_LOOKS different authors per rolling 24 hours;
 * - the snapshot lives 24 hours in one option (not in the stats tables) and
 *   is not kept as history, not exported and not shown in the widget;
 * - 90 days of downloads, the 50 items with the most installs per type.
 *
 * It is read in the background like the daily collection, through the same
 * ticks, the same progress requests and the same lock.
 */
class Cresume_Stats_Peek {

	/**
	 * Snapshot option (not autoloaded).
	 *
	 * @var string
	 */
	const OPTION = 'cresume_stats_peek';

	/**
	 * Log of looks: username => timestamp (not autoloaded).
	 *
	 * @var string
	 */
	const LOG = 'cresume_stats_peek_log';

	/**
	 * Different authors per rolling window, and the window.
	 */
	const MAX_LOOKS = 3;
	const WINDOW    = DAY_IN_SECONDS;

	/**
	 * How long a snapshot is shown.
	 *
	 * @var int
	 */
	const TTL = DAY_IN_SECONDS;

	/**
	 * Days of downloads read.
	 *
	 * @var int
	 */
	const DAYS = 90;

	/**
	 * Periods a look offers (it reads 90 days).
	 *
	 * @var int[]
	 */
	const PERIODS = array( 7, 30, 90 );

	/**
	 * Items read per type, those with the most installs.
	 *
	 * @var int
	 */
	const MAX_ITEMS = 50;

	/**
	 * Attempts per request before it is skipped.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 2;

	/**
	 * The current snapshot, or null when there is none or it expired.
	 *
	 * @return array|null
	 */
	public static function get() {
		$peek = get_option( self::OPTION, array() );

		if ( ! is_array( $peek ) || empty( $peek['username'] ) || ( time() - (int) $peek['started'] ) > self::TTL ) {
			return null;
		}

		return $peek;
	}

	/**
	 * Whether a look is being read.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$peek = self::get();

		return $peek && 'running' === $peek['status'];
	}

	/**
	 * Looks taken in the current window: username => timestamp.
	 *
	 * @return array
	 */
	private static function log() {
		$since = time() - self::WINDOW;
		$log   = array();

		foreach ( (array) get_option( self::LOG, array() ) as $username => $time ) {
			if ( (int) $time > $since ) {
				$log[ (string) $username ] = (int) $time;
			}
		}

		return $log;
	}

	/**
	 * Looks left in the current window.
	 *
	 * @return int
	 */
	public static function looks_left() {
		return max( 0, self::MAX_LOOKS - count( self::log() ) );
	}

	/**
	 * Start a look at an author.
	 *
	 * @param string $username WordPress.org username.
	 * @return string started | cached | limit | invalid | own
	 */
	public static function start( $username ) {
		$username = strtolower( sanitize_user( (string) $username, true ) );

		if ( '' === $username || strlen( $username ) > 60 ) {
			return 'invalid';
		}

		if ( $username === Cresume_Stats::author() ) {
			return 'own';
		}

		$current = self::get();

		// The same author within the day: show what was read.
		if ( $current && $current['username'] === $username ) {
			return 'cached';
		}

		$log = self::log();

		if ( ! isset( $log[ $username ] ) && count( $log ) >= self::MAX_LOOKS ) {
			return 'limit';
		}

		$log[ $username ] = time();
		update_option( self::LOG, $log, false );

		update_option(
			self::OPTION,
			array(
				'username' => $username,
				'status'   => 'running',
				'started'  => time(),
				'finished' => 0,
				'queue'    => array( 'catalog:' . Cresume_Stats_Store::TYPE_PLUGIN, 'catalog:' . Cresume_Stats_Store::TYPE_THEME ),
				'total'    => 2,
				'attempts' => array(),
				'failed'   => 0,
				'items'    => array(),
				'found'    => array(),
			),
			false
		);

		Cresume_Stats_Collector::schedule_tick( 0 );

		return 'started';
	}

	/**
	 * Read part of the look for up to $budget seconds.
	 *
	 * @param int $budget Seconds.
	 */
	public static function work( $budget ) {
		$peek = self::get();

		if ( ! $peek || 'running' !== $peek['status'] || ! Cresume_Stats_Collector::acquire_lock() ) {
			return;
		}

		$fetcher  = new Cresume_Stats_Fetcher();
		$deadline = microtime( true ) + $budget;

		while ( $peek['queue'] && microtime( true ) < $deadline ) {
			$unit   = array_shift( $peek['queue'] );
			$result = self::run_unit( $fetcher, $unit, $peek );

			if ( true !== $result ) {
				$tries = ( isset( $peek['attempts'][ $unit ] ) ? (int) $peek['attempts'][ $unit ] : 0 ) + 1;

				if ( $tries < self::MAX_ATTEMPTS ) {
					$peek['attempts'][ $unit ] = $tries;
					$peek['queue'][]           = $unit;
				} else {
					unset( $peek['attempts'][ $unit ] );
					++$peek['failed'];
				}
			}

			if ( ! $peek['queue'] ) {
				$peek['status']   = 'done';
				$peek['finished'] = time();
			}

			update_option( self::OPTION, $peek, false );
		}

		Cresume_Stats_Collector::release_lock();
	}

	/**
	 * One request of the look.
	 *
	 * @param Cresume_Stats_Fetcher $fetcher API client.
	 * @param string                $unit    catalog:TYPE or dl:TYPE:SLUG.
	 * @param array                 $peek    Snapshot.
	 * @return true|WP_Error
	 */
	private static function run_unit( $fetcher, $unit, array &$peek ) {
		$parts = explode( ':', (string) $unit, 3 );
		$type  = ( isset( $parts[1] ) && Cresume_Stats_Store::TYPE_THEME === (int) $parts[1] ) ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;

		if ( 'catalog' === $parts[0] ) {
			$result = $fetcher->catalog( $type, $peek['username'] );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$items = $result['items'];

			usort(
				$items,
				function ( $a, $b ) {
					return $b['reading']['installs'] <=> $a['reading']['installs'];
				}
			);

			foreach ( array_slice( $items, 0, self::MAX_ITEMS ) as $item ) {
				$peek['items'][ $type . ':' . $item['slug'] ] = array(
					'type'    => $type,
					'slug'    => $item['slug'],
					'name'    => $item['name'],
					'icon'    => $item['icon'],
					'added'   => $item['added'],
					'reading' => $item['reading'],
					'days'    => array(),
				);

				// Only slugs from the author query are ever asked for.
				$peek['queue'][] = 'dl:' . $type . ':' . $item['slug'];
				++$peek['total'];
			}

			$peek['found'][ Cresume_Stats_Store::type_key( $type ) ] = (int) $result['total'];

			return true;
		}

		if ( 'dl' === $parts[0] && isset( $parts[2] ) ) {
			$key = $type . ':' . $parts[2];

			if ( ! isset( $peek['items'][ $key ] ) ) {
				return true;
			}

			$series = $fetcher->downloads( $type, $peek['items'][ $key ]['slug'], self::DAYS + 1 );

			if ( is_wp_error( $series ) ) {
				return $series;
			}

			$peek['items'][ $key ]['days'] = $series;

			return true;
		}

		return true;
	}

	/**
	 * Progress of a running look.
	 *
	 * @return array done, total.
	 */
	public static function progress() {
		$peek = self::get();

		if ( ! $peek ) {
			return array(
				'done'  => 0,
				'total' => 0,
			);
		}

		return array(
			'done'  => max( 0, (int) $peek['total'] - count( array_unique( $peek['queue'] ) ) ),
			'total' => (int) $peek['total'],
		);
	}

	/**
	 * Last day with downloads in the snapshot. Its period ends there, like the
	 * site's own stats end on theirs: a snapshot lasts a day, so "yesterday"
	 * can be a day it never read, which would count as zero downloads.
	 *
	 * @return string Y-m-d, or '' when there is none.
	 */
	public static function last_day() {
		$peek = self::get();
		$last = '';

		foreach ( $peek ? $peek['items'] : array() as $raw ) {
			foreach ( array_keys( (array) $raw['days'] ) as $day ) {
				$last = max( $last, (string) $day );
			}
		}

		return $last;
	}

	/**
	 * Items of the snapshot for a period, in the shape of
	 * Cresume_Stats_Query::items(), so the same views print them.
	 *
	 * @param int $type Type constant.
	 * @param int $days Period (7, 30 or 90).
	 * @return array[] Keyed by a synthetic negative id.
	 */
	public static function items( $type, $days ) {
		$peek = self::get();

		if ( ! $peek ) {
			return array();
		}

		$b     = Cresume_Stats_Query::bounds( $days, self::last_day() );
		$items = array();
		$id    = 0;

		foreach ( $peek['items'] as $raw ) {
			--$id;

			if ( (int) $raw['type'] !== (int) $type ) {
				continue;
			}

			$r        = $raw['reading'];
			$ratings  = json_decode( (string) $r['ratings'], true );
			$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $raw['type'];
			$days_all = (array) $raw['days'];
			$cur      = 0;
			$prev     = 0;
			$series   = array();

			foreach ( $days_all as $day => $downloads ) {
				if ( $day >= $b['from'] && $day <= $b['to'] ) {
					$cur           += (int) $downloads;
					$series[ $day ] = (int) $downloads;
				} elseif ( $day >= $b['prev_from'] && $day <= $b['prev_to'] ) {
					$prev += (int) $downloads;
				}
			}

			$first = $days_all ? min( array_keys( $days_all ) ) : '';
			$start = ( $first && $first > $b['from'] ) ? $first : $b['from'];
			$young = ! $first || $first > $b['prev_from'];
			$base  = $is_theme ? 'https://wordpress.org/themes/' : 'https://wordpress.org/plugins/';

			$items[ $id ] = array(
				'id'               => $id,
				'type'             => (int) $raw['type'],
				'slug'             => $raw['slug'],
				'name'             => $raw['name'],
				'icon'             => $raw['icon'],
				'url'              => $base . rawurlencode( $raw['slug'] ) . '/',
				'support_url'      => 'https://wordpress.org/support/' . ( $is_theme ? 'theme' : 'plugin' ) . '/' . rawurlencode( $raw['slug'] ) . '/',
				'added'            => $raw['added'],
				'reading_day'      => '',
				'version'          => (string) $r['version'],
				'tested'           => (string) $r['tested'],
				'last_updated'     => '' !== $r['last_updated'] ? $r['last_updated'] : null,
				'installs'         => (int) $r['installs'],
				'downloaded'       => (int) $r['downloaded'],
				'rating'           => round( (int) $r['rating'] / 20, 2 ),
				'num_ratings'      => (int) $r['num_ratings'],
				'ratings'          => is_array( $ratings ) ? $ratings : array(),
				'support_threads'  => (int) $r['support_threads'] >= 0 ? (int) $r['support_threads'] : null,
				'support_resolved' => (int) $r['support_resolved'] >= 0 ? (int) $r['support_resolved'] : null,
				'packs'            => null,
				'partial'          => null,
				'versions'         => array(),
				'latest'           => array(
					'state' => 'none',
					'key'   => '',
					'share' => null,
				),
				'reviews'          => array(),
				'tags'             => array(),
				'cur'              => $cur,
				'prev'             => $prev,
				'delta'            => ( ! $young && $prev > 0 ) ? ( $cur - $prev ) / $prev * 100 : null,
				'series'           => Cresume_Stats_Query::fill_days( $series, $start, $b['to'] ),
				'first_day'        => $first,
				'releases'         => '' !== $r['last_updated'] ? array( substr( $r['last_updated'], 0, 10 ) => (string) $r['version'] ) : array(),
				'best'             => null,
			);
		}

		return $items;
	}

	/**
	 * Items of each type in the snapshot.
	 *
	 * @return array plugin => int, theme => int.
	 */
	public static function counts() {
		$counts = array(
			Cresume_Stats_Store::TYPE_PLUGIN => 0,
			Cresume_Stats_Store::TYPE_THEME  => 0,
		);
		$peek   = self::get();

		foreach ( $peek ? $peek['items'] : array() as $raw ) {
			++$counts[ (int) $raw['type'] ];
		}

		return $counts;
	}
}
