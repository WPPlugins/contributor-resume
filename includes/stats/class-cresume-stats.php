<?php
/**
 * Stats module: bootstrap and state.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Off by default. Enabling it creates the tables of this site, schedules the
 * daily collection and runs the first one; disabling it stops collecting and
 * keeps the history. Everything is per site: on a network each site decides.
 *
 * The state lives in its own option, not in `cresume_settings`: the résumé
 * settings sanitizer rewrites every checkbox that is not posted
 * (class-cresume-settings.php:330, :356-357, :375) and «Restore defaults»
 * resets the whole array (:308-316), so a form of the Stats screen saving
 * there would switch résumé settings off, and the other way round.
 */
class Cresume_Stats {

	/**
	 * Option with the module state (small, autoloaded: read on admin requests).
	 *
	 * @var string
	 */
	const OPTION = 'cresume_stats';

	/**
	 * Register hooks. Called once from the main plugin class.
	 */
	public static function init() {
		Cresume_Stats_Collector::init();

		add_filter( 'wpmu_drop_tables', array( 'Cresume_Stats_Schema', 'filter_drop_tables' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'heal_schedule' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );

		( new Cresume_Stats_Admin() )->init();
		Cresume_Stats_Boxes::init();
		Cresume_Stats_Mail::init();
		Cresume_Stats_Mail_Admin::init();
		( new Cresume_Stats_Export() )->init();
		( new Cresume_Stats_Widget() )->init();
	}

	/**
	 * Default state.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'       => false,
			'author'        => '',
			'authors'       => array(),
			'first_day'     => '',
			'daily_minute'  => 0,
			'last_complete' => 0,
			'abandoned'     => '',
			'schema_failed' => 0,
		);
	}

	/**
	 * Current state merged over defaults.
	 *
	 * Read from the autoloaded options already in memory: the state is always
	 * written autoloaded, so a site that never enabled the module has no row,
	 * and asking get_option() for it would cost a query on every request
	 * (heal_schedule() runs on `init`, the admin bar asks too).
	 *
	 * @return array
	 */
	public static function state() {
		$all   = wp_load_alloptions();
		$state = isset( $all[ self::OPTION ] ) ? maybe_unserialize( $all[ self::OPTION ] ) : array();

		return wp_parse_args( is_array( $state ) ? $state : array(), self::defaults() );
	}

	/**
	 * Merge changes into the state.
	 *
	 * @param array $changes Keys to change.
	 */
	public static function update_state( array $changes ) {
		$state = array_intersect_key( array_merge( self::state(), $changes ), self::defaults() );

		update_option( self::OPTION, $state, true );
	}

	/**
	 * The WordPress.org author whose plugins and themes are tracked: the one
	 * of the résumé, followed whenever it changes (see follow_author()).
	 *
	 * @return string
	 */
	public static function author() {
		$state = self::state();

		return '' !== $state['author'] ? (string) $state['author'] : strtolower( (string) Cresume_Settings::get( 'wporg_username', '' ) );
	}

	/**
	 * Track another author: the résumé username changed. Items of the previous
	 * author stop being tracked (their history stays, and comes back if the
	 * username does), the collection of the day starts over for the new one,
	 * and «Tracking since» is the day each author was first tracked.
	 *
	 * @param string $username New résumé username.
	 * @return bool Whether the author changed.
	 */
	public static function follow_author( $username ) {
		$username = strtolower( sanitize_user( (string) $username ) );
		$state    = self::state();

		if ( ! $state['enabled'] || '' === $username || $username === $state['author'] ) {
			return false;
		}

		$authors = (array) $state['authors'];

		// A state from before the author was recorded: adopt the résumé one,
		// nothing to switch.
		if ( '' === $state['author'] ) {
			$authors[ $username ] = '' !== $state['first_day'] ? $state['first_day'] : gmdate( 'Y-m-d' );
			self::update_state(
				array(
					'author'  => $username,
					'authors' => $authors,
				)
			);

			return false;
		}

		if ( ! isset( $authors[ $username ] ) ) {
			$authors[ $username ] = gmdate( 'Y-m-d' );
		}

		Cresume_Stats_Schema::maybe_upgrade( true );
		Cresume_Stats_Store::demote_all();
		delete_option( Cresume_Stats_Collector::RUN_OPTION );

		self::update_state(
			array(
				'author'    => $username,
				'authors'   => array_slice( $authors, -20, null, true ),
				'first_day' => $authors[ $username ],
				'abandoned' => '',
			)
		);

		Cresume_Stats_Store::touch();
		Cresume_Stats_Collector::start( true, true );

		return true;
	}

	/**
	 * Whether the module is enabled on this site.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$state = self::state();

		return ! empty( $state['enabled'] );
	}

	/**
	 * Enable the module: tables, daily event and the first collection now.
	 *
	 * @return string Result of starting the first collection.
	 */
	public static function enable() {
		Cresume_Stats_Schema::maybe_upgrade( true );

		$state   = self::state();
		$author  = strtolower( (string) Cresume_Settings::get( 'wporg_username', '' ) );
		$changes = array(
			'enabled' => true,
			'author'  => $author,
		);

		if ( '' !== $author && ! isset( $state['authors'][ $author ] ) ) {
			$changes['authors']            = (array) $state['authors'];
			$changes['authors'][ $author ] = '' !== $state['first_day'] ? $state['first_day'] : gmdate( 'Y-m-d' );
		}

		if ( ! $state['daily_minute'] ) {
			// Fixed per site, between 01:00 and 04:59 UTC.
			$changes['daily_minute'] = wp_rand( 60, 299 );
		}

		if ( '' === $state['first_day'] ) {
			$changes['first_day'] = gmdate( 'Y-m-d' );
		}

		self::update_state( $changes );
		Cresume_Stats_Collector::ensure_schedule();

		return Cresume_Stats_Collector::start();
	}

	/**
	 * Disable the module. The history stays until it is deleted or the plugin
	 * is uninstalled without «keep data».
	 */
	public static function disable() {
		self::update_state( array( 'enabled' => false ) );
		Cresume_Stats_Collector::unschedule_all();
	}

	/**
	 * Delete everything collected on this site. If the module is on, the
	 * tables are created again and collecting starts over from today.
	 */
	public static function purge() {
		$enabled = self::enabled();

		Cresume_Stats_Collector::unschedule_all();
		Cresume_Stats_Schema::drop();
		delete_option( Cresume_Stats_Collector::RUN_OPTION );
		delete_option( Cresume_Stats_Events::WP_SEEN_OPTION );

		self::update_state(
			array(
				'first_day'     => '',
				'last_complete' => 0,
				'abandoned'     => '',
			)
		);

		if ( $enabled ) {
			self::enable();
		}
	}

	/**
	 * Every request: put the hourly heartbeat back if something removed it (a
	 * stale save of the cron array does, see Cresume_Stats_Collector). Both
	 * checks read data already in memory (an autoloaded option and the cron
	 * array), so this costs nothing until it has to repair.
	 */
	public static function heal_schedule() {
		if ( ! self::enabled() ) {
			return;
		}

		Cresume_Stats_Collector::ensure_schedule();

		// The résumé username changed by a path that skips the settings
		// sanitizer (WP-CLI, a direct option update): follow it here.
		self::follow_author( (string) Cresume_Settings::get( 'wporg_username', '' ) );
	}

	/**
	 * Admin requests: bring the tables up to date after a plugin update.
	 */
	public static function maybe_upgrade() {
		if ( self::enabled() ) {
			Cresume_Stats_Schema::maybe_upgrade();
		}
	}

	/**
	 * Whether the author has plugins or themes, from the résumé cache (no HTTP).
	 *
	 * @param string $username WordPress.org username.
	 * @return array ['plugins' => int|null, 'themes' => int|null], null when unknown.
	 */
	public static function known_items( $username ) {
		$username = strtolower( sanitize_user( $username ) );
		$counts   = array();

		foreach ( array( 'plugins', 'themes' ) as $source ) {
			$data = $username ? Cresume_Cache::get( 'cresume_' . $source . '_' . $username . '_n24' ) : false;

			$counts[ $source ] = ( is_array( $data ) && isset( $data['total'] ) && empty( $data['__negative'] ) ) ? (int) $data['total'] : null;
		}

		return $counts;
	}
}
