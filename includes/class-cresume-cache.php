<?php
/**
 * Stale-while-revalidate cache on top of WordPress transients.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache entries are envelopes: array( 'data', 'fetched_at', 'ttl', 'source', 'immutable' ).
 * Logical freshness is checked on read; the physical transient lives much longer,
 * so an expired-but-present entry keeps being served while a background refresh
 * runs. Public frontend renders never wait for HTTP.
 */
class Cresume_Cache {

	/**
	 * Extra time entries physically survive past their logical TTL (stale window).
	 *
	 * @var int
	 */
	const STALE_WINDOW = 30 * DAY_IN_SECONDS;

	/**
	 * Physical lifetime for immutable entries.
	 *
	 * @var int
	 */
	const IMMUTABLE_LIFETIME = YEAR_IN_SECONDS;

	/**
	 * Option name for the per-source key index (used by clear()).
	 *
	 * @var string
	 */
	const INDEX_OPTION = 'cresume_cache_index';

	/**
	 * Default TTLs in seconds per source.
	 *
	 * @var array
	 */
	private static $default_ttls = array(
		'profile'   => 12 * HOUR_IN_SECONDS,
		'plugins'   => DAY_IN_SECONDS,
		'themes'    => DAY_IN_SECONDS,
		'credits'   => WEEK_IN_SECONDS,
		'photos'    => 12 * HOUR_IN_SECONDS,
		'github'    => DAY_IN_SECONDS,
		'forums'    => DAY_IN_SECONDS,
		'polyglots' => 12 * HOUR_IN_SECONDS,
	);

	/**
	 * Build the versioned transient key.
	 *
	 * @param string $key Raw cache key.
	 * @return string Versioned transient key.
	 */
	private static function versioned_key( $key ) {
		return 'crsv' . CRESUME_CACHE_VERSION . '_' . $key;
	}

	/**
	 * Get cached data (fresh or stale), unwrapped.
	 *
	 * @param string $key Cache key.
	 * @return mixed|false Cached data or false if not found.
	 */
	public static function get( $key ) {
		$entry = self::get_entry( $key );

		return $entry ? $entry['data'] : false;
	}

	/**
	 * Get a cache entry with freshness metadata.
	 *
	 * @param string $key Cache key.
	 * @return array|null Array with data/fetched_at/immutable/fresh/source or null if missing.
	 */
	public static function get_entry( $key ) {
		$stored = get_transient( self::versioned_key( $key ) );

		if ( false === $stored || ! is_array( $stored ) || ! array_key_exists( 'data', $stored ) || ! isset( $stored['fetched_at'] ) ) {
			return null;
		}

		$source    = isset( $stored['source'] ) ? $stored['source'] : '';
		$immutable = ! empty( $stored['immutable'] );
		$ttl       = isset( $stored['ttl'] ) ? absint( $stored['ttl'] ) : self::get_ttl( $source );
		$fresh     = $immutable || ( $stored['fetched_at'] + $ttl ) > time();

		return array(
			'data'       => $stored['data'],
			'fetched_at' => absint( $stored['fetched_at'] ),
			'immutable'  => $immutable,
			'fresh'      => $fresh,
			'source'     => $source,
		);
	}

	/**
	 * Set cached data.
	 *
	 * @param string $key        Cache key.
	 * @param mixed  $data       Data to cache.
	 * @param string $source_id  Source ID for TTL lookup and clear().
	 * @param int    $custom_ttl Optional custom logical TTL in seconds.
	 * @param bool   $immutable  Whether the data never goes stale.
	 * @return bool True if cached successfully.
	 */
	public static function set( $key, $data, $source_id = '', $custom_ttl = 0, $immutable = false ) {
		$ttl = $custom_ttl > 0 ? $custom_ttl : self::get_ttl( $source_id );

		$envelope = array(
			'data'       => $data,
			'fetched_at' => time(),
			'ttl'        => $ttl,
			'source'     => $source_id,
			'immutable'  => $immutable,
		);

		$lifetime = $immutable ? self::IMMUTABLE_LIFETIME : $ttl + self::STALE_WINDOW;

		self::index_key( $source_id, $key );

		return set_transient( self::versioned_key( $key ), $envelope, $lifetime );
	}

	/**
	 * Delete cached data.
	 *
	 * @param string $key Cache key.
	 * @return bool True if deleted.
	 */
	public static function delete( $key ) {
		return delete_transient( self::versioned_key( $key ) );
	}

	/**
	 * Track a key in the per-source index so clear( $source_id ) can find it.
	 *
	 * @param string $source_id Source ID.
	 * @param string $key       Raw cache key.
	 */
	private static function index_key( $source_id, $key ) {
		if ( ! $source_id ) {
			return;
		}

		$index = get_option( self::INDEX_OPTION, array() );

		if ( ! isset( $index[ $source_id ] ) ) {
			$index[ $source_id ] = array();
		}

		if ( in_array( $key, $index[ $source_id ], true ) ) {
			return;
		}

		$index[ $source_id ][] = $key;

		// Safety valve for unbounded growth (e.g. many usernames probed).
		if ( count( $index[ $source_id ] ) > 500 ) {
			$index[ $source_id ] = array();
		}

		update_option( self::INDEX_OPTION, $index, false );
	}

	/**
	 * Clear all cache for a source, or everything.
	 *
	 * @param string $source_id Source ID. If empty, clears all plugin cache.
	 */
	public static function clear( $source_id = '' ) {
		global $wpdb;

		if ( $source_id ) {
			$index = get_option( self::INDEX_OPTION, array() );
			$keys  = isset( $index[ $source_id ] ) ? $index[ $source_id ] : array();

			foreach ( $keys as $key ) {
				self::delete( $key );
			}

			unset( $index[ $source_id ] );
			update_option( self::INDEX_OPTION, $index, false );

			return;
		}

		// Full wipe. Indexed keys via the transients API first (covers external
		// object caches), SQL as safety net for anything unindexed.
		$index = get_option( self::INDEX_OPTION, array() );

		foreach ( $index as $source_keys ) {
			foreach ( (array) $source_keys as $key ) {
				self::delete( $key );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk transient cleanup has no API equivalent.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_crsv%',
				'_transient_timeout_crsv%'
			)
		);

		delete_option( self::INDEX_OPTION );
	}

	/**
	 * Get the TTL for a source, checking for user overrides.
	 *
	 * @param string $source_id Source ID.
	 * @return int TTL in seconds.
	 */
	public static function get_ttl( $source_id ) {
		$settings = get_option( 'cresume_settings', array() );

		if ( isset( $settings['cache_ttls'][ $source_id ] ) && absint( $settings['cache_ttls'][ $source_id ] ) > 0 ) {
			return absint( $settings['cache_ttls'][ $source_id ] );
		}

		return isset( self::$default_ttls[ $source_id ] ) ? self::$default_ttls[ $source_id ] : DAY_IN_SECONDS;
	}

	/**
	 * Get default TTLs array.
	 *
	 * @return array Source ID => TTL in seconds.
	 */
	public static function get_default_ttls() {
		return self::$default_ttls;
	}
}
