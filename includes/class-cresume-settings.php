<?php
/**
 * Settings page (Phase 1: Profile & onboarding).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings storage + the onboarding-first settings screen.
 */
class Cresume_Settings {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION = 'cresume_settings';

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	const PAGE = 'contributor-resume';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'wporg_username'   => '',
			'github_username'  => '',
			'github_token'     => '',
			'skin'             => 'modern',
			'accent'           => '',
			'use_theme_accent' => true,
			'radius'           => '14',
			'shadow'           => 'subtle',
			'dark_mode'        => 'light',
			'columns'          => 3,
			'compact'          => false,
			'animate_counters' => true,
			'sections'         => array(
				'hero'         => true,
				'impact'       => true,
				'activity'     => true,
				'team_focus'   => true,
				'community'    => true,
				'events'       => true,
				'releases'     => true,
				'plugins'      => true,
				'themes'       => true,
				'favorites'    => true,
				'photos'       => true,
				'translations' => true,
				'forums'       => true,
				'credits'      => true,
				'time'         => true,
				'bio'          => true,
				'job'          => true,
				'github'       => true,
			),
			'section_order'    => array(),
			'section_opts'     => self::default_section_opts(),
			'cache_ttls'       => array(),
			'keep_on_uninstall' => false,
			'resume_page_id'   => 0,
		);
	}

	/**
	 * Default per-section display options.
	 *
	 * @return array
	 */
	public static function default_section_opts() {
		return array(
			'github'  => array(
				'show_bio'    => true,
				'show_stats'  => true,
				'show_repos'  => true,
				'repos_count' => 6,
			),
			'plugins'      => array( 'count' => 8 ),
			'themes'       => array( 'count' => 8 ),
			'photos'       => array( 'count' => 9 ),
			'favorites'    => array( 'count' => 8 ),
			'events'       => array( 'count' => 10 ),
			'activity'     => array( 'count' => 8 ),
			'translations' => array( 'count' => 10 ),
		);
	}

	/**
	 * Get the effective options for one section (saved merged over defaults).
	 *
	 * @param string $section_id Section ID.
	 * @return array
	 */
	public static function section_opts( $section_id ) {
		$defaults = self::default_section_opts();
		$default  = isset( $defaults[ $section_id ] ) ? $defaults[ $section_id ] : array();
		$saved    = self::get( 'section_opts', array() );
		$saved    = isset( $saved[ $section_id ] ) && is_array( $saved[ $section_id ] ) ? $saved[ $section_id ] : array();

		return array_merge( $default, $saved );
	}

	/**
	 * The effective display order of sections (saved order, or default).
	 *
	 * Any section missing from a saved order is appended in its default spot,
	 * so adding sections in a future version never drops them.
	 *
	 * @return array
	 */
	public static function get_section_order() {
		$saved   = self::get( 'section_order', array() );
		$default = Cresume_Snapshot::section_order();

		if ( ! is_array( $saved ) || empty( $saved ) ) {
			return $default;
		}

		$order = array();
		foreach ( $saved as $section_id ) {
			if ( in_array( $section_id, $default, true ) && ! in_array( $section_id, $order, true ) ) {
				$order[] = $section_id;
			}
		}

		foreach ( $default as $section_id ) {
			if ( ! in_array( $section_id, $order, true ) ) {
				$order[] = $section_id;
			}
		}

		return $order;
	}

	/**
	 * Optional in-memory settings override (used by the live preview to render
	 * unsaved values without touching the database).
	 *
	 * @var array|null
	 */
	private static $preview_override = null;

	/**
	 * Set (or clear with null) the in-memory settings override.
	 *
	 * @param array|null $settings Override settings, or null to clear.
	 */
	public static function set_preview_override( $settings ) {
		self::$preview_override = is_array( $settings ) ? $settings : null;
	}

	/**
	 * Get all settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		if ( null !== self::$preview_override ) {
			return wp_parse_args( self::$preview_override, self::defaults() );
		}

		$saved = get_option( self::OPTION, array() );

		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::get_all();

		return isset( $all[ $key ] ) ? $all[ $key ] : $default;
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_head', array( $this, 'hide_menu_entry' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_menu' ), 80 );
		add_filter( 'plugin_action_links_' . plugin_basename( CRESUME_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * URL of the settings screen. It stays under options-general.php for a
	 * stable URL and hook, even though it is hidden from the Settings menu.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Register the settings page (hidden from the Settings submenu later, in
	 * hide_menu_entry()).
	 *
	 * The page stays registered (reachable at the same URL, same
	 * `settings_page_contributor-resume` hook the admin assets rely on) but no
	 * longer clutters the Settings menu: it now lives in the admin-bar account
	 * menu, with a Settings link on the Plugins row as a second entry point.
	 */
	public function add_menu() {
		add_options_page(
			__( 'Contributor Résumé, Rank and Competitor Tracker', 'contributor-resume' ),
			__( 'Contributor Résumé, Rank and Competitor Tracker', 'contributor-resume' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Hide the page from the Settings submenu.
	 *
	 * Runs on admin_head, not admin_menu: core reads the screen title from the
	 * submenu entry at the top of wp-admin/admin-header.php, so removing it
	 * earlier left the heading and the browser title empty (and a PHP 8.1+
	 * strip_tags() deprecation). admin_head still fires before the menu prints.
	 */
	public function hide_menu_entry() {
		remove_submenu_page( 'options-general.php', self::PAGE );
	}

	/**
	 * Add the settings link to the admin-bar account menu (profile flyout),
	 * just above Log Out. Admins only.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public function admin_bar_menu( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Grab Log Out so we can keep it last: nodes render in insertion order
		// within a group, and re-adding a node appends it to the end.
		$logout = $wp_admin_bar->get_node( 'logout' );

		$wp_admin_bar->add_node(
			array(
				'id'     => 'cresume-settings',
				'parent' => 'user-actions',
				'title'  => __( 'Contributor Résumé', 'contributor-resume' ),
				'href'   => self::page_url(),
			)
		);

		if ( Cresume_Stats::enabled() ) {
			$wp_admin_bar->add_node(
				array(
					'id'     => 'cresume-stats',
					'parent' => 'user-actions',
					'title'  => __( 'WordPress.org stats', 'contributor-resume' ),
					'href'   => Cresume_Stats_Admin::page_url(),
				)
			);
		}

		if ( $logout ) {
			$wp_admin_bar->remove_node( 'logout' );
			$wp_admin_bar->add_node( (array) $logout );
		}
	}

	/**
	 * Add a Settings link to the plugin row on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::page_url() ),
			esc_html__( 'Settings', 'contributor-resume' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Register the option.
	 */
	public function register_setting() {
		register_setting(
			'cresume_options',
			self::OPTION,
			array(
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize on save; a changed username warms the cache in the background.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$current   = self::get_all();
		$sanitized = $current;

		// "Restore defaults" resets appearance, layout and section settings to
		// their factory values, but keeps the connection settings (usernames,
		// token, chosen page, uninstall preference) so the résumé keeps working.
		if ( ! empty( $input['restore_defaults'] ) ) {
			$defaults = self::defaults();

			foreach ( array( 'wporg_username', 'github_username', 'github_token', 'resume_page_id', 'keep_on_uninstall' ) as $cresume_keep ) {
				$defaults[ $cresume_keep ] = $current[ $cresume_keep ];
			}

			return $defaults;
		}

		if ( isset( $input['wporg_username'] ) ) {
			$sanitized['wporg_username'] = sanitize_user( $input['wporg_username'] );
		}

		if ( isset( $input['github_username'] ) ) {
			$sanitized['github_username'] = sanitize_user( $input['github_username'] );
		}

		if ( isset( $input['github_token'] ) ) {
			$sanitized['github_token'] = sanitize_text_field( $input['github_token'] );
		}

		$sanitized['keep_on_uninstall'] = ! empty( $input['keep_on_uninstall'] );

		if ( isset( $input['resume_page_id'] ) ) {
			$page_id                     = absint( $input['resume_page_id'] );
			$sanitized['resume_page_id'] = ( $page_id && 'page' === get_post_type( $page_id ) ) ? $page_id : 0;

			// Selecting a page should actually make it show the résumé: if the
			// chosen page has neither the block nor the shortcode, append the
			// shortcode to it (never replaces existing content).
			if (
				! self::$suppress_side_effects
				&& $sanitized['resume_page_id']
				&& $sanitized['resume_page_id'] !== (int) $current['resume_page_id']
			) {
				self::ensure_shortcode_on_page( $sanitized['resume_page_id'] );
			}
		}

		if ( isset( $input['skin'] ) && in_array( $input['skin'], array( 'modern', 'classic', 'mono' ), true ) ) {
			$sanitized['skin'] = $input['skin'];
		}

		if ( isset( $input['accent'] ) ) {
			$sanitized['accent'] = sanitize_hex_color( $input['accent'] );
		}

		$sanitized['use_theme_accent'] = ! empty( $input['use_theme_accent'] );
		$sanitized['animate_counters'] = ! empty( $input['animate_counters'] );

		if ( isset( $input['radius'] ) ) {
			$sanitized['radius'] = (string) min( 24, absint( $input['radius'] ) );
		}

		if ( isset( $input['shadow'] ) && in_array( $input['shadow'], array( 'none', 'subtle', 'medium', 'strong' ), true ) ) {
			$sanitized['shadow'] = $input['shadow'];
		}

		if ( isset( $input['dark_mode'] ) && in_array( $input['dark_mode'], array( 'auto', 'light', 'dark' ), true ) ) {
			$sanitized['dark_mode'] = $input['dark_mode'];
		}

		if ( isset( $input['columns'] ) ) {
			$sanitized['columns'] = min( 6, max( 1, absint( $input['columns'] ) ) );
		}

		$sanitized['compact'] = ! empty( $input['compact'] );

		if ( isset( $input['sections'] ) && is_array( $input['sections'] ) ) {
			$defaults = self::defaults();
			foreach ( array_keys( $defaults['sections'] ) as $section_id ) {
				$sanitized['sections'][ $section_id ] = ! empty( $input['sections'][ $section_id ] );
			}
		}

		// Section order arrives as a comma-separated list from the sortable UI,
		// and as the stored array when update_option() runs saved settings back
		// through this callback (the "Check" button does, to keep the username).
		if ( isset( $input['section_order'] ) ) {
			$valid = Cresume_Snapshot::section_order();
			$order = array();
			$ids   = is_array( $input['section_order'] ) ? $input['section_order'] : explode( ',', (string) $input['section_order'] );

			foreach ( $ids as $section_id ) {
				$section_id = sanitize_key( $section_id );
				if ( in_array( $section_id, $valid, true ) && ! in_array( $section_id, $order, true ) ) {
					$order[] = $section_id;
				}
			}

			$sanitized['section_order'] = $order;
		}

		// Per-section options.
		if ( isset( $input['section_opts'] ) && is_array( $input['section_opts'] ) ) {
			$in = $input['section_opts'];

			$sanitized['section_opts']['github'] = array(
				'show_bio'    => ! empty( $in['github']['show_bio'] ),
				'show_stats'  => ! empty( $in['github']['show_stats'] ),
				'show_repos'  => ! empty( $in['github']['show_repos'] ),
				'repos_count' => isset( $in['github']['repos_count'] ) ? min( 24, max( 0, absint( $in['github']['repos_count'] ) ) ) : 6,
			);

			foreach ( array( 'plugins', 'themes', 'photos', 'favorites', 'events', 'activity', 'translations' ) as $grid ) {
				if ( isset( $in[ $grid ]['count'] ) ) {
					$sanitized['section_opts'][ $grid ] = array( 'count' => min( 24, max( 1, absint( $in[ $grid ]['count'] ) ) ) );
				}
			}
		}

		// New username → warm every source in the background right away.
		// Suppressed during live preview (sanitize runs on every keystroke there).
		if ( ! self::$suppress_side_effects && $sanitized['wporg_username'] && $sanitized['wporg_username'] !== $current['wporg_username'] ) {
			Cresume_Refresh::warm_up( $sanitized['wporg_username'], $sanitized['github_username'] );
			Cresume_Refresh::kick();

			// Stats follow the résumé author (no-op when stats are off).
			Cresume_Stats::follow_author( $sanitized['wporg_username'] );
		}

		return $sanitized;
	}

	/**
	 * When true, sanitize() skips background side effects (used by the preview).
	 *
	 * @var bool
	 */
	private static $suppress_side_effects = false;

	/**
	 * Toggle suppression of sanitize() side effects.
	 *
	 * @param bool $suppress Whether to suppress.
	 */
	public static function suppress_side_effects( $suppress ) {
		self::$suppress_side_effects = (bool) $suppress;
	}

	/**
	 * Make sure the chosen résumé page actually renders the résumé: if it has
	 * neither the block nor the shortcode, append the shortcode to its content.
	 * Never replaces existing content; skips if the user cannot edit the page.
	 *
	 * @param int $page_id Selected page ID.
	 */
	private static function ensure_shortcode_on_page( $page_id ) {
		if ( ! current_user_can( 'edit_post', $page_id ) ) {
			return;
		}

		$page = get_post( $page_id );

		if ( ! $page || 'page' !== $page->post_type ) {
			return;
		}

		if ( has_block( 'contributor-resume/resume', $page ) || has_shortcode( $page->post_content, 'contributor_resume' ) ) {
			return;
		}

		$content = '' !== trim( $page->post_content )
			? $page->post_content . "\n\n[contributor_resume]"
			: '[contributor_resume]';

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => $content,
			)
		);
	}

	/**
	 * Render the settings screen (Phase 1: onboarding-first single view).
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'contributor-resume' ) );
		}

		$settings   = self::get_all();
		$configured = ! empty( $settings['wporg_username'] );
		?>
		<div class="wrap cresume-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php
			if ( $configured ) {
				Cresume_Stats_Admin::render_tabs( 'resume' );
			}
			?>

			<?php if ( ! $configured ) : ?>
				<p class="cresume-intro">
					<?php esc_html_e( 'Turn your WordPress.org contributions into a living résumé. Type your username, check what we can find, and publish it.', 'contributor-resume' ); ?>
				</p>
			<?php endif; ?>

			<div class="cresume-layout">
				<div class="cresume-main">

					<form method="post" action="options.php" id="cresume-settings-form">
						<?php settings_fields( 'cresume_options' ); ?>

						<div class="cresume-card">
							<h2><?php esc_html_e( 'Who are you?', 'contributor-resume' ); ?></h2>

							<table class="form-table" role="presentation">
								<tr>
									<th scope="row">
										<label for="cresume-wporg"><?php esc_html_e( 'WordPress.org username', 'contributor-resume' ); ?></label>
									</th>
									<td>
										<input type="text" id="cresume-wporg"
											name="<?php echo esc_attr( self::OPTION ); ?>[wporg_username]"
											value="<?php echo esc_attr( $settings['wporg_username'] ); ?>"
											class="regular-text" placeholder="fernandot" autocomplete="off" />
										<p class="description">
											<?php esc_html_e( 'The one from your profiles.wordpress.org page.', 'contributor-resume' ); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="cresume-github"><?php esc_html_e( 'GitHub username (optional)', 'contributor-resume' ); ?></label>
									</th>
									<td>
										<input type="text" id="cresume-github"
											name="<?php echo esc_attr( self::OPTION ); ?>[github_username]"
											value="<?php echo esc_attr( $settings['github_username'] ); ?>"
											class="regular-text" placeholder="fernandotellado" autocomplete="off" />
										<p class="description">
											<?php esc_html_e( 'Adds your open source work. No token needed.', 'contributor-resume' ); ?>
										</p>
									</td>
								</tr>
							</table>

							<p class="cresume-actions">
								<button type="button" class="button button-primary button-hero" id="cresume-check">
									<?php esc_html_e( 'Check &amp; build my résumé', 'contributor-resume' ); ?>
								</button>
							</p>

							<div class="cresume-probe" id="cresume-probe" hidden>
								<h3><?php esc_html_e( 'What we found', 'contributor-resume' ); ?></h3>
								<ul class="cresume-probe-list" id="cresume-probe-list"></ul>

								<div class="cresume-success" id="cresume-success" hidden>
									<p class="cresume-success__title"><?php esc_html_e( 'Your résumé is ready 🎉', 'contributor-resume' ); ?></p>
									<p class="cresume-actions">
										<button type="button" class="button button-primary" id="cresume-create-page">
											<?php esc_html_e( 'Create my résumé page', 'contributor-resume' ); ?>
										</button>
										<button type="button" class="button" id="cresume-copy-shortcode" data-shortcode="[contributor_resume]">
											<?php esc_html_e( 'Copy shortcode', 'contributor-resume' ); ?>
										</button>
										<a class="button" href="<?php echo esc_url( self::page_url() ); ?>">
											<?php esc_html_e( 'Go to settings', 'contributor-resume' ); ?>
										</a>
									</p>
									<p class="description">
										<?php esc_html_e( 'Or just add the "Contributor Résumé" block to any page.', 'contributor-resume' ); ?>
									</p>
								</div>
							</div>
						</div>

						<?php if ( $configured ) : ?>
							<?php $this->render_sources_table( $settings ); ?>

							<?php $this->render_page_card( $settings ); ?>

							<div class="cresume-card">
								<?php $this->render_display_panel( $settings ); ?>

								<p class="cresume-actions cresume-actions--save">
									<?php submit_button( __( 'Save all settings', 'contributor-resume' ), 'primary', 'submit', false ); ?>
									<button type="submit" class="button cresume-restore-defaults"
										name="<?php echo esc_attr( self::OPTION ); ?>[restore_defaults]" value="1">
										<?php esc_html_e( 'Restore defaults', 'contributor-resume' ); ?>
									</button>
								</p>
							</div>
						<?php endif; ?>
					</form>

				</div>

				<?php if ( $configured ) : ?>
					<div class="cresume-side">
						<div class="cresume-card cresume-preview-card">
							<div class="cresume-preview-head">
								<h2><?php esc_html_e( 'Live preview', 'contributor-resume' ); ?></h2>
								<div class="cresume-viewport-toggle" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'contributor-resume' ); ?>">
									<button type="button" class="button button-small is-active" data-viewport="desktop" aria-pressed="true">
										<?php esc_html_e( 'Desktop', 'contributor-resume' ); ?>
									</button>
									<button type="button" class="button button-small" data-viewport="mobile" aria-pressed="false">
										<?php esc_html_e( 'Mobile', 'contributor-resume' ); ?>
									</button>
								</div>
							</div>
							<div class="cresume-preview-frame" id="cresume-preview-frame" data-viewport="desktop">
								<div class="cresume-preview" id="cresume-preview">
									<p class="cresume-preview__loading"><?php esc_html_e( 'Loading preview…', 'contributor-resume' ); ?></p>
								</div>
							</div>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Display panel (skin, colors, layout, sections + order).
	 *
	 * @param array $settings Current settings.
	 */
	private function render_display_panel( $settings ) {
		$opt = self::OPTION;
		?>
		<div class="cresume-display" id="cresume-display">
			<h3><?php esc_html_e( 'Appearance', 'contributor-resume' ); ?></h3>

			<fieldset class="cresume-field--group cresume-field--skins">
				<legend><?php esc_html_e( 'Style', 'contributor-resume' ); ?></legend>
				<div class="cresume-skins">
					<?php
					$skins = array(
						'modern'  => __( 'Modern', 'contributor-resume' ),
						'classic' => __( 'Classic', 'contributor-resume' ),
						'mono'    => __( 'Mono', 'contributor-resume' ),
					);
					foreach ( $skins as $skin_id => $skin_label ) :
						?>
						<label class="cresume-skin-card cresume-skin-card--<?php echo esc_attr( $skin_id ); ?>">
							<input type="radio" name="<?php echo esc_attr( $opt ); ?>[skin]" value="<?php echo esc_attr( $skin_id ); ?>"
								<?php checked( $settings['skin'], $skin_id ); ?> />
							<span class="cresume-skin-swatch" aria-hidden="true"></span>
							<span class="cresume-skin-name"><?php echo esc_html( $skin_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="cresume-appearance-grid">

				<div class="cresume-field">
					<label for="cresume-accent"><?php esc_html_e( 'Accent color', 'contributor-resume' ); ?></label>
				<span class="cresume-accent-row">
					<input type="color" id="cresume-accent" name="<?php echo esc_attr( $opt ); ?>[accent]"
						value="<?php echo esc_attr( $settings['accent'] ? $settings['accent'] : '#3858e9' ); ?>"
						<?php disabled( ! empty( $settings['use_theme_accent'] ) ); ?> />
					<label class="cresume-inline">
						<input type="checkbox" id="cresume-theme-accent" name="<?php echo esc_attr( $opt ); ?>[use_theme_accent]" value="1"
							<?php checked( ! empty( $settings['use_theme_accent'] ) ); ?> />
						<?php esc_html_e( 'Use theme accent', 'contributor-resume' ); ?>
					</label>
				</span>
			</div>

			<div class="cresume-field">
				<label for="cresume-radius"><?php esc_html_e( 'Corner radius', 'contributor-resume' ); ?></label>
				<input type="range" id="cresume-radius" name="<?php echo esc_attr( $opt ); ?>[radius]"
					min="0" max="24" value="<?php echo esc_attr( $settings['radius'] ); ?>" />
				<output class="cresume-range-val"><?php echo esc_html( $settings['radius'] ); ?>px</output>
			</div>

			<fieldset class="cresume-field">
				<legend><?php esc_html_e( 'Shadow', 'contributor-resume' ); ?></legend>
				<div class="cresume-chips">
					<?php foreach ( array( 'none', 'subtle', 'medium', 'strong' ) as $shadow ) : ?>
						<label class="cresume-chip-radio">
							<input type="radio" name="<?php echo esc_attr( $opt ); ?>[shadow]" value="<?php echo esc_attr( $shadow ); ?>"
								<?php checked( $settings['shadow'], $shadow ); ?> />
							<span><?php echo esc_html( ucfirst( $shadow ) ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			</div><!-- Style .cresume-appearance-grid -->
			</fieldset><!-- Style group -->

			<fieldset class="cresume-field--group">
			<legend><?php esc_html_e( 'Layout &amp; behaviour', 'contributor-resume' ); ?></legend>
			<div class="cresume-appearance-grid">

			<div class="cresume-field cresume-field--inline">
				<label for="cresume-columns"><?php esc_html_e( 'Grid columns', 'contributor-resume' ); ?></label>
				<select id="cresume-columns" name="<?php echo esc_attr( $opt ); ?>[columns]">
					<?php foreach ( range( 2, 6 ) as $cols ) : ?>
						<option value="<?php echo esc_attr( $cols ); ?>" <?php selected( $settings['columns'], $cols ); ?>><?php echo esc_html( $cols ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="cresume-field cresume-field--inline">
				<label for="cresume-dark"><?php esc_html_e( 'Dark mode', 'contributor-resume' ); ?></label>
				<select id="cresume-dark" name="<?php echo esc_attr( $opt ); ?>[dark_mode]">
					<?php
					$modes = array(
						'auto'  => __( 'Auto (follow visitor)', 'contributor-resume' ),
						'light' => __( 'Always light', 'contributor-resume' ),
						'dark'  => __( 'Always dark', 'contributor-resume' ),
					);
					foreach ( $modes as $mode => $mode_label ) :
						?>
						<option value="<?php echo esc_attr( $mode ); ?>" <?php selected( $settings['dark_mode'], $mode ); ?>><?php echo esc_html( $mode_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<label class="cresume-field cresume-inline">
				<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[compact]" value="1"
					<?php checked( ! empty( $settings['compact'] ) ); ?> />
				<?php esc_html_e( 'Compact layout (tighter spacing)', 'contributor-resume' ); ?>
			</label>

			<label class="cresume-field cresume-inline">
				<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[animate_counters]" value="1"
					<?php checked( ! empty( $settings['animate_counters'] ) ); ?> />
				<?php esc_html_e( 'Animate counters (count-up)', 'contributor-resume' ); ?>
			</label>

			</div><!-- Layout .cresume-appearance-grid -->
			</fieldset><!-- Layout group -->

			<h3><?php esc_html_e( 'Sections &amp; order', 'contributor-resume' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Toggle sections on or off, and drag to reorder them.', 'contributor-resume' ); ?></p>

			<ul class="cresume-sections-sortable" id="cresume-sections-sortable">
				<?php
				$labels = Cresume_Snapshot::section_labels();
				foreach ( self::get_section_order() as $section_id ) :
					$enabled = ! isset( $settings['sections'][ $section_id ] ) || false !== $settings['sections'][ $section_id ];
					?>
					<li class="cresume-sortable-item" data-section="<?php echo esc_attr( $section_id ); ?>">
						<span class="cresume-drag" aria-hidden="true">&#9783;</span>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[sections][<?php echo esc_attr( $section_id ); ?>]" value="1"
								<?php checked( $enabled ); ?> />
							<?php echo esc_html( $labels[ $section_id ] ); ?>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			<input type="hidden" id="cresume-section-order" name="<?php echo esc_attr( $opt ); ?>[section_order]"
				value="<?php echo esc_attr( implode( ',', self::get_section_order() ) ); ?>" />

			<h3><?php esc_html_e( 'Section options', 'contributor-resume' ); ?></h3>

			<?php $gh = self::section_opts( 'github' ); ?>
			<div class="cresume-optcols">
				<fieldset class="cresume-field--group">
					<legend><?php esc_html_e( 'GitHub — what to show', 'contributor-resume' ); ?></legend>
					<div class="cresume-optrow">
						<label class="cresume-inline">
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[section_opts][github][show_bio]" value="1" <?php checked( ! empty( $gh['show_bio'] ) ); ?> />
							<?php esc_html_e( 'Bio', 'contributor-resume' ); ?>
						</label>
						<label class="cresume-inline">
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[section_opts][github][show_stats]" value="1" <?php checked( ! empty( $gh['show_stats'] ) ); ?> />
							<?php esc_html_e( 'Followers & repo count', 'contributor-resume' ); ?>
						</label>
						<label class="cresume-inline">
							<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[section_opts][github][show_repos]" value="1" <?php checked( ! empty( $gh['show_repos'] ) ); ?> />
							<?php esc_html_e( 'Top repositories', 'contributor-resume' ); ?>
						</label>
					</div>
					<span class="cresume-inline-field">
						<label for="cresume-gh-repos"><?php esc_html_e( 'How many repos', 'contributor-resume' ); ?></label>
						<input type="number" id="cresume-gh-repos" min="1" max="24"
							name="<?php echo esc_attr( $opt ); ?>[section_opts][github][repos_count]"
							value="<?php echo esc_attr( $gh['repos_count'] ); ?>" />
					</span>
				</fieldset>

				<fieldset class="cresume-field--group">
					<legend><?php esc_html_e( 'How many items to show', 'contributor-resume' ); ?></legend>
					<div class="cresume-countgrid">
						<?php
						$grid_labels = array(
							'plugins'      => __( 'Plugins', 'contributor-resume' ),
							'themes'       => __( 'Themes', 'contributor-resume' ),
							'photos'       => __( 'Photos', 'contributor-resume' ),
							'favorites'    => __( 'Favorites', 'contributor-resume' ),
							'events'       => __( 'Events', 'contributor-resume' ),
							'activity'     => __( 'Activity', 'contributor-resume' ),
							'translations' => __( 'Locales', 'contributor-resume' ),
						);
						foreach ( $grid_labels as $grid => $grid_label ) :
							$grid_opts = self::section_opts( $grid );
							?>
							<span class="cresume-count">
								<label for="cresume-count-<?php echo esc_attr( $grid ); ?>"><?php echo esc_html( $grid_label ); ?></label>
								<input type="number" id="cresume-count-<?php echo esc_attr( $grid ); ?>" min="1" max="24"
									name="<?php echo esc_attr( $opt ); ?>[section_opts][<?php echo esc_attr( $grid ); ?>][count]"
									value="<?php echo esc_attr( $grid_opts['count'] ); ?>" />
							</span>
						<?php endforeach; ?>
					</div>
				</fieldset>
			</div>

			<h3><?php esc_html_e( 'Advanced', 'contributor-resume' ); ?></h3>
			<div class="cresume-optcols">
				<fieldset class="cresume-field--group">
					<legend><?php esc_html_e( 'GitHub token (optional)', 'contributor-resume' ); ?></legend>
					<p class="description">
						<?php esc_html_e( 'Not needed to show your GitHub profile. Only raises the API rate limit if you hit it. Use a token with no scopes (public data).', 'contributor-resume' ); ?>
					</p>
					<span class="cresume-token-row">
						<input type="password" id="cresume-github-token" class="regular-text" autocomplete="off"
							name="<?php echo esc_attr( $opt ); ?>[github_token]"
							value="<?php echo esc_attr( $settings['github_token'] ); ?>" />
						<button type="button" class="button" id="cresume-validate-token">
							<?php esc_html_e( 'Validate', 'contributor-resume' ); ?>
						</button>
						<span class="cresume-token-status" id="cresume-token-status" aria-live="polite"></span>
					</span>
				</fieldset>

				<fieldset class="cresume-field--group">
					<legend><?php esc_html_e( 'Uninstall', 'contributor-resume' ); ?></legend>
					<label class="cresume-inline">
						<input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[keep_on_uninstall]" value="1"
							<?php checked( ! empty( $settings['keep_on_uninstall'] ) ); ?> />
						<?php esc_html_e( 'Keep settings, stats history and competitors when the plugin is deleted', 'contributor-resume' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Off by default: deleting the plugin removes all its data, including the daily history of installs and positions, which cannot be collected again.', 'contributor-resume' ); ?>
					</p>
				</fieldset>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the résumé-page picker: choose an existing page or create a new one.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_page_card( $settings ) {
		$page_id = (int) $settings['resume_page_id'];
		?>
		<div class="cresume-card">
			<h2><?php esc_html_e( 'Résumé page', 'contributor-resume' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Choose the page that shows your résumé, or create a new one. If the page does not already include the résumé, the [contributor_resume] shortcode is added to it (below any existing content) when you save.', 'contributor-resume' ); ?>
			</p>
			<p class="cresume-page-row">
				<?php
				// wp_dropdown_pages() output is core-generated; echo=0 + wp_kses
				// keeps Plugin Check's escaping sniff happy (same as EUWC).
				echo wp_kses(
					wp_dropdown_pages(
						array(
							'name'              => self::OPTION . '[resume_page_id]',
							'id'                => 'cresume-page-id',
							'selected'          => $page_id,
							'show_option_none'  => __( '&mdash; Select a page &mdash;', 'contributor-resume' ),
							'option_none_value' => '0',
							'post_status'       => array( 'publish', 'draft', 'pending', 'private' ),
							'echo'              => 0,
						)
					),
					array(
						'select' => array(
							'name' => true,
							'id'   => true,
						),
						'option' => array(
							'value'    => true,
							'selected' => true,
						),
					)
				);
				?>
				<button type="button" class="button" id="cresume-create-page-2">
					<?php esc_html_e( 'Create a new résumé page', 'contributor-resume' ); ?>
				</button>
			</p>
			<p class="cresume-page-links" id="cresume-page-links"<?php echo $page_id ? '' : ' hidden'; ?>>
				<a href="<?php echo esc_url( (string) get_edit_post_link( $page_id ) ); ?>" id="cresume-page-edit" target="_blank" rel="noopener"><?php esc_html_e( 'Edit page', 'contributor-resume' ); ?></a>
				<span aria-hidden="true">·</span>
				<a href="<?php echo esc_url( (string) get_permalink( $page_id ) ); ?>" id="cresume-page-view" target="_blank" rel="noopener"><?php esc_html_e( 'View page', 'contributor-resume' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the data-sources status table.
	 *
	 * @param array $settings Current settings.
	 */
	private function render_sources_table( $settings ) {
		$states = Cresume_Snapshot::source_states( $settings['wporg_username'], $settings['github_username'] );
		?>
		<div class="cresume-card cresume-card--sources">
			<h2>
				<?php esc_html_e( 'Data sources', 'contributor-resume' ); ?>
				<button type="button" class="button button-small" id="cresume-recheck-all">
					<?php esc_html_e( 'Re-check all', 'contributor-resume' ); ?>
				</button>
			</h2>

			<table class="widefat striped cresume-sources-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Source', 'contributor-resume' ); ?></th>
						<th><?php esc_html_e( 'Status', 'contributor-resume' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'contributor-resume' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $states as $source_id => $state ) : ?>
						<tr data-source="<?php echo esc_attr( $source_id ); ?>">
							<td><?php echo esc_html( $state['label'] ); ?></td>
							<td class="cresume-src-status">
								<span class="cresume-chip cresume-chip--<?php echo esc_attr( $state['status'] ); ?>">
									<?php echo esc_html( $this->status_label( $state['status'] ) ); ?>
								</span>
							</td>
							<td class="cresume-src-age">
								<?php
								echo $state['age']
									? esc_html(
										sprintf(
											/* translators: %s: human time diff, e.g. "2 hours" */
											__( '%s ago', 'contributor-resume' ),
											$state['age']
										)
									)
									: '—';
								?>
							</td>
							<td>
								<?php if ( 'disabled' !== $state['status'] ) : ?>
									<button type="button" class="button button-small cresume-recheck">
										<?php esc_html_e( 'Re-check', 'contributor-resume' ); ?>
									</button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">
				<?php esc_html_e( 'Data is cached locally and refreshed in the background. Visitors never wait for these sources.', 'contributor-resume' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Human label for a source status.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	private function status_label( $status ) {
		$labels = array(
			'ok'          => __( 'OK', 'contributor-resume' ),
			'empty'       => __( 'Empty', 'contributor-resume' ),
			'unavailable' => __( 'Unavailable', 'contributor-resume' ),
			'pending'     => __( 'Not checked', 'contributor-resume' ),
			'disabled'    => __( 'Off', 'contributor-resume' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}
}
