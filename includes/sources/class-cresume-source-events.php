<?php
/**
 * Data source: community events (WordCamps, meetups) with per-event role.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The renewed wordpress.org profile has no events panel, but the activity
 * timeline records them under its "Meta" filter ("Confirmed as a speaker for
 * WordCamp X…"). The timeline is served by a public admin-ajax action
 * (wporg_p2_timeline) whose user_id and nonce ship in the profile HTML.
 *
 * The timeline is 10 rows per page with no size parameter, and busy
 * contributors bury events under hundreds of other Meta rows (a real profile:
 * 152 events across 81 pages). So the source keeps a persistent store and
 * BACKFILLS it progressively: each background refresh spends a bounded page
 * budget — newest rows first, then continuing backwards from where the last
 * refresh stopped — until the timeline is exhausted or the store is full.
 * Old events never change, so backfilled pages never need revisiting.
 */
class Cresume_Source_Events extends Cresume_API_Client {

	const ID = 'events';

	const PROFILE_URL = 'https://profiles.wordpress.org/';

	const AJAX_URL = 'https://profiles.wordpress.org/wp-admin/admin-ajax.php';

	/**
	 * Timeline pages fetched per background refresh.
	 */
	const PAGE_BUDGET = 20;

	/**
	 * Pages fetched by the live onboarding probe (kept short so "Check" stays
	 * fast; the queued background refresh continues from where it stopped).
	 */
	const PROBE_PAGE_BUDGET = 4;

	/**
	 * Most events kept in the store.
	 */
	const MAX_STORE = 60;

	/**
	 * Get a user's events (SWR cached).
	 *
	 * @param array $args ['username' => ...].
	 * @return array|WP_Error ['count','items'=>[['role','event','url','ts']],'backfill_page','complete'] or pending/unavailable/error.
	 */
	public function get_data( $args ) {
		$username  = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';
		$cache_key = 'cresume_events_' . strtolower( $username );

		if ( empty( $username ) ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		if ( ! self::force_refresh_active() ) {
			$entry = Cresume_Cache::get_entry( $cache_key );

			if ( $entry ) {
				if ( is_array( $entry['data'] ) && ! empty( $entry['data']['__negative'] ) ) {
					return self::unavailable_error( isset( $entry['data']['status'] ) ? (int) $entry['data']['status'] : 404 );
				}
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

		return $this->build( $username, 'cresume_events_' . strtolower( $username ), self::PAGE_BUDGET );
	}

	/**
	 * Live probe (short page budget; the background refresh keeps filling).
	 *
	 * @param array $args Source args.
	 * @return array
	 */
	public function probe( $args ) {
		$username = isset( $args['username'] ) ? sanitize_user( $args['username'] ) : '';

		if ( empty( $username ) ) {
			return array(
				'status'  => 'unavailable',
				'summary' => __( 'A valid username is required.', 'contributor-resume' ),
				'details' => array(),
			);
		}

		self::set_force_refresh( true );
		$result = $this->build( $username, 'cresume_events_' . strtolower( $username ), self::PROBE_PAGE_BUDGET );
		self::set_force_refresh( false );

		if ( is_wp_error( $result ) ) {
			return array(
				'status'  => 'unavailable',
				'summary' => $result->get_error_message(),
				'details' => array(),
			);
		}

		$count = isset( $result['count'] ) ? (int) $result['count'] : 0;

		$summary = sprintf(
			/* translators: %d: number of community events */
			_n( '%d event with a role', '%d events with a role', $count, 'contributor-resume' ),
			$count
		);

		if ( $count > 0 && empty( $result['complete'] ) ) {
			$summary .= ' ' . __( '(still scanning your timeline in the background)', 'contributor-resume' );
		}

		return array(
			'status'  => $count > 0 ? 'ok' : 'empty',
			'summary' => $summary,
			'details' => array( 'count' => $count ),
		);
	}

	/**
	 * Refresh the store for a username, spending at most $page_budget
	 * timeline requests: first the new rows since the last refresh, then
	 * backfilling history from where the previous run stopped.
	 *
	 * @param string $username    Username.
	 * @param string $cache_key   Cache key.
	 * @param int    $page_budget Max timeline pages this run.
	 * @return array|WP_Error
	 */
	private function build( $username, $cache_key, $page_budget ) {
		// The profile HTML carries the timeline's user_id and nonce.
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

		if ( ! preg_match( '/data-tl-pager[^>]*data-user="(\d+)"[^>]*data-nonce="([a-f0-9]+)"/s', $html, $m ) ) {
			// No timeline on the profile: nothing to list (not an error).
			$result = array(
				'count'         => 0,
				'items'         => array(),
				'backfill_page' => 0,
				'complete'      => true,
			);
			Cresume_Cache::set( $cache_key, $result, self::ID );
			return $result;
		}

		$user_id = $m[1];
		$nonce   = $m[2];

		// Previous store (read even when fresh: this run extends it).
		$stored   = array();
		$backfill = 1;
		$entry    = Cresume_Cache::get_entry( $cache_key );

		if ( $entry && is_array( $entry['data'] ) && empty( $entry['data']['__negative'] ) && isset( $entry['data']['items'] ) ) {
			$stored   = $entry['data']['items'];
			$backfill = isset( $entry['data']['backfill_page'] ) ? (int) $entry['data']['backfill_page'] : 0;
		}

		$known_ts = 0;
		foreach ( $stored as $item ) {
			$known_ts = max( $known_ts, (int) $item['ts'] );
		}

		$items     = $stored;
		$pages_left = max( 1, (int) $page_budget );
		$complete   = ( 0 === $backfill );

		// Phase 1 — new rows since the last refresh (skipped on first build,
		// where backfill starts at page 1 anyway).
		if ( $known_ts > 0 ) {
			$page      = 1;
			$new_limit = max( 2, (int) floor( $page_budget / 4 ) );

			while ( $pages_left > 0 && $new_limit > 0 ) {
				$response = $this->fetch_page( $user_id, $nonce, $page );
				$pages_left--;
				$new_limit--;

				if ( null === $response ) {
					break;
				}

				$parsed = $this->parse_rows( $response['html'] );
				$items  = array_merge( $items, $parsed['events'] );

				// Reached rows we already knew, or the end: new-rows phase done.
				if ( ( $parsed['min_ts'] > 0 && $parsed['min_ts'] <= $known_ts ) || empty( $response['has_next'] ) ) {
					break;
				}

				$page++;
			}
		}

		// Phase 2 — backfill history from where the last run stopped.
		if ( $backfill > 0 ) {
			$page = $backfill;

			while ( $pages_left > 0 && count( $items ) < self::MAX_STORE ) {
				$response = $this->fetch_page( $user_id, $nonce, $page );
				$pages_left--;

				if ( null === $response ) {
					break;
				}

				$parsed = $this->parse_rows( $response['html'] );
				$items  = array_merge( $items, $parsed['events'] );

				if ( empty( $response['has_next'] ) ) {
					$backfill = 0;
					$complete = true;
					break;
				}

				$page++;
			}

			if ( ! $complete ) {
				$backfill = $page;
			}

			if ( count( $items ) >= self::MAX_STORE ) {
				// Store is full: stop backfilling for good.
				$backfill = 0;
				$complete = true;
			}
		}

		// Dedup (an event can be confirmed twice), newest first, cap.
		$unique = array();
		foreach ( $items as $item ) {
			$key = $item['role'] . '|' . strtolower( $item['event'] );
			if ( ! isset( $unique[ $key ] ) ) {
				$unique[ $key ] = $item;
			}
		}

		$items = array_values( $unique );

		usort(
			$items,
			static function ( $a, $b ) {
				return $b['ts'] <=> $a['ts'];
			}
		);

		$items = array_slice( $items, 0, self::MAX_STORE );

		$result = array(
			'count'         => count( $items ),
			'items'         => $items,
			'backfill_page' => $backfill,
			'complete'      => $complete,
		);

		Cresume_Cache::set( $cache_key, $result, self::ID );

		// More history pending: queue another background pass right away
		// instead of waiting a full TTL cycle.
		if ( ! $complete ) {
			Cresume_Refresh::enqueue( self::ID, array( 'username' => $username ) );
		}

		return $result;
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
					'filter'  => 'meta',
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
			'html'     => $response['data']['html'],
			'has_next' => ! empty( $response['data']['has_next'] ),
		);
	}

	/**
	 * Parse timeline rows out of one AJAX page.
	 *
	 * @param string $rows_html Timeline rows HTML fragment.
	 * @return array ['events' => array, 'min_ts' => int]
	 */
	private function parse_rows( $rows_html ) {
		$out = array(
			'events' => array(),
			'min_ts' => 0,
		);

		if ( '' === trim( $rows_html ) ) {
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
			$ts = (int) $row->getAttribute( 'data-ts' );

			if ( $ts > 0 ) {
				$out['min_ts'] = ( 0 === $out['min_ts'] ) ? $ts : min( $out['min_ts'], $ts );
			}

			$title_nodes = $xpath->query( './/*[contains(@class, "title-ln")]', $row );

			if ( ! $title_nodes || 0 === $title_nodes->length ) {
				continue;
			}

			$title = trim( preg_replace( '/\s+/', ' ', $title_nodes->item( 0 )->textContent ) );
			$event = $this->classify( $title );

			if ( null === $event ) {
				continue;
			}

			$url        = '';
			$link_nodes = $xpath->query( './/*[contains(@class, "title-ln")]//a/@href', $row );
			if ( $link_nodes && $link_nodes->length > 0 ) {
				$url = esc_url_raw( $link_nodes->item( 0 )->nodeValue );
			}

			$out['events'][] = array(
				'role'  => $event['role'],
				'event' => sanitize_text_field( $event['event'] ),
				'url'   => $url,
				'ts'    => $ts,
			);
		}

		return $out;
	}

	/**
	 * Map a Meta activity line to an event role, or null when it is not an
	 * event ("Meta" also logs handbook edits, make/ posts, etc.).
	 *
	 * @param string $title Activity text, e.g. "Confirmed as a speaker for WordCamp X".
	 * @return array|null ['role' => key, 'event' => name] or null.
	 */
	private function classify( $title ) {
		$patterns = array(
			'/confirmed as an? (speaker|organi[sz]er|volunteer|sponsor)\s+(?:for|at|of)\s+(.+)/i' => null,
			'/joined the organi[sz]ing team\s+(?:for|of)\s+(.+)/i' => 'organizer',
			'/^organi[sz]ed\s+(.+)/i'                  => 'organizer',
			'/spoke at\s+(.+)/i'                       => 'speaker',
			'/^volunteer(?:ed)?\s+(?:for|at)\s+(.+)/i' => 'volunteer',
			'/^attended\s+(.+)/i'                      => 'attendee',
		);

		foreach ( $patterns as $pattern => $role ) {
			if ( preg_match( $pattern, $title, $m ) ) {
				if ( null === $role ) {
					// Pattern with the role in the first capture group.
					$role  = str_replace( 'organiser', 'organizer', strtolower( $m[1] ) );
					$event = $m[2];
				} else {
					$event = $m[1];
				}

				return array(
					'role'  => sanitize_key( $role ),
					'event' => rtrim( trim( $event ), '.' ),
				);
			}
		}

		// Anything else under Meta (posts, comments, props…) is activity ON an
		// event's site at most, not a role AT the event — never a résumé entry.
		// A generic "mentions WordCamp" fallback proved too greedy ("Wrote a
		// new post … on the site WordCamp Madrid 2025" is not participation).
		return null;
	}
}
