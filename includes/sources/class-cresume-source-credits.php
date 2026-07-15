<?php
/**
 * Data source: WordPress.org Core Credits (no N+1).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregates a user's core props across every released WordPress branch.
 *
 * Branch list comes from the official stable-check API (cached daily).
 * Each released branch's credits are immutable and cached once per site
 * (they are identical for every username). The first build fetches missing
 * branches in parallel batches; after that a new WP release costs one request.
 */
class Cresume_Source_Credits extends Cresume_API_Client {

	const ID = 'credits';

	const API_URL = 'https://api.wordpress.org/core/credits/1.1/';

	const STABLE_CHECK_URL = 'https://api.wordpress.org/core/stable-check/1.0/';

	const MIN_BRANCH = '3.2';

	const BATCH_SIZE = 10;

	/**
	 * Get a user's aggregated credits (SWR cached aggregate).
	 *
	 * @param array $args ['username' => ...].
	 * @return array|WP_Error ['count' => int, 'items' => [ ['branch','group'], … ]] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username  = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';
		$cache_key = 'cresume_credits_user_' . strtolower( $username );

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		if ( ! self::force_refresh_active() ) {
			$entry = Cresume_Cache::get_entry( $cache_key );

			if ( $entry ) {
				if ( ! $entry['fresh'] ) {
					Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
				}
				return $entry['data'];
			}
		}

		if ( ! self::network_allowed() ) {
			Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
			return self::pending_error();
		}

		return $this->build( $username );
	}

	/**
	 * Force-refresh entry point (worker / probe): rebuild the aggregate.
	 *
	 * @param array $args Source args.
	 * @return array|WP_Error
	 */
	public function refresh( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		return $this->build( $username );
	}

	/**
	 * Live probe.
	 *
	 * @param array $args Source args.
	 * @return array
	 */
	public function probe( $args ) {
		self::set_force_refresh( true );
		$result = $this->refresh( $args );
		self::set_force_refresh( false );

		if ( is_wp_error( $result ) ) {
			return array( 'status' => 'unavailable', 'summary' => $result->get_error_message(), 'details' => array() );
		}

		$count = isset( $result['count'] ) ? (int) $result['count'] : 0;

		return array(
			'status'  => $count > 0 ? 'ok' : 'empty',
			'summary' => sprintf(
				/* translators: %d: number of WordPress releases */
				_n( 'Credited in %d release', 'Credited in %d releases', $count, 'contributor-resume' ),
				$count
			),
			'details' => array( 'count' => $count ),
		);
	}

	/**
	 * Build and cache the aggregate for a username.
	 *
	 * @param string $username Username.
	 * @return array|WP_Error
	 */
	private function build( $username ) {
		$branches = $this->get_branches();

		if ( is_wp_error( $branches ) ) {
			return $branches;
		}

		$missing = array();
		foreach ( $branches as $branch ) {
			if ( ! Cresume_Cache::get_entry( 'cresume_credits_' . $branch ) ) {
				$missing[] = $branch;
			}
		}

		if ( $missing ) {
			$this->fetch_branches( $missing );
		}

		$items = array();

		foreach ( $branches as $branch ) {
			$credits = Cresume_Cache::get( 'cresume_credits_' . $branch );

			if ( ! is_array( $credits ) || ! isset( $credits['groups'] ) ) {
				continue;
			}

			foreach ( $credits['groups'] as $group_slug => $group ) {
				if ( ! isset( $group['data'] ) ) {
					continue;
				}
				foreach ( $group['data'] as $contributor => $info ) {
					if ( strtolower( $contributor ) === strtolower( $username ) ) {
						// The API's group name is not always printable: props
						// comes as 'Core Contributors to WordPress %s' (the
						// placeholder expects the version) and some groups
						// return name=false. Resolve both before storing.
						$group_name = ( isset( $group['name'] ) && is_string( $group['name'] ) && '' !== $group['name'] )
							? $group['name']
							: ucwords( str_replace( array( '-', '_' ), ' ', (string) $group_slug ) );

						if ( false !== strpos( $group_name, '%s' ) ) {
							$group_name = sprintf( $group_name, $branch );
						}

						$items[ $branch ] = array(
							'branch' => $branch,
							'group'  => sanitize_text_field( $group_name ),
						);
						break 2;
					}
				}
			}
		}

		$items = array_values( $items );

		$result = array(
			'count' => count( $items ),
			'items' => $items,
		);

		Cresume_Cache::set( 'cresume_credits_user_' . strtolower( $username ), $result, self::ID );

		return $result;
	}

	/**
	 * Released WordPress branches (X.Y), newest first (cached daily).
	 *
	 * @return array|WP_Error
	 */
	private function get_branches() {
		$data = $this->get_cached(
			'cresume_credits_branches',
			self::STABLE_CHECK_URL,
			self::ID,
			'json',
			array(),
			DAY_IN_SECONDS
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$branches = array();
		foreach ( array_keys( (array) $data ) as $version ) {
			$parts = explode( '.', (string) $version );
			if ( count( $parts ) < 2 ) {
				continue;
			}
			$branch = $parts[0] . '.' . $parts[1];
			if ( version_compare( $branch, self::MIN_BRANCH, '>=' ) ) {
				$branches[ $branch ] = true;
			}
		}

		$branches = array_keys( $branches );
		usort( $branches, 'version_compare' );

		return array_reverse( $branches );
	}

	/**
	 * Fetch several branches' credits in parallel batches.
	 *
	 * @param array $branches Branch strings.
	 */
	private function fetch_branches( $branches ) {
		$urls = array();
		foreach ( $branches as $branch ) {
			$urls[ $branch ] = add_query_arg(
				array(
					'version' => $branch,
					'locale'  => 'en_US',
				),
				self::API_URL
			);
		}

		// Parallel transport (core ships Requests since WP 6.2). Feature-detected
		// with a sequential fallback; branch credits are immutable once released.
		if ( class_exists( '\WpOrg\Requests\Requests' ) ) {
			foreach ( array_chunk( $urls, self::BATCH_SIZE, true ) as $chunk ) {
				$requests = array();
				foreach ( $chunk as $branch => $url ) {
					$requests[ $branch ] = array( 'url' => $url, 'type' => \WpOrg\Requests\Requests::GET );
				}

				$responses = \WpOrg\Requests\Requests::request_multiple( $requests, array( 'timeout' => 15 ) );

				foreach ( $responses as $branch => $response ) {
					if ( ! ( $response instanceof \WpOrg\Requests\Response ) || 200 !== $response->status_code ) {
						continue;
					}
					$data = json_decode( $response->body, true );
					if ( is_array( $data ) ) {
						Cresume_Cache::set( 'cresume_credits_' . $branch, $data, self::ID, 0, true );
					}
				}
			}
			return;
		}

		foreach ( $urls as $branch => $url ) {
			$data = $this->get_json( $url );
			if ( ! is_wp_error( $data ) && is_array( $data ) ) {
				Cresume_Cache::set( 'cresume_credits_' . $branch, $data, self::ID, 0, true );
			}
		}
	}
}
