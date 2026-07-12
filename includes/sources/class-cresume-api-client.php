<?php
/**
 * Base HTTP client with SWR caching, network guard and negative caching.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core guarantees:
 * - Public frontend requests NEVER wait for HTTP: on a miss they return a
 *   `cresume_pending` error and queue a background refresh; stale hits are
 *   served as-is and refreshed in the background.
 * - Permanent failures (404/410) are negative-cached, so a dead URL returns
 *   `cresume_unavailable` for 12 hours instead of retrying forever.
 */
class Cresume_API_Client {

	/**
	 * Whether live HTTP requests are allowed in this request context.
	 * False only for public frontend views by visitors.
	 *
	 * @var bool
	 */
	protected static $network_allowed = true;

	/**
	 * When true (background worker), cached reads are skipped and refetched.
	 * Immutable entries are still served from cache.
	 *
	 * @var bool
	 */
	protected static $force_refresh = false;

	/**
	 * Negative-cache TTL for permanent failures.
	 *
	 * @var int
	 */
	const NEGATIVE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Default request arguments.
	 *
	 * @var array
	 */
	protected $default_args = array(
		'timeout'    => 15,
		'user-agent' => 'ContributorResume; WordPress',
	);

	/**
	 * Allow or disallow live HTTP for the rest of the request.
	 *
	 * @param bool $allowed Whether network requests are allowed.
	 */
	public static function set_network_allowed( $allowed ) {
		self::$network_allowed = (bool) $allowed;
	}

	/**
	 * Whether live HTTP is allowed in this request context.
	 *
	 * @return bool
	 */
	public static function network_allowed() {
		return self::$network_allowed;
	}

	/**
	 * Enable or disable forced refresh (background worker only).
	 *
	 * @param bool $force Whether to skip cached reads.
	 */
	public static function set_force_refresh( $force ) {
		self::$force_refresh = (bool) $force;
	}

	/**
	 * Whether forced refresh is active.
	 *
	 * @return bool
	 */
	public static function force_refresh_active() {
		return self::$force_refresh;
	}

	/**
	 * Error returned when data is not cached yet and network is disallowed.
	 *
	 * @return WP_Error
	 */
	public static function pending_error() {
		return new WP_Error(
			'cresume_pending',
			__( 'This data is being prepared and will appear shortly.', 'contributor-resume' )
		);
	}

	/**
	 * Error returned for a negative-cached (permanently failing) resource.
	 *
	 * @param int $status HTTP status that caused it.
	 * @return WP_Error
	 */
	public static function unavailable_error( $status = 404 ) {
		return new WP_Error(
			'cresume_unavailable',
			sprintf(
				/* translators: %d: HTTP status code */
				__( 'This source is not available right now (HTTP %d). It will be retried automatically later.', 'contributor-resume' ),
				$status
			),
			array( 'status' => $status )
		);
	}

	/**
	 * Make a GET request (one retry on transport failures).
	 *
	 * @param string $url  Request URL.
	 * @param array  $args Optional request arguments.
	 * @return array|WP_Error Response or error.
	 */
	public function get( $url, $args = array() ) {
		$args = wp_parse_args( $args, $this->default_args );

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			$code = $response->get_error_code();
			if ( in_array( $code, array( 'http_request_failed', 'connect_error' ), true ) ) {
				$response = wp_remote_get( $url, $args );
			}
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error(
				'cresume_http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'The remote service answered with HTTP %d.', 'contributor-resume' ),
					$status
				),
				array( 'status' => $status )
			);
		}

		return $response;
	}

	/**
	 * GET + JSON decode.
	 *
	 * @param string $url  Request URL.
	 * @param array  $args Optional request arguments.
	 * @return array|WP_Error Decoded data or error.
	 */
	public function get_json( $url, $args = array() ) {
		$response = $this->get( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( null === $data ) {
			return new WP_Error(
				'cresume_json_error',
				__( 'The remote service returned an unexpected response.', 'contributor-resume' )
			);
		}

		return $data;
	}

	/**
	 * GET + raw body.
	 *
	 * @param string $url  Request URL.
	 * @param array  $args Optional request arguments.
	 * @return string|WP_Error Body or error.
	 */
	public function get_html( $url, $args = array() ) {
		$response = $this->get( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Cached GET with stale-while-revalidate + negative caching.
	 *
	 * @param string   $cache_key  Cache key.
	 * @param string   $url        Request URL.
	 * @param string   $source_id  Source ID for TTL and clear().
	 * @param string   $format     'json' or 'html'.
	 * @param array    $args       Optional request arguments.
	 * @param int      $custom_ttl Optional custom TTL.
	 * @param bool     $immutable  Whether the data never goes stale.
	 * @param callable $transform  Optional callable applied to the fetched body BEFORE caching
	 *                             (parse big HTML into a small array; may return WP_Error).
	 * @return mixed|WP_Error Data, or pending/unavailable/error.
	 */
	public function get_cached( $cache_key, $url, $source_id, $format = 'json', $args = array(), $custom_ttl = 0, $immutable = false, $transform = null ) {
		$entry = Cresume_Cache::get_entry( $cache_key );

		if ( $entry ) {
			// Negative-cached failure: report unavailable, do not re-enqueue.
			if ( is_array( $entry['data'] ) && ! empty( $entry['data']['__negative'] ) ) {
				if ( self::$force_refresh && ! $entry['fresh'] ) {
					// Negative expired its logical TTL and the worker is here: retry below.
					$entry = null;
				} else {
					return self::unavailable_error( isset( $entry['data']['status'] ) ? (int) $entry['data']['status'] : 404 );
				}
			}

			if ( $entry ) {
				if ( $entry['immutable'] ) {
					return $entry['data'];
				}

				if ( ! self::$force_refresh ) {
					if ( ! $entry['fresh'] ) {
						Cresume_Refresh::enqueue( $source_id, $this->refresh_args( $url, $args ) );
					}

					return $entry['data'];
				}
			}
		}

		if ( ! self::$network_allowed ) {
			Cresume_Refresh::enqueue( $source_id, $this->refresh_args( $url, $args ) );

			return self::pending_error();
		}

		$body = ( 'html' === $format ) ? $this->get_html( $url, $args ) : $this->get_json( $url, $args );

		if ( is_wp_error( $body ) ) {
			$data   = $body->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

			// Permanent failure: cache the negative so we stop retrying.
			if ( in_array( $status, array( 404, 410 ), true ) && ! $entry ) {
				Cresume_Cache::set(
					$cache_key,
					array(
						'__negative' => true,
						'status'     => $status,
					),
					$source_id,
					self::NEGATIVE_TTL
				);

				return self::unavailable_error( $status );
			}

			// Transient failure with stale data available: keep serving it.
			if ( $entry ) {
				return $entry['data'];
			}

			return $body;
		}

		if ( is_callable( $transform ) ) {
			$body = call_user_func( $transform, $body );

			if ( is_wp_error( $body ) ) {
				return $body;
			}
		}

		Cresume_Cache::set( $cache_key, $body, $source_id, $custom_ttl, $immutable );

		return $body;
	}

	/**
	 * Default refresh-job args. Sources override probe/refresh with richer args;
	 * this fallback keys the job by username when present in the URL context.
	 *
	 * @param string $url  URL being fetched.
	 * @param array  $args Request args.
	 * @return array
	 */
	protected function refresh_args( $url, $args ) {
		$settings = get_option( 'cresume_settings', array() );

		return array(
			'username' => isset( $settings['wporg_username'] ) ? $settings['wporg_username'] : '',
		);
	}
}
