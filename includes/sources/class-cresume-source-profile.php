<?php
/**
 * Data source: wordpress.org profile page (the master source).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches https://profiles.wordpress.org/{user}/ once and runs every section
 * parser over it. The raw HTML (~1 MB) is never cached: only the parsed
 * result (a few KB). Each parser is isolated — one section changing its
 * markup flips that section to 'unavailable' without touching the rest.
 */
class Cresume_Source_Profile extends Cresume_API_Client {

	/**
	 * Source ID.
	 *
	 * @var string
	 */
	const ID = 'profile';

	/**
	 * Profile base URL.
	 *
	 * @var string
	 */
	const PROFILE_URL = 'https://profiles.wordpress.org/';

	/**
	 * Section parsers run against the profile document.
	 *
	 * @return object[]
	 */
	private function parsers() {
		return array(
			new Cresume_Parser_Hero(),
			new Cresume_Parser_Impact(),
			new Cresume_Parser_Team_Focus(),
			new Cresume_Parser_Community(),
			new Cresume_Parser_Releases(),
			new Cresume_Parser_Time(),
			new Cresume_Parser_Translations(),
			new Cresume_Parser_Favorites(),
			new Cresume_Parser_Bio(),
			new Cresume_Parser_Job(),
			new Cresume_Parser_Activity(),
		);
	}

	/**
	 * Get the parsed profile sections for a username (SWR cached).
	 *
	 * @param array $args ['username' => wp.org username].
	 * @return array|WP_Error ['sections' => [id => ['status','data']]] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		$self = $this;

		return $this->get_cached(
			'cresume_profile_' . strtolower( $username ),
			self::PROFILE_URL . rawurlencode( $username ) . '/',
			self::ID,
			'html',
			array(),
			0,
			false,
			function ( $html ) use ( $self, $username ) {
				return $self->parse_document( $html, $username );
			}
		);
	}

	/**
	 * Force-refresh entry point used by the background worker and probes.
	 *
	 * @param array $args ['username' => ...].
	 * @return array|WP_Error
	 */
	public function refresh( $args ) {
		return $this->get_data( $args );
	}

	/**
	 * Live probe for the onboarding "Check" flow. Forces a fetch and returns
	 * a human summary of what was found.
	 *
	 * @param array $args ['username' => ...].
	 * @return array ['status' => ok|empty|unavailable, 'summary' => string, 'details' => array]
	 */
	public function probe( $args ) {
		self::set_force_refresh( true );
		$result = $this->get_data( $args );
		self::set_force_refresh( false );

		if ( is_wp_error( $result ) ) {
			return array(
				'status'  => 'unavailable',
				'summary' => $result->get_error_message(),
				'details' => array(),
			);
		}

		$hero   = isset( $result['sections']['hero'] ) ? $result['sections']['hero'] : null;
		$badges = ( $hero && 'ok' === $hero['status'] ) ? count( $hero['data']['badges'] ) : 0;
		$name   = ( $hero && 'ok' === $hero['status'] ) ? $hero['data']['name'] : '';

		if ( ! $name ) {
			return array(
				'status'  => 'unavailable',
				'summary' => __( 'Profile page found but could not be read.', 'contributor-resume' ),
				'details' => array(),
			);
		}

		// GitHub username straight from the profile's links block, so the
		// onboarding can offer it when the GitHub field was left empty.
		$github_detected = '';
		if ( $hero && 'ok' === $hero['status'] && ! empty( $hero['data']['links']['github']['url'] )
			&& preg_match( '#github\.com/([A-Za-z0-9-]+)#i', $hero['data']['links']['github']['url'], $m ) ) {
			$github_detected = $m[1];
		}

		return array(
			'status'  => 'ok',
			'summary' => sprintf(
				/* translators: 1: display name, 2: number of badges */
				_n( '%1$s, %2$d badge', '%1$s, %2$d badges', $badges, 'contributor-resume' ),
				$name,
				$badges
			),
			'details' => array(
				'name'            => $name,
				'avatar'          => ( $hero && ! empty( $hero['data']['avatar'] ) ) ? $hero['data']['avatar'] : '',
				'github_detected' => $github_detected,
			),
		);
	}

	/**
	 * Parse the profile HTML into per-section results.
	 *
	 * @param string $html     Raw profile HTML.
	 * @param string $username Username (for context in results).
	 * @return array|WP_Error Parsed sections; WP_Error if the document is not a profile at all.
	 */
	public function parse_document( $html, $username ) {
		if ( empty( $html ) || false === stripos( $html, 'wp-p2' ) ) {
			// Not the profile layout we know: treat as unreadable rather than caching junk.
			return new WP_Error(
				'cresume_profile_unreadable',
				__( 'The profile page has an unexpected format.', 'contributor-resume' )
			);
		}

		$previous = libxml_use_internal_errors( true );

		$doc = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath    = new DOMXPath( $doc );
		$sections = array();

		foreach ( $this->parsers() as $parser ) {
			try {
				$sections[ $parser->id() ] = $parser->parse( $xpath );
			} catch ( Throwable $e ) {
				// One broken parser never takes down the rest.
				$sections[ $parser->id() ] = array(
					'status' => 'unavailable',
					'data'   => null,
				);
			}
		}

		return array(
			'username' => $username,
			'sections' => $sections,
		);
	}
}
