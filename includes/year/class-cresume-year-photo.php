<?php
/**
 * Year in review: the photo of a year.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A photo is every figure of one year, built from the caches the plugin
 * already keeps (zero HTTP). The year that just ended is frozen in its own
 * option in January; the current year is built live and cached briefly.
 *
 * The photo keeps every item; «What shows» is applied when it is drawn, so
 * the settings can change after the freeze.
 */
class Cresume_Year_Photo {

	/**
	 * Option prefix of the frozen photos (not autoloaded).
	 */
	const PREFIX = 'cresume_year_photo_';

	/**
	 * Transient of the live photo of the current year.
	 */
	const LIVE_TRANSIENT = 'cresume_year_live';

	/**
	 * Shape version.
	 */
	const SCHEMA = 1;

	/**
	 * Plugins asked to the API (new plugins of a year can be the least installed).
	 */
	const PLUGINS_PER_PAGE = 48;

	/**
	 * Themes asked to the API, for the same reason.
	 */
	const THEMES_PER_PAGE = 48;

	/**
	 * Release year of each WordPress major (wordpress.org/download/releases).
	 * Versions not listed take the year the plugin first saw the credit.
	 *
	 * @return array
	 */
	public static function release_years() {
		return array(
			'5.0' => 2018,
			'5.1' => 2019,
			'5.2' => 2019,
			'5.3' => 2019,
			'5.4' => 2020,
			'5.5' => 2020,
			'5.6' => 2020,
			'5.7' => 2021,
			'5.8' => 2021,
			'5.9' => 2022,
			'6.0' => 2022,
			'6.1' => 2022,
			'6.2' => 2023,
			'6.3' => 2023,
			'6.4' => 2023,
			'6.5' => 2024,
			'6.6' => 2024,
			'6.7' => 2024,
			'6.8' => 2025,
			'6.9' => 2025,
			'7.0' => 2026,
			'7.1' => 2026,
		);
	}

	/**
	 * Option name of a frozen photo.
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function option_name( $year ) {
		return self::PREFIX . absint( $year );
	}

	/**
	 * Frozen photo of a year, or null.
	 *
	 * @param int $year Year.
	 * @return array|null
	 */
	public static function frozen( $year ) {
		$photo = get_option( self::option_name( $year ), null );

		return self::valid( $photo ) ? $photo : null;
	}

	/**
	 * Years with a frozen photo, newest first.
	 *
	 * @return int[]
	 */
	public static function frozen_years() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Option names by prefix have no API; admin screens only.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::PREFIX ) . '%'
			)
		);

		$years = array();

		foreach ( (array) $names as $name ) {
			$year = (int) substr( (string) $name, strlen( self::PREFIX ) );

			if ( $year >= 2000 && $year <= 2100 ) {
				$years[] = $year;
			}
		}

		rsort( $years );

		return $years;
	}

	/**
	 * Whether a value is a photo this version can draw.
	 *
	 * @param mixed $photo Value.
	 * @return bool
	 */
	public static function valid( $photo ) {
		return is_array( $photo ) && isset( $photo['schema'], $photo['year'], $photo['person'] ) && self::SCHEMA === (int) $photo['schema'];
	}

	/**
	 * Resolve a block value ('', 'last', 'current' or a year) to a year.
	 *
	 * '' follows the settings. With «the last year that ended», December
	 * already shows the year that is ending, until today: it is the month to
	 * show it, and the last one has been on show all year. An explicit 'last'
	 * keeps meaning the previous year.
	 *
	 * @param string|int $value     Value.
	 * @param string     $page_year Settings fallback for '' ('last' or 'current').
	 * @param int|null   $now       Timestamp, for tests.
	 * @return int
	 */
	public static function resolve_year( $value, $page_year = 'last', $now = null ) {
		$now     = null === $now ? time() : (int) $now;
		$current = (int) wp_date( 'Y', $now );
		$value   = is_string( $value ) ? strtolower( trim( $value ) ) : $value;

		if ( '' === $value || null === $value || 'auto' === $value ) {
			$value = ( 'current' === $page_year || 12 === (int) wp_date( 'n', $now ) ) ? 'current' : 'last';
		}

		if ( 'current' === $value ) {
			return $current;
		}

		if ( 'last' === $value ) {
			return $current - 1;
		}

		$year = absint( $value );

		return ( $year >= 2004 && $year <= $current ) ? $year : $current;
	}

	/**
	 * The photo to draw for a year: frozen, or live for the current year and,
	 * during January, for the year that just ended.
	 *
	 * @param int    $year     Year.
	 * @param string $username Username.
	 * @return array|null
	 */
	public static function get( $year, $username ) {
		$year   = absint( $year );
		$frozen = self::frozen( $year );

		if ( $frozen ) {
			return $frozen;
		}

		$current = (int) wp_date( 'Y' );
		$january = 1 === (int) wp_date( 'n' );

		if ( '' === $username || ( $year !== $current && ! ( $january && $year === $current - 1 ) ) ) {
			return null;
		}

		$live = get_transient( self::LIVE_TRANSIENT );

		if ( self::valid( $live ) && (int) $live['year'] === $year && $live['username'] === $username ) {
			return $live;
		}

		$photo = self::build( $year, $username );

		// Short while any source is still filling, longer once complete.
		set_transient( self::LIVE_TRANSIENT, $photo, empty( $photo['pending'] ) ? 30 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );

		return $photo;
	}

	/**
	 * Build and keep the photo of a year.
	 *
	 * @param int      $year     Year.
	 * @param string   $username Username.
	 * @param int|null $now      Timestamp.
	 * @return array
	 */
	public static function freeze( $year, $username, $now = null ) {
		$photo           = self::build( $year, $username, $now );
		$photo['frozen'] = true;

		update_option( self::option_name( $year ), $photo, false );
		delete_transient( self::LIVE_TRANSIENT );

		return $photo;
	}

	/**
	 * Remember the year a credit was first seen, for versions the release
	 * table does not know yet.
	 *
	 * @param string $username Username.
	 * @param int    $year     Current year.
	 */
	public static function note_credits( $username, $year ) {
		$credits = Cresume_Cache::get( 'cresume_credits_user_' . strtolower( $username ) );

		if ( ! is_array( $credits ) || empty( $credits['items'] ) ) {
			return;
		}

		$known   = self::release_years();
		$seen    = Cresume_Year::all()['state']['credits'];
		$changed = false;

		foreach ( (array) $credits['items'] as $item ) {
			$branch = isset( $item['branch'] ) ? self::branch( $item['branch'] ) : '';

			if ( '' === $branch || isset( $known[ $branch ] ) || isset( $seen[ $branch ] ) ) {
				continue;
			}

			$seen[ $branch ] = (int) $year;
			$changed         = true;
		}

		if ( $changed ) {
			Cresume_Year::update_state( array( 'credits' => $seen ) );
		}
	}

	/**
	 * Normalize a branch ("7.1", "7.1.2") to "major.minor".
	 *
	 * @param mixed $branch Branch.
	 * @return string
	 */
	private static function branch( $branch ) {
		return preg_match( '/^(\d+\.\d+)/', (string) $branch, $m ) ? $m[1] : '';
	}

	/**
	 * Assemble the photo of a year from the caches.
	 *
	 * @param int      $year     Year.
	 * @param string   $username Username.
	 * @param int|null $now      Timestamp.
	 * @return array
	 */
	public static function build( $year, $username, $now = null ) {
		// Never fetch while drawing: anything missing or stale is queued for
		// the background worker (an editor's block preview would otherwise
		// wait for dozens of timeline pages).
		$allowed = Cresume_API_Client::network_allowed();
		Cresume_API_Client::set_network_allowed( false );

		$photo = self::assemble( $year, $username, $now );

		Cresume_API_Client::set_network_allowed( $allowed );

		return $photo;
	}

	/**
	 * Assemble the photo (network already off).
	 *
	 * @param int      $year     Year.
	 * @param string   $username Username.
	 * @param int|null $now      Timestamp.
	 * @return array
	 */
	private static function assemble( $year, $username, $now ) {
		$year     = absint( $year );
		$username = strtolower( sanitize_user( $username ) );
		$now      = null === $now ? time() : (int) $now;
		$pending  = array();

		$profile = Cresume_Snapshot::source( 'profile' )->get_data( array( 'username' => $username ) );
		$profile = ( is_array( $profile ) && isset( $profile['sections'] ) ) ? $profile['sections'] : null;

		if ( null === $profile ) {
			$pending[] = 'profile';
		}

		$section = static function ( $id ) use ( $profile ) {
			return ( $profile && isset( $profile[ $id ]['status'], $profile[ $id ]['data'] ) && 'ok' === $profile[ $id ]['status'] ) ? $profile[ $id ]['data'] : null;
		};

		$hero = $section( 'hero' );
		$time = $section( 'time' );

		$photo = array(
			'schema'    => self::SCHEMA,
			'year'      => $year,
			'username'  => $username,
			'built_at'  => $now,
			'frozen'    => false,
			'until'     => (int) wp_date( 'Y', $now ) === $year ? wp_date( 'Y-m-d', $now ) : '',
			'person'    => self::person( $hero, $username, $time ),
			'contrib'   => self::contrib( $section( 'impact' ) ),
			'teams'     => self::teams( $section( 'team_focus' ) ),
			'strings'   => null,
			'badges'    => self::badges( $hero, $year ),
			'credits'   => array(),
			'events'    => array(),
			'plugins'   => array(),
			'themes'    => array(),
			'hours'     => self::hours( $time ),
			'downloads' => null,
			'pending'   => array(),
		);

		// Strings (Polyglots timeline): only once they cover the whole year.
		$strings = Cresume_Snapshot::source( 'polyglots' )->get_data( array( 'username' => $username ) );

		if ( is_array( $strings ) && isset( $strings['days'] ) ) {
			$totals = Cresume_Source_Polyglots::totals( $strings, $year );

			if ( $totals['complete'] ) {
				$photo['strings'] = array(
					'translated' => $totals['translated'],
					'reviewed'   => $totals['reviewed'],
				);
			} else {
				$pending[] = 'strings';
			}
		} elseif ( is_wp_error( $strings ) && 'cresume_pending' === $strings->get_error_code() ) {
			$pending[] = 'strings';
		}

		// Credits.
		$credits = Cresume_Snapshot::source( 'credits' )->get_data( array( 'username' => $username ) );

		if ( is_array( $credits ) ) {
			$photo['credits'] = self::credits( $credits, $year );
		} elseif ( is_wp_error( $credits ) && 'cresume_pending' === $credits->get_error_code() ) {
			$pending[] = 'credits';
		}

		// Events.
		$events = Cresume_Snapshot::source( 'events' )->get_data( array( 'username' => $username ) );

		if ( is_array( $events ) ) {
			$photo['events'] = self::events( $events, $year );
		} elseif ( is_wp_error( $events ) && 'cresume_pending' === $events->get_error_code() ) {
			$pending[] = 'events';
		}

		// Plugins first published that year.
		$plugins = Cresume_Snapshot::source( 'plugins' )->get_data(
			array(
				'username' => $username,
				'per_page' => self::PLUGINS_PER_PAGE,
			)
		);

		if ( is_array( $plugins ) && isset( $plugins['items'] ) ) {
			$photo['plugins'] = self::plugins( $plugins, $year );

			if ( null === $photo['plugins'] ) {
				// Cached before 1.7.0, without the publication date.
				$photo['plugins'] = array();
				$pending[]        = 'plugins';
				Cresume_Refresh::enqueue(
					'plugins',
					array(
						'username' => $username,
						'per_page' => self::PLUGINS_PER_PAGE,
					)
				);
			}
		} elseif ( is_wp_error( $plugins ) && 'cresume_pending' === $plugins->get_error_code() ) {
			$pending[] = 'plugins';
		}

		// Themes that entered the directory that year.
		$themes = Cresume_Snapshot::source( 'themes' )->get_data(
			array(
				'username' => $username,
				'per_page' => self::THEMES_PER_PAGE,
			)
		);

		if ( is_array( $themes ) && isset( $themes['items'] ) ) {
			$photo['themes'] = self::themes( $themes, $year );

			if ( null === $photo['themes'] ) {
				// Cached before 1.7.0, without the date.
				$photo['themes'] = array();
				$pending[]       = 'themes';
				Cresume_Refresh::enqueue(
					'themes',
					array(
						'username' => $username,
						'per_page' => self::THEMES_PER_PAGE,
					)
				);
			}
		} elseif ( is_wp_error( $themes ) && 'cresume_pending' === $themes->get_error_code() ) {
			$pending[] = 'themes';
		}

		$photo['downloads'] = self::downloads(
			$year,
			is_array( $plugins ) && isset( $plugins['items'] ) ? $plugins['items'] : array(),
			is_array( $themes ) && isset( $themes['items'] ) ? $themes['items'] : array()
		);
		$photo['pending']   = array_values( array_unique( $pending ) );

		return $photo;
	}

	/**
	 * The holder.
	 *
	 * @param array|null $hero     Hero section data.
	 * @param string     $username Username.
	 * @param array|null $time     Time section data.
	 * @return array
	 */
	private static function person( $hero, $username, $time ) {
		$name  = $hero && ! empty( $hero['name'] ) ? sanitize_text_field( $hero['name'] ) : $username;
		$parts = preg_split( '/\s+/u', trim( $name ), 2 );

		$joined = 0;
		if ( $hero && ! empty( $hero['joined'] ) && preg_match( '/(19|20)\d{2}/', (string) $hero['joined'], $m ) ) {
			$joined = (int) $m[0];
		}

		return array(
			'name'     => $name,
			'first'    => isset( $parts[0] ) ? $parts[0] : $name,
			'last'     => isset( $parts[1] ) ? $parts[1] : '',
			'username' => $username,
			'avatar'   => $hero && ! empty( $hero['avatar'] ) ? esc_url_raw( $hero['avatar'] ) : '',
			'joined'   => $joined,
			'badges'   => $hero && ! empty( $hero['badges'] ) ? count( (array) $hero['badges'] ) : 0,
			'week'     => $time && isset( $time['hours'] ) ? absint( $time['hours'] ) : 0,
		);
	}

	/**
	 * Contributions of the last 12 months (the year, right after 1 January).
	 *
	 * @param array|null $impact Impact section data.
	 * @return array|null ['total', 'high', 'medium']
	 */
	private static function contrib( $impact ) {
		if ( ! $impact || empty( $impact['periods'] ) ) {
			return null;
		}

		$periods = array_values( (array) $impact['periods'] );
		$pick    = end( $periods );

		foreach ( $periods as $period ) {
			if ( isset( $period['label'] ) && false !== strpos( (string) $period['label'], '12' ) ) {
				$pick = $period;
				break;
			}
		}

		$total = isset( $pick['total'] ) ? absint( $pick['total'] ) : 0;

		if ( $total <= 0 ) {
			return null;
		}

		return array(
			'total'  => $total,
			'high'   => isset( $pick['high'] ) ? absint( $pick['high'] ) : 0,
			'medium' => isset( $pick['medium'] ) ? absint( $pick['medium'] ) : 0,
		);
	}

	/**
	 * Share of contributions by team.
	 *
	 * @param array|null $focus Team focus section data.
	 * @return array[] ['team', 'pct', 'segment']
	 */
	private static function teams( $focus ) {
		$out = array();

		if ( ! $focus || empty( $focus['teams'] ) ) {
			return $out;
		}

		foreach ( (array) $focus['teams'] as $team ) {
			if ( empty( $team['team'] ) ) {
				continue;
			}

			$out[] = array(
				'team'    => sanitize_text_field( $team['team'] ),
				'pct'     => isset( $team['pct'] ) ? max( 0, min( 100, (int) $team['pct'] ) ) : 0,
				'segment' => isset( $team['segment'] ) ? sanitize_key( $team['segment'] ) : '',
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $b['pct'] <=> $a['pct'];
			}
		);

		return array_slice( $out, 0, 6 );
	}

	/**
	 * Badges earned in the year ("Core Contributor · since May 2026").
	 *
	 * @param array|null $hero Hero section data.
	 * @param int        $year Year.
	 * @return array[] ['label', 'type', 'month' (1-12 or 0)]
	 */
	private static function badges( $hero, $year ) {
		$out = array();

		if ( ! $hero || empty( $hero['badges'] ) ) {
			return $out;
		}

		$months = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );

		foreach ( (array) $hero['badges'] as $badge ) {
			$title = isset( $badge['title'] ) ? (string) $badge['title'] : '';
			$when  = 0;
			$month = 0;

			if ( preg_match( '/since\s+([a-z]+)\s+(\d{4})/i', $title, $m ) ) {
				$when  = (int) $m[2];
				$found = array_search( strtolower( $m[1] ), $months, true );
				$month = false === $found ? 0 : $found + 1;
			} elseif ( ! empty( $badge['year'] ) && preg_match( '/(\d{2})$/', (string) $badge['year'], $m ) ) {
				$when = 2000 + (int) $m[1];
			}

			if ( $when !== (int) $year || empty( $badge['label'] ) ) {
				continue;
			}

			$out[] = array(
				'label' => sanitize_text_field( $badge['label'] ),
				'type'  => isset( $badge['type'] ) ? sanitize_html_class( $badge['type'] ) : '',
				'month' => $month,
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $a['month'] <=> $b['month'];
			}
		);

		return $out;
	}

	/**
	 * Core releases of the year with the user in their credits.
	 *
	 * @param array $credits Credits source data.
	 * @param int   $year    Year.
	 * @return string[] Versions, oldest first.
	 */
	private static function credits( $credits, $year ) {
		$known = self::release_years();
		$seen  = Cresume_Year::all()['state']['credits'];
		$out   = array();

		foreach ( isset( $credits['items'] ) ? (array) $credits['items'] : array() as $item ) {
			$branch = isset( $item['branch'] ) ? self::branch( $item['branch'] ) : '';

			if ( '' === $branch ) {
				continue;
			}

			$when = isset( $known[ $branch ] ) ? $known[ $branch ] : ( isset( $seen[ $branch ] ) ? (int) $seen[ $branch ] : 0 );

			if ( $when === (int) $year ) {
				$out[] = $branch;
			}
		}

		$out = array_values( array_unique( $out ) );
		usort( $out, 'version_compare' );

		return $out;
	}

	/**
	 * Talks and organizing of the year. The year in the event name wins over
	 * the date of the timeline row ("WordCamp Zaragoza 2026" is confirmed in
	 * December 2025).
	 *
	 * @param array $events Events source data.
	 * @param int   $year   Year.
	 * @return array[] ['event', 'roles' => [], 'url', 'ts', 'meetup' => bool]
	 */
	private static function events( $events, $year ) {
		$out = array();

		foreach ( isset( $events['items'] ) ? (array) $events['items'] : array() as $item ) {
			$role = isset( $item['role'] ) ? sanitize_key( $item['role'] ) : '';

			if ( ! in_array( $role, array( 'speaker', 'organizer' ), true ) || empty( $item['event'] ) ) {
				continue;
			}

			$name = sanitize_text_field( $item['event'] );
			$ts   = isset( $item['ts'] ) ? (int) $item['ts'] : 0;
			$when = preg_match( '/\b((?:19|20)\d{2})\b/', $name, $m ) ? (int) $m[1] : ( $ts > 0 ? (int) gmdate( 'Y', $ts ) : 0 );

			if ( $when !== (int) $year ) {
				continue;
			}

			$key = strtolower( $name );

			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'event'  => $name,
					'roles'  => array(),
					'url'    => isset( $item['url'] ) ? esc_url_raw( $item['url'] ) : '',
					'ts'     => $ts,
					'meetup' => false === stripos( $name, 'wordcamp' ),
				);
			}

			$out[ $key ]['roles'][] = $role;
			$out[ $key ]['roles']   = array_values( array_unique( $out[ $key ]['roles'] ) );
		}

		$out = array_values( $out );

		usort(
			$out,
			static function ( $a, $b ) {
				return $a['ts'] <=> $b['ts'];
			}
		);

		return $out;
	}

	/**
	 * Plugins first published in the year, or null when the cache predates
	 * the publication date.
	 *
	 * @param array $plugins Plugins source data.
	 * @param int   $year    Year.
	 * @return array[]|null ['name', 'slug', 'icon', 'url', 'added']
	 */
	private static function plugins( $plugins, $year ) {
		$out    = array();
		$prefix = sprintf( '%04d-', (int) $year );

		foreach ( (array) $plugins['items'] as $item ) {
			if ( ! array_key_exists( 'added', $item ) ) {
				return null;
			}

			if ( 0 !== strpos( (string) $item['added'], $prefix ) ) {
				continue;
			}

			$out[] = array(
				'name'  => sanitize_text_field( $item['name'] ),
				'slug'  => sanitize_key( $item['slug'] ),
				'icon'  => esc_url_raw( $item['icon'] ),
				'url'   => esc_url_raw( $item['url'] ),
				'added' => (string) $item['added'],
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $a['added'], $b['added'] );
			}
		);

		return $out;
	}

	/**
	 * Themes that entered the directory in the year, or null when the cache
	 * predates the date.
	 *
	 * @param array $themes Themes source data.
	 * @param int   $year   Year.
	 * @return array[]|null ['name', 'slug', 'url', 'added']
	 */
	private static function themes( $themes, $year ) {
		$out    = array();
		$prefix = sprintf( '%04d-', (int) $year );

		foreach ( (array) $themes['items'] as $item ) {
			if ( ! array_key_exists( 'added', $item ) ) {
				return null;
			}

			if ( 0 !== strpos( (string) $item['added'], $prefix ) ) {
				continue;
			}

			$out[] = array(
				'name'  => sanitize_text_field( $item['name'] ),
				'slug'  => sanitize_key( $item['slug'] ),
				'url'   => esc_url_raw( $item['url'] ),
				'added' => (string) $item['added'],
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $a['added'], $b['added'] );
			}
		);

		return $out;
	}

	/**
	 * Hours pledged in the year (weekly pledge × 52).
	 *
	 * @param array|null $time Time section data.
	 * @return array|null ['week', 'year']
	 */
	private static function hours( $time ) {
		$week = $time && isset( $time['hours'] ) ? absint( $time['hours'] ) : 0;

		return $week > 0 ? array(
			'week' => $week,
			'year' => $week * 52,
		) : null;
	}

	/**
	 * Downloads of the year from Stats (only when the module is on).
	 *
	 * Installs and ratings are those of today, of all the plugins and themes
	 * of the author: together in 'installs', 'rating' and 'ratings', and
	 * apart in 'by' (the Impact tiles).
	 *
	 * @param int   $year    Year.
	 * @param array $plugins Plugins source items (installs and ratings).
	 * @param array $themes  Themes source items (installs and ratings).
	 * @return array|null ['total', 'months' => int[12], 'best' => 1-12, 'from', 'items', 'installs', 'rating', 'ratings', 'by' => ['plugins' => ..., 'themes' => ...]]
	 */
	private static function downloads( $year, array $plugins, array $themes = array() ) {
		if ( ! class_exists( 'Cresume_Stats' ) || ! Cresume_Stats::enabled() ) {
			return null;
		}

		$from   = sprintf( '%04d-01-01', (int) $year );
		$to     = sprintf( '%04d-12-31', (int) $year );
		$rows   = array_merge(
			Cresume_Stats_Store::downloads_between( Cresume_Stats_Store::TYPE_PLUGIN, $from, $to ),
			Cresume_Stats_Store::downloads_between( Cresume_Stats_Store::TYPE_THEME, $from, $to )
		);
		$months = array_fill( 0, 12, 0 );
		$total  = 0;
		$first  = '';
		$ids    = array();

		foreach ( $rows as $row ) {
			$day = (string) $row->day;
			$n   = absint( $row->downloads );
			$idx = (int) substr( $day, 5, 2 ) - 1;

			if ( $idx < 0 || $idx > 11 ) {
				continue;
			}

			$months[ $idx ]           += $n;
			$total                    += $n;
			$ids[ (int) $row->item_id ] = true;
			$first                     = ( '' === $first || $day < $first ) ? $day : $first;
		}

		if ( $total <= 0 ) {
			return null;
		}

		$best = array_keys( $months, max( $months ), true );

		$by  = array(
			'plugins' => self::reach( $plugins ),
			'themes'  => self::reach( $themes ),
		);
		$all = self::reach( array_merge( $plugins, $themes ) );

		return array(
			'total'    => $total,
			'months'   => $months,
			'best'     => $best ? $best[0] + 1 : 0,
			'from'     => $first,
			'items'    => count( $ids ),
			'installs' => $all['installs'],
			'rating'   => $all['rating'],
			'ratings'  => $all['ratings'],
			'by'       => $by,
		);
	}

	/**
	 * Active installs and average rating of a list of plugins or themes.
	 *
	 * @param array $items Source items.
	 * @return array ['installs', 'rating', 'ratings']
	 */
	private static function reach( array $items ) {
		$installs = 0;
		$weighted = 0;
		$ratings  = 0;

		foreach ( $items as $item ) {
			$installs += isset( $item['installs'] ) ? absint( $item['installs'] ) : 0;
			$count     = isset( $item['ratings'] ) ? absint( $item['ratings'] ) : 0;
			$ratings  += $count;
			$weighted += $count * ( isset( $item['rating'] ) ? (float) $item['rating'] : 0 );
		}

		return array(
			'installs' => $installs,
			'rating'   => $ratings > 0 ? round( $weighted / $ratings, 2 ) : 0,
			'ratings'  => $ratings,
		);
	}
}
