<?php
/**
 * Stats module: the daily collection.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One collection per site and UTC day, run as a small state machine stored in
 * an option and advanced in time-boxed steps: chained single cron events every
 * 30 seconds, and the progress requests of the Stats screen while it is open.
 *
 * An hourly heartbeat starts the day's collection at this site's minute and
 * picks up a chain that broke. Chains do break: WP-Cron saves the whole cron
 * array from the copy each request loaded, so a long wp-cron.php request that
 * started before an event was added wipes it when it saves (seen in the
 * Multisite test site on 26 Sep 2026: every WP-CLI command spawns wp-cron.php
 * on shutdown). A daily event lost that way would stop collecting in silence;
 * a lost tick costs an hour at most, and a lost heartbeat is put back on the
 * next request by Cresume_Stats::heal_schedule().
 *
 * It does not use the résumé refresh queue: that queue keeps its last 100 jobs
 * and silently drops the rest (class-cresume-refresh.php:87-90), and a daily
 * collection is about 150 requests. It reuses the same ideas instead: chained
 * events, a per-job attempt limit and a synchronous drain for WP-CLI.
 *
 * Phases, each a list of units rebuilt from the database when it starts:
 * catalog (one per type) → items (downloads, versions, packs, locales in
 * progress, reviews, open support threads) → rivals (the competitors chosen
 * for each item, 1.6.0: one request per hundred of them) → rival_items (their
 * downloads daily and their version adoption weekly) → rankings (searches
 * daily, tags weekly) → close (a second read of the support forums that came
 * back empty, the events of the day, then the housekeeping).
 * A failing unit goes back to the end of its phase, up to three attempts, and
 * is then recorded as failed for the day; the collection goes on without it.
 */
class Cresume_Stats_Collector {

	const RUN_OPTION     = 'cresume_stats_run';
	const LOCK_OPTION    = 'cresume_stats_lock';
	const TICK_HOOK      = 'cresume_stats_tick';
	const HEARTBEAT_HOOK = 'cresume_stats_hourly';

	/**
	 * Seconds between chained cron steps.
	 *
	 * @var int
	 */
	const TICK_INTERVAL = 30;

	/**
	 * Seconds of work per cron step and per progress request.
	 */
	const TICK_BUDGET = 15;
	const POLL_BUDGET = 6;

	/**
	 * Seconds a lock survives a worker that died without releasing it.
	 *
	 * @var int
	 */
	const LOCK_TTL = 120;

	/**
	 * Longest drain() waits in a row without taking the lock: longer than the
	 * lock of a worker that died lasts (LOCK_TTL).
	 *
	 * @var int
	 */
	const DRAIN_WAIT = 180;

	/**
	 * Turns of drain() in a row that took the lock and moved nothing (the run
	 * is not being saved) before it gives up.
	 *
	 * @var int
	 */
	const DRAIN_STALLS = 3;

	/**
	 * Attempts per unit before it is recorded as failed.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Minimum seconds between the end of a collection and a manual one.
	 *
	 * @var int
	 */
	const COOLDOWN = 900;

	/**
	 * Default caps (filterable): items per type, and search keywords per item.
	 */
	const MAX_ITEMS    = 50;
	const MAX_KEYWORDS = 10;

	/**
	 * Entries kept in the ranking's top list.
	 */
	const TOP_SEARCH = 10;
	const TOP_TAG    = 20;

	/**
	 * Entries kept above and below each own position of a ranking (the
	 * neighbours that tell who overtook whom, see Cresume_Stats_Events).
	 *
	 * @var int
	 */
	const NEIGHBORS = 3;

	/**
	 * Days the daily top list of searches is kept before thinning to weekly.
	 *
	 * @var int
	 */
	const THIN_AFTER_DAYS = 90;

	/**
	 * Failures described in the run summary (the count goes on beyond this).
	 *
	 * @var int
	 */
	const MAX_FAILED_LOGGED = 50;

	/**
	 * Shared API client.
	 *
	 * @var Cresume_Stats_Fetcher|null
	 */
	private static $fetcher = null;

	/**
	 * Token of the lock this request holds (Cresume_Stats_Lock).
	 *
	 * @var string|false
	 */
	private static $lock_token = false;

	/**
	 * Tracked items by type and slug, memoized for the rankings of one request.
	 *
	 * @var array
	 */
	private static $own = array();

	/**
	 * Competitors of each tracked item by type, memoized for the rankings of
	 * one request (Cresume_Stats_Rivals::map()).
	 *
	 * @var array
	 */
	private static $rivals = array();

	/**
	 * Register the cron callbacks.
	 */
	public static function init() {
		add_action( self::TICK_HOOK, array( __CLASS__, 'cron_tick' ) );
		add_action( self::HEARTBEAT_HOOK, array( __CLASS__, 'cron_heartbeat' ) );
	}

	/**
	 * How many plugins or themes are tracked per site.
	 *
	 * @param int $type Type constant.
	 * @return int
	 */
	public static function max_items( $type ) {
		/**
		 * Filters how many plugins or themes the stats module tracks per site.
		 * The author's items with the most active installs are the ones tracked.
		 *
		 * @since 1.4.0
		 *
		 * @param int    $max  Maximum items. Default 50.
		 * @param string $type 'plugin' or 'theme'.
		 */
		return max( 1, (int) apply_filters( 'cresume_stats_max_items', self::MAX_ITEMS, Cresume_Stats_Store::type_key( $type ) ) );
	}

	/**
	 * How many search keywords each plugin or theme can have.
	 *
	 * @param int $type Type constant.
	 * @return int
	 */
	public static function max_keywords_per_item( $type ) {
		/**
		 * Filters how many search keywords each tracked plugin or theme can
		 * have (Fernando, 26 Sep 2026: 10 per item rather than a global cap).
		 * Plugin tags are tracked on their own and do not count.
		 *
		 * @since 1.4.0
		 *
		 * @param int    $max  Maximum search keywords per item. Default 10.
		 * @param string $type 'plugin' or 'theme'.
		 */
		return max( 0, (int) apply_filters( 'cresume_stats_max_keywords', self::MAX_KEYWORDS, Cresume_Stats_Store::type_key( $type ) ) );
	}

	/*
	 * Scheduling.
	 */

	/**
	 * Hourly heartbeat: keep going with a collection or a quick look whose
	 * chain broke, or start today's collection once this site's minute has come.
	 */
	public static function cron_heartbeat() {
		if ( ! Cresume_Stats::enabled() ) {
			return;
		}

		// First, so it runs every hour whatever happens below: it puts the
		// sending of the emails back if its event was lost.
		Cresume_Stats_Mail::heartbeat();

		if ( ! self::is_running() && ! self::due_today() ) {
			// A quick look waits for the own collection, which is done today.
			if ( Cresume_Stats_Peek::is_running() ) {
				self::cron_tick();
			}

			return;
		}

		if ( ! self::is_running() ) {
			self::start();
		}

		self::cron_tick();
	}

	/**
	 * Whether today's collection should start: its minute has come and today
	 * has no collection yet.
	 *
	 * @return bool
	 */
	public static function due_today() {
		$run   = self::get_run();
		$today = gmdate( 'Y-m-d' );

		if ( $run && $run['day'] === $today ) {
			return false;
		}

		return time() >= self::start_time( $today );
	}

	/**
	 * When the collection of a day starts: this site's fixed UTC minute
	 * between 01:00 and 04:59 (spreads the load of many sites on WordPress.org).
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return int Timestamp.
	 */
	public static function start_time( $day ) {
		$state  = Cresume_Stats::state();
		$minute = (int) $state['daily_minute'];

		if ( $minute < 60 || $minute > 299 ) {
			$minute = 180;
		}

		return strtotime( $day . ' 00:00:00 UTC' ) + $minute * MINUTE_IN_SECONDS;
	}

	/**
	 * When the next daily collection will start (for the status card).
	 *
	 * @return int Timestamp.
	 */
	public static function next_collection() {
		$today = gmdate( 'Y-m-d' );
		$run   = self::get_run();

		// Today has no collection yet: at its minute, or at the next heartbeat
		// (within the hour) if the minute has passed.
		if ( ! $run || $run['day'] !== $today ) {
			return max( time(), self::start_time( $today ) );
		}

		return self::start_time( gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) );
	}

	/**
	 * Chained step: work for a while and schedule the next step if needed.
	 */
	public static function cron_tick() {
		self::work( self::TICK_BUDGET );

		// A quick look at another author goes when the own collection is idle.
		if ( ! self::is_running() && Cresume_Stats_Peek::is_running() ) {
			Cresume_Stats_Peek::work( self::TICK_BUDGET );
		}

		// With tables an upgrade could not finish, work() does nothing: no
		// chained steps every 30 seconds then. The hourly heartbeat tries the
		// upgrade again (Cresume_Stats_Schema::maybe_upgrade()).
		if ( ( self::is_running() && Cresume_Stats_Schema::is_current() ) || Cresume_Stats_Peek::is_running() ) {
			self::schedule_tick( self::TICK_INTERVAL );
		}
	}

	/**
	 * Schedule the next step (keeps an earlier one if already scheduled).
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function schedule_tick( $delay ) {
		$when = time() + max( 0, (int) $delay );
		$next = wp_next_scheduled( self::TICK_HOOK );

		if ( $next && $next <= $when ) {
			return;
		}

		if ( $next ) {
			wp_unschedule_event( $next, self::TICK_HOOK );
		}

		wp_schedule_single_event( $when, self::TICK_HOOK );
	}

	/**
	 * Make sure the hourly heartbeat exists.
	 */
	public static function ensure_schedule() {
		if ( ! wp_next_scheduled( self::HEARTBEAT_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HEARTBEAT_HOOK );
		}
	}

	/**
	 * Remove every scheduled event and the lock. The last run stays, so the
	 * status card can still tell when data was last collected.
	 */
	public static function unschedule_all() {
		wp_clear_scheduled_hook( self::HEARTBEAT_HOOK );
		wp_clear_scheduled_hook( self::TICK_HOOK );
		wp_clear_scheduled_hook( Cresume_Stats_Mail::HOOK );
		delete_option( self::LOCK_OPTION );
		delete_option( Cresume_Stats_Mail::LOCK_OPTION );
	}

	/*
	 * Runs.
	 */

	/**
	 * The current (or last) run, or null.
	 *
	 * @return array|null
	 */
	public static function get_run() {
		$run = get_option( self::RUN_OPTION, array() );

		return ( is_array( $run ) && isset( $run['day'], $run['phase'], $run['queue'] ) ) ? $run : null;
	}

	/**
	 * Persist the run.
	 *
	 * @param array $run Run state.
	 */
	private static function save_run( array $run ) {
		update_option( self::RUN_OPTION, $run, false );
	}

	/**
	 * Whether a collection is in progress.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$run = self::get_run();

		return $run && 'done' !== $run['phase'];
	}

	/**
	 * Start today's collection.
	 *
	 * @param bool $manual        True for «Collect now» (may repeat a finished day).
	 * @param bool $skip_cooldown True for WP-CLI, which may repeat right away.
	 * @return string started | running | done_today | cooldown | disabled
	 */
	public static function start( $manual = false, $skip_cooldown = false ) {
		if ( ! Cresume_Stats::enabled() ) {
			return 'disabled';
		}

		$today = gmdate( 'Y-m-d' );
		$run   = self::get_run();

		if ( $run && 'done' !== $run['phase'] ) {
			if ( $run['day'] === $today ) {
				self::schedule_tick( 0 );
				return 'running';
			}

			// A collection from a previous day that never finished: its day is
			// over, so its missing readings are lost. Say so and start today's.
			Cresume_Stats::update_state( array( 'abandoned' => $run['day'] ) );
		} elseif ( $run && $run['day'] === $today ) {
			if ( ! $manual ) {
				return 'done_today';
			}

			if ( ! $skip_cooldown && ( time() - (int) $run['finished'] ) < self::COOLDOWN ) {
				return 'cooldown';
			}
		}

		self::save_run( self::new_run( $today ) );
		self::schedule_tick( 0 );

		return 'started';
	}

	/**
	 * A fresh run for a day.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return array
	 */
	private static function new_run( $day ) {
		return array(
			'day'             => $day,
			'started'         => time(),
			'finished'        => 0,
			'phase'           => 'catalog',
			'queue'           => array(
				'catalog:' . Cresume_Stats_Store::TYPE_PLUGIN,
				'catalog:' . Cresume_Stats_Store::TYPE_THEME,
			),
			'phase_total'     => 2,
			'attempts'        => array(),
			'done'            => 0,
			'failed'          => array(),
			'failed_count'    => 0,
			'totals'          => array(),
			'support_recheck' => array(),
		);
	}

	/**
	 * Advance the current run for up to $budget seconds (one worker at a time).
	 *
	 * @param int $budget Seconds.
	 * @return bool Whether this worker took the lock.
	 */
	public static function work( $budget ) {
		if ( ! Cresume_Stats::enabled() || ! self::lock() ) {
			return false;
		}

		Cresume_Stats_Schema::maybe_upgrade();

		// Tables an upgrade could not finish would lose every write: wait for
		// the next try (Cresume_Stats_Schema::install()).
		if ( ! Cresume_Stats_Schema::is_current() ) {
			self::unlock();

			return true;
		}

		// The run as the last holder of the lock saved it, not the copy this
		// request read before: drain() waits for other workers since 1.5.3, and
		// going on from its own copy would repeat their units.
		wp_cache_delete( self::RUN_OPTION, 'options' );

		self::$own = array();
		$deadline  = microtime( true ) + $budget;
		$run       = self::get_run();

		while ( $run && 'done' !== $run['phase'] && microtime( true ) < $deadline ) {
			$run = self::step( $run );
			self::save_run( $run );
		}

		self::unlock();

		return true;
	}

	/**
	 * Run the whole collection now, synchronously (WP-CLI).
	 *
	 * @param callable|null $progress Called with the run after each step.
	 * @return array|null Final run.
	 */
	public static function drain( $progress = null ) {
		$waited  = 0;
		$stalled = 0;

		while ( self::is_running() ) {
			$before = self::get_run();

			if ( ! self::work( 30 ) ) {
				// Another worker holds the lock (cron or an open Stats screen), one
				// that died left it, the module was turned off, or the database
				// refuses the lock row. Wait between tries, and not for ever: until
				// 1.5.3 a lock that could not be taken and was not held spun here
				// without a pause.
				if ( ! Cresume_Stats::enabled() || $waited >= self::DRAIN_WAIT ) {
					break;
				}

				sleep( 2 );
				$waited += 2;
				continue;
			}

			$waited = 0;
			$run    = self::get_run();

			// It worked and nothing moved: the run is not being saved.
			$stalled = $run === $before ? $stalled + 1 : 0;

			if ( is_callable( $progress ) ) {
				call_user_func( $progress, $run );
			}

			if ( $stalled >= self::DRAIN_STALLS ) {
				break;
			}
		}

		// The run as it is now, not this request's copy: while drain() waited,
		// another worker may have moved it on or finished it.
		wp_cache_delete( self::RUN_OPTION, 'options' );

		return self::get_run();
	}

	/**
	 * One unit of work, or a phase change when the current phase is empty.
	 *
	 * @param array $run Run state.
	 * @return array Updated run.
	 */
	private static function step( array $run ) {
		if ( empty( $run['queue'] ) ) {
			return self::next_phase( $run );
		}

		$unit   = array_shift( $run['queue'] );
		$result = self::run_unit( $unit, $run );

		if ( true === $result ) {
			++$run['done'];
			unset( $run['attempts'][ $unit ] );
			return $run;
		}

		$tries = ( isset( $run['attempts'][ $unit ] ) ? (int) $run['attempts'][ $unit ] : 0 ) + 1;

		if ( $tries < self::MAX_ATTEMPTS ) {
			// Retry at the end of the phase, not in a tight loop.
			$run['attempts'][ $unit ] = $tries;
			$run['queue'][]           = $unit;
			return $run;
		}

		unset( $run['attempts'][ $unit ] );
		++$run['failed_count'];

		if ( count( $run['failed'] ) < self::MAX_FAILED_LOGGED ) {
			$message                = is_wp_error( $result ) ? $result->get_error_message() : '';
			$run['failed'][ $unit ] = mb_substr( $message, 0, 160 );
		}

		return $run;
	}

	/**
	 * Move to the next phase and build its units.
	 *
	 * @param array $run Run state.
	 * @return array
	 */
	private static function next_phase( array $run ) {
		switch ( $run['phase'] ) {
			case 'catalog':
				$run['phase'] = 'items';
				$run['queue'] = self::item_units( $run['day'] );
				break;

			case 'items':
				$run['phase'] = 'rivals';
				$run['queue'] = self::rival_units();
				break;

			case 'rivals':
				// The competitors nobody has any more stop being read; their
				// history stays.
				Cresume_Stats_Rivals::release_unused();
				$run['phase'] = 'rival_items';
				$run['queue'] = self::rival_item_units( $run['day'] );
				break;

			case 'rival_items':
				$run['phase'] = 'rankings';
				$run['queue'] = self::ranking_units( $run['day'] );
				break;

			case 'rankings':
				$run['phase'] = 'close';
				$run['queue'] = array( 'events', 'close' );

				// Support forums whose list of unresolved topics came back empty in
				// the items phase are read again now, minutes later, before the
				// events: an empty list settles every open thread as resolved, and
				// WordPress.org failing for a moment would look the same.
				if ( ! empty( $run['support_recheck'] ) ) {
					$rechecks = array();

					foreach ( array_unique( array_map( 'absint', (array) $run['support_recheck'] ) ) as $id ) {
						$rechecks[] = 'recheck:' . $id;
					}

					$run['queue'] = array_merge( $rechecks, $run['queue'] );
				}
				break;

			default:
				$run['phase']    = 'done';
				$run['queue']    = array();
				$run['finished'] = time();
				Cresume_Stats::update_state( array( 'last_complete' => $run['finished'] ) );

				// Only asks for the event: this runs with the lock taken and before
				// the run is saved, so nothing is sent from here.
				Cresume_Stats_Mail::schedule( MINUTE_IN_SECONDS );
				break;
		}

		$run['phase_total'] = count( $run['queue'] );
		Cresume_Stats_Store::touch();

		return $run;
	}

	/**
	 * Units of the items phase.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return string[]
	 */
	private static function item_units( $day ) {
		$units = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			$id = (int) $item->id;

			$units[] = 'downloads:' . $id;

			if ( Cresume_Stats_Store::TYPE_PLUGIN === (int) $item->type ) {
				$units[] = 'versions:' . $id;
			}

			$units[] = 'packs:' . $id;

			if ( self::weekly_due( $id, $day, Cresume_Stats_Store::last_partial_day( $id ) ) ) {
				$units[] = 'partial:' . $id;
			}

			if ( self::reviews_due( $item, $day ) ) {
				$units[] = 'reviews:' . $id;
			}

			if ( self::support_due( $item, $day ) ) {
				$units[] = 'support:' . $id;
			}
		}

		return $units;
	}

	/**
	 * Units of the rivals phase: the competitors of the items tracked today, in
	 * requests of Cresume_Stats_Fetcher::INFO_MAX slugs, per type
	 * («rivalcat:<type>:<chunk>»).
	 *
	 * @return string[]
	 */
	private static function rival_units() {
		$units = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			$chunks = self::rival_chunks( count( Cresume_Stats_Rivals::slugs_to_collect( $type ) ) );

			for ( $chunk = 0; $chunk < $chunks; $chunk++ ) {
				$units[] = 'rivalcat:' . $type . ':' . $chunk;
			}
		}

		return $units;
	}

	/**
	 * Requests needed to read a number of competitors. Pure; public so that
	 * the test harness can call it.
	 *
	 * @param int $count Competitors of one type.
	 * @return int
	 */
	public static function rival_chunks( $count ) {
		return (int) ceil( max( 0, (int) $count ) / Cresume_Stats_Fetcher::INFO_MAX );
	}

	/**
	 * Units of the rival_items phase: downloads of every competitor WordPress.org
	 * still lists, and the version adoption of the plugins among them once a
	 * week. Nothing else: no language packs, translations, reviews or forums.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return string[]
	 */
	private static function rival_item_units( $day ) {
		$units = array();

		foreach ( Cresume_Stats_Store::rival_items() as $item ) {
			// Closed or not found: nothing more to read.
			if ( null !== $item->wporg_status && 0 !== (int) $item->wporg_status ) {
				continue;
			}

			$id      = (int) $item->id;
			$units[] = 'downloads:' . $id;

			if ( Cresume_Stats_Store::TYPE_PLUGIN === (int) $item->type && self::weekly_due( $id, $day, Cresume_Stats_Store::last_versions_day( $id ) ) ) {
				$units[] = 'versions:' . $id;
			}
		}

		return $units;
	}

	/**
	 * Units of the rankings phase: the search keywords of every tracked item
	 * (its first ones up to the per-item cap, oldest first, in case the cap was
	 * lowered after they were added; a keyword shared by two items is one
	 * search) and the tags whose weekly turn it is.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return string[]
	 */
	private static function ranking_units( $day ) {
		$units = array();

		foreach ( array( Cresume_Stats_Store::TYPE_PLUGIN, Cresume_Stats_Store::TYPE_THEME ) as $type ) {
			$per_item = array();

			foreach ( Cresume_Stats_Store::keyword_links( Cresume_Stats_Store::KIND_SEARCH, $type ) as $link ) {
				$per_item[ (int) $link->item_id ][] = (int) $link->keyword_id;
			}

			foreach ( $per_item as $keyword_ids ) {
				sort( $keyword_ids );

				foreach ( array_slice( $keyword_ids, 0, self::max_keywords_per_item( $type ) ) as $keyword_id ) {
					$units[ 'rank:' . $keyword_id ] = 'rank:' . $keyword_id;
				}
			}
		}

		$units = array_values( $units );

		foreach ( Cresume_Stats_Store::active_keywords( Cresume_Stats_Store::KIND_TAG ) as $keyword ) {
			$id = (int) $keyword->id;

			if ( self::weekly_due( $id, $day, Cresume_Stats_Store::last_ranking_day( $id ) ) ) {
				$units[] = 'rank:' . $id;
			}
		}

		return $units;
	}

	/**
	 * Whether a weekly unit is due today: when it never ran, on its own day of
	 * the week (spread by id so they do not all fall on the same day), and in
	 * any case after two weeks without a reading.
	 *
	 * @param int    $id   Item or keyword id.
	 * @param string $day  UTC day (Y-m-d).
	 * @param string $last Last day it ran, or ''.
	 * @return bool
	 */
	private static function weekly_due( $id, $day, $last ) {
		if ( '' === $last ) {
			return true;
		}

		if ( $last >= $day ) {
			return false;
		}

		$today = strtotime( $day . ' 00:00:00 UTC' );

		if ( 0 === ( (int) floor( $today / DAY_IN_SECONDS ) + $id ) % 7 ) {
			return true;
		}

		return ( $today - strtotime( $last . ' 00:00:00 UTC' ) ) >= 2 * WEEK_IN_SECONDS;
	}

	/**
	 * Whether the reviews of an item must be read today: never read, a
	 * different number of ratings, or its weekly turn.
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return bool
	 */
	private static function reviews_due( $item, $day ) {
		if ( null === $item->reviews_seen ) {
			return true;
		}

		$row = Cresume_Stats_Store::daily_row( (int) $item->id, $day );

		if ( $row && null !== $row->num_ratings && (int) $row->num_ratings !== (int) $item->reviews_seen ) {
			return true;
		}

		return 0 === ( (int) floor( strtotime( $day . ' 00:00:00 UTC' ) / DAY_IN_SECONDS ) + (int) $item->id ) % 7;
	}

	/**
	 * Whether the open support threads of an item must be checked against its
	 * forum today: a plugin whose reading of the day has open threads. The
	 * catalog figure can be up to a day old (Fernando, 19 Oct 2026: confirm it
	 * only when the API says some are open).
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return bool
	 */
	private static function support_due( $item, $day ) {
		if ( Cresume_Stats_Store::TYPE_PLUGIN !== (int) $item->type ) {
			return false;
		}

		return self::open_threads( Cresume_Stats_Store::daily_row( (int) $item->id, $day ) ) > 0;
	}

	/**
	 * Open threads of a daily row, 0 without support figures.
	 *
	 * @param object|null $row Daily row.
	 * @return int
	 */
	private static function open_threads( $row ) {
		if ( ! $row || null === $row->support_threads || null === $row->support_resolved ) {
			return 0;
		}

		return max( 0, (int) $row->support_threads - (int) $row->support_resolved );
	}

	/**
	 * Execute one unit.
	 *
	 * @param string $unit Unit key («kind:id»).
	 * @param array  $run  Run state (the catalog stores its totals in it).
	 * @return true|WP_Error
	 */
	private static function run_unit( $unit, array &$run ) {
		$parts = explode( ':', $unit, 2 );
		$kind  = $parts[0];
		$id    = isset( $parts[1] ) ? absint( $parts[1] ) : 0;

		if ( 'catalog' === $kind ) {
			return self::unit_catalog( $id, $run );
		}

		if ( 'rivalcat' === $kind ) {
			$bits = explode( ':', isset( $parts[1] ) ? $parts[1] : '', 2 );

			return self::unit_rivalcat( absint( $bits[0] ), isset( $bits[1] ) ? absint( $bits[1] ) : 0, $run );
		}

		if ( 'rank' === $kind ) {
			return self::unit_rank( $id, $run['day'] );
		}

		if ( 'events' === $kind ) {
			$result = Cresume_Stats_Events::detect( $run['day'] );

			return is_wp_error( $result ) ? $result : true;
		}

		if ( 'close' === $kind ) {
			return self::unit_close( $run['day'] );
		}

		$item = Cresume_Stats_Store::item( $id );
		$role = $item ? (int) $item->role : 0;

		// The item stopped being tracked since the phase started: nothing to do.
		// A competitor (role 2) only has its downloads and versions read.
		if ( ! $item || ( 1 !== $role && ! ( 2 === $role && in_array( $kind, array( 'downloads', 'versions' ), true ) ) ) ) {
			return true;
		}

		switch ( $kind ) {
			case 'downloads':
				return self::unit_downloads( $item, $run['day'] );
			case 'versions':
				return self::unit_versions( $item, $run['day'] );
			case 'packs':
				return self::unit_packs( $item, $run['day'] );
			case 'partial':
				return self::unit_partial( $item, $run['day'] );
			case 'reviews':
				return self::unit_reviews( $item, $run['day'] );
			case 'support':
				return self::unit_support( $item, $run['day'], $run );
			case 'recheck':
				return self::unit_support( $item, $run['day'], $run, true );
		}

		return true;
	}

	/**
	 * Check the open threads of the day against the unresolved feed of the
	 * forum, and lower them when the feed is complete and shows fewer. The total
	 * stays the catalog's, and the day is marked as settled by the forum (the
	 * support events compare like with like, Cresume_Stats_Events). If the feed
	 * cannot be read, or the forum moved, the catalog figure stays. An empty
	 * feed is only believed the second time (`recheck:` units, close phase).
	 *
	 * @param object $item    Item row.
	 * @param string $day     UTC day (Y-m-d).
	 * @param array  $run     Run state (the second reads are listed in it).
	 * @param bool   $recheck Whether this is the second read of an empty feed.
	 * @return true|WP_Error
	 */
	private static function unit_support( $item, $day, array &$run, $recheck = false ) {
		$row  = Cresume_Stats_Store::daily_row( (int) $item->id, $day );
		$open = Cresume_Stats_Store::TYPE_PLUGIN === (int) $item->type ? self::open_threads( $row ) : 0;

		if ( ! $open ) {
			return true;
		}

		$times = self::fetcher()->unresolved( $item->slug );

		if ( is_wp_error( $times ) ) {
			// A forum served from another address is not a failure of the day.
			return 'cresume_moved' === $times->get_error_code() ? true : $times;
		}

		if ( ! $times && ! $recheck ) {
			$run['support_recheck'][] = (int) $item->id;

			return true;
		}

		$confirmed = self::confirmed_open( $open, $times, $day );

		if ( null !== $confirmed ) {
			Cresume_Stats_Store::set_support_checked( (int) $item->id, $day, (int) $row->support_threads - $confirmed );
		}

		return true;
	}

	/**
	 * Open threads confirmed by the unresolved feed, or null when the feed does
	 * not settle it.
	 *
	 * The API counts the topics of the last two months from 00:00 UTC, as the
	 * job of WordPress.org does (`date( 'Y-m-d 00:00:00', strtotime( '-2 months' ) )`).
	 * The feed has no window and stops at UNRESOLVED_FEED_ITEMS, newest first:
	 * it is complete for the window when it has fewer topics, or when its
	 * oldest one is older than the window. Never above the API: a topic newer
	 * than the cached figure is not in its total either.
	 *
	 * @param int    $api_open Open threads in the catalog reading.
	 * @param int[]  $times    Creation times of the unresolved topics, newest first.
	 * @param string $day      UTC day of the collection (Y-m-d).
	 * @return int|null
	 */
	public static function confirmed_open( $api_open, array $times, $day ) {
		$api_open = (int) $api_open;
		$count    = count( $times );

		// More topics than the feed is known to give: the measure no longer holds.
		if ( $api_open <= 0 || $count > Cresume_Stats_Fetcher::UNRESOLVED_FEED_ITEMS ) {
			return null;
		}

		$start   = strtotime( '-2 months', strtotime( $day . ' 00:00:00 UTC' ) );
		$inside  = 0;
		$outside = false;

		foreach ( $times as $time ) {
			if ( (int) $time >= $start ) {
				++$inside;
			} else {
				$outside = true;
			}
		}

		// A full feed with every topic inside the window may leave out older ones that count.
		if ( $count === Cresume_Stats_Fetcher::UNRESOLVED_FEED_ITEMS && ! $outside ) {
			return null;
		}

		return min( $api_open, $inside );
	}

	/**
	 * Catalog of one type: items, the reading of the day and the tags.
	 *
	 * @param int   $type Type constant.
	 * @param array $run  Run state.
	 * @return true|WP_Error
	 */
	private static function unit_catalog( $type, array &$run ) {
		$type = Cresume_Stats_Store::TYPE_THEME === $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;

		$result = self::fetcher()->catalog( $type, Cresume_Stats::author() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$items = $result['items'];

		usort(
			$items,
			function ( $a, $b ) {
				$by_installs = $b['reading']['installs'] <=> $a['reading']['installs'];
				return 0 !== $by_installs ? $by_installs : strcasecmp( $a['name'], $b['name'] );
			}
		);

		$tracked = array_slice( $items, 0, self::max_items( $type ) );

		foreach ( $tracked as $item ) {
			$item_id = Cresume_Stats_Store::upsert_item( $type, $item, $run['day'] );

			if ( ! $item_id ) {
				continue;
			}

			Cresume_Stats_Store::upsert_reading( $item_id, $run['day'], $item['reading'] );

			if ( Cresume_Stats_Store::TYPE_PLUGIN === $type ) {
				self::sync_tags( $item_id, $item['tags'] );
			}
		}

		Cresume_Stats_Store::demote_untracked( $type, $run['day'] );

		$run['totals'][ Cresume_Stats_Store::type_key( $type ) ] = array(
			'found'   => (int) $result['total'],
			'tracked' => count( $tracked ),
		);

		return true;
	}

	/**
	 * One request of competitors: their reading of the day, or their status
	 * when WordPress.org no longer lists them.
	 *
	 * @param int   $type  Type constant.
	 * @param int   $chunk Which hundred of slugs_to_collect().
	 * @param array $run   Run state.
	 * @return true|WP_Error
	 */
	private static function unit_rivalcat( $type, $chunk, array &$run ) {
		$type  = Cresume_Stats_Store::TYPE_THEME === $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$slugs = array_slice( Cresume_Stats_Rivals::slugs_to_collect( $type ), $chunk * Cresume_Stats_Fetcher::INFO_MAX, Cresume_Stats_Fetcher::INFO_MAX );

		// The list got shorter since the phase started.
		if ( ! $slugs ) {
			return true;
		}

		$answer = self::fetcher()->info( $type, $slugs );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		foreach ( $answer as $slug => $info ) {
			self::store_rival( $type, (string) $slug, $info, $run['day'] );
		}

		return true;
	}

	/**
	 * Write what WordPress.org said about one competitor.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @param array  $info Entry of Cresume_Stats_Fetcher::info().
	 * @param string $day  UTC day (Y-m-d).
	 * @return int Item id (0 on failure).
	 */
	private static function store_rival( $type, $slug, array $info, $day ) {
		if ( 0 === $info['status'] && is_array( $info['item'] ) ) {
			$id = Cresume_Stats_Store::upsert_rival_item( $type, $info['item'], $day );

			if ( $id ) {
				Cresume_Stats_Store::upsert_reading( $id, $day, $info['item']['reading'] );
			}

			return $id;
		}

		return Cresume_Stats_Store::mark_rival_unlisted( $type, $slug, $info['name'], $info['status'], $info['closed_on'], $info['reason'], $day );
	}

	/**
	 * Read a competitor right after it is added (admin or WP-CLI), so its
	 * figures and its two years of downloads show without waiting for the next
	 * collection. One competitor per call; its positions come with the next
	 * reading of the keywords.
	 *
	 * @param int        $type Type constant.
	 * @param string     $slug Competitor slug.
	 * @param array|null $info Its entry of Cresume_Stats_Fetcher::info(), when the
	 *                         caller already has it (Cresume_Stats_Rivals::add()).
	 * @return true|WP_Error
	 */
	public static function rival_now( $type, $slug, $info = null ) {
		if ( ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() ) {
			return new WP_Error( 'cresume_stats_off', __( 'Stats are off or their tables are not ready.', 'contributor-resume' ) );
		}

		$type = Cresume_Stats_Store::TYPE_THEME === (int) $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$day  = gmdate( 'Y-m-d' );

		$existing = Cresume_Stats_Store::find_item( $type, $slug );

		// One of the author's own: the collection already reads it.
		if ( $existing && 1 === (int) $existing->role ) {
			return true;
		}

		if ( ! is_array( $info ) ) {
			$answer = self::fetcher()->info( $type, array( $slug ) );

			if ( is_wp_error( $answer ) ) {
				return $answer;
			}

			if ( ! isset( $answer[ $slug ] ) ) {
				return new WP_Error( 'cresume_bad_payload', __( 'WordPress.org returned an unexpected response.', 'contributor-resume' ) );
			}

			$info = $answer[ $slug ];
		}

		$id = self::store_rival( $type, $slug, $info, $day );

		if ( $id && 0 === $info['status'] ) {
			$item = Cresume_Stats_Store::item( $id );

			if ( $item ) {
				$result = self::unit_downloads( $item, $day );

				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		self::$rivals = array();
		Cresume_Stats_Store::touch();

		return true;
	}

	/**
	 * Keep the tag keywords of a plugin in step with its readme.
	 *
	 * @param int   $item_id Item id.
	 * @param array $tags    slug => label.
	 */
	private static function sync_tags( $item_id, array $tags ) {
		$current = array();

		foreach ( Cresume_Stats_Store::item_keywords( $item_id, Cresume_Stats_Store::KIND_TAG ) as $keyword ) {
			$current[ $keyword->term ] = (int) $keyword->id;
		}

		foreach ( $tags as $slug => $label ) {
			if ( isset( $current[ $slug ] ) ) {
				unset( $current[ $slug ] );
				continue;
			}

			$keyword_id = Cresume_Stats_Store::upsert_keyword(
				Cresume_Stats_Store::TYPE_PLUGIN,
				Cresume_Stats_Store::KIND_TAG,
				$slug,
				'' !== $label ? $label : $slug
			);

			if ( $keyword_id ) {
				Cresume_Stats_Store::link_keyword( $keyword_id, $item_id );
			}
		}

		// Tags removed from the readme stop being followed; their history stays.
		foreach ( $current as $keyword_id ) {
			Cresume_Stats_Store::unlink_keyword( $keyword_id, $item_id );
		}
	}

	/**
	 * Downloads: the days missing since the last one stored, plus two to catch
	 * late corrections. The first time it is the full 729-day history.
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_downloads( $item, $day ) {
		$last  = Cresume_Stats_Store::last_download_day( (int) $item->id );
		$limit = Cresume_Stats_Fetcher::MAX_DOWNLOAD_DAYS;

		if ( '' !== $last ) {
			$gap   = (int) floor( ( strtotime( $day . ' 00:00:00 UTC' ) - strtotime( $last . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
			$limit = min( Cresume_Stats_Fetcher::MAX_DOWNLOAD_DAYS, max( 2, $gap + 2 ) );
		}

		$series = self::fetcher()->downloads( (int) $item->type, $item->slug, $limit );

		if ( is_wp_error( $series ) ) {
			return $series;
		}

		$bulk = count( $series ) > 10;

		if ( $bulk ) {
			Cresume_Stats_Store::begin();
		}

		foreach ( $series as $date => $downloads ) {
			Cresume_Stats_Store::upsert_downloads( (int) $item->id, $date, $downloads );
		}

		if ( $bulk ) {
			Cresume_Stats_Store::commit();
		}

		return true;
	}

	/**
	 * Version adoption (plugins only).
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_versions( $item, $day ) {
		$shares = self::fetcher()->versions( $item->slug );

		if ( is_wp_error( $shares ) ) {
			return $shares;
		}

		// Shares as fixed two-decimal strings: json_encode() prints floats with
		// `serialize_precision`, which some hosts set to 17 (55.539999999999999).
		foreach ( $shares as $version => $share ) {
			$shares[ $version ] = number_format( (float) $share, 2, '.', '' );
		}

		Cresume_Stats_Store::update_versions( (int) $item->id, $day, $shares ? (string) wp_json_encode( (object) $shares ) : '' );

		return true;
	}

	/**
	 * Language packs available.
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_packs( $item, $day ) {
		$packs = self::fetcher()->language_packs( (int) $item->type, $item->slug );

		if ( is_wp_error( $packs ) ) {
			return $packs;
		}

		Cresume_Stats_Store::update_lang_packs( (int) $item->id, $day, count( $packs ) );

		return true;
	}

	/**
	 * Locales in progress (weekly): 50 % or more and no pack yet.
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_partial( $item, $day ) {
		$packs = self::fetcher()->language_packs( (int) $item->type, $item->slug );

		if ( is_wp_error( $packs ) ) {
			return $packs;
		}

		$partial = self::fetcher()->partial_locales( (int) $item->type, $item->slug, $packs );

		if ( is_wp_error( $partial ) ) {
			return $partial;
		}

		Cresume_Stats_Store::update_lang_partial( (int) $item->id, $day, $partial );

		return true;
	}

	/**
	 * Latest reviews.
	 *
	 * @param object $item Item row.
	 * @param string $day  UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_reviews( $item, $day ) {
		$reviews = self::fetcher()->reviews( (int) $item->type, $item->slug );

		if ( is_wp_error( $reviews ) ) {
			return $reviews;
		}

		$row = Cresume_Stats_Store::daily_row( (int) $item->id, $day );
		$num = ( $row && null !== $row->num_ratings ) ? (int) $row->num_ratings : 0;

		// New reviews are found against the list stored until now, so this goes
		// before it is replaced.
		$old = json_decode( (string) $item->reviews, true );
		$old = is_array( $old ) ? $old : array();

		// A feed without reviews for an item that has ratings is the feed
		// failing: the stored list stays, or every review would look new the
		// next time it is read.
		if ( ! $reviews && $old && $num > 0 ) {
			return true;
		}

		Cresume_Stats_Events::reviews( $item, $old, $reviews, $day );

		Cresume_Stats_Store::update_reviews( (int) $item->id, (string) wp_json_encode( $reviews ), $num );

		return true;
	}

	/**
	 * Ranking of a search keyword or a tag page.
	 *
	 * @param int    $keyword_id Keyword id.
	 * @param string $day        UTC day (Y-m-d).
	 * @return true|WP_Error
	 */
	private static function unit_rank( $keyword_id, $day ) {
		$keyword = Cresume_Stats_Store::keyword( $keyword_id );

		if ( ! $keyword ) {
			return true;
		}

		$type   = (int) $keyword->type;
		$is_tag = Cresume_Stats_Store::KIND_TAG === (int) $keyword->kind;

		$listing = self::fetcher()->listing( $type, $is_tag ? 'tag' : 'search', $is_tag ? $keyword->term : $keyword->label );

		if ( is_wp_error( $listing ) ) {
			return $listing;
		}

		if ( ! isset( self::$own[ $type ] ) ) {
			self::$own[ $type ] = array();

			foreach ( Cresume_Stats_Store::tracked_items_of_type( $type ) as $item ) {
				self::$own[ $type ][ $item->slug ] = (int) $item->id;
			}
		}

		if ( ! isset( self::$rivals[ $type ] ) ) {
			self::$rivals[ $type ] = Cresume_Stats_Rivals::map( $type );
		}

		// One query gives the position of every tracked item of the author, and
		// of every competitor.
		$positions = array();
		$at        = array();

		foreach ( $listing['list'] as $index => $entry ) {
			if ( ! isset( $at[ $entry[0] ] ) ) {
				$at[ $entry[0] ] = $index + 1;
			}

			if ( isset( self::$own[ $type ][ $entry[0] ] ) ) {
				$positions[ self::$own[ $type ][ $entry[0] ] ] = $index + 1;
			}
		}

		// Items this keyword belongs to but that are not in the first 100. An
		// empty list says nothing about them (WordPress.org failing, or a search
		// without results): no position is stored for that day, so it is never
		// read as «left the first 100» and then as «came back». The same goes for
		// their competitors, which are kept apart from `positions`: every reader
		// of that column takes its items as the author's.
		$rivals = array();

		if ( $listing['list'] ) {
			foreach ( Cresume_Stats_Store::keyword_item_ids( $keyword_id ) as $item_id ) {
				if ( ! isset( $positions[ $item_id ] ) ) {
					$positions[ $item_id ] = 0;
				}

				if ( ! empty( self::$rivals[ $type ][ $item_id ] ) ) {
					foreach ( self::$rivals[ $type ][ $item_id ] as $rival_id => $slug ) {
						$rivals[ $rival_id ] = isset( $at[ $slug ] ) ? $at[ $slug ] : 0;
					}
				}
			}

			Cresume_Stats_Store::save_listing( $keyword_id, $day, (string) wp_json_encode( $listing['list'] ) );
		}

		// The top keeps its [slug, installs] shape: the day of the last update is
		// only for the whole list of the last reading.
		$top = array();

		foreach ( array_slice( $listing['list'], 0, $is_tag ? self::TOP_TAG : self::TOP_SEARCH ) as $entry ) {
			$top[] = array( $entry[0], $entry[1] );
		}

		// The entries around each own position, from the same 100 results.
		$neighbors = array();

		foreach ( $positions as $item_id => $position ) {
			$near = $position > 0 ? self::neighbors_of( $listing['list'], $position ) : array();

			if ( $near ) {
				$neighbors[ $item_id ] = $near;
			}
		}

		Cresume_Stats_Store::upsert_ranking(
			$keyword_id,
			$day,
			$listing['results'],
			(string) wp_json_encode( (object) $positions ),
			(string) wp_json_encode( $top ),
			$neighbors ? (string) wp_json_encode( (object) $neighbors ) : '',
			$rivals ? (string) wp_json_encode( (object) $rivals ) : ''
		);

		return true;
	}

	/**
	 * Up to NEIGHBORS entries above and below a position of a listing, as
	 * [position, slug, installs] in position order. Pure; public so that the
	 * test harness can call it.
	 *
	 * @param array $list     Listing: [[slug, installs], …], position = index + 1.
	 * @param int   $position Position of the own item (1 or more).
	 * @return array[]
	 */
	public static function neighbors_of( array $list, $position ) {
		$position = (int) $position;
		$near     = array();
		$last     = min( count( $list ), $position + self::NEIGHBORS );

		for ( $at = max( 1, $position - self::NEIGHBORS ); $at <= $last; $at++ ) {
			if ( $at !== $position && isset( $list[ $at - 1 ][0] ) ) {
				$near[] = array( $at, (string) $list[ $at - 1 ][0], isset( $list[ $at - 1 ][1] ) ? (int) $list[ $at - 1 ][1] : 0 );
			}
		}

		return $near;
	}

	/**
	 * Rank some keywords right now (new keywords, so their position shows
	 * without waiting for tomorrow). The caller bounds how many.
	 *
	 * @param int[] $keyword_ids Keyword ids.
	 */
	public static function rank_now( array $keyword_ids ) {
		if ( ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() ) {
			return;
		}

		self::$own    = array();
		self::$rivals = array();
		$day       = gmdate( 'Y-m-d' );

		foreach ( $keyword_ids as $keyword_id ) {
			self::unit_rank( (int) $keyword_id, $day );
		}

		Cresume_Stats_Store::touch();
	}

	/**
	 * Close the day: thin old top lists, forget old events and invalidate
	 * cached reads.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return true
	 */
	private static function unit_close( $day ) {
		$today = strtotime( $day . ' 00:00:00 UTC' );

		Cresume_Stats_Store::thin_search_tops( gmdate( 'Y-m-d', $today - self::THIN_AFTER_DAYS * DAY_IN_SECONDS ) );
		Cresume_Stats_Store::delete_events_before( gmdate( 'Y-m-d', $today - Cresume_Stats_Events::KEEP_DAYS * DAY_IN_SECONDS ) );
		Cresume_Stats_Store::touch();

		return true;
	}

	/*
	 * Status.
	 */

	/**
	 * Summary of the current or last run for the Stats screen and WP-CLI.
	 *
	 * @return array
	 */
	public static function status() {
		$run = self::get_run();

		if ( ! $run ) {
			return array(
				'running'      => false,
				'day'          => '',
				'phase'        => '',
				'phase_label'  => '',
				'phase_total'  => 0,
				'phase_done'   => 0,
				'done'         => 0,
				'failed_count' => 0,
				'failed'       => array(),
				'started'      => 0,
				'finished'     => 0,
				'totals'       => array(),
			);
		}

		$remaining = count( array_unique( $run['queue'] ) );

		return array(
			'running'      => 'done' !== $run['phase'],
			'day'          => $run['day'],
			'phase'        => $run['phase'],
			'phase_label'  => self::phase_label( $run['phase'] ),
			'phase_total'  => (int) $run['phase_total'],
			'phase_done'   => max( 0, (int) $run['phase_total'] - $remaining ),
			'done'         => (int) $run['done'],
			'failed_count' => (int) $run['failed_count'],
			'failed'       => (array) $run['failed'],
			'started'      => (int) $run['started'],
			'finished'     => (int) $run['finished'],
			'totals'       => (array) $run['totals'],
		);
	}

	/**
	 * Human label of a phase.
	 *
	 * @param string $phase Phase key.
	 * @return string
	 */
	public static function phase_label( $phase ) {
		$labels = array(
			'catalog'     => __( 'Reading your plugins and themes', 'contributor-resume' ),
			'items'       => __( 'Downloads, versions, translations and reviews', 'contributor-resume' ),
			'rivals'      => __( 'Reading your competitors', 'contributor-resume' ),
			'rival_items' => __( 'Downloads and versions of your competitors', 'contributor-resume' ),
			'rankings'    => __( 'Search positions and tags', 'contributor-resume' ),
			'close'       => __( 'Finishing', 'contributor-resume' ),
			'done'        => __( 'Done', 'contributor-resume' ),
		);

		return isset( $labels[ $phase ] ) ? $labels[ $phase ] : '';
	}

	/*
	 * Internals.
	 */

	/**
	 * Shared API client.
	 *
	 * @return Cresume_Stats_Fetcher
	 */
	private static function fetcher() {
		if ( null === self::$fetcher ) {
			self::$fetcher = new Cresume_Stats_Fetcher();
		}

		return self::$fetcher;
	}

	/**
	 * Take the lock for another worker of the module (the quick look).
	 *
	 * @return bool
	 */
	public static function acquire_lock() {
		return self::lock();
	}

	/**
	 * Release the lock taken with acquire_lock().
	 */
	public static function release_lock() {
		self::unlock();
	}

	/**
	 * Take the lock, or take over one whose worker died (Cresume_Stats_Lock).
	 *
	 * @return bool
	 */
	private static function lock() {
		self::$lock_token = Cresume_Stats_Lock::acquire( self::LOCK_OPTION, self::LOCK_TTL );

		return false !== self::$lock_token;
	}

	/**
	 * Release the lock, if it is still this worker's.
	 */
	private static function unlock() {
		Cresume_Stats_Lock::release( self::LOCK_OPTION, self::$lock_token );
		self::$lock_token = false;
	}
}
