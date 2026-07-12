<?php
/**
 * Uninstall Contributor Résumé.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$cresume_settings = get_option( 'cresume_settings', array() );
$cresume_keep     = ! empty( $cresume_settings['keep_on_uninstall'] );

// Scheduling artifacts are useless without the plugin; always clean them up.
delete_option( 'cresume_refresh_queue' );
wp_clear_scheduled_hook( 'cresume_refresh_tick' );

// Respect the "keep settings and cached data" choice.
if ( $cresume_keep ) {
	return;
}

delete_option( 'cresume_settings' );
delete_option( 'cresume_version' );
delete_option( 'cresume_cache_index' );
delete_transient( 'cresume_activation_redirect' );

// Delete all cache transients. There is no API for bulk transient cleanup.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off bulk transient cleanup on uninstall; caching does not apply here.
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\_transient\_crsv%'
	 OR option_name LIKE '\_transient\_timeout\_crsv%'"
);
