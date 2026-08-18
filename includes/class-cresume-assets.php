<?php
/**
 * Asset loading.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conditional CSS/JS loading: frontend styles only when the block or
 * shortcode renders; editor script for the block UI; admin bundle only on
 * the settings screen.
 */
class Cresume_Assets {

	/**
	 * Whether frontend assets are already enqueued this request.
	 *
	 * @var bool
	 */
	private static $frontend_done = false;

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_canvas' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Register assets once.
	 */
	public function register() {
		wp_register_style(
			'cresume-resume',
			CRESUME_URL . 'assets/css/resume.css',
			array(),
			CRESUME_VERSION
		);

		wp_register_script(
			'cresume-countup',
			CRESUME_URL . 'assets/js/countup.js',
			array(),
			CRESUME_VERSION,
			true
		);

		wp_register_script(
			'cresume-lightbox',
			CRESUME_URL . 'assets/js/lightbox.js',
			array(),
			CRESUME_VERSION,
			true
		);

		wp_register_script(
			'cresume-readmore',
			CRESUME_URL . 'assets/js/readmore.js',
			array(),
			CRESUME_VERSION,
			true
		);
	}

	/**
	 * Enqueue the photo lightbox (called by the photos template when it renders).
	 */
	public static function enqueue_lightbox() {
		wp_enqueue_script( 'cresume-lightbox' );
	}

	/**
	 * Enqueue the bio read-more toggle (called by the bio template for long bios).
	 */
	public static function enqueue_readmore() {
		wp_enqueue_script( 'cresume-readmore' );
	}

	/**
	 * Enqueue frontend assets (called by the renderer when output happens).
	 *
	 * @param bool $animate Whether counters animate (loads countup.js).
	 */
	public static function enqueue_frontend( $animate = false ) {
		if ( self::$frontend_done ) {
			return;
		}

		wp_enqueue_style( 'cresume-resume' );

		if ( $animate ) {
			wp_enqueue_script( 'cresume-countup' );
		}

		self::$frontend_done = true;
	}

	/**
	 * Frontend styles inside the editor canvas.
	 *
	 * The post editor is iframed, and the iframe only collects what is
	 * enqueued on `enqueue_block_assets`: styles added on
	 * `enqueue_block_editor_assets` stay in the admin page, outside the
	 * canvas, so the block preview would render without a single `--cvr-*`
	 * token. WordPress 7.1 iframes the editor on every site, so this is the
	 * only hook that reaches the preview. The frontend keeps loading the
	 * stylesheet on demand from the renderer, hence the admin guard.
	 */
	public function enqueue_editor_canvas() {
		if ( ! is_admin() ) {
			return;
		}

		wp_enqueue_style( 'cresume-resume' );
	}

	/**
	 * Block editor bundle: the block UI script, which belongs to the admin
	 * page and not to the canvas (see enqueue_editor_canvas() for the styles).
	 */
	public function enqueue_editor() {
		wp_enqueue_script(
			'cresume-editor',
			CRESUME_URL . 'blocks/resume/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			CRESUME_VERSION,
			true
		);

		// The section list is defined once in PHP and shared with the editor.
		$sections = array();
		foreach ( Cresume_Snapshot::section_order() as $section_id ) {
			$sections[] = array(
				'key'   => $section_id,
				'label' => Cresume_Snapshot::section_labels()[ $section_id ],
			);
		}

		wp_localize_script(
			'cresume-editor',
			'cresumeEditor',
			array(
				'sections'    => $sections,
				'settingsUrl' => current_user_can( 'manage_options' ) ? Cresume_Settings::page_url() : '',
			)
		);

	}

	/**
	 * Admin bundle, only on our settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin( $hook_suffix ) {
		if ( 'settings_page_contributor-resume' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'cresume-admin',
			CRESUME_URL . 'assets/css/admin.css',
			array(),
			CRESUME_VERSION
		);

		// Frontend styles too: the live preview embeds the real render.
		wp_enqueue_style( 'cresume-resume' );

		wp_enqueue_script(
			'cresume-admin',
			CRESUME_URL . 'assets/js/admin.js',
			array( 'jquery', 'jquery-ui-sortable' ),
			CRESUME_VERSION,
			true
		);

		$sources = array();
		foreach ( Cresume_Snapshot::source_labels() as $id => $label ) {
			$sources[] = array(
				'id'     => $id,
				'label'  => $label,
				'github' => ( 'github' === $id ),
			);
		}

		wp_localize_script(
			'cresume-admin',
			'cresumeAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'cresume_admin' ),
				'sources'  => $sources,
				'i18n'     => array(
					'checking'    => __( 'Checking…', 'contributor-resume' ),
					'creating'    => __( 'Creating page…', 'contributor-resume' ),
					'copied'      => __( 'Copied!', 'contributor-resume' ),
					'genericFail' => __( 'Something went wrong. Try again.', 'contributor-resume' ),
					'needUser'    => __( 'Type your WordPress.org username first.', 'contributor-resume' ),
					'pageCreated' => __( 'Draft page created. Save your settings to keep it selected.', 'contributor-resume' ),
					'githubDetected' => __( 'GitHub (found on your profile)', 'contributor-resume' ),
					'confirmRestore' => __( 'Restore the default appearance and section settings? Your usernames, token and chosen page are kept.', 'contributor-resume' ),
				),
			)
		);
	}
}
