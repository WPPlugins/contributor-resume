<?php
/**
 * Data source: WordPress.org support forums activity counters.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the topics-started / replies-created counters from the public forum
 * user page. They appear as plain text ("Topics Started: 133"), which is
 * stable and cheap to parse.
 */
class Cresume_Source_Forums extends Cresume_API_Client {

	const ID = 'forums';

	const USER_URL = 'https://wordpress.org/support/users/';

	/**
	 * Get the forum counters (SWR cached).
	 *
	 * @param array $args ['username' => ...].
	 * @return array|WP_Error ['topics' => int, 'replies' => int, 'url' => string] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		$self = $this;
		$url  = self::USER_URL . rawurlencode( $username ) . '/';

		return $this->get_cached(
			'cresume_forums_' . strtolower( $username ),
			$url,
			self::ID,
			'html',
			array(),
			0,
			false,
			function ( $html ) use ( $self, $url ) {
				return $self->parse( $html, $url );
			}
		);
	}

	/**
	 * Force-refresh entry point.
	 *
	 * @param array $args Source args.
	 * @return array|WP_Error
	 */
	public function refresh( $args ) {
		return $this->get_data( $args );
	}

	/**
	 * Live probe.
	 *
	 * @param array $args Source args.
	 * @return array
	 */
	public function probe( $args ) {
		self::set_force_refresh( true );
		$result = $this->get_data( $args );
		self::set_force_refresh( false );

		if ( is_wp_error( $result ) ) {
			return array( 'status' => 'unavailable', 'summary' => $result->get_error_message(), 'details' => array() );
		}

		$total = ( isset( $result['topics'] ) ? $result['topics'] : 0 ) + ( isset( $result['replies'] ) ? $result['replies'] : 0 );

		return array(
			'status'  => $total > 0 ? 'ok' : 'empty',
			'summary' => sprintf(
				/* translators: 1: topics started, 2: replies created */
				__( '%1$d topics, %2$d replies', 'contributor-resume' ),
				isset( $result['topics'] ) ? $result['topics'] : 0,
				isset( $result['replies'] ) ? $result['replies'] : 0
			),
			'details' => array( 'total' => $total ),
		);
	}

	/**
	 * Parse the counters out of the forum user page.
	 *
	 * @param string $html Raw HTML.
	 * @param string $url  Source URL (for the "view profile" link).
	 * @return array
	 */
	public function parse( $html, $url ) {
		$topics  = 0;
		$replies = 0;

		if ( preg_match( '/Topics Started[\s":>]*([\d,\.]+)/i', $html, $m ) ) {
			$topics = (int) preg_replace( '/[^0-9]/', '', $m[1] );
		}

		if ( preg_match( '/Replies Created[\s":>]*([\d,\.]+)/i', $html, $m ) ) {
			$replies = (int) preg_replace( '/[^0-9]/', '', $m[1] );
		}

		return array(
			'topics'  => $topics,
			'replies' => $replies,
			'url'     => esc_url_raw( $url ),
		);
	}
}
