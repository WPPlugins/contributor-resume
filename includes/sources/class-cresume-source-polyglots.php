<?php
/**
 * Data source: strings translated and reviewed, from the Polyglots timeline.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The profile shows no yearly string count, but its activity timeline has a
 * "Polyglots" filter whose rows read "Translated 1,375 strings for X on
 * translate.wordpress.org." and "Reviewed 89 strings for Y…". Summing the
 * rows of a year gives the exact figure.
 *
 * Same transport as the events source (public admin-ajax action
 * wporg_p2_timeline, user_id and nonce from the profile HTML, 10 rows per
 * page), and the same progressive backfill: each background refresh spends a
 * bounded page budget, newest rows first, then backwards from where the last
 * run stopped. It only walks back to a horizon (1 January of the current
 * year, or of the previous one during January), so a busy translator costs a
 * few passes once and one page per refresh afterwards.
 *
 * Only the Year in review uses it: it is not part of the résumé warm-up.
 */
class Cresume_Source_Polyglots extends Cresume_API_Client {

	const ID = 'polyglots';

	const PROFILE_URL = 'https://profiles.wordpress.org/';

	const AJAX_URL = 'https://profiles.wordpress.org/wp-admin/admin-ajax.php';

	/**
	 * Timeline pages fetched per background refresh.
	 */
	const PAGE_BUDGET = 20;

	/**
	 * Runs in a row in which a timeline page failed before the store stops
	 * asking for another run. After that it waits for its copy to go stale
	 * (12 hours), so a timeline that keeps failing (a rate limit, a change on
	 * WordPress.org) is not asked again every 30 seconds.
	 */
	const MAX_FAILURES = 3;

	/**
	 * Cache key for a username.
	 *
	 * @param string $username Username.
	 * @return string
	 */
	public static function cache_key( $username ) {
		return 'cresume_polyglots_' . strtolower( $username );
	}

	/**
	 * Get a user's daily string counts (SWR cached).
	 *
	 * @param array $args ['username' => ...].
	 * @return array|WP_Error ['days' => ['Y-m-d' => [t, r]], 'covered_from' => 'Y-m-d', 'complete' => bool, ...].
	 */
	public function get_data( $args ) {
		$username  = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';
		$cache_key = self::cache_key( $username );

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		if ( ! self::force_refresh_active() ) {
			$entry = Cresume_Cache::get_entry( $cache_key );

			if ( $entry ) {
				if ( is_array( $entry['data'] ) && ! empty( $entry['data']['__negative'] ) ) {
					return self::unavailable_error( isset( $entry['data']['status'] ) ? (int) $entry['data']['status'] : 404 );
				}
				if ( ! $entry['fresh'] || ( ! self::reaches_horizon( $entry['data'] ) && self::may_retry( $entry['data'] ) ) ) {
					Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
				}
				return $entry['data'];
			}
		}

		if ( ! self::network_allowed() ) {
			Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
			return self::pending_error();
		}

		return $this->build( $username, $cache_key, self::PAGE_BUDGET );
	}

	/**
	 * Force-refresh entry point (background worker).
	 *
	 * @param array $args Source args.
	 * @return array|WP_Error
	 */
	public function refresh( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		return $this->build( $username, self::cache_key( $username ), self::PAGE_BUDGET );
	}

	/**
	 * Live probe (same shape as the other sources; not in the onboarding list).
	 *
	 * @param array $args Source args.
	 * @return array
	 */
	public function probe( $args ) {
		self::set_force_refresh( true );
		$result = $this->refresh( $args );
		self::set_force_refresh( false );

		if ( is_wp_error( $result ) ) {
			return array(
				'status'  => 'unavailable',
				'summary' => $result->get_error_message(),
				'details' => array(),
			);
		}

		$totals = self::totals( $result, (int) gmdate( 'Y' ) );

		return array(
			'status'  => ( $totals['translated'] + $totals['reviewed'] ) > 0 ? 'ok' : 'empty',
			'summary' => sprintf(
				/* translators: 1: strings translated, 2: strings reviewed */
				__( '%1$s strings translated and %2$s reviewed this year', 'contributor-resume' ),
				number_format_i18n( $totals['translated'] ),
				number_format_i18n( $totals['reviewed'] )
			),
			'details' => $totals,
		);
	}

	/**
	 * Oldest date the store must cover: 1 January of this year, or of the
	 * previous one during January (the month the year photo is frozen).
	 *
	 * @param int|null $now Timestamp (tests).
	 * @return string Y-m-d (UTC).
	 */
	public static function horizon( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$year = (int) gmdate( 'Y', $now );

		if ( 1 === (int) gmdate( 'n', $now ) ) {
			$year--;
		}

		return sprintf( '%04d-01-01', $year );
	}

	/**
	 * Whether a stored result already covers the horizon.
	 *
	 * @param mixed $data Stored data.
	 * @return bool
	 */
	public static function reaches_horizon( $data ) {
		if ( ! is_array( $data ) || empty( $data['covered_from'] ) ) {
			return false;
		}

		return (string) $data['covered_from'] <= self::horizon();
	}

	/**
	 * Strings translated and reviewed in one year, and whether the store
	 * covers that whole year.
	 *
	 * @param mixed $data Stored data.
	 * @param int   $year Year.
	 * @return array ['translated' => int, 'reviewed' => int, 'complete' => bool]
	 */
	public static function totals( $data, $year ) {
		$out = array(
			'translated' => 0,
			'reviewed'   => 0,
			'complete'   => false,
		);

		if ( ! is_array( $data ) || ! isset( $data['days'] ) || ! is_array( $data['days'] ) ) {
			return $out;
		}

		$prefix = sprintf( '%04d-', (int) $year );

		foreach ( $data['days'] as $day => $counts ) {
			if ( 0 !== strpos( (string) $day, $prefix ) || ! is_array( $counts ) ) {
				continue;
			}
			$out['translated'] += isset( $counts[0] ) ? absint( $counts[0] ) : 0;
			$out['reviewed']   += isset( $counts[1] ) ? absint( $counts[1] ) : 0;
		}

		$out['complete'] = ! empty( $data['covered_from'] ) && (string) $data['covered_from'] <= sprintf( '%04d-01-01', (int) $year );

		return $out;
	}

	/**
	 * Refresh the store, spending at most $page_budget timeline requests.
	 *
	 * Rows carry no id, so duplicates are kept out by timestamp: the
	 * new-rows phase only adds rows newer than the newest one stored, and the
	 * backfill only rows older than the oldest one read. Rows sharing the
	 * boundary second are told apart by their kind.
	 *
	 * @param string $username    Username.
	 * @param string $cache_key   Cache key.
	 * @param int    $page_budget Max timeline pages this run.
	 * @return array|WP_Error
	 */
	private function build( $username, $cache_key, $page_budget ) {
		$html = $this->get_html( self::PROFILE_URL . rawurlencode( $username ) . '/' );

		if ( is_wp_error( $html ) ) {
			$data   = $html->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

			if ( in_array( $status, array( 404, 410 ), true ) ) {
				Cresume_Cache::set(
					$cache_key,
					array(
						'__negative' => true,
						'status'     => $status,
					),
					self::ID,
					self::NEGATIVE_TTL
				);
				return self::unavailable_error( $status );
			}

			return $html;
		}

		$horizon = self::horizon();

		if ( ! preg_match( '/data-tl-pager[^>]*data-user="(\d+)"[^>]*data-nonce="([a-f0-9]+)"/s', $html, $m ) ) {
			$result = self::empty_store( '0000-00-00' );
			Cresume_Cache::set( $cache_key, $result, self::ID );
			return $result;
		}

		$user_id = $m[1];
		$nonce   = $m[2];

		$store = self::empty_store( '' );
		$entry = Cresume_Cache::get_entry( $cache_key );

		if ( $entry && is_array( $entry['data'] ) && empty( $entry['data']['__negative'] ) && isset( $entry['data']['days'] ) ) {
			$store = wp_parse_args( $entry['data'], $store );
		}

		$pages_left = max( 1, (int) $page_budget );
		$first_run  = 0 === (int) $store['max_ts'];
		$failed     = false;

		// Phase 1: rows newer than the newest stored (first run: none stored,
		// the backfill below starts at page 1).
		if ( ! $first_run ) {
			$page      = 1;
			$new_limit = max( 2, (int) floor( $page_budget / 4 ) );
			$max_ts    = (int) $store['max_ts'];
			$max_edge  = (array) $store['max_edge'];

			while ( $pages_left > 0 && $new_limit > 0 ) {
				$response = $this->fetch_page( $user_id, $nonce, $page );
				$pages_left--;
				$new_limit--;

				if ( null === $response ) {
					$failed = true;
					break;
				}

				$rows    = self::parse_rows( $response['html'] );
				$reached = false;

				foreach ( $rows as $row ) {
					$key = $row['ts'] . '|' . $row['kind'];

					if ( $row['ts'] < $max_ts || ( $row['ts'] === $max_ts && in_array( $key, $max_edge, true ) ) ) {
						$reached = true;
						continue;
					}

					$store = self::add_row( $store, $row );
				}

				if ( $reached || empty( $response['has_next'] ) ) {
					break;
				}

				$page++;
			}

			// Phase 1 may have moved the pages: the backfill re-reads by
			// timestamp, so the page it resumes on only needs to be close.
		}

		// Phase 2: backfill towards the horizon.
		if ( ! empty( $store['backfill_page'] ) && $pages_left > 0 ) {
			$page     = max( 1, (int) $store['backfill_page'] );
			$min_ts   = (int) $store['min_ts'];
			$min_edge = (array) $store['min_edge'];
			$done     = false;

			while ( $pages_left > 0 ) {
				$response = $this->fetch_page( $user_id, $nonce, $page );
				$pages_left--;

				if ( null === $response ) {
					$failed = true;
					break;
				}

				$rows = self::parse_rows( $response['html'] );

				foreach ( $rows as $row ) {
					$key = $row['ts'] . '|' . $row['kind'];

					if ( $min_ts > 0 && ( $row['ts'] > $min_ts || ( $row['ts'] === $min_ts && in_array( $key, $min_edge, true ) ) ) ) {
						continue;
					}

					$store = self::add_row( $store, $row );
				}

				if ( empty( $response['has_next'] ) ) {
					$store['covered_from']  = '0000-00-00';
					$store['backfill_page'] = 0;
					$done                   = true;
					break;
				}

				if ( $store['min_ts'] > 0 && gmdate( 'Y-m-d', (int) $store['min_ts'] ) < $horizon ) {
					$store['covered_from']  = $horizon;
					$store['backfill_page'] = 0;
					$done                   = true;
					break;
				}

				$page++;
			}

			if ( ! $done ) {
				$store['backfill_page'] = $page;
				if ( $store['min_ts'] > 0 ) {
					$store['covered_from'] = gmdate( 'Y-m-d', (int) $store['min_ts'] + DAY_IN_SECONDS );
				}
			}
		} elseif ( empty( $store['backfill_page'] ) && '' !== $store['covered_from'] && $store['covered_from'] > $horizon && '0000-00-00' !== $store['covered_from'] ) {
			// The horizon moved back (January): resume the backfill from the
			// top, the timestamps keep out what is already stored. It is queued
			// below, with the other backfill runs.
			$store['backfill_page'] = 1;
		}

		// Keep only this year and the previous one.
		$keep_from = sprintf( '%04d-01-01', (int) gmdate( 'Y' ) - 1 );

		foreach ( array_keys( $store['days'] ) as $day ) {
			if ( (string) $day < $keep_from ) {
				unset( $store['days'][ $day ] );
			}
		}

		ksort( $store['days'] );

		$store['complete'] = self::reaches_horizon( $store );

		// A failed page keeps what was read and counts; a run that reads well
		// starts the count again.
		$store['failures'] = $failed ? (int) $store['failures'] + 1 : 0;

		Cresume_Cache::set( $cache_key, $store, self::ID );

		if ( ! empty( $store['backfill_page'] ) && self::may_retry( $store ) ) {
			Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
		}

		return $store;
	}

	/**
	 * Whether the store may ask for another run before its copy goes stale.
	 *
	 * @param mixed $data Stored data.
	 * @return bool
	 */
	private static function may_retry( $data ) {
		return ! is_array( $data ) || ! isset( $data['failures'] ) || (int) $data['failures'] < self::MAX_FAILURES;
	}

	/**
	 * A store with nothing read yet.
	 *
	 * @param string $covered_from Coverage marker ('' none, '0000-00-00' all).
	 * @return array
	 */
	private static function empty_store( $covered_from ) {
		return array(
			'days'          => array(),
			'max_ts'        => 0,
			'max_edge'      => array(),
			'min_ts'        => 0,
			'min_edge'      => array(),
			'backfill_page' => '' === $covered_from ? 1 : 0,
			'covered_from'  => $covered_from,
			'complete'      => '' !== $covered_from,
			'failures'      => 0,
		);
	}

	/**
	 * Add one row to the store and move its boundaries.
	 *
	 * @param array $store Store.
	 * @param array $row   ['ts', 'kind' => t|r, 'count'].
	 * @return array
	 */
	private static function add_row( array $store, array $row ) {
		$day = gmdate( 'Y-m-d', $row['ts'] );
		$idx = 't' === $row['kind'] ? 0 : 1;
		$key = $row['ts'] . '|' . $row['kind'];

		if ( ! isset( $store['days'][ $day ] ) ) {
			$store['days'][ $day ] = array( 0, 0 );
		}

		$store['days'][ $day ][ $idx ] += $row['count'];

		if ( $row['ts'] > (int) $store['max_ts'] ) {
			$store['max_ts']   = $row['ts'];
			$store['max_edge'] = array( $key );
		} elseif ( $row['ts'] === (int) $store['max_ts'] ) {
			$store['max_edge'][] = $key;
		}

		if ( 0 === (int) $store['min_ts'] || $row['ts'] < (int) $store['min_ts'] ) {
			$store['min_ts']   = $row['ts'];
			$store['min_edge'] = array( $key );
		} elseif ( $row['ts'] === (int) $store['min_ts'] ) {
			$store['min_edge'][] = $key;
		}

		return $store;
	}

	/**
	 * Fetch one timeline page.
	 *
	 * @param string $user_id Numeric profile user id.
	 * @param string $nonce   Timeline nonce from the profile HTML.
	 * @param int    $page    Page number (1-based).
	 * @return array|null ['html' => string, 'has_next' => bool] or null on failure.
	 */
	private function fetch_page( $user_id, $nonce, $page ) {
		$response = $this->get_json(
			add_query_arg(
				array(
					'action'  => 'wporg_p2_timeline',
					'user_id' => $user_id,
					'filter'  => 'polyglots',
					'page'    => (int) $page,
					'nonce'   => $nonce,
				),
				self::AJAX_URL
			)
		);

		if ( is_wp_error( $response ) || empty( $response['success'] ) || ! isset( $response['data']['html'] ) ) {
			return null;
		}

		return array(
			'html'     => (string) $response['data']['html'],
			'has_next' => ! empty( $response['data']['has_next'] ),
		);
	}

	/**
	 * Parse the string rows of one timeline page.
	 *
	 * @param string $rows_html Timeline rows HTML fragment.
	 * @return array[] ['ts' => int, 'kind' => 't'|'r', 'count' => int]
	 */
	public static function parse_rows( $rows_html ) {
		$out = array();

		if ( '' === trim( (string) $rows_html ) ) {
			return $out;
		}

		$previous = libxml_use_internal_errors( true );

		$doc = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8"><div>' . $rows_html . '</div>' );

		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$xpath = new DOMXPath( $doc );
		$rows  = $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " wp-p2-tlrow ")]' );

		if ( ! $rows ) {
			return $out;
		}

		foreach ( $rows as $row ) {
			$ts    = (int) $row->getAttribute( 'data-ts' );
			$title = $xpath->query( './/*[contains(@class, "title-ln")]', $row );

			if ( $ts <= 0 || ! $title || 0 === $title->length ) {
				continue;
			}

			$text = trim( preg_replace( '/\s+/', ' ', $title->item( 0 )->textContent ) );

			if ( ! preg_match( '/^(Translated|Reviewed)\s+([\d,.]+)\s+strings?\b/i', $text, $m ) ) {
				continue;
			}

			$count = absint( str_replace( array( ',', '.' ), '', $m[2] ) );

			if ( $count <= 0 ) {
				continue;
			}

			$out[] = array(
				'ts'    => $ts,
				'kind'  => 0 === strcasecmp( $m[1], 'Translated' ) ? 't' : 'r',
				'count' => $count,
			);
		}

		return $out;
	}
}
