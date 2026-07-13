<?php
/**
 * Admin AJAX endpoints: source probe, page creation.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All endpoints require manage_options + nonce.
 */
class Cresume_Ajax {

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'wp_ajax_cresume_probe', array( $this, 'probe' ) );
		add_action( 'wp_ajax_cresume_create_page', array( $this, 'create_page' ) );
		add_action( 'wp_ajax_cresume_preview', array( $this, 'preview' ) );
		add_action( 'wp_ajax_cresume_validate_token', array( $this, 'validate_token' ) );
	}

	/**
	 * Validate a GitHub token against the API (returns the login on success).
	 */
	public function validate_token() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'Enter a token first.', 'contributor-resume' ) ) );
		}

		$response = wp_remote_get(
			'https://api.github.com/user',
			array(
				'timeout' => 12,
				'headers' => array(
					'Accept'        => 'application/vnd.github+json',
					'Authorization' => 'Bearer ' . $token,
					'User-Agent'    => 'ContributorResume; WordPress',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid or expired token.', 'contributor-resume' ) ) );
		}

		$body  = json_decode( wp_remote_retrieve_body( $response ), true );
		$login = isset( $body['login'] ) ? sanitize_text_field( $body['login'] ) : '';

		wp_send_json_success(
			array(
				/* translators: %s: GitHub login the token belongs to */
				'message' => sprintf( __( 'Valid — authenticated as %s.', 'contributor-resume' ), $login ),
			)
		);
	}

	/**
	 * Authorize or die.
	 */
	private function authorize() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'contributor-resume' ) ), 403 );
		}
	}

	/**
	 * Probe one source live: fetches fresh data (this IS the warm-up) and
	 * returns a human summary for the onboarding row.
	 *
	 * POST: source (id), username.
	 */
	public function probe() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		$source_id = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$wporg     = isset( $_POST['username'] ) ? sanitize_user( wp_unslash( $_POST['username'] ) ) : '';
		$github    = isset( $_POST['github'] ) ? sanitize_text_field( wp_unslash( $_POST['github'] ) ) : '';

		$source = Cresume_Snapshot::source( $source_id );

		if ( ! $source || ! method_exists( $source, 'probe' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown source.', 'contributor-resume' ) ), 400 );
		}

		// GitHub is probed with its own username; everything else with wp.org.
		$username = ( 'github' === $source_id ) ? $github : $wporg;

		if ( ! $username ) {
			wp_send_json_error( array( 'message' => __( 'Username is required.', 'contributor-resume' ) ), 400 );
		}

		// Persist the usernames as they probe, so "Check" alone configures the
		// plugin (no separate Save required for the happy path).
		$settings = Cresume_Settings::get_all();
		$changed  = false;

		if ( $wporg && $settings['wporg_username'] !== $wporg ) {
			$settings['wporg_username'] = $wporg;
			$changed                    = true;
		}

		if ( $github && $settings['github_username'] !== $github ) {
			$settings['github_username'] = $github;
			$changed                     = true;
		}

		if ( $changed ) {
			update_option( Cresume_Settings::OPTION, $settings, false );
		}

		$result = $source->probe( array( 'username' => $username ) );

		wp_send_json_success( $result );
	}

	/**
	 * Render a live preview of the résumé with unsaved display settings.
	 *
	 * The posted form values are sanitized through the settings sanitizer and
	 * applied as an in-memory override, so the preview uses the exact same
	 * renderer as the frontend without persisting anything.
	 */
	public function preview() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		// The form is posted natively, so the option arrives as a nested array.
		// Sanitize every value up front with map_deep; Cresume_Settings::sanitize()
		// then validates each field against its own rules.
		$input = array();
		if ( isset( $_POST[ Cresume_Settings::OPTION ] ) && is_array( $_POST[ Cresume_Settings::OPTION ] ) ) {
			$input = map_deep( wp_unslash( $_POST[ Cresume_Settings::OPTION ] ), 'sanitize_text_field' );
		}

		$settings = new Cresume_Settings();

		Cresume_Settings::suppress_side_effects( true );
		$clean = $settings->sanitize( $input );
		Cresume_Settings::suppress_side_effects( false );

		// Render with the unsaved values, then restore the real settings.
		Cresume_Settings::set_preview_override( $clean );
		$html = ( new Cresume_Block() )->render( array() );
		Cresume_Settings::set_preview_override( null );

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Create the draft résumé page and hand back the edit URL.
	 */
	public function create_page() {
		check_ajax_referer( 'cresume_admin', 'nonce' );
		$this->authorize();

		$username = Cresume_Settings::get( 'wporg_username', '' );

		if ( ! $username ) {
			wp_send_json_error( array( 'message' => __( 'Set your username first.', 'contributor-resume' ) ), 400 );
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => sprintf(
					/* translators: %s: WordPress.org username */
					__( 'My WordPress résumé — %s', 'contributor-resume' ),
					$username
				),
				'post_content' => '<!-- wp:contributor-resume/resume /-->',
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			wp_send_json_error( array( 'message' => $page_id->get_error_message() ), 500 );
		}

		wp_send_json_success(
			array(
				'page_id'  => $page_id,
				'title'    => get_the_title( $page_id ),
				'edit_url' => get_edit_post_link( $page_id, 'raw' ),
			)
		);
	}
}
