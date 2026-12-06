<?php
/**
 * Data source: WordPress.org Plugins API (official).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches the author's plugins from api.wordpress.org (plugins/info 1.2).
 */
class Cresume_Source_Plugins extends Cresume_API_Client {

	/**
	 * Source ID.
	 *
	 * @var string
	 */
	const ID = 'plugins';

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	const API_URL = 'https://api.wordpress.org/plugins/info/1.2/';

	/**
	 * Get the author's plugins, normalized (SWR cached).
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
				'action'                             => 'query_plugins',
				'request[author]'                    => $username,
				'request[per_page]'                  => $per_page,
				'request[fields][icons]'             => 1,
				'request[fields][active_installs]'   => 1,
				'request[fields][downloaded]'        => 1,
				'request[fields][ratings]'           => 1,
				'request[fields][rating]'            => 1,
				'request[fields][short_description]' => 1,
				'request[fields][last_updated]'      => 1,
				'request[fields][added]'             => 1,
				'request[fields][num_ratings]'       => 1,
			),
			self::API_URL
		);

		return $this->get_cached(
			'cresume_plugins_' . strtolower( $username ) . '_n' . $per_page,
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
	 * review) would never fill. The default size keeps the job it always had.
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
	 * Force-refresh entry point (worker / probe).
	 *
	 * @param array $args Source args.
	 * @return array|WP_Error
	 */
	public function refresh( $args ) {
		return $this->get_data( $args );
	}

	/**
	 * Live probe for the onboarding "Check" flow.
	 *
	 * @param array $args Source args.
	 * @return array ['status', 'summary', 'details']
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

		$total = isset( $result['total'] ) ? (int) $result['total'] : 0;

		return array(
			'status'  => $total > 0 ? 'ok' : 'empty',
			'summary' => sprintf(
				/* translators: %d: number of plugins */
				_n( '%d plugin found', '%d plugins found', $total, 'contributor-resume' ),
				$total
			),
			'details' => array( 'total' => $total ),
		);
	}

	/**
	 * Normalize the API payload into the snapshot shape (small, render-ready).
	 *
	 * @param array $payload Raw API response.
	 * @return array|WP_Error
	 */
	public function normalize( $payload ) {
		if ( ! is_array( $payload ) || ! isset( $payload['plugins'] ) ) {
			return new WP_Error( 'cresume_bad_payload', __( 'Unexpected Plugins API response.', 'contributor-resume' ) );
		}

		$items = array();

		foreach ( (array) $payload['plugins'] as $plugin ) {
			$icon = '';

			if ( isset( $plugin['icons'] ) && is_array( $plugin['icons'] ) ) {
				foreach ( array( '2x', '1x', 'svg', 'default' ) as $size ) {
					if ( ! empty( $plugin['icons'][ $size ] ) ) {
						$icon = esc_url_raw( $plugin['icons'][ $size ] );
						break;
					}
				}
			}

			$slug = isset( $plugin['slug'] ) ? sanitize_key( $plugin['slug'] ) : '';

			$items[] = array(
				'slug'     => $slug,
				'name'     => isset( $plugin['name'] ) ? sanitize_text_field( html_entity_decode( $plugin['name'], ENT_QUOTES ) ) : '',
				'icon'     => $icon,
				'installs' => isset( $plugin['active_installs'] ) ? absint( $plugin['active_installs'] ) : 0,
				'rating'   => isset( $plugin['rating'] ) ? round( floatval( $plugin['rating'] ) / 20, 1 ) : 0,
				'excerpt'  => isset( $plugin['short_description'] ) ? sanitize_text_field( $plugin['short_description'] ) : '',
				'url'      => $slug ? 'https://wordpress.org/plugins/' . $slug . '/' : '',
				// Year in review: plugins first published in a given year.
				'added'    => isset( $plugin['added'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $plugin['added'] ) ? (string) $plugin['added'] : '',
				'ratings'  => isset( $plugin['num_ratings'] ) ? absint( $plugin['num_ratings'] ) : 0,
			);
		}

		$total = isset( $payload['info']['results'] ) ? absint( $payload['info']['results'] ) : count( $items );

		return array(
			'total' => $total,
			'items' => $items,
		);
	}
}
