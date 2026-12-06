<?php
/**
 * Plugin Name:       Contributor Résumé, Rank and Competitor Tracker
 * Plugin URI:        https://servicios.ayudawp.com
 * Description:       Analytics, keyword rank tracking and competitor tracking for your WordPress.org plugins and themes, plus a contributor résumé that stays current.
 * Version:           1.7.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Fernando Tellado
 * Author URI:        https://tellado.es
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       contributor-resume
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'CRESUME_VERSION', '1.7.0' );

// Bump to invalidate every cache entry at once (envelope or data shape changes).
// 2: 1.1.0 — new sections (community/events/favorites), fixed translations
// parser; sites cached with the old (wrong) data must refetch.
// 3: 1.1.1 — translations project count now sums every locale; snapshots
// cached with only the first locale's count must refetch.
// 4: 1.2.0 — the time parser now captures each sponsor's Five for the Future
// pledge URL, and GitHub keeps up to 24 top repos; snapshots must refetch to
// pick up the new fields.
define( 'CRESUME_CACHE_VERSION', '4' );
define( 'CRESUME_FILE', __FILE__ );
define( 'CRESUME_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRESUME_URL', plugin_dir_url( __FILE__ ) );

// Minimum requirements check.
function cresume_meets_requirements() {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		return false;
	}
	if ( version_compare( get_bloginfo( 'version' ), '6.2', '<' ) ) {
		return false;
	}
	return true;
}

if ( ! cresume_meets_requirements() ) {
	add_action( 'admin_notices', 'cresume_requirements_notice' );
	return;
}

/**
 * Display requirements notice.
 */
function cresume_requirements_notice() {
	echo '<div class="notice notice-error"><p>' .
		esc_html__( 'Contributor Résumé, Rank and Competitor Tracker requires PHP 7.4+ and WordPress 6.2+.', 'contributor-resume' ) .
		'</p></div>';
}

// Core engine.
require_once CRESUME_DIR . 'includes/class-cresume-cache.php';
require_once CRESUME_DIR . 'includes/class-cresume-refresh.php';
require_once CRESUME_DIR . 'includes/class-cresume-renderer.php';
require_once CRESUME_DIR . 'includes/class-cresume-snapshot.php';

// Data sources.
require_once CRESUME_DIR . 'includes/sources/class-cresume-api-client.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-profile.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-plugins.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-themes.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-photos.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-credits.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-events.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-github.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-forums.php';
require_once CRESUME_DIR . 'includes/sources/class-cresume-source-polyglots.php';

// Profile section parsers.
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-hero.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-impact.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-team-focus.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-community.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-favorites.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-releases.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-time.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-translations.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-bio.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-job.php';
require_once CRESUME_DIR . 'includes/sources/parsers/class-cresume-parser-activity.php';

// Stats module (off by default, per site).
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-schema.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-store.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-lock.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-fetcher.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-keywords.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-rivals.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-rival-board.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-events.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-collector.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-peek.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-query.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-chart.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-view.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-export.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-admin.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-boxes.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-widget.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-mail.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-mail-message.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-mail-admin.php';
require_once CRESUME_DIR . 'includes/stats/class-cresume-stats.php';

// Year in review (off by default, per site).
require_once CRESUME_DIR . 'includes/year/class-cresume-year.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-photo.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-view.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-image.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-publisher.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-block.php';
require_once CRESUME_DIR . 'includes/year/class-cresume-year-admin.php';

// Product surface.
require_once CRESUME_DIR . 'includes/class-cresume-settings.php';
require_once CRESUME_DIR . 'includes/class-cresume-ajax.php';
require_once CRESUME_DIR . 'includes/class-cresume-block.php';
require_once CRESUME_DIR . 'includes/class-cresume-shortcode.php';
require_once CRESUME_DIR . 'includes/class-cresume-assets.php';
require_once CRESUME_DIR . 'includes/class-cresume-plugin.php';

// Lifecycle hooks must live in the main file. No capability guard here: the
// activation hook itself implies permission, and under WP-CLI there is no
// logged-in user (a guard would silently skip creating the defaults).
register_activation_hook( CRESUME_FILE, array( 'Cresume_Plugin', 'activate' ) );
register_deactivation_hook( CRESUME_FILE, array( 'Cresume_Plugin', 'deactivate' ) );

// Initialize.
Cresume_Plugin::get_instance();

// WP-CLI commands.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once CRESUME_DIR . 'includes/class-cresume-cli.php';
	require_once CRESUME_DIR . 'includes/stats/class-cresume-stats-cli.php';
	WP_CLI::add_command( 'cresume', 'Cresume_CLI' );
	WP_CLI::add_command( 'cresume stats', 'Cresume_Stats_CLI' );
	WP_CLI::add_command( 'cresume stats competitors', 'Cresume_Stats_Competitors_CLI' );
}
