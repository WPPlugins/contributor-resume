<?php
/**
 * WP-CLI commands.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Manage Contributor Résumé data from the command line.
 */
class Cresume_CLI {

	/**
	 * Rebuild the data snapshot for a username (full warm-up).
	 *
	 * ## OPTIONS
	 *
	 * [--username=<username>]
	 * : WordPress.org username. Defaults to the configured one.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume refresh
	 *     wp cresume refresh --username=fernandot
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function refresh( $args, $assoc_args ) {
		$username = isset( $assoc_args['username'] )
			? sanitize_user( $assoc_args['username'] )
			: Cresume_Settings::get( 'wporg_username', '' );

		if ( ! $username ) {
			WP_CLI::error( 'No username given and none configured.' );
		}

		WP_CLI::log( sprintf( 'Building résumé snapshot for %s…', $username ) );

		Cresume_Refresh::warm_up( $username, Cresume_Settings::get( 'github_username', '' ) );

		$processed = Cresume_Refresh::drain(
			function ( $job ) {
				WP_CLI::log( '  - ' . $job['source'] );
			}
		);

		WP_CLI::success( sprintf( '%d refresh jobs processed.', $processed ) );
	}

	/**
	 * Show per-source cache status for the configured (or given) username.
	 *
	 * ## OPTIONS
	 *
	 * [--username=<username>]
	 * : WordPress.org username. Defaults to the configured one.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume status
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function status( $args, $assoc_args ) {
		$username = isset( $assoc_args['username'] )
			? sanitize_user( $assoc_args['username'] )
			: Cresume_Settings::get( 'wporg_username', '' );

		if ( ! $username ) {
			WP_CLI::error( 'No username given and none configured.' );
		}

		$snapshot = Cresume_Snapshot::get( $username );
		$rows     = array();

		foreach ( $snapshot['sections'] as $section_id => $section ) {
			$fetched = '';

			// Look up the fetched_at from the underlying cache entries.
			if ( in_array( $section_id, array( 'hero', 'impact', 'team_focus' ), true ) ) {
				$entry = Cresume_Cache::get_entry( 'cresume_profile_' . strtolower( $username ) );
			} else {
				$entry = Cresume_Cache::get_entry( 'cresume_plugins_' . strtolower( $username ) . '_n24' );
			}

			if ( $entry ) {
				$fetched = human_time_diff( $entry['fetched_at'] ) . ' ago' . ( $entry['fresh'] ? '' : ' (stale)' );
			}

			$rows[] = array(
				'section'    => $section_id,
				'status'     => $section['status'],
				'fetched_at' => $entry ? $entry['fetched_at'] : 0,
				'age'        => $fetched ? $fetched : '—',
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'section', 'status', 'fetched_at', 'age' ) );
		WP_CLI::log( sprintf( 'Queue: %d pending jobs.', Cresume_Refresh::pending_count() ) );
	}

	/**
	 * Clear cached data.
	 *
	 * ## OPTIONS
	 *
	 * [--source=<id>]
	 * : Clear one source only (profile, plugins, …). Omit for everything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cresume clear-cache
	 *     wp cresume clear-cache --source=profile
	 *
	 * @subcommand clear-cache
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function clear_cache( $args, $assoc_args ) {
		$source = isset( $assoc_args['source'] ) ? sanitize_key( $assoc_args['source'] ) : '';

		Cresume_Cache::clear( $source );

		WP_CLI::success( $source ? sprintf( 'Cache cleared for source: %s', $source ) : 'All cache cleared.' );
	}
}
