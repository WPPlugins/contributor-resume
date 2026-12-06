<?php
/**
 * Year in review: settings screen, downloads and featured image.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The «Year in review» tab, next to Résumé and Stats.
 */
class Cresume_Year_Admin {

	/**
	 * Page slug.
	 */
	const PAGE = 'contributor-resume-year';

	/**
	 * Nonce of the notices after a form.
	 */
	const NOTICE_NONCE = 'cresume_year_notice';

	/**
	 * Block markup of a page that follows the settings (no year).
	 */
	const PAGE_BLOCK = '<!-- wp:contributor-resume/year /-->';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_head', array( $this, 'hide_menu_entry' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_cresume_year_toggle', array( $this, 'handle_toggle' ) );
		add_action( 'admin_post_cresume_year_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_cresume_year_image', array( $this, 'handle_image' ) );
		add_action( 'wp_ajax_cresume_year_featured', array( $this, 'ajax_featured' ) );
	}

	/**
	 * URL of the screen.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * URL that downloads an image. Built with add_query_arg(), not
	 * wp_nonce_url(), which escapes «&» for HTML.
	 *
	 * @param string     $kind passport|impact|story.
	 * @param int|string $year Year, or '' for the one the settings show.
	 * @return string
	 */
	public static function image_url( $kind, $year ) {
		return add_query_arg(
			array(
				'action'   => 'cresume_year_image',
				'kind'     => in_array( $kind, Cresume_Year_Image::kinds(), true ) ? $kind : 'passport',
				'year'     => '' === $year ? '' : absint( $year ),
				'_wpnonce' => wp_create_nonce( 'cresume_year_image' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Register the page (hidden from the Settings submenu, like its siblings).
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
	 * Hide the page from the Settings submenu (on admin_head, so core still
	 * reads the screen title from the entry).
	 */
	public function hide_menu_entry() {
		remove_submenu_page( 'options-general.php', self::PAGE );
	}

	/**
	 * Assets of the screen.
	 *
	 * @param string $hook_suffix Screen.
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'cresume-admin', CRESUME_URL . 'assets/css/admin.css', array(), CRESUME_VERSION );
		wp_enqueue_script( 'cresume-year-admin', CRESUME_URL . 'assets/js/year-admin.js', array(), CRESUME_VERSION, true );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Notices.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Messages after a form.
	 *
	 * @return array[] code => [type, text]
	 */
	private static function notice_messages() {
		return array(
			'enabled'       => array( 'success', __( 'The year in review is on. On 1 January it keeps the photo of the year that ends.', 'contributor-resume' ) ),
			'disabled'      => array( 'info', __( 'The year in review is off. The photos already kept and the posts already created stay.', 'contributor-resume' ) ),
			'no_user'       => array( 'error', __( 'Set your WordPress.org username first.', 'contributor-resume' ) ),
			'saved'         => array( 'success', __( 'Settings saved.', 'contributor-resume' ) ),
			'saved_enabled' => array( 'success', __( 'Settings saved. The year in review was turned on, because publishing it needs the photo kept on 1 January.', 'contributor-resume' ) ),
			'saved_created' => array( 'success', __( 'Settings saved. The post of the year that was waiting for an author was created with your account.', 'contributor-resume' ) ),
			'page_created'  => array( 'success', __( 'Settings saved. A draft page with the summary was created: review it and publish it.', 'contributor-resume' ) ),
			'page_added'    => array( 'success', __( 'Settings saved. The summary block was added at the end of the chosen page.', 'contributor-resume' ) ),
		);
	}

	/**
	 * URL of the screen with a notice.
	 *
	 * @param string $code Notice.
	 * @return string
	 */
	private static function notice_url( $code ) {
		return add_query_arg(
			array(
				'cresume_notice' => $code,
				'cresume_nonce'  => wp_create_nonce( self::NOTICE_NONCE ),
			),
			self::page_url()
		);
	}

	/**
	 * Print the notice of the last form, only with our nonce.
	 */
	private function render_notice() {
		if ( ! isset( $_GET['cresume_nonce'], $_GET['cresume_notice'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['cresume_nonce'] ) ), self::NOTICE_NONCE ) ) {
			return;
		}

		$code     = sanitize_key( wp_unslash( $_GET['cresume_notice'] ) );
		$messages = self::notice_messages();

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}
		?>
		<div class="notice notice-<?php echo esc_attr( $messages[ $code ][0] ); ?> is-dismissible">
			<p><?php echo esc_html( $messages[ $code ][1] ); ?></p>
		</div>
		<?php
	}

	/*
	 * ---------------------------------------------------------------------
	 * Screen.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Render the screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'contributor-resume' ) );
		}

		$username = Cresume_Year::username();
		?>
		<div class="wrap cresume-wrap cresume-year-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php Cresume_Stats_Admin::render_tabs( 'year' ); ?>

			<?php $this->render_notice(); ?>

			<?php if ( '' === $username ) : ?>
				<?php // Nothing to draw it from: the screen shows greyed out and disabled, as the tab. ?>
				<div class="notice notice-warning inline">
					<p>
						<?php esc_html_e( 'The year in review is drawn from your WordPress.org profile, and there is no username yet. Set it in the Résumé tab and this screen comes alive.', 'contributor-resume' ); ?>
						<a href="<?php echo esc_url( Cresume_Settings::page_url() ); ?>"><?php esc_html_e( 'Set your username', 'contributor-resume' ); ?></a>
					</p>
				</div>
				<fieldset class="cresume-year-off" disabled>
					<?php
					$this->render_status();
					$this->render_form( '' );
					?>
				</fieldset>
			<?php else : ?>
				<?php
				$this->render_status();
				$this->render_form( $username );
				?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * On/off card, years kept and what happened on 1 January.
	 */
	private function render_status() {
		$settings = Cresume_Year::all();
		$enabled  = ! empty( $settings['enabled'] );
		$current  = (int) wp_date( 'Y' );
		$years    = Cresume_Year_Photo::frozen_years();
		$done     = (array) $settings['state']['done'];
		?>
		<div class="cresume-card cresume-year-status">
			<h2><?php esc_html_e( 'Your year in WordPress', 'contributor-resume' ); ?></h2>

			<?php if ( $enabled ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: year, 2: next year */
						esc_html__( 'On. On 1 January %2$d the plugin keeps a photo of %1$d: your contributions on WordPress.org are counted over the last 12 months, so they only match the calendar year right after it ends.', 'contributor-resume' ),
						(int) $current,
						(int) $current + 1
					);
					?>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'A summary of your year on WordPress.org, as a passport, as big figures or in the style of your résumé, with images to share. You can place it with the «Your year in WordPress» block now: it shows the current year until today.', 'contributor-resume' ); ?></p>
				<p><?php esc_html_e( 'Off. Turn it on to keep a photo of each year on 1 January (the contributions of your profile are a rolling 12-month window) and, if you want, to create that year\'s post automatically.', 'contributor-resume' ); ?></p>
			<?php endif; ?>

			<?php if ( 'no_author' === $settings['state']['notice'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The post of the year was not created: the person who set it up can no longer write posts on this site. Save these settings again with your account.', 'contributor-resume' ); ?></p></div>
			<?php elseif ( ! empty( $settings['auto'] ) && 'post' === $settings['publish'] && ! Cresume_Year_Publisher::author( $settings ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The post of 1 January will not be created: the person who set it up can no longer write posts on this site. Save these settings again with your account.', 'contributor-resume' ); ?></p></div>
			<?php elseif ( 'insert_failed' === $settings['state']['notice'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The post of the year could not be created. It will be tried again in the next hour.', 'contributor-resume' ); ?></p></div>
			<?php endif; ?>

			<?php $cron = Cresume_Year::cron_status(); ?>
			<p class="description">
				<?php
				if ( 'server' === $cron['mode'] ) {
					esc_html_e( 'Scheduled tasks: your server runs them (WP-Cron is turned off in wp-config.php with DISABLE_WP_CRON).', 'contributor-resume' );
				} elseif ( 'alternate' === $cron['mode'] ) {
					esc_html_e( 'Scheduled tasks: WordPress runs them when the site gets visits, with its alternative method (ALTERNATE_WP_CRON).', 'contributor-resume' );
				} else {
					esc_html_e( 'Scheduled tasks: WordPress runs them when the site gets visits (WP-Cron).', 'contributor-resume' );
				}
				?>
			</p>
			<?php if ( $cron['late'] > HOUR_IN_SECONDS ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php
						printf(
							/* translators: %s: time, such as «3 hours» */
							esc_html__( 'Scheduled tasks are not running: the oldest one has been waiting for %s. Without them there is no photo of 1 January and no post. If this notice is still here after reloading the page, check Site Health.', 'contributor-resume' ),
							esc_html( human_time_diff( time() - $cron['late'] ) )
						);
						if ( 'server' === $cron['mode'] ) {
							echo ' ';
							esc_html_e( 'With WP-Cron turned off, your hosting has to call wp-cron.php from a server cron.', 'contributor-resume' );
						}
						?>
						<?php if ( current_user_can( 'view_site_health_checks' ) ) : ?>
							<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Open Site Health', 'contributor-resume' ); ?></a>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( $years ) : ?>
				<p class="cresume-year-kept">
					<strong><?php esc_html_e( 'Years kept:', 'contributor-resume' ); ?></strong>
					<?php
					$items = array();
					foreach ( $years as $year ) {
						$post_id = isset( $done[ $year ] ) ? absint( $done[ $year ] ) : 0;
						$link    = $post_id && get_post( $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : '';
						$items[] = $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( (string) $year ) . '</a>' : esc_html( (string) $year );
					}
					echo wp_kses( implode( ', ', $items ), array( 'a' => array( 'href' => true ) ) );
					?>
				</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cresume_year_toggle">
				<input type="hidden" name="enable" value="<?php echo $enabled ? '0' : '1'; ?>">
				<?php wp_nonce_field( 'cresume_year_toggle' ); ?>
				<?php if ( $enabled ) : ?>
					<?php submit_button( __( 'Turn off', 'contributor-resume' ), 'secondary', 'submit', false ); ?>
				<?php else : ?>
					<?php submit_button( __( 'Turn on the year in review', 'contributor-resume' ), 'primary', 'submit', false ); ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Settings form with the live preview.
	 *
	 * @param string $username Username.
	 */
	private function render_form( $username ) {
		$settings = Cresume_Year::all();
		$show     = $settings['show'];
		$current  = (int) wp_date( 'Y' );
		$photo    = Cresume_Year_Photo::get( $current, $username );
		$gd       = Cresume_Year_Image::available();
		$labels   = self::show_labels();
		$styles   = array(
			'passport' => __( 'Passport', 'contributor-resume' ),
			'impact'   => __( 'Impact', 'contributor-resume' ),
			'resume'   => __( 'Like your résumé', 'contributor-resume' ),
		);

		$off = array();
		foreach ( Cresume_Year::show_keys() as $key ) {
			if ( empty( $show[ $key ] ) ) {
				$off[] = 'cvy-off-' . $key;
			}
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cresume-year-form" data-cresume-year-form>
			<input type="hidden" name="action" value="cresume_year_save">
			<?php wp_nonce_field( 'cresume_year_save' ); ?>

			<div class="cresume-card">
				<h2><?php esc_html_e( 'How it looks', 'contributor-resume' ); ?></h2>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Style', 'contributor-resume' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Style', 'contributor-resume' ); ?></legend>
								<?php foreach ( $styles as $value => $label ) : ?>
									<label class="cresume-year-inline">
										<input type="radio" name="style" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['style'], $value ); ?> data-cresume-year-style>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'The style of the block when it does not choose one. Each block can pick another in the editor.', 'contributor-resume' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'What shows', 'contributor-resume' ); ?></th>
						<td>
							<fieldset class="cresume-year-checks">
								<legend class="screen-reader-text"><?php esc_html_e( 'What shows', 'contributor-resume' ); ?></legend>
								<?php foreach ( $labels as $key => $label ) : ?>
									<label>
										<input type="checkbox" name="show[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( ! empty( $show[ $key ] ) ); ?> data-cresume-year-show="<?php echo esc_attr( $key ); ?>">
										<?php echo esc_html( $label[0] ); ?>
										<?php if ( '' !== $label[1] ) : ?>
											<small class="description"><?php echo esc_html( $label[1] ); ?></small>
										<?php endif; ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'It applies to the three styles and to their images. What has no data that year does not show even if it is ticked.', 'contributor-resume' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php if ( $photo ) : ?>
					<h3 class="cresume-year-preview-title">
						<?php
						printf(
							/* translators: %d: year */
							esc_html__( 'Preview with your data of %d until today', 'contributor-resume' ),
							(int) $current
						);
						?>
					</h3>
					<?php foreach ( $styles as $value => $label ) : ?>
						<div class="cresume-year-preview <?php echo esc_attr( implode( ' ', $off ) ); ?>" data-cresume-year-preview="<?php echo esc_attr( $value ); ?>"<?php echo $value === $settings['style'] ? '' : ' hidden'; ?>>
							<?php
							echo Cresume_Year_Block::draw( $photo, $value, $show, false, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of templates/year/{passport,impact,resume}.php, which escape every value, with brackets made inert (Cresume_Renderer::render(), includes/class-cresume-renderer.php:29; block call at includes/year/class-cresume-year-block.php:182).
							?>
						</div>
					<?php endforeach; ?>
					<?php if ( ! empty( $photo['pending'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'Some data is still being read from WordPress.org in the background; it shows up in a few minutes.', 'contributor-resume' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="cresume-card">
				<h2><?php esc_html_e( 'Where it is published', 'contributor-resume' ); ?></h2>
				<?php $this->render_publish( $settings ); ?>
			</div>

			<div class="cresume-card">
				<h2><?php esc_html_e( 'Images to share', 'contributor-resume' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cresume-year-featured"><?php esc_html_e( 'Featured image', 'contributor-resume' ); ?></label></th>
						<td>
							<select id="cresume-year-featured" name="featured"<?php disabled( ! $gd ); ?>>
								<option value="passport" <?php selected( $settings['featured'], 'passport' ); ?>><?php esc_html_e( 'Open passport, 1200×630', 'contributor-resume' ); ?></option>
								<option value="impact" <?php selected( $settings['featured'], 'impact' ); ?>><?php esc_html_e( 'Impact, 1200×630', 'contributor-resume' ); ?></option>
								<option value="none" <?php selected( $settings['featured'], 'none' ); ?>><?php esc_html_e( 'None', 'contributor-resume' ); ?></option>
							</select>
							<?php if ( $gd ) : ?>
								<p class="description"><?php esc_html_e( 'The image of the post created on 1 January. SEO plugins use it for the preview on social networks.', 'contributor-resume' ); ?></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Not available: the images are drawn on the server with the GD extension of PHP and its FreeType support, which this site does not have. Ask your hosting to turn them on.', 'contributor-resume' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $gd && $photo ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Download', 'contributor-resume' ); ?></th>
							<td>
								<a class="button" href="<?php echo esc_url( self::image_url( 'passport', $current ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Passport, horizontal', 'contributor-resume' ); ?></a>
								<a class="button" href="<?php echo esc_url( self::image_url( 'impact', $current ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Impact, horizontal', 'contributor-resume' ); ?></a>
								<a class="button" href="<?php echo esc_url( self::image_url( 'story', $current ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Impact, vertical', 'contributor-resume' ); ?></a>
								<p class="description"><?php esc_html_e( 'Your year so far, with the items ticked above. If you changed them, save first. They open in a new tab.', 'contributor-resume' ); ?></p>
							</td>
						</tr>
					<?php endif; ?>
				</table>
			</div>

			<?php submit_button( __( 'Save Changes', 'contributor-resume' ) ); ?>
		</form>
		<?php
	}

	/**
	 * «Publish as» options.
	 *
	 * @param array $settings Settings.
	 */
	private function render_publish( array $settings ) {
		$categories = get_categories(
			array(
				'hide_empty' => false,
				'number'     => 200,
			)
		);
		$pages      = get_pages(
			array(
				'post_status' => array( 'publish', 'draft', 'private' ),
				'number'      => 300,
			)
		);
		$page_id    = absint( $settings['page_id'] );
		$page_link  = $page_id && get_post( $page_id ) ? get_edit_post_link( $page_id, 'raw' ) : '';
		?>
		<fieldset class="cresume-year-publish">
			<legend class="screen-reader-text"><?php esc_html_e( 'Publish as', 'contributor-resume' ); ?></legend>

			<p>
				<label>
					<input type="radio" name="publish" value="post" <?php checked( $settings['publish'], 'post' ); ?> data-cresume-year-publish>
					<strong><?php esc_html_e( 'One post per year (recommended)', 'contributor-resume' ); ?></strong>
				</label>
				<br><span class="description"><?php esc_html_e( 'Each year stays in its own post, with its figures frozen. It shows in your feed and on your blog.', 'contributor-resume' ); ?></span>
			</p>

			<div class="cresume-year-sub" data-cresume-year-sub="post"<?php echo 'post' === $settings['publish'] ? '' : ' hidden'; ?>>
				<p>
					<label>
						<input type="checkbox" name="auto" value="1" <?php checked( ! empty( $settings['auto'] ) ); ?> data-cresume-year-auto>
						<?php esc_html_e( 'Create the post automatically on 1 January', 'contributor-resume' ); ?>
					</label>
					<br><span class="description"><?php esc_html_e( 'Off by default. Without it, add the «Your year in WordPress» block to any post whenever you want.', 'contributor-resume' ); ?></span>
				</p>

				<div class="cresume-year-sub" data-cresume-year-sub="auto"<?php echo empty( $settings['auto'] ) ? ' hidden' : ''; ?>>
					<p>
						<label><input type="radio" name="status" value="publish" <?php checked( $settings['status'], 'publish' ); ?>> <?php esc_html_e( 'Publish it', 'contributor-resume' ); ?></label><br>
						<label><input type="radio" name="status" value="draft" <?php checked( $settings['status'], 'draft' ); ?>> <?php esc_html_e( 'Leave it as a draft to review it', 'contributor-resume' ); ?></label>
					</p>
					<p>
						<label><input type="checkbox" name="notify" value="1" <?php checked( ! empty( $settings['notify'] ) ); ?>> <?php esc_html_e( 'Email me when it is created', 'contributor-resume' ); ?></label>
					</p>
					<p>
						<label for="cresume-year-title"><?php esc_html_e( 'Title', 'contributor-resume' ); ?></label><br>
						<input type="text" class="regular-text" id="cresume-year-title" name="title" value="<?php echo esc_attr( $settings['title'] ); ?>" placeholder="<?php echo esc_attr( Cresume_Year::default_title() ); ?>" maxlength="200">
						<br><span class="description">
							<?php
							/* translators: {year} is a literal token, keep it as is. */
							esc_html_e( '{year} becomes the year. Empty, it uses the title shown in grey, in the language of the site.', 'contributor-resume' );
							?>
						</span>
					</p>
					<p>
						<label for="cresume-year-category"><?php esc_html_e( 'Category', 'contributor-resume' ); ?></label><br>
						<select id="cresume-year-category" name="category">
							<option value="0" <?php selected( absint( $settings['category'] ), 0 ); ?>><?php esc_html_e( 'Default category', 'contributor-resume' ); ?></option>
							<?php foreach ( $categories as $category ) : ?>
								<option value="<?php echo esc_attr( (string) $category->term_id ); ?>" <?php selected( absint( $settings['category'] ), (int) $category->term_id ); ?>><?php echo esc_html( $category->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				</div>
			</div>

			<p>
				<label>
					<input type="radio" name="publish" value="page" <?php checked( $settings['publish'], 'page' ); ?> data-cresume-year-publish>
					<strong><?php esc_html_e( 'A page that updates', 'contributor-resume' ); ?></strong>
				</label>
				<br><span class="description"><?php esc_html_e( 'Always the same address; on 1 January it moves to the year that just ended.', 'contributor-resume' ); ?></span>
			</p>

			<div class="cresume-year-sub" data-cresume-year-sub="page"<?php echo 'page' === $settings['publish'] ? '' : ' hidden'; ?>>
				<p>
					<label for="cresume-year-page"><?php esc_html_e( 'Page', 'contributor-resume' ); ?></label><br>
					<select id="cresume-year-page" name="page_id">
						<option value="new"><?php esc_html_e( 'Create a new page', 'contributor-resume' ); ?></option>
						<?php foreach ( $pages as $page ) : ?>
							<option value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php selected( $page_id, (int) $page->ID ); ?>><?php echo esc_html( '' !== $page->post_title ? $page->post_title : '#' . $page->ID ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $page_link ) : ?>
						<a href="<?php echo esc_url( $page_link ); ?>"><?php esc_html_e( 'Edit page', 'contributor-resume' ); ?></a>
					<?php endif; ?>
				</p>
				<p>
					<label><input type="radio" name="page_year" value="last" <?php checked( $settings['page_year'], 'last' ); ?>> <?php esc_html_e( 'Show the last year that ended', 'contributor-resume' ); ?></label>
					<br><span class="description"><?php esc_html_e( 'All year it shows the last one, whole. In December, the one that is ending, until today.', 'contributor-resume' ); ?></span>
				</p>
				<p>
					<label><input type="radio" name="page_year" value="current" <?php checked( $settings['page_year'], 'current' ); ?>> <?php esc_html_e( 'Show the current year, until today', 'contributor-resume' ); ?></label>
					<br><span class="description"><?php esc_html_e( 'It updates with each data refresh; on 1 January it starts from zero.', 'contributor-resume' ); ?></span>
				</p>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Labels of «What shows».
	 *
	 * @return array key => [label, note]
	 */
	public static function show_labels() {
		return array(
			'photo'     => array( __( 'Profile photo', 'contributor-resume' ), '' ),
			'contrib'   => array( __( 'Contributions of the year', 'contributor-resume' ), '' ),
			'teams'     => array( __( 'Share by team', 'contributor-resume' ), '' ),
			'strings'   => array( __( 'Strings translated and reviewed', 'contributor-resume' ), '' ),
			'badges'    => array( __( 'New badges', 'contributor-resume' ), '' ),
			'credits'   => array( __( 'Credits in core', 'contributor-resume' ), '' ),
			'events'    => array( __( 'Talks and organizing', 'contributor-resume' ), '' ),
			'plugins'   => array( __( 'New plugins', 'contributor-resume' ), '' ),
			'themes'    => array( __( 'New themes', 'contributor-resume' ), '' ),
			'hours'     => array( __( 'Hours pledged', 'contributor-resume' ), '' ),
			'downloads' => array( __( 'Downloads and installs', 'contributor-resume' ), __( 'They come from Stats, which is private: unticked by default.', 'contributor-resume' ) ),
			'signature' => array( __( 'Signature and machine-readable zone', 'contributor-resume' ), __( 'Passport only.', 'contributor-resume' ) ),
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Handlers.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Turn the year in review on or off.
	 */
	public function handle_toggle() {
		check_admin_referer( 'cresume_year_toggle' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$enable = isset( $_POST['enable'] ) && '1' === sanitize_key( wp_unslash( $_POST['enable'] ) );

		if ( $enable && '' === Cresume_Year::username() ) {
			wp_safe_redirect( self::notice_url( 'no_user' ) );
			exit;
		}

		if ( $enable ) {
			Cresume_Year::enable();
		} else {
			Cresume_Year::disable();
		}

		wp_safe_redirect( self::notice_url( $enable ? 'enabled' : 'disabled' ) );
		exit;
	}

	/**
	 * Save the settings.
	 */
	public function handle_save() {
		check_admin_referer( 'cresume_year_save' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		// The screen is disabled without a username: nothing to draw it from.
		if ( '' === Cresume_Year::username() ) {
			wp_safe_redirect( self::notice_url( 'no_user' ) );
			exit;
		}

		$current = Cresume_Year::all();

		$style   = isset( $_POST['style'] ) ? sanitize_key( wp_unslash( $_POST['style'] ) ) : '';
		$ticked  = isset( $_POST['show'] ) && is_array( $_POST['show'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['show'] ) ) : array();
		$publish = isset( $_POST['publish'] ) && 'page' === sanitize_key( wp_unslash( $_POST['publish'] ) ) ? 'page' : 'post';
		$status  = isset( $_POST['status'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['status'] ) ) ? 'draft' : 'publish';
		$year    = isset( $_POST['page_year'] ) && 'current' === sanitize_key( wp_unslash( $_POST['page_year'] ) ) ? 'current' : 'last';
		$title   = isset( $_POST['title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['title'] ) ) ) : '';
		$title   = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 200 ) : substr( $title, 0, 200 );
		$choice  = isset( $_POST['page_id'] ) ? sanitize_key( wp_unslash( $_POST['page_id'] ) ) : '';
		$wanted  = isset( $_POST['featured'] ) ? sanitize_key( wp_unslash( $_POST['featured'] ) ) : '';

		$show = array();
		foreach ( Cresume_Year::show_keys() as $key ) {
			$show[ $key ] = in_array( $key, $ticked, true );
		}

		$category = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0;
		if ( $category && ! term_exists( $category, 'category' ) ) {
			$category = 0;
		}

		// Without GD the select is disabled and not sent: keep the value.
		$featured = in_array( $wanted, array( 'passport', 'impact', 'none' ), true ) ? $wanted : $current['featured'];

		$changes = array(
			'style'     => in_array( $style, Cresume_Year::styles(), true ) ? $style : 'passport',
			'show'      => $show,
			'publish'   => $publish,
			'auto'      => 'post' === $publish && ! empty( $_POST['auto'] ),
			'status'    => $status,
			'notify'    => ! empty( $_POST['notify'] ),
			// The default title is never stored: empty means «the default, in
			// the language of the site» (a stored default would be frozen in
			// the language of whoever saved it).
			'title'     => Cresume_Year::default_title() === $title ? '' : $title,
			'category'  => $category,
			'page_year' => $year,
			'featured'  => $featured,
			'author'    => get_current_user_id(),
		);

		$notice = 'saved';

		if ( 'page' === $publish ) {
			$result = self::place_page( $choice );

			$changes['page_id'] = $result['page_id'];
			$notice             = '' !== $result['notice'] ? $result['notice'] : $notice;
		}

		Cresume_Year::update( $changes );

		// Publishing a closed year needs its photo, kept on 1 January.
		if ( ( $changes['auto'] || 'page' === $publish ) && ! Cresume_Year::enabled() ) {
			Cresume_Year::enable();
			$notice = 'saved' === $notice ? 'saved_enabled' : $notice;
		}

		// The heartbeat may create posts as the person who saved last: forget
		// the old «no author» warning.
		Cresume_Year::update_state( array( 'notice' => '' ) );
		delete_transient( Cresume_Year_Photo::LIVE_TRANSIENT );

		// Years left without their post because the person who set it up
		// could no longer write posts (marked 0): whoever saves now is the
		// author, so they are created now, not never (the heartbeat only
		// acts in January). Under the heartbeat's lock, so the two never
		// create the same year at once.
		if ( self::retry_without_author() ) {
			$notice = 'saved' === $notice ? 'saved_created' : $notice;
		}

		wp_safe_redirect( self::notice_url( $notice ) );
		exit;
	}

	/**
	 * Create the posts of the years skipped for lack of an author.
	 *
	 * @return int Posts created.
	 */
	private static function retry_without_author() {
		$done  = (array) Cresume_Year::all()['state']['done'];
		$years = array();

		foreach ( $done as $year => $post_id ) {
			if ( 0 === (int) $post_id && Cresume_Year_Photo::frozen( (int) $year ) ) {
				$years[] = (int) $year;
				unset( $done[ $year ] );
			}
		}

		if ( ! $years ) {
			return 0;
		}

		$token = Cresume_Stats_Lock::acquire( Cresume_Year::LOCK_OPTION, 10 * MINUTE_IN_SECONDS );

		if ( false === $token ) {
			return 0;
		}

		Cresume_Year::update_state( array( 'done' => $done ) );

		$created = 0;
		foreach ( $years as $year ) {
			$created += Cresume_Year_Publisher::run( $year ) ? 1 : 0;
		}

		Cresume_Stats_Lock::release( Cresume_Year::LOCK_OPTION, $token );

		return $created;
	}

	/**
	 * Create the page, or make sure the chosen one carries the block.
	 *
	 * @param string $choice 'new' or a page ID.
	 * @return array ['page_id', 'notice']
	 */
	private static function place_page( $choice ) {
		if ( 'new' === $choice ) {
			if ( ! current_user_can( 'publish_pages' ) && ! current_user_can( 'edit_pages' ) ) {
				return array(
					'page_id' => 0,
					'notice'  => '',
				);
			}

			$page_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_status'  => 'draft',
						'post_author'  => get_current_user_id(),
						'post_title'   => __( 'My year in WordPress', 'contributor-resume' ),
						'post_content' => self::PAGE_BLOCK,
					)
				),
				true
			);

			return array(
				'page_id' => is_wp_error( $page_id ) ? 0 : (int) $page_id,
				'notice'  => is_wp_error( $page_id ) ? '' : 'page_created',
			);
		}

		$page_id = absint( $choice );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( ! $page || 'page' !== $page->post_type || ! current_user_can( 'edit_post', $page_id ) ) {
			return array(
				'page_id' => 0,
				'notice'  => '',
			);
		}

		if ( has_block( 'contributor-resume/year', $page ) || has_shortcode( $page->post_content, 'contributor_resume_year' ) ) {
			return array(
				'page_id' => $page_id,
				'notice'  => '',
			);
		}

		$content = '' !== trim( $page->post_content ) ? $page->post_content . "\n\n" . self::PAGE_BLOCK : self::PAGE_BLOCK;

		wp_update_post(
			wp_slash(
				array(
					'ID'           => $page_id,
					'post_content' => $content,
				)
			)
		);

		return array(
			'page_id' => $page_id,
			'notice'  => 'page_added',
		);
	}

	/**
	 * Download an image of a year.
	 */
	public function handle_image() {
		check_admin_referer( 'cresume_year_image' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this.', 'contributor-resume' ), '', array( 'response' => 403 ) );
		}

		$kind     = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$value    = isset( $_GET['year'] ) ? sanitize_key( wp_unslash( $_GET['year'] ) ) : '';
		$settings = Cresume_Year::all();
		$year     = Cresume_Year_Photo::resolve_year( $value, $settings['page_year'] );
		$username = Cresume_Year::username();
		$photo    = '' !== $username ? Cresume_Year_Photo::get( $year, $username ) : null;

		if ( ! in_array( $kind, Cresume_Year_Image::kinds(), true ) ) {
			$kind = 'passport';
		}

		if ( ! $photo ) {
			wp_die( esc_html__( 'There is no photo of that year yet.', 'contributor-resume' ), '', array( 'response' => 404 ) );
		}

		$bytes = Cresume_Year_Image::png( $photo, $kind, $settings['show'] );

		if ( '' === $bytes ) {
			wp_die( esc_html__( 'This site cannot draw images: it needs the GD extension of PHP with FreeType support.', 'contributor-resume' ), '', array( 'response' => 500 ) );
		}

		nocache_headers();
		header( 'Content-Type: image/png' );
		header( 'Content-Disposition: attachment; filename="' . Cresume_Year_Image::filename( $year, $kind ) . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PNG bytes drawn by GD, sent as a download.
		exit;
	}

	/**
	 * Draw an image into the media library for the post being edited.
	 */
	public function ajax_featured() {
		check_ajax_referer( 'cresume_year_featured', 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$value   = isset( $_POST['year'] ) ? sanitize_key( wp_unslash( $_POST['year'] ) ) : '';

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change this.', 'contributor-resume' ) ), 403 );
		}

		if ( ! in_array( $kind, array( 'passport', 'impact' ), true ) ) {
			$kind = 'passport';
		}

		$settings      = Cresume_Year::all();
		$year          = Cresume_Year_Photo::resolve_year( $value, $settings['page_year'] );
		$attachment_id = Cresume_Year_Image::attach( $year, $kind, $post_id );

		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'The image could not be created. Check that there is a photo of that year and that the site can draw images (GD with FreeType).', 'contributor-resume' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'id'  => $attachment_id,
				'url' => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ),
			)
		);
	}
}
