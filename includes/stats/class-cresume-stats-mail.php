<?php
/**
 * Stats module: the evolution emails (choices, registry, schedule and sending).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional emails with how the stats evolve. Off by default and personal: each
 * administrator, on each site, chooses for each of three schedules (daily,
 * weekly, monthly) whether it is off, a summary or alerts only, and what the
 * emails cover. They go to the address of the account, and only to it.
 *
 * What an email says comes from the events the collection stores
 * (Cresume_Stats_Events), read with a cursor per schedule: an event is told
 * once. A user gets one email a day at most, so schedules that fall together
 * share it. «Alerts only» sends nothing when nothing happened.
 *
 * The sending lives in its own cron event, not in the collector: the collector
 * runs with its lock taken and before it saves its state, so a send that dies
 * would leave the collection in its last phase and the next tick would repeat
 * the email. The collector only asks for the event when it finishes, and the
 * hourly heartbeat puts it back if it was lost (WP-Cron saves the whole cron
 * array from a stale copy now and then, see Cresume_Stats_Collector).
 *
 * The registry of each user is written BEFORE the email goes out: an email is
 * attempted once, and a failure is recorded and not retried that day. The
 * cursors move only when WordPress accepted the email, so what was not told
 * goes in the next one. Nothing of an email is stored.
 *
 * Both lists are user options with the prefix of the site (update_user_option(),
 * wp-includes/user.php:816-817), so a network keeps them per site. A user who
 * leaves the site keeps the option, which is why the capability is checked on
 * every pass.
 */
class Cresume_Stats_Mail {

	/**
	 * User option with the choices (prefixed with the site by update_user_option()).
	 * With the three schedules off it does not exist: finding who gets emails is
	 * finding who has it.
	 *
	 * @var string
	 */
	const META = 'cresume_stats_mail';

	/**
	 * User option with the registry: what was sent and told, and the last error.
	 *
	 * @var string
	 */
	const SENT_META = 'cresume_stats_mail_sent';

	/**
	 * Cron event that sends the emails.
	 *
	 * @var string
	 */
	const HOOK = 'cresume_stats_mail';

	/**
	 * Option with the last UTC day every recipient was served, and the lock.
	 *
	 * @var string
	 */
	const DAY_OPTION  = 'cresume_stats_mail_day';
	const LOCK_OPTION = 'cresume_stats_mail_lock';

	/**
	 * Schedules, from the shortest window to the longest, and what each can be.
	 *
	 * @var string[]
	 */
	const SCHEDULES = array( 'daily', 'weekly', 'monthly' );
	const MODES     = array( 'off', 'summary', 'alerts' );

	/**
	 * Places a position must move to be told as a jump.
	 *
	 * @var int[]
	 */
	const JUMPS = array( 3, 5, 10 );

	/**
	 * Topics of the emails before 1.6.0. Choices saved then have no `seen`
	 * list, and a topic that is not in this one is new to them (see sanitize()).
	 *
	 * @var string[]
	 */
	const LEGACY_TOPICS = array( 'downloads', 'installs', 'searches', 'tags', 'reviews', 'rating', 'support', 'compatibility' );

	/**
	 * Which overtakes an email tells (1.6.0): for a plugin or theme with
	 * competitors, none of the neighbours' (its competitors' are told in the
	 * Competitors group), or all of them as before.
	 *
	 * @var string[]
	 */
	const OVERTAKES = array( 'rivals', 'all' );

	/**
	 * Days of events a schedule can tell (the daily one covers days the
	 * collection skipped, the monthly one a month).
	 *
	 * @var int[]
	 */
	const WINDOWS = array(
		'daily'   => 7,
		'weekly'  => 7,
		'monthly' => 30,
	);

	/**
	 * Plugins and themes a user can pick, events read per schedule at most,
	 * and seconds a lock survives a worker that died without releasing it.
	 */
	const MAX_PICKED = 100;
	const MAX_EVENTS = 2000;
	const LOCK_TTL   = 300;

	/**
	 * Seconds of work per pass of dispatch(), and hours after which a collection
	 * that has not finished is told about anyway («some data is missing»).
	 */
	const BUDGET     = 20;
	const LATE_HOURS = 6;

	/**
	 * Seconds between two test emails of a user.
	 *
	 * @var int
	 */
	const TEST_WAIT = 60;

	/**
	 * Longest error message kept, in characters.
	 *
	 * @var int
	 */
	const ERROR_MAX = 300;

	/**
	 * Token of the lock this request holds (Cresume_Stats_Lock).
	 *
	 * @var string|false
	 */
	private static $lock_token = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'dispatch' ) );
	}

	/*
	 * Choices.
	 */

	/**
	 * Defaults, resolved on every read and never stored on their own.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'daily'   => 'off',
			'weekly'  => 'off',
			'monthly' => 'off',
			'topics'    => Cresume_Stats_Events::TOPICS,
			'seen'      => Cresume_Stats_Events::TOPICS,
			'scope'     => 'all',
			'picked'    => array(),
			'jump'      => 5,
			'overtakes' => 'rivals',
		);
	}

	/**
	 * Choices of a user on this site.
	 *
	 * @param int $user_id User id (0 = current user).
	 * @return array
	 */
	public static function prefs( $user_id = 0 ) {
		$saved = get_user_option( self::META, $user_id ? (int) $user_id : get_current_user_id() );

		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Keep only allowed values. What is not sent takes its default (the form
	 * always sends everything, and a list that arrives empty stays empty).
	 *
	 * @param mixed $raw Choices as posted or stored.
	 * @return array
	 */
	public static function sanitize( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = self::defaults();

		foreach ( self::SCHEDULES as $schedule ) {
			$mode = ( isset( $raw[ $schedule ] ) && is_string( $raw[ $schedule ] ) ) ? $raw[ $schedule ] : '';

			$out[ $schedule ] = in_array( $mode, self::MODES, true ) ? $mode : 'off';
		}

		// A topic the choices did not know when they were saved comes on: a new
		// topic would otherwise stay off for whoever saved before it existed.
		// `seen` is the list of topics the form showed (the form sends it), and
		// choices saved before 1.6.0 knew LEGACY_TOPICS.
		if ( array_key_exists( 'topics', $raw ) ) {
			$given = is_array( $raw['topics'] ) ? array_map( 'strval', array_filter( $raw['topics'], 'is_scalar' ) ) : array();
			$seen  = ( isset( $raw['seen'] ) && is_array( $raw['seen'] ) ) ? array_intersect( Cresume_Stats_Events::TOPICS, array_map( 'strval', array_filter( $raw['seen'], 'is_scalar' ) ) ) : array();

			// Nothing known (no list, an empty one or only made-up topics) is a
			// form or a choice from before 1.6.0, not «every topic is new».
			$seen          = $seen ? $seen : self::LEGACY_TOPICS;
			$fresh         = array_diff( Cresume_Stats_Events::TOPICS, $seen );
			$out['topics'] = array_values( array_intersect( Cresume_Stats_Events::TOPICS, array_merge( $given, $fresh ) ) );
		}

		if ( isset( $raw['overtakes'] ) && is_string( $raw['overtakes'] ) && in_array( $raw['overtakes'], self::OVERTAKES, true ) ) {
			$out['overtakes'] = $raw['overtakes'];
		}

		// Only the exact figures offered: «5abc» or «-1» are not 5 or 1.
		if ( isset( $raw['jump'] ) && is_scalar( $raw['jump'] ) && in_array( (string) $raw['jump'], array_map( 'strval', self::JUMPS ), true ) ) {
			$out['jump'] = (int) $raw['jump'];
		}

		$picked = array();

		if ( isset( $raw['picked'] ) && is_array( $raw['picked'] ) && $raw['picked'] ) {
			$tracked = array();

			foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
				$tracked[ (int) $item->id ] = true;
			}

			foreach ( $raw['picked'] as $id ) {
				$id = self::id( $id );

				if ( isset( $tracked[ $id ] ) ) {
					$picked[ $id ] = $id;
				}
			}
		}

		$out['picked'] = array_values( array_slice( $picked, 0, self::MAX_PICKED ) );

		// «Only the ones I pick» with none picked would send nothing: it is «all».
		$out['scope'] = ( isset( $raw['scope'] ) && 'picked' === $raw['scope'] && $out['picked'] ) ? 'picked' : 'all';

		return $out;
	}

	/**
	 * A positive id as posted, or 0. Validated, not coerced: absint() would turn
	 * a forged «-5» into the id of a real item (see Cresume_Stats_Widget::id()).
	 *
	 * @param mixed $value Posted value.
	 * @return int
	 */
	private static function id( $value ) {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return ( is_string( $value ) && ctype_digit( $value ) ) ? (int) $value : 0;
	}

	/**
	 * Whether some schedule is on.
	 *
	 * @param array $prefs Choices.
	 * @return bool
	 */
	public static function any_on( array $prefs ) {
		foreach ( self::SCHEDULES as $schedule ) {
			if ( isset( $prefs[ $schedule ] ) && 'off' !== $prefs[ $schedule ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Save the choices of a user on this site. With everything off the option
	 * and the registry are deleted. A schedule that is turned on (or that has no
	 * registry) starts counting now: its first email is for the next period and
	 * does not carry events that were already there.
	 *
	 * @param int   $user_id User id.
	 * @param array $prefs   Choices (sanitized here as well).
	 * @return array The choices stored.
	 */
	public static function save( $user_id, array $prefs ) {
		$user_id = (int) $user_id;
		$prefs   = self::sanitize( $prefs );
		$before  = self::prefs( $user_id );

		if ( ! self::any_on( $prefs ) ) {
			delete_user_option( $user_id, self::META );
			delete_user_option( $user_id, self::SENT_META );

			return $prefs;
		}

		update_user_option( $user_id, self::META, $prefs );

		$log = self::log( $user_id );
		$max = Cresume_Stats_Store::max_event_id();

		foreach ( self::SCHEDULES as $schedule ) {
			if ( 'off' === $prefs[ $schedule ] ) {
				unset( $log['period'][ $schedule ], $log['cursor'][ $schedule ] );
			} elseif ( 'off' === $before[ $schedule ] || ! isset( $log['period'][ $schedule ] ) ) {
				$log['period'][ $schedule ] = self::period_key( $schedule );
				$log['cursor'][ $schedule ] = $max;
			}
		}

		self::save_log( $user_id, $log );

		return $prefs;
	}

	/*
	 * Registry.
	 */

	/**
	 * Key of the period a moment falls in, in UTC: the day, the ISO week or the
	 * month. A schedule is due when today's key is not the one it last served.
	 *
	 * @param string   $schedule daily, weekly or monthly.
	 * @param int|null $time     Timestamp (now by default).
	 * @return string
	 */
	public static function period_key( $schedule, $time = null ) {
		$time = null === $time ? time() : (int) $time;

		if ( 'weekly' === $schedule ) {
			return gmdate( 'o-\WW', $time );
		}

		return gmdate( 'monthly' === $schedule ? 'Y-m' : 'Y-m-d', $time );
	}

	/**
	 * Whether a stored period key has the shape of its schedule.
	 *
	 * @param string $schedule daily, weekly or monthly.
	 * @param mixed  $key      Stored value.
	 * @return bool
	 */
	private static function valid_period( $schedule, $key ) {
		$patterns = array(
			'daily'   => '/^\d{4}-\d{2}-\d{2}$/',
			'weekly'  => '/^\d{4}-W\d{2}$/',
			'monthly' => '/^\d{4}-\d{2}$/',
		);

		return is_string( $key ) && isset( $patterns[ $schedule ] ) && 1 === preg_match( $patterns[ $schedule ], $key );
	}

	/**
	 * Registry of a user on this site, with every value checked: period, cursor
	 * per schedule; day, last, error, error_time, test.
	 *
	 * @param int $user_id User id.
	 * @return array
	 */
	private static function log( $user_id ) {
		$raw = get_user_option( self::SENT_META, (int) $user_id );
		$raw = is_array( $raw ) ? $raw : array();
		$log = array(
			'period'     => array(),
			'cursor'     => array(),
			'day'        => '',
			'last'       => 0,
			'error'      => '',
			'error_time' => 0,
			'test'       => 0,
		);

		foreach ( self::SCHEDULES as $schedule ) {
			if ( isset( $raw['period'] ) && is_array( $raw['period'] ) && isset( $raw['period'][ $schedule ] ) && self::valid_period( $schedule, $raw['period'][ $schedule ] ) ) {
				$log['period'][ $schedule ] = $raw['period'][ $schedule ];
			}

			if ( isset( $raw['cursor'] ) && is_array( $raw['cursor'] ) && isset( $raw['cursor'][ $schedule ] ) && is_numeric( $raw['cursor'][ $schedule ] ) ) {
				$log['cursor'][ $schedule ] = max( 0, (int) $raw['cursor'][ $schedule ] );
			}
		}

		if ( isset( $raw['day'] ) && is_string( $raw['day'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw['day'] ) ) {
			$log['day'] = $raw['day'];
		}

		foreach ( array( 'last', 'error_time', 'test' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$log[ $key ] = max( 0, (int) $raw[ $key ] );
			}
		}

		if ( isset( $raw['error'] ) && is_string( $raw['error'] ) ) {
			$log['error'] = $raw['error'];
		}

		return $log;
	}

	/**
	 * Store the registry of a user.
	 *
	 * @param int   $user_id User id.
	 * @param array $log     Registry (see log()).
	 */
	private static function save_log( $user_id, array $log ) {
		$log['error'] = mb_substr( wp_strip_all_tags( (string) $log['error'] ), 0, self::ERROR_MAX );

		update_user_option( (int) $user_id, self::SENT_META, $log );
	}

	/**
	 * What the screen says about the emails of a user: where they go, the last
	 * one sent and the last failure. A failure that has a success after it is
	 * not shown: it is no longer the state of things.
	 *
	 * @param int $user_id User id.
	 * @return array email, last (timestamp or 0), error (text, may be empty even
	 *               when there is one), error_time (timestamp, 0 when none).
	 */
	public static function status( $user_id ) {
		$user  = get_userdata( (int) $user_id );
		$log   = self::log( $user_id );
		$stale = $log['error_time'] < $log['last'];

		return array(
			'email'      => ( $user && is_email( $user->user_email ) ) ? (string) $user->user_email : '',
			'last'       => $log['last'],
			'error'      => $stale ? '' : $log['error'],
			'error_time' => $stale ? 0 : $log['error_time'],
		);
	}

	/*
	 * Schedule.
	 */

	/**
	 * Ask for the sending event (keeps an earlier one if already scheduled).
	 *
	 * @param int $delay Seconds from now.
	 */
	public static function schedule( $delay ) {
		$when = time() + max( 0, (int) $delay );
		$next = wp_next_scheduled( self::HOOK );

		if ( $next && $next <= $when ) {
			return;
		}

		if ( $next ) {
			wp_unschedule_event( $next, self::HOOK );
		}

		wp_schedule_single_event( $when, self::HOOK );
	}

	/**
	 * Hourly, from the heartbeat of the collector: put the sending event back if
	 * it was lost, and fire it when today's collection is over (or has taken
	 * more than LATE_HOURS, so the email says data is missing instead of never
	 * coming).
	 */
	public static function heartbeat() {
		if ( self::ready() ) {
			self::schedule( 0 );
		}
	}

	/**
	 * Whether today's emails can go: not served yet, and today's collection is
	 * finished or has been running for too long.
	 *
	 * @return bool
	 */
	private static function ready() {
		$today = gmdate( 'Y-m-d' );

		if ( (string) get_option( self::DAY_OPTION, '' ) === $today ) {
			return false;
		}

		$run = Cresume_Stats_Collector::get_run();

		if ( ! $run || $run['day'] !== $today ) {
			return false;
		}

		return 'done' === $run['phase'] || ( time() - (int) $run['started'] ) > self::LATE_HOURS * HOUR_IN_SECONDS;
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

	/**
	 * The sending event: serve every recipient whose turn it is. If the budget
	 * runs out it asks to be run again in a minute without marking the day, and
	 * the ones already served are skipped (they have today in their registry).
	 */
	public static function dispatch() {
		if ( ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() || ! self::lock() ) {
			return;
		}

		try {
			if ( ! self::ready() ) {
				return;
			}

			$deadline = microtime( true ) + self::BUDGET;
			$context  = self::context( false );

			foreach ( self::recipients() as $user_id ) {
				if ( microtime( true ) > $deadline ) {
					self::schedule( MINUTE_IN_SECONDS );

					return;
				}

				try {
					self::send_to( $user_id, $context );
				} catch ( \Throwable $e ) {
					// One recipient failing does not stop the others, and it is not
					// tried again today.
					self::fail( $user_id, $e->getMessage() );
				}
			}

			update_option( self::DAY_OPTION, $context['day'], false );
		} finally {
			self::unlock();
		}
	}

	/**
	 * Users with the option of this site. A super administrator may not be a
	 * member of the site, so the query does not ask for a role on it.
	 *
	 * @return int[]
	 */
	private static function recipients() {
		global $wpdb;

		$ids = get_users(
			array(
				'blog_id'  => 0,
				'meta_key' => $wpdb->get_blog_prefix() . self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The option is how a subscriber is found; the query runs once a day from cron.
				'fields'   => 'ID',
				'orderby'  => 'ID',
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * What the emails say about the collection: the day, whether today's
	 * finished and how many requests failed.
	 *
	 * @param bool $test Whether it is a test email.
	 * @return array day, complete, failed, test.
	 */
	private static function context( $test ) {
		$today = gmdate( 'Y-m-d' );
		$run   = Cresume_Stats_Collector::get_run();
		$mine  = $run && $run['day'] === $today;

		return array(
			'day'      => $today,
			'complete' => $mine && 'done' === $run['phase'],
			'failed'   => $mine ? (int) $run['failed_count'] : 0,
			'test'     => (bool) $test,
		);
	}

	/**
	 * Ids of the tracked plugins and themes a user wants emails about.
	 *
	 * @param array $prefs Choices.
	 * @return array id => true.
	 */
	private static function scope( array $prefs ) {
		$picked = ( 'picked' === $prefs['scope'] && $prefs['picked'] ) ? array_flip( array_map( 'intval', $prefs['picked'] ) ) : null;
		$scope  = array();

		foreach ( Cresume_Stats_Store::tracked_items() as $item ) {
			if ( null === $picked || isset( $picked[ (int) $item->id ] ) ) {
				$scope[ (int) $item->id ] = true;
			}
		}

		return $scope;
	}

	/**
	 * Own items whose overtakes a user does not want told: the ones with
	 * competitors, unless the user asked for every overtake.
	 *
	 * @param array $prefs Choices.
	 * @return array id => true.
	 */
	private static function quiet( array $prefs ) {
		if ( 'all' === $prefs['overtakes'] ) {
			return array();
		}

		return array_fill_keys( Cresume_Stats_Rivals::item_ids_with_rivals(), true );
	}

	/**
	 * The events a user chose to hear about: their topics, their plugins and
	 * themes, a jump of their size for the positions that move by places, and
	 * no overtakes of the items in $quiet.
	 *
	 * @param array[] $events Events (Cresume_Stats_Store::events_after()).
	 * @param array   $prefs  Choices.
	 * @param array   $scope  Ids in scope (see scope()).
	 * @param array   $quiet  Ids whose overtakes are left out (see quiet()).
	 * @return array[]
	 */
	private static function filter( array $events, array $prefs, array $scope, array $quiet = array() ) {
		$out = array();

		foreach ( $events as $event ) {
			if ( ! in_array( $event['topic'], $prefs['topics'], true ) || ! isset( $scope[ $event['item_id'] ] ) ) {
				continue;
			}

			if ( isset( $quiet[ $event['item_id'] ] ) && in_array( $event['code'], array( 'overtaken', 'overtook' ), true ) ) {
				continue;
			}

			if ( in_array( $event['topic'], array( 'searches', 'tags' ), true ) && in_array( $event['code'], array( 'up', 'down' ), true ) ) {
				$data = $event['data'];

				if ( ! isset( $data['from'], $data['to'] ) || abs( (int) $data['to'] - (int) $data['from'] ) < $prefs['jump'] ) {
					continue;
				}
			}

			$out[] = $event;
		}

		return $out;
	}

	/*
	 * Sending.
	 */

	/**
	 * Serve one recipient, if it is their turn.
	 *
	 * @param int   $user_id User id.
	 * @param array $context See context().
	 */
	private static function send_to( $user_id, array $context ) {
		$user = get_userdata( (int) $user_id );

		// The option can outlive the capability (a role change, a user who left
		// the site): it is checked on every pass, not only when it is saved.
		if ( ! $user || ! user_can( $user, 'manage_options' ) || ! is_email( $user->user_email ) ) {
			return;
		}

		$prefs = self::prefs( $user_id );

		if ( ! self::any_on( $prefs ) ) {
			return;
		}

		$today = $context['day'];
		$log   = self::log( $user_id );
		$max   = Cresume_Stats_Store::max_event_id();
		$dirty = false;

		// A schedule without registry starts counting now.
		foreach ( self::SCHEDULES as $schedule ) {
			if ( 'off' !== $prefs[ $schedule ] && ! isset( $log['period'][ $schedule ] ) ) {
				$log['period'][ $schedule ] = self::period_key( $schedule );
				$log['cursor'][ $schedule ] = $max;
				$dirty                      = true;
			}
		}

		$due = array();

		foreach ( array( 'monthly', 'weekly', 'daily' ) as $schedule ) {
			if ( 'off' !== $prefs[ $schedule ] && self::period_key( $schedule ) !== $log['period'][ $schedule ] ) {
				$due[ $schedule ] = $prefs[ $schedule ];
			}
		}

		// One email a day at most.
		if ( $log['day'] === $today || ! $due ) {
			if ( $dirty ) {
				self::save_log( $user_id, $log );
			}

			return;
		}

		$scope   = self::scope( $prefs );
		$quiet   = self::quiet( $prefs );
		$payload = array();
		$cursors = array();
		$seen    = array();

		foreach ( array( 'monthly', 'weekly', 'daily' ) as $schedule ) {
			if ( ! isset( $due[ $schedule ] ) ) {
				continue;
			}

			// A cursor beyond the last event means the history was deleted.
			$cursor = isset( $log['cursor'][ $schedule ] ) ? $log['cursor'][ $schedule ] : 0;
			$cursor = $cursor > $max ? 0 : $cursor;
			$fetch  = Cresume_Stats_Store::events_after( $cursor, gmdate( 'Y-m-d', time() - self::WINDOWS[ $schedule ] * DAY_IN_SECONDS ), self::MAX_EVENTS );
			$last   = $fetch ? (int) $fetch[ count( $fetch ) - 1 ]['id'] : $cursor;

			$cursors[ $schedule ] = max( $cursor, $last );

			// The events go once, with the longest window that includes them.
			$own = array();

			foreach ( self::filter( $fetch, $prefs, $scope, $quiet ) as $event ) {
				if ( ! isset( $seen[ $event['id'] ] ) ) {
					$seen[ $event['id'] ] = true;
					$own[]                = $event;
				}
			}

			$payload[ $schedule ] = array(
				'mode'   => $due[ $schedule ],
				'events' => $own,
			);
		}

		// Restored only when it switched: switch_to_locale() does not stack the
		// locale that is already the current one.
		$switched = switch_to_user_locale( $user_id );

		try {
			$message = Cresume_Stats_Mail_Message::build( $user_id, $prefs, $payload, $context );

			// The registry goes down before the email goes out: it is tried once.
			foreach ( $due as $schedule => $mode ) {
				$log['period'][ $schedule ] = self::period_key( $schedule );
			}

			$log['day'] = $today;

			// Nothing to say: the events seen are used up and the period is served.
			if ( ! $message ) {
				$log['cursor'] = array_merge( $log['cursor'], $cursors );
				self::save_log( $user_id, $log );

				return;
			}

			self::save_log( $user_id, $log );

			$result = self::deliver( $user, $message );

			if ( $result['ok'] ) {
				$log['cursor'] = array_merge( $log['cursor'], $cursors );
				$log['last']   = time();
			} else {
				$log['error']      = $result['error'];
				$log['error_time'] = time();
			}

			self::save_log( $user_id, $log );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Record that serving a user failed before the email could go (a bug, not a
	 * mail problem), and that it is not tried again today.
	 *
	 * @param int    $user_id User id.
	 * @param string $error   What happened.
	 */
	private static function fail( $user_id, $error ) {
		$log               = self::log( $user_id );
		$log['day']        = gmdate( 'Y-m-d' );
		$log['error']      = $error;
		$log['error_time'] = time();

		self::save_log( $user_id, $log );
	}

	/**
	 * Send one email: HTML with its text part. The text goes in `AltBody` and
	 * the reason of a failure is taken from `wp_mail_failed`; both hooks live
	 * only for this call, so the emails of other plugins are left alone.
	 *
	 * @param WP_User $user    Recipient.
	 * @param array   $message subject, html, text.
	 * @return array ok (bool), error (string, empty when WordPress said nothing).
	 */
	private static function deliver( $user, array $message ) {
		$error = '';
		$text  = $message['text'];

		$alt = static function ( $phpmailer ) use ( $text ) {
			$phpmailer->AltBody = $text;
		};

		$failed = static function ( $wp_error ) use ( &$error ) {
			if ( is_wp_error( $wp_error ) ) {
				$error = $wp_error->get_error_message();
			}
		};

		add_action( 'phpmailer_init', $alt );
		add_action( 'wp_mail_failed', $failed );

		try {
			$sent = wp_mail( $user->user_email, $message['subject'], $message['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
		} finally {
			remove_action( 'phpmailer_init', $alt );
			remove_action( 'wp_mail_failed', $failed );
		}

		return array(
			'ok'    => (bool) $sent,
			'error' => (string) $error,
		);
	}

	/**
	 * A test email with the real data: the weekly summary and the events of 7
	 * days, with the choices saved by the user. It changes no period and no
	 * cursor. The failure is recorded like any other, because finding out why
	 * emails do not arrive is what it is for.
	 *
	 * @param int $user_id User id.
	 * @return true|WP_Error
	 */
	public static function send_test( $user_id ) {
		$user_id = (int) $user_id;
		$user    = get_userdata( $user_id );

		if ( ! $user || ! user_can( $user, 'manage_options' ) || ! is_email( $user->user_email ) ) {
			return new WP_Error( 'cresume_mail_denied', __( 'This account cannot receive the emails.', 'contributor-resume' ) );
		}

		if ( ! Cresume_Stats::enabled() || ! Cresume_Stats_Schema::is_current() ) {
			return new WP_Error( 'cresume_mail_off', __( 'Stats are off.', 'contributor-resume' ) );
		}

		$log = self::log( $user_id );

		if ( $log['test'] && ( time() - $log['test'] ) < self::TEST_WAIT ) {
			return new WP_Error( 'cresume_mail_wait', __( 'A test email was sent a moment ago.', 'contributor-resume' ) );
		}

		// Before sending, like the schedules: one attempt per wait.
		$log['test'] = time();
		self::save_log( $user_id, $log );

		$prefs   = self::prefs( $user_id );
		$events  = Cresume_Stats_Store::events_after( 0, gmdate( 'Y-m-d', time() - 7 * DAY_IN_SECONDS ), self::MAX_EVENTS );
		$payload = array(
			'weekly' => array(
				'mode'   => 'summary',
				'events' => self::filter( $events, $prefs, self::scope( $prefs ), self::quiet( $prefs ) ),
			),
		);

		$switched = switch_to_user_locale( $user_id );

		try {
			$message = Cresume_Stats_Mail_Message::build( $user_id, $prefs, $payload, self::context( true ) );

			if ( ! $message ) {
				return new WP_Error( 'cresume_mail_nodata', __( 'There is nothing to put in an email yet.', 'contributor-resume' ) );
			}

			$result = self::deliver( $user, $message );
		} catch ( \Throwable $e ) {
			// A bug while building or sending is told like any other failure of the
			// test, in the registry and in the notice, instead of ending the request.
			$result = array(
				'ok'    => false,
				'error' => $e->getMessage(),
			);
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}

		$log = self::log( $user_id );

		if ( $result['ok'] ) {
			$log['last'] = time();
			self::save_log( $user_id, $log );

			return true;
		}

		$log['error']      = $result['error'];
		$log['error_time'] = time();
		self::save_log( $user_id, $log );

		return new WP_Error( 'cresume_mail_failed', '' !== $result['error'] ? $result['error'] : __( 'WordPress could not send the email.', 'contributor-resume' ) );
	}
}
