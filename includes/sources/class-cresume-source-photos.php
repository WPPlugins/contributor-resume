<?php
/**
 * Data source: WordPress.org Photo Directory.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the numeric Photos author ID from a username (via the public
 * author page body class) and fetches that author's photos.
 */
class Cresume_Source_Photos extends Cresume_API_Client {

	const ID = 'photos';

	const API_URL = 'https://wordpress.org/photos/wp-json/wp/v2/photos';

	const AUTHOR_URL = 'https://wordpress.org/photos/author/';

	/**
	 * Get the author's photos, normalized (SWR cached).
	 *
	 * @param array $args ['username' => ..., 'per_page' => int].
	 * @return array|WP_Error ['total' => int, 'items' => array] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';
		$per_page = isset( $args['per_page'] ) ? min( 24, max( 1, absint( $args['per_page'] ) ) ) : 24;

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		$user_id = $this->resolve_user_id( $username );

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		if ( ! $user_id ) {
			// No photos account: a real empty state, cached as such.
			return array( 'total' => 0, 'items' => array() );
		}

		$url = add_query_arg(
			array(
				'author'   => $user_id,
				'per_page' => $per_page,
				'_fields'  => 'id,link,title,photo-thumbnail-url',
			),
			self::API_URL
		);

		return $this->get_cached(
			'cresume_photos_' . strtolower( $username ) . '_n' . $per_page,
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
				/* translators: %d: number of photos */
				_n( '%d photo found', '%d photos found', $total, 'contributor-resume' ),
				$total
			),
			'details' => array( 'total' => $total ),
		);
	}

	/**
	 * Resolve username -> numeric Photos author ID (immutable, cached).
	 *
	 * The Photos site does not expose /users by slug, but the public author
	 * archive carries the ID in the WP-generated body class `author-{id}`.
	 *
	 * @param string $username WordPress.org username.
	 * @return int|WP_Error Author ID (0 if no photos account), or error/pending.
	 */
	private function resolve_user_id( $username ) {
		$cache_key = 'cresume_photos_uid_' . strtolower( $username );
		$entry     = Cresume_Cache::get_entry( $cache_key );

		if ( $entry && ! self::force_refresh_active() ) {
			return is_array( $entry['data'] ) && ! empty( $entry['data']['__negative'] ) ? 0 : absint( $entry['data'] );
		}

		if ( ! self::network_allowed() ) {
			Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );

			return self::pending_error();
		}

		$html = $this->get_html( self::AUTHOR_URL . rawurlencode( $username ) . '/' );

		if ( is_wp_error( $html ) ) {
			$data = $html->get_error_data();
			if ( is_array( $data ) && isset( $data['status'] ) && 404 === $data['status'] ) {
				Cresume_Cache::set( $cache_key, 0, self::ID, DAY_IN_SECONDS );
				return 0;
			}
			return $html;
		}

		$user_id = 0;
		if ( preg_match( '/\bauthor-(\d+)\b/', $html, $m ) ) {
			$user_id = absint( $m[1] );
		}

		// Author IDs never change: cache as immutable when found, short-lived when not.
		Cresume_Cache::set( $cache_key, $user_id, self::ID, $user_id ? 0 : DAY_IN_SECONDS, (bool) $user_id );

		return $user_id;
	}

	/**
	 * Normalize the API payload into the snapshot shape.
	 *
	 * @param array $payload Raw API response.
	 * @return array|WP_Error
	 */
	public function normalize( $payload ) {
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'cresume_bad_payload', __( 'Unexpected Photos API response.', 'contributor-resume' ) );
		}

		$items = array();

		foreach ( $payload as $photo ) {
			if ( ! is_array( $photo ) ) {
				continue;
			}

			// The Photos REST API exposes a ready-made thumbnail under this key.
			$thumb = isset( $photo['photo-thumbnail-url'] ) ? $photo['photo-thumbnail-url'] : '';

			if ( ! $thumb ) {
				continue;
			}

			// Derive a larger version by dropping the -WxH size suffix.
			$full = preg_replace( '/-\d+x\d+(\.\w+)(\?.*)?$/', '$1', $thumb );

			$items[] = array(
				'thumb' => esc_url_raw( $thumb ),
				'full'  => esc_url_raw( $full ? $full : $thumb ),
				'link'  => isset( $photo['link'] ) ? esc_url_raw( $photo['link'] ) : '',
				'title' => isset( $photo['title']['rendered'] ) ? sanitize_text_field( $photo['title']['rendered'] ) : '',
			);
		}

		return array(
			'total' => count( $items ),
			'items' => $items,
		);
	}
}
