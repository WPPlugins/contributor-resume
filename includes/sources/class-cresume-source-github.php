<?php
/**
 * Data source: GitHub public profile + repos (no token required).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches the user's public GitHub profile and top repositories by stars.
 * Unauthenticated requests (60/h) are plenty with caching; an optional token
 * only raises the rate limit.
 */
class Cresume_Source_Github extends Cresume_API_Client {

	const ID = 'github';

	const API_URL = 'https://api.github.com/users/';

	/**
	 * Get the GitHub profile + top repos, normalized (SWR cached).
	 *
	 * @param array $args ['username' => GitHub login].
	 * @return array|WP_Error or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username = isset( $args['username'] ) ? $this->sanitize_login( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid GitHub username is required.', 'contributor-resume' ) );
		}

		$cache_key = 'cresume_github_' . strtolower( $username );
		$self      = $this;

		// The profile call drives caching; repos are fetched inside the transform
		// so the whole GitHub section lands as one cached blob.
		return $this->get_cached(
			$cache_key,
			self::API_URL . rawurlencode( $username ),
			self::ID,
			'json',
			$this->request_args(),
			0,
			false,
			function ( $profile ) use ( $self, $username ) {
				return $self->normalize( $profile, $username );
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

		$repos = isset( $result['repos'] ) ? (int) $result['repos'] : 0;

		return array(
			'status'  => 'ok',
			'summary' => sprintf(
				/* translators: 1: GitHub display name, 2: public repo count */
				__( '%1$s, %2$d public repos', 'contributor-resume' ),
				$result['name'] ? $result['name'] : $result['login'],
				$repos
			),
			'details' => array( 'repos' => $repos ),
		);
	}

	/**
	 * Request args (adds the optional token as Bearer auth).
	 *
	 * @return array
	 */
	private function request_args() {
		$args  = array( 'headers' => array( 'Accept' => 'application/vnd.github+json' ) );
		$token = Cresume_Settings::get( 'github_token', '' );

		if ( $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		return $args;
	}

	/**
	 * Sanitize a GitHub login (alnum + single hyphens).
	 *
	 * @param string $raw Raw input.
	 * @return string
	 */
	private function sanitize_login( $raw ) {
		$raw = trim( (string) $raw );

		return preg_match( '/^[A-Za-z0-9](?:[A-Za-z0-9]|-(?=[A-Za-z0-9])){0,38}$/', $raw ) ? $raw : '';
	}

	/**
	 * Normalize the profile + fetch top repos.
	 *
	 * @param array  $profile  GitHub user object.
	 * @param string $username GitHub login.
	 * @return array|WP_Error
	 */
	public function normalize( $profile, $username ) {
		if ( ! is_array( $profile ) || empty( $profile['login'] ) ) {
			return new WP_Error( 'cresume_bad_payload', __( 'Unexpected GitHub response.', 'contributor-resume' ) );
		}

		$top = array();

		$repos = $this->get_json(
			self::API_URL . rawurlencode( $username ) . '/repos?per_page=100&sort=updated',
			$this->request_args()
		);

		if ( ! is_wp_error( $repos ) && is_array( $repos ) ) {
			$own = array_filter(
				$repos,
				function ( $repo ) {
					return is_array( $repo ) && empty( $repo['fork'] );
				}
			);

			usort(
				$own,
				function ( $a, $b ) {
					return ( isset( $b['stargazers_count'] ) ? $b['stargazers_count'] : 0 ) <=> ( isset( $a['stargazers_count'] ) ? $a['stargazers_count'] : 0 );
				}
			);

			foreach ( array_slice( $own, 0, 24 ) as $repo ) {
				$top[] = array(
					'name'  => sanitize_text_field( $repo['name'] ),
					'stars' => isset( $repo['stargazers_count'] ) ? absint( $repo['stargazers_count'] ) : 0,
					'lang'  => isset( $repo['language'] ) ? sanitize_text_field( (string) $repo['language'] ) : '',
					'desc'  => isset( $repo['description'] ) ? sanitize_text_field( (string) $repo['description'] ) : '',
					'url'   => isset( $repo['html_url'] ) ? esc_url_raw( $repo['html_url'] ) : '',
				);
			}
		}

		return array(
			'login'     => sanitize_text_field( $profile['login'] ),
			'name'      => isset( $profile['name'] ) ? sanitize_text_field( (string) $profile['name'] ) : '',
			'bio'       => isset( $profile['bio'] ) ? sanitize_text_field( (string) $profile['bio'] ) : '',
			'avatar'    => isset( $profile['avatar_url'] ) ? esc_url_raw( $profile['avatar_url'] ) : '',
			'url'       => isset( $profile['html_url'] ) ? esc_url_raw( $profile['html_url'] ) : '',
			'followers' => isset( $profile['followers'] ) ? absint( $profile['followers'] ) : 0,
			'repos'     => isset( $profile['public_repos'] ) ? absint( $profile['public_repos'] ) : 0,
			'top_repos' => $top,
		);
	}
}
