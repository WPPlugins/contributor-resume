<?php
/**
 * Uninstall Contributor Résumé.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/stats/class-cresume-stats-schema.php';

/**
 * Remove the plugin's data from the current site, honouring that site's
 * «keep settings and cached data» preference.
 */
function cresume_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'cresume_settings', array() );
	$keep     = is_array( $settings ) && ! empty( $settings['keep_on_uninstall'] );

	// Scheduling artifacts are useless without the plugin; always clean them up.
	delete_option( 'cresume_refresh_queue' );
	wp_clear_scheduled_hook( 'cresume_refresh_tick' );
	wp_clear_scheduled_hook( 'cresume_stats_hourly' );
	wp_clear_scheduled_hook( 'cresume_stats_tick' );
	delete_option( 'cresume_stats_lock' );

	// Respect the "keep settings and cached data" choice.
	if ( $keep ) {
		return;
	}

	delete_option( 'cresume_settings' );
	delete_option( 'cresume_version' );
	delete_option( 'cresume_cache_index' );
	delete_transient( 'cresume_activation_redirect' );

	// Delete all cache transients. There is no API for bulk transient cleanup.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off bulk transient cleanup on uninstall; caching does not apply here.
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\_transient\_crsv%'
		 OR option_name LIKE '\_transient\_timeout\_crsv%'"
	);

	// Stats module: its tables, its options (the last quick look at another
	// author and its log included) and the widget settings of every user on
	// this site (user options carry the site prefix).
	Cresume_Stats_Schema::drop();
	delete_option( 'cresume_stats' );
	delete_option( 'cresume_stats_run' );
	delete_option( 'cresume_stats_peek' );
	delete_option( 'cresume_stats_peek_log' );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'cresume_stats_widget', '', true );
}

if ( is_multisite() ) {
	// Every site has its own options, tables and cron. get_sites() returns 100
	// unless told otherwise (wp-includes/class-wp-site-query.php:194).
	$cresume_offset = 0;

	do {
		$cresume_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $cresume_offset,
			)
		);

		foreach ( $cresume_sites as $cresume_site ) {
			switch_to_blog( $cresume_site );
			cresume_uninstall_site();
			restore_current_blog();
		}

		$cresume_offset += 100;
	} while ( 100 === count( $cresume_sites ) );
} else {
	cresume_uninstall_site();
}
