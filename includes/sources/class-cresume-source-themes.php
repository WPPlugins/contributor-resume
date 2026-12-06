<?php
/**
 * Data source: WordPress.org Themes API (official).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches the author's themes from api.wordpress.org (themes/info 1.2):
 * screenshot, rating, active installs and the date each theme entered the
 * directory (`creation_time`, for the year in review).
 */
class Cresume_Source_Themes extends Cresume_API_Client {

	const ID = 'themes';

	const API_URL = 'https://api.wordpress.org/themes/info/1.2/';

	/**
	 * Get the author's themes, normalized (SWR cached).
	 *
	 * @param array $args ['username' => ..., 'per_page' => int].
	 * @return array|WP_Error ['total' => int, 'items' => array] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';
		$per_page = isset( $args['per_page'] ) ? min( 48, max( 1, absint( $args['per_page'] ) ) ) : 24;

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		$url = add_query_arg(
			array(
				'action'                           => 'query_themes',
				'request[author]'                  => $username,
				'request[per_page]'                => $per_page,
				'request[fields][screenshot_url]'  => 1,
				'request[fields][ratings]'         => 1,
				'request[fields][active_installs]' => 1,
				'request[fields][creation_time]'   => 1,
				'request[fields][description]'     => 0,
			),
			self::API_URL
		);

		return $this->get_cached(
			'cresume_themes_' . strtolower( $username ) . '_n' . $per_page,
			$url,
			self::ID,
			'json',
			array(),
			0,
			false,
			array( $this, 'normalize' )
		);
	}

	/**
	 * Refresh job of a stale or missing list: it keeps the page size, or the
	 * worker would refresh the default 24 and a list of 48 (the year in
	 * review) would never fill. Same as the plugins source.
	 *
	 * @param string $url  URL being fetched.
	 * @param array  $args Request args.
	 * @return array
	 */
	protected function refresh_args( $url, $args ) {
		$out   = parent::refresh_args( $url, $args );
		$query = array();

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$per_page = isset( $query['request']['per_page'] ) ? absint( $query['request']['per_page'] ) : 24;

		if ( 24 !== $per_page ) {
			$out['per_page'] = $per_page;
		}

		return $out;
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

		$total = isset( $result['total'] ) ? (int) $result['total'] : 0;

		return array(
			'status'  => $total > 0 ? 'ok' : 'empty',
			'summary' => sprintf(
				/* translators: %d: number of themes */
				_n( '%d theme found', '%d themes found', $total, 'contributor-resume' ),
				$total
			),
			'details' => array( 'total' => $total ),
		);
	}

	/**
	 * Normalize the API payload into the snapshot shape.
	 *
	 * @param array $payload Raw API response.
	 * @return array|WP_Error
	 */
	public function normalize( $payload ) {
		if ( ! is_array( $payload ) || ! isset( $payload['themes'] ) ) {
			return new WP_Error( 'cresume_bad_payload', __( 'Unexpected Themes API response.', 'contributor-resume' ) );
		}

		$items = array();

		foreach ( (array) $payload['themes'] as $theme ) {
			$slug       = isset( $theme['slug'] ) ? sanitize_key( $theme['slug'] ) : '';
			$screenshot = isset( $theme['screenshot_url'] ) ? $theme['screenshot_url'] : '';

			// Themes API returns protocol-relative screenshot URLs.
			if ( $screenshot && 0 === strpos( $screenshot, '//' ) ) {
				$screenshot = 'https:' . $screenshot;
			}

			$items[] = array(
				'slug'       => $slug,
				'name'       => isset( $theme['name'] ) ? sanitize_text_field( html_entity_decode( $theme['name'], ENT_QUOTES ) ) : '',
				'screenshot' => esc_url_raw( $screenshot ),
				'rating'     => isset( $theme['rating'] ) ? round( floatval( $theme['rating'] ) / 20, 1 ) : 0,
				'ratings'    => isset( $theme['num_ratings'] ) ? absint( $theme['num_ratings'] ) : 0,
				'url'        => $slug ? 'https://wordpress.org/themes/' . $slug . '/' : '',
				'installs'   => isset( $theme['active_installs'] ) ? absint( $theme['active_installs'] ) : 0,
				// Year in review: themes that entered the directory in a given year.
				'added'      => isset( $theme['creation_time'] ) && preg_match( '/^(\d{4}-\d{2}-\d{2})/', (string) $theme['creation_time'], $date ) ? $date[1] : '',
			);
		}

		$total = isset( $payload['info']['results'] ) ? absint( $payload['info']['results'] ) : count( $items );

		return array(
			'total' => $total,
			'items' => $items,
		);
	}
}
