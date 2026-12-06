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
 *
 * @return bool Whether this site keeps its data.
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
	wp_clear_scheduled_hook( 'cresume_stats_mail' );
	delete_option( 'cresume_stats_lock' );
	delete_option( 'cresume_stats_mail_lock' );
	delete_option( 'cresume_stats_rivals_lock' );

	// Year in review (1.7.0): its heartbeat, its lock and the live photo, a
	// cache of the current year.
	wp_clear_scheduled_hook( 'cresume_year_hourly' );
	delete_option( 'cresume_year_lock' );
	delete_transient( 'cresume_year_live' );

	// The search of competitors (1.6.0) keeps each answer for 15 minutes:
	// nothing worth keeping, so it goes even when the data is kept.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off bulk transient cleanup on uninstall; caching does not apply here.
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\_transient\_cresume\_srch\_%'
		 OR option_name LIKE '\_transient\_timeout\_cresume\_srch\_%'"
	);

	// Respect the "keep settings and cached data" choice.
	if ( $keep ) {
		return true;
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
	// author and its log included, the day the emails were last served, the
	// WordPress version the compatibility events saw and the competitors chosen
	// for each plugin or theme) and the widget, box and
	// email settings of every user on this site (user options carry the site
	// prefix).
	Cresume_Stats_Schema::drop();
	delete_option( 'cresume_stats' );
	delete_option( 'cresume_stats_run' );
	delete_option( 'cresume_stats_peek' );
	delete_option( 'cresume_stats_peek_log' );
	delete_option( 'cresume_stats_mail_day' );
	delete_option( 'cresume_stats_wp_seen' );
	delete_option( 'cresume_stats_rivals' );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'cresume_stats_widget', '', true );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'cresume_stats_boxes', '', true );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'cresume_stats_mail', '', true );
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'cresume_stats_mail_sent', '', true );

	// Year in review (1.7.0): its settings, the photo frozen each 1 January
	// and the mark of the post it created for each year (one row per year).
	// The posts, pages and images stay: they belong to whoever wrote them.
	// The photos are read by name and deleted through the API (one per
	// year), so a persistent object cache does not keep serving them.
	delete_option( 'cresume_year' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall: option names by prefix have no API.
	$photos = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'cresume\_year\_photo\_%'" );
	foreach ( (array) $photos as $photo ) {
		delete_option( $photo );
	}
	delete_metadata( 'post', 0, '_cresume_year', '', true );

	return false;
}

/**
 * Choices core saves for the Stats screen in user meta that is not tied to a
 * site (order and folded or hidden boxes, hidden columns): removed only when
 * no site keeps its data.
 */
function cresume_uninstall_screen_prefs() {
	$screen = 'settings_page_contributor-resume-stats';

	foreach ( array( "meta-box-order_{$screen}", "closedpostboxes_{$screen}", "metaboxhidden_{$screen}", "screen_layout_{$screen}", "manage{$screen}columnshidden" ) as $cresume_key ) {
		delete_metadata( 'user', 0, $cresume_key, '', true );
	}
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
			$cresume_kept = cresume_uninstall_site() || ! empty( $cresume_kept );
			restore_current_blog();
		}

		$cresume_offset += 100;
	} while ( 100 === count( $cresume_sites ) );

	if ( empty( $cresume_kept ) ) {
		cresume_uninstall_screen_prefs();
	}
} elseif ( ! cresume_uninstall_site() ) {
	cresume_uninstall_screen_prefs();
}
