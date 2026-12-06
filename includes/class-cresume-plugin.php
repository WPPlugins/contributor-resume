<?php
/**
 * Main plugin class.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires everything together (singleton).
 */
class Cresume_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Cresume_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get or create the singleton instance.
	 *
	 * @return Cresume_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		Cresume_Refresh::init();
		Cresume_Stats::init();
		Cresume_Year::init();

		( new Cresume_Assets() )->init();
		( new Cresume_Block() )->init();
		( new Cresume_Shortcode() )->init();
		( new Cresume_Settings() )->init();
		( new Cresume_Ajax() )->init();

		// Core guarantee: public frontend renders never wait for HTTP.
		// Editors keep live fetches (their wait, their fix); visitors get
		// cached data or nothing while the background queue fills the cache.
		add_action( 'template_redirect', array( $this, 'restrict_network_for_visitors' ) );

		// Onboarding redirect (interactive single activation only).
		add_action( 'admin_notices', array( $this, 'maybe_show_onboarding_notice' ) );
	}

	/**
	 * Disallow live HTTP for public frontend views.
	 */
	public function restrict_network_for_visitors() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			Cresume_API_Client::set_network_allowed( false );
		}
	}

	/**
	 * Show a welcome notice right after activation, linking to onboarding.
	 *
	 * A dismissible notice (rather than an automatic redirect) avoids reading
	 * request globals and never interrupts a bulk activation.
	 */
	public function maybe_show_onboarding_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'cresume_activation_redirect' ) ) {
			return;
		}

		// Already configured? Nothing to onboard.
		if ( Cresume_Settings::get( 'wporg_username', '' ) ) {
			delete_transient( 'cresume_activation_redirect' );
			return;
		}

		delete_transient( 'cresume_activation_redirect' );

		$url = Cresume_Settings::page_url();
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Contributor Résumé, Rank and Competitor Tracker is ready.', 'contributor-resume' ); ?></strong>
				<?php esc_html_e( 'Build your WordPress contributor résumé in under a minute.', 'contributor-resume' ); ?>
				<a href="<?php echo esc_url( $url ); ?>" class="button button-primary" style="margin-left:8px;">
					<?php esc_html_e( 'Get started', 'contributor-resume' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Activation callback.
	 *
	 * Deliberately NO capability guard: under WP-CLI there is no logged-in
	 * user and a guard would silently skip creating the defaults (the exact
	 * bug that broke the previous plugin's first run).
	 */
	public static function activate() {
		if ( false === get_option( 'cresume_settings' ) ) {
			add_option( 'cresume_settings', Cresume_Settings::defaults(), '', false );
		}

		update_option( 'cresume_version', CRESUME_VERSION, false );

		// Flag the onboarding redirect for interactive activations.
		if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			set_transient( 'cresume_activation_redirect', 1, 60 );
		}
	}

	/**
	 * Deactivation callback.
	 *
	 * Cron events are per site, so a network deactivation walks every site;
	 * before 1.4.0 the other sites kept an orphan `cresume_refresh_tick`.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the network.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( ! is_multisite() || ! $network_wide ) {
			self::deactivate_site();
			return;
		}

		$offset = 0;

		do {
			// get_sites() returns 100 unless told otherwise (class-wp-site-query.php:194).
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 100,
					'offset' => $offset,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				self::deactivate_site();
				restore_current_blog();
			}

			$offset += 100;
		} while ( 100 === count( $site_ids ) );
	}

	/**
	 * Remove the scheduling artifacts of the current site. Data stays.
	 */
	private static function deactivate_site() {
		wp_clear_scheduled_hook( Cresume_Refresh::CRON_HOOK );
		delete_option( Cresume_Refresh::QUEUE_OPTION );
		Cresume_Stats_Collector::unschedule_all();
		wp_clear_scheduled_hook( Cresume_Year::HOOK );
		delete_option( Cresume_Year::LOCK_OPTION );
	}
}
