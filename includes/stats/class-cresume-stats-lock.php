<?php
/**
 * Stats module: the locks of the collection and of the emails.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A lock is a row of the options table whose value starts with the time it
 * expires, so a worker that died does not block the next one forever.
 *
 * Every step is a single SQL statement, because add_option() is not atomic: it
 * reads the option first and then writes with ON DUPLICATE KEY UPDATE
 * (wp-includes/option.php:1142 in 7.1.3), so two workers arriving within the
 * same milliseconds could both get it (cross review of 1.5.0, H3).
 * - Take: INSERT IGNORE, as core does (wp-admin/includes/class-wp-upgrader.php:1065).
 * - Take over an expired one: UPDATE only while it still holds the value read,
 *   so of two workers that saw it expired only one gets it.
 * - Release: DELETE only while it still holds this worker's value, so a worker
 *   that outlived its lock does not free the one somebody else took over.
 *
 * The rows are never autoloaded, so they are never in `alloptions`; after
 * every write the cache of the option is dropped and the option leaves
 * `notoptions`.
 */
class Cresume_Stats_Lock {

	/**
	 * Take a lock, or take over one whose worker died.
	 *
	 * @param string $name Option name.
	 * @param int    $ttl  Seconds the lock survives a worker that never releases it.
	 * @return string|false Token to release it with, or false when somebody holds it.
	 */
	public static function acquire( $name, $ttl ) {
		global $wpdb;

		$now   = time();
		$token = ( $now + (int) $ttl ) . ':' . wp_generate_password( 12, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock needs one atomic statement, see the class comment.
		$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $token ) );

		if ( ! $taken ) {
			$held = self::value( $name );

			// Alive, or released in between: the next call takes it.
			if ( null === $held || (int) $held > $now ) {
				return false;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock needs one atomic statement, see the class comment.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $token, $name, $held ) );
		}

		self::forget( $name );

		return $taken ? $token : false;
	}

	/**
	 * Release a lock taken with acquire(), if it is still this worker's.
	 *
	 * @param string       $name  Option name.
	 * @param string|false $token Token returned by acquire().
	 */
	public static function release( $name, $token ) {
		global $wpdb;

		if ( ! is_string( $token ) || '' === $token ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock needs one atomic statement, see the class comment.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $token ) );

		self::forget( $name );
	}

	/**
	 * Whether somebody holds the lock and it has not expired.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function held( $name ) {
		$value = self::value( $name );

		return null !== $value && (int) $value > time();
	}

	/**
	 * Value of the lock row read from the database, not from the cache.
	 *
	 * @param string $name Option name.
	 * @return string|null
	 */
	private static function value( $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is read where it is written, never from a cache that may be behind.
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
	}

	/**
	 * Drop what the options cache may remember about an option: the lock, or
	 * (1.6.0) the option a lock guards, so it is read from the database once
	 * the lock is taken.
	 *
	 * @param string $name Option name.
	 */
	public static function forget( $name ) {
		wp_cache_delete( $name, 'options' );

		// Only this option leaves the list of options known not to exist:
		// emptying the whole list costs a query for each of the others on a
		// persistent object cache.
		$notoptions = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
			unset( $notoptions[ $name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}
}
