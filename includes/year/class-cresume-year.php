<?php
/**
 * Year in review: settings, heartbeat and the 1 January run.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The year in review is off by default. Once enabled it keeps its own hourly
 * heartbeat (the Stats one only exists with that module on), and in January
 * it freezes a photo of the year that just ended: the profile contributions
 * are a rolling 12-month window, so they only match the calendar year right
 * after 1 January. Then, if asked to, it creates that year's post.
 */
class Cresume_Year {

	/**
	 * Settings and state (autoloaded: the heartbeat repair reads it on `init`).
	 */
	const OPTION = 'cresume_year';

	/**
	 * Hourly heartbeat.
	 */
	const HOOK = 'cresume_year_hourly';

	/**
	 * Lock around the 1 January run.
	 */
	const LOCK_OPTION = 'cresume_year_lock';

	/**
	 * Post meta with the year a post was created for.
	 */
	const META = '_cresume_year';

	/**
	 * Seconds the January run waits for fresh data before freezing anyway.
	 */
	const FRESH_WAIT = 6 * HOUR_IN_SECONDS;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', array( __CLASS__, 'heal_schedule' ), 99 );

		( new Cresume_Year_Block() )->init();
		( new Cresume_Year_Admin() )->init();
	}

	/**
	 * Items of «What shows», in display order.
	 *
	 * @return string[]
	 */
	public static function show_keys() {
		return array( 'photo', 'contrib', 'teams', 'strings', 'badges', 'credits', 'events', 'plugins', 'themes', 'hours', 'downloads', 'signature' );
	}

	/**
	 * Styles.
	 *
	 * @return string[]
	 */
	public static function styles() {
		return array( 'passport', 'impact', 'resume' );
	}

	/**
	 * Default settings. Everything automatic is off.
	 *
	 * @return array
	 */
	public static function defaults() {
		$show = array_fill_keys( self::show_keys(), true );

		// Downloads come from Stats, which is private.
		$show['downloads'] = false;

		return array(
			'enabled'   => false,
			'style'     => 'passport',
			'show'      => $show,
			'publish'   => 'post',
			'auto'      => false,
			'status'    => 'publish',
			'notify'    => false,
			'title'     => '',
			'category'  => 0,
			'page_id'   => 0,
			'page_year' => 'last',
			'featured'  => 'passport',
			'author'    => 0,
			'state'     => array(),
		);
	}

	/**
	 * Default state of the January run.
	 *
	 * @return array
	 */
	public static function default_state() {
		return array(
			'requested' => 0,
			'credits'   => array(),
			'done'      => array(),
			'notice'    => '',
		);
	}

	/**
	 * Current settings over defaults, read from the autoloaded options already
	 * in memory (no query on sites that never enabled it).
	 *
	 * @return array
	 */
	public static function all() {
		$all   = wp_load_alloptions();
		$saved = isset( $all[ self::OPTION ] ) ? maybe_unserialize( $all[ self::OPTION ] ) : array();
		$saved = is_array( $saved ) ? $saved : array();
		$out   = wp_parse_args( $saved, self::defaults() );

		$out['show']  = wp_parse_args( is_array( $out['show'] ) ? $out['show'] : array(), self::defaults()['show'] );
		$out['state'] = wp_parse_args( is_array( $out['state'] ) ? $out['state'] : array(), self::default_state() );

		return $out;
	}

	/**
	 * Write settings (merged over the current ones), always autoloaded.
	 *
	 * @param array $changes Keys to change.
	 */
	public static function update( array $changes ) {
		$settings = array_intersect_key( array_merge( self::all(), $changes ), self::defaults() );

		update_option( self::OPTION, $settings, true );
	}

	/**
	 * Merge changes into the state.
	 *
	 * @param array $changes State keys to change.
	 */
	public static function update_state( array $changes ) {
		$settings          = self::all();
		$settings['state'] = array_intersect_key( array_merge( $settings['state'], $changes ), self::default_state() );

		update_option( self::OPTION, $settings, true );
	}

	/**
	 * Whether the year in review is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = self::all();

		return ! empty( $settings['enabled'] );
	}

	/**
	 * Turn it on: heartbeat and a first pass over the sources it needs.
	 */
	public static function enable() {
		self::update( array( 'enabled' => true ) );
		self::ensure_schedule();
		self::request_sources( false );
	}

	/**
	 * Turn it off. Frozen photos and created posts stay.
	 */
	public static function disable() {
		self::update( array( 'enabled' => false ) );
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Put the hourly heartbeat in place.
	 */
	public static function ensure_schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Every request: repair the heartbeat if something removed it. Both
	 * checks read data already in memory.
	 */
	public static function heal_schedule() {
		if ( self::enabled() ) {
			self::ensure_schedule();
		}
	}

	/**
	 * The WordPress.org username of the summary (the résumé one).
	 *
	 * @return string
	 */
	public static function username() {
		return strtolower( sanitize_user( (string) Cresume_Settings::get( 'wporg_username', '' ) ) );
	}

	/**
	 * Default post title, with the {year} token.
	 *
	 * @return string
	 */
	public static function default_title() {
		/* translators: {year} is replaced with the year, keep it as is. */
		return __( 'My {year} in WordPress', 'contributor-resume' );
	}

	/**
	 * Post title for a year.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function title_for( $year ) {
		$settings = self::all();
		$title    = '' !== trim( (string) $settings['title'] ) ? (string) $settings['title'] : self::default_title();

		return str_replace( '{year}', (string) absint( $year ), $title );
	}

	/**
	 * How scheduled tasks run on this site, and how late the oldest pending
	 * one is. The photo of 1 January and its post depend on them.
	 *
	 * Late means waiting more than an hour: core's Site Health calls a task
	 * missed after 5 minutes, or after an hour with DISABLE_WP_CRON
	 * (wp-admin/includes/class-wp-site-health.php:43-48 in 7.1.5), which on a
	 * site with few visits is normal and not worth a warning here.
	 *
	 * @return array ['mode' => visits|alternate|server, 'late' => seconds]
	 */
	public static function cron_status() {
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$mode = 'server';
		} elseif ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ) {
			$mode = 'alternate';
		} else {
			$mode = 'visits';
		}

		// Tasks due now, keyed by their time (wp-includes/cron.php:1215).
		$ready = wp_get_ready_cron_jobs();
		$late  = $ready ? max( 0, time() - (int) min( array_keys( $ready ) ) ) : 0;

		return array(
			'mode' => $mode,
			'late' => $late,
		);
	}

	/**
	 * Hourly run.
	 *
	 * @param int|null $now Timestamp (tests).
	 */
	public static function tick( $now = null ) {
		if ( ! self::enabled() ) {
			wp_clear_scheduled_hook( self::HOOK );
			return;
		}

		$username = self::username();

		if ( '' === $username ) {
			return;
		}

		$now = null === $now ? time() : (int) $now;

		Cresume_Year_Photo::note_credits( $username, (int) wp_date( 'Y', $now ) );
		self::request_sources( false );

		if ( 1 !== (int) wp_date( 'n', $now ) ) {
			return;
		}

		$year = (int) wp_date( 'Y', $now ) - 1;

		$token = Cresume_Stats_Lock::acquire( self::LOCK_OPTION, 10 * MINUTE_IN_SECONDS );

		if ( false === $token ) {
			return;
		}

		if ( ! Cresume_Year_Photo::frozen( $year ) ) {
			if ( self::ready_to_freeze( $username, $year, $now ) ) {
				Cresume_Year_Photo::freeze( $year, $username, $now );
			}
		}

		if ( Cresume_Year_Photo::frozen( $year ) ) {
			Cresume_Year_Publisher::run( $year );
		}

		Cresume_Stats_Lock::release( self::LOCK_OPTION, $token );
	}

	/**
	 * Queue a refresh of the sources the summary reads.
	 *
	 * @param bool $force Queue every source (January), not only the stale ones.
	 */
	public static function request_sources( $force ) {
		$username = self::username();

		if ( '' === $username ) {
			return;
		}

		if ( $force ) {
			foreach ( array( 'profile', 'events', 'credits', 'polyglots' ) as $source_id ) {
				Cresume_Refresh::enqueue( $source_id, array( 'username' => $username ) );
			}
			Cresume_Refresh::enqueue(
				'plugins',
				array(
					'username' => $username,
					'per_page' => Cresume_Year_Photo::PLUGINS_PER_PAGE,
				)
			);
			Cresume_Refresh::enqueue(
				'themes',
				array(
					'username' => $username,
					'per_page' => Cresume_Year_Photo::THEMES_PER_PAGE,
				)
			);
			Cresume_Refresh::kick();
			return;
		}

		// Stale or missing: reading through the sources with the network off
		// queues exactly those (SWR), and costs no HTTP here.
		$allowed = Cresume_API_Client::network_allowed();
		Cresume_API_Client::set_network_allowed( false );

		Cresume_Snapshot::source( 'polyglots' )->get_data( array( 'username' => $username ) );
		Cresume_Snapshot::source( 'plugins' )->get_data(
			array(
				'username' => $username,
				'per_page' => Cresume_Year_Photo::PLUGINS_PER_PAGE,
			)
		);
		Cresume_Snapshot::source( 'themes' )->get_data(
			array(
				'username' => $username,
				'per_page' => Cresume_Year_Photo::THEMES_PER_PAGE,
			)
		);

		Cresume_API_Client::set_network_allowed( $allowed );
	}

	/**
	 * Whether the January run can freeze the photo of $year: the profile was
	 * read after 1 January and the strings cover the whole year, or the run
	 * has waited long enough for them.
	 *
	 * @param string $username Username.
	 * @param int    $year     Year to freeze.
	 * @param int    $now      Timestamp.
	 * @return bool
	 */
	private static function ready_to_freeze( $username, $year, $now ) {
		$settings = self::all();
		$state    = $settings['state'];
		$jan1     = self::jan1( $year + 1 );
		$profile  = Cresume_Cache::get_entry( 'cresume_profile_' . $username );
		$strings  = Cresume_Source_Polyglots::totals( Cresume_Cache::get( Cresume_Source_Polyglots::cache_key( $username ) ), $year );

		if ( $profile && $profile['fetched_at'] >= $jan1 && $strings['complete'] ) {
			return true;
		}

		if ( (int) $state['requested'] < $jan1 ) {
			self::update_state( array( 'requested' => $now ) );
			self::request_sources( true );
			return false;
		}

		return ( $now - (int) $state['requested'] ) >= self::FRESH_WAIT;
	}

	/**
	 * Timestamp of 1 January 00:00 in the site's time zone.
	 *
	 * @param int $year Year.
	 * @return int
	 */
	public static function jan1( $year ) {
		$date = date_create_immutable( sprintf( '%04d-01-01 00:00:00', (int) $year ), wp_timezone() );

		return $date ? $date->getTimestamp() : 0;
	}
}
