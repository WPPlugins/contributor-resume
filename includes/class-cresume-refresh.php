<?php
/**
 * Background refresh queue.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queues and processes data refresh jobs in the background.
 *
 * Frontend renders never fetch over HTTP: they serve cached data (fresh or
 * stale) and enqueue here. Jobs run in small batches on chained single cron
 * events. Each job tracks attempts: after MAX_ATTEMPTS failures it is dropped
 * (the source layer caches the negative), so a dead URL can never produce an
 * infinite retry loop or an eternal "pending" placeholder.
 *
 * Job shape (whitelisted, never serialized callables):
 *   array( 'source' => 'profile', 'args' => array( 'username' => ... ), 'attempts' => 0 )
 */
class Cresume_Refresh {

	/**
	 * Option holding the pending jobs.
	 *
	 * @var string
	 */
	const QUEUE_OPTION = 'cresume_refresh_queue';

	/**
	 * Cron hook for the batch worker.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'cresume_refresh_tick';

	/**
	 * Jobs processed per tick.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 3;

	/**
	 * Seconds between chained ticks.
	 *
	 * @var int
	 */
	const TICK_INTERVAL = 30;

	/**
	 * Max fetch attempts before a job is dropped for good.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Hash of the job running right now ('' when none).
	 *
	 * @var string
	 */
	private static $running = '';

	/**
	 * Whether the running job asked to run again (a source that works in
	 * steps, like the Polyglots backfill).
	 *
	 * @var bool
	 */
	private static $again = false;

	/**
	 * Register hooks. Call once from the main plugin class.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'tick' ) );
	}

	/**
	 * Enqueue a source refresh job (deduplicated).
	 *
	 * @param string $source_id Source ID (must exist in Cresume_Snapshot::sources()).
	 * @param array  $args      Source arguments (e.g. username).
	 */
	public static function enqueue( $source_id, $args = array() ) {
		$job = array(
			'source' => sanitize_key( $source_id ),
			'args'   => array_map( 'sanitize_text_field', (array) $args ),
		);

		$queue = get_option( self::QUEUE_OPTION, array() );
		$hash  = md5( wp_json_encode( $job ) );

		// The job that is running queues itself again: it stays after this run.
		if ( '' !== self::$running && self::$running === $hash ) {
			self::$again = true;
			return;
		}

		if ( ! isset( $queue[ $hash ] ) ) {
			$job['attempts']  = 0;
			$queue[ $hash ]   = $job;

			// Runaway guard.
			if ( count( $queue ) > 100 ) {
				$queue = array_slice( $queue, -100, null, true );
			}

			update_option( self::QUEUE_OPTION, $queue, false );
		}

		self::ensure_scheduled();
	}

	/**
	 * Schedule the next tick if none is pending.
	 *
	 * @param int $delay Seconds from now.
	 */
	private static function ensure_scheduled( $delay = 5 ) {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
		}
	}

	/**
	 * Ask WP to spawn cron now (after a warm-up enqueue).
	 */
	public static function kick() {
		self::ensure_scheduled();

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Process a batch of jobs (cron context: network allowed).
	 */
	public static function tick() {
		$queue = get_option( self::QUEUE_OPTION, array() );

		if ( empty( $queue ) ) {
			return;
		}

		$batch = array_slice( $queue, 0, self::BATCH_SIZE, true );

		Cresume_API_Client::set_force_refresh( true );

		foreach ( $batch as $hash => $job ) {
			$ok = self::run_one( $hash, $job );

			// Read the queue again: jobs queued while this one ran stay (until
			// 1.7.0 the queue read before the batch was written back over them).
			$queue = get_option( self::QUEUE_OPTION, array() );

			unset( $queue[ $hash ] );

			if ( $ok ) {
				if ( self::$again ) {
					// At the end, so the other jobs are not kept waiting.
					$job['attempts'] = 0;
					$queue[ $hash ]  = $job;
				}
			} else {
				$job['attempts'] = isset( $job['attempts'] ) ? $job['attempts'] + 1 : 1;

				// After MAX_ATTEMPTS it is dropped for good; the source layer
				// has cached the negative.
				if ( $job['attempts'] < self::MAX_ATTEMPTS ) {
					$queue[ $hash ] = $job;
				}
			}

			update_option( self::QUEUE_OPTION, $queue, false );
		}

		Cresume_API_Client::set_force_refresh( false );

		if ( ! empty( $queue ) ) {
			self::ensure_scheduled( self::TICK_INTERVAL );
		}
	}

	/**
	 * Run every pending job right now, synchronously (WP-CLI / probe drain).
	 *
	 * @param callable|null $progress Optional callback( $job ) before each job.
	 * @return int Jobs processed.
	 */
	public static function drain( $progress = null ) {
		$processed = 0;

		Cresume_API_Client::set_force_refresh( true );

		for ( $rounds = 0; $rounds < 10; $rounds++ ) {
			$queue = get_option( self::QUEUE_OPTION, array() );

			if ( empty( $queue ) ) {
				break;
			}

			foreach ( $queue as $hash => $job ) {
				if ( is_callable( $progress ) ) {
					call_user_func( $progress, $job );
				}

				self::run_one( $hash, $job );
				$processed++;

				$current = get_option( self::QUEUE_OPTION, array() );
				unset( $current[ $hash ] );

				if ( self::$again ) {
					$job['attempts']  = 0;
					$current[ $hash ] = $job;
				}

				update_option( self::QUEUE_OPTION, $current, false );
			}
		}

		Cresume_API_Client::set_force_refresh( false );

		return $processed;
	}

	/**
	 * Run one job, noting whether it queues itself again.
	 *
	 * @param string $hash Job hash.
	 * @param array  $job  Job.
	 * @return bool Whether the refresh succeeded.
	 */
	private static function run_one( $hash, $job ) {
		self::$running = (string) $hash;
		self::$again   = false;

		$ok = self::run_job( $job );

		self::$running = '';

		return $ok;
	}

	/**
	 * Execute a single job against the sources map.
	 *
	 * @param array $job Job definition.
	 * @return bool Whether the refresh succeeded (false requeues up to MAX_ATTEMPTS).
	 */
	private static function run_job( $job ) {
		if ( empty( $job['source'] ) ) {
			return true; // Malformed: drop silently.
		}

		$source = Cresume_Snapshot::source( $job['source'] );

		if ( ! $source ) {
			return true; // Unknown source: drop.
		}

		$args   = isset( $job['args'] ) ? (array) $job['args'] : array();
		$result = $source->refresh( $args );

		return ! is_wp_error( $result );
	}

	/**
	 * Enqueue the full warm-up set for the configured usernames.
	 *
	 * @param string $wporg  WordPress.org username.
	 * @param string $github GitHub username (optional).
	 */
	public static function warm_up( $wporg, $github = '' ) {
		$wporg = sanitize_user( $wporg );

		if ( $wporg ) {
			foreach ( Cresume_Snapshot::sources() as $id => $source ) {
				// GitHub has its own username; Polyglots only feeds the year in review.
				if ( 'github' === $id || 'polyglots' === $id ) {
					continue;
				}
				self::enqueue( $id, array( 'username' => $wporg ) );
			}
		}

		$github = sanitize_user( $github );

		if ( $github && Cresume_Snapshot::source( 'github' ) ) {
			self::enqueue( 'github', array( 'username' => $github ) );
		}
	}

	/**
	 * Number of jobs currently queued.
	 *
	 * @return int
	 */
	public static function pending_count() {
		return count( get_option( self::QUEUE_OPTION, array() ) );
	}
}
