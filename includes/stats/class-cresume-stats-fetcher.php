<?php
/**
 * Stats module: WordPress.org APIs.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the public WordPress.org APIs for the stats module and returns small,
 * normalized arrays. Nothing is cached here: the collector writes the result
 * to the stats tables.
 *
 * Everything that comes back is third-party data (plugin names, tags, review
 * titles written by anyone) and is sanitized on the way in; the screens that
 * print it escape it again on the way out.
 *
 * Verified live on 25 and 26 Sep 2026 (see recursos/plan-tecnico-1.4.0-2026-09-25.md, section 0):
 * - downloads.php: `limit` above 730 silently returns 179 days, and an unknown
 *   slug answers 200 with plausible numbers, so only slugs that come from the
 *   author query are ever asked for.
 * - query_plugins with `search` follows the order of the web search and of the
 *   admin installer; with `tag`, the order of the tag page, which is by active
 *   installs. Both stop at 100 per page.
 */
class Cresume_Stats_Fetcher extends Cresume_API_Client {

	const PLUGINS_API      = 'https://api.wordpress.org/plugins/info/1.2/';
	const THEMES_API       = 'https://api.wordpress.org/themes/info/1.2/';
	const STATS_API        = 'https://api.wordpress.org/stats/';
	const TRANSLATIONS_API = 'https://api.wordpress.org/translations/';
	const TRANSLATE_API    = 'https://translate.wordpress.org/api/projects/';
	const SUPPORT_URL      = 'https://wordpress.org/support/';

	/**
	 * Results per page; the plugin search never returns more than 100.
	 *
	 * @var int
	 */
	const PER_PAGE = 100;

	/**
	 * Pages read from the author query (500 items is far above any cap).
	 *
	 * @var int
	 */
	const MAX_PAGES = 5;

	/**
	 * Most slugs one information request takes. With 101, WordPress.org answers
	 * 422, «A maximum of 100 plugins can be queried at once» (6 Nov 2026).
	 *
	 * @var int
	 */
	const INFO_MAX = 100;

	/**
	 * Results of the search of competitors (1.6.0).
	 *
	 * @var int
	 */
	const SEARCH_RESULTS = 10;

	/**
	 * Characters a search of competitors needs before it asks WordPress.org.
	 *
	 * @var int
	 */
	const SEARCH_MIN = 2;

	/**
	 * Characters of a search of competitors, at most.
	 *
	 * @var int
	 */
	const SEARCH_MAX = 100;

	/**
	 * Seconds a search of competitors is kept.
	 *
	 * @var int
	 */
	const SEARCH_CACHE = 900;

	/**
	 * Prefix of the transients of the search of competitors. uninstall.php
	 * deletes them by this prefix, even when the data is kept.
	 *
	 * @var string
	 */
	const SEARCH_PREFIX = 'cresume_srch_';

	/**
	 * Largest `limit` downloads.php honours.
	 *
	 * @var int
	 */
	const MAX_DOWNLOAD_DAYS = 730;

	/**
	 * Reviews kept per item.
	 *
	 * @var int
	 */
	const MAX_REVIEWS = 10;

	/**
	 * Most topics the unresolved feed of a forum returns. It does not page:
	 * measured on contact-form-7 on 19 Oct 2026, `?paged=2` gives the same 30
	 * and `page/2/` none.
	 *
	 * @var int
	 */
	const UNRESOLVED_FEED_ITEMS = 30;

	/**
	 * Request arguments: shorter timeout than the résumé sources (the collector
	 * works in time-boxed ticks) and a ceiling on the response size.
	 *
	 * @var array
	 */
	protected $default_args = array(
		'timeout'             => 10,
		'user-agent'          => 'ContributorResume; WordPress',
		'limit_response_size' => 3145728,
	);

	/**
	 * Fields asked for in the author query, per type (1 = on, 0 = off).
	 *
	 * @param int $type Type constant.
	 * @return array
	 */
	private static function catalog_fields( $type ) {
		if ( Cresume_Stats_Store::TYPE_THEME === (int) $type ) {
			return array(
				'active_installs' => 1,
				'downloaded'      => 1,
				'rating'          => 1,
				'ratings'         => 1,
				'num_ratings'     => 1,
				'last_updated'    => 1,
				'version'         => 1,
				'screenshot_url'  => 1,
				'description'     => 0,
				'sections'        => 0,
				'tags'            => 0,
				'homepage'        => 0,
				'versions'        => 0,
				'theme_url'       => 0,
				'extended_author' => 0,
				'photon_screenshots' => 0,
				'screenshot_count'   => 0,
				'screenshots'        => 0,
			);
		}

		return array(
			'active_installs'          => 1,
			'downloaded'               => 1,
			'rating'                   => 1,
			'ratings'                  => 1,
			'num_ratings'              => 1,
			'support_threads'          => 1,
			'support_threads_resolved' => 1,
			'tested'                   => 1,
			'version'                  => 1,
			'last_updated'             => 1,
			'added'                    => 1,
			'tags'                     => 1,
			'icons'                    => 1,
			'short_description'        => 0,
			'description'              => 0,
			'sections'                 => 0,
			'versions'                 => 0,
			'contributors'             => 0,
			'screenshots'              => 0,
			'banners'                  => 0,
			'compatibility'            => 0,
			'reviews'                  => 0,
			'donate_link'              => 0,
			'homepage'                 => 0,
		);
	}

	/**
	 * Fields asked for in searches and tag pages: only what a ranking needs,
	 * plus the date of the last update (1.6.0), which tells an abandoned plugin
	 * in a top 10 for the competitors view. Trimming them takes a search from
	 * 1.1 MB to 37 KB; the date adds about 3 KB.
	 *
	 * @param int $type Type constant.
	 * @return array
	 */
	private static function listing_fields( $type ) {
		if ( Cresume_Stats_Store::TYPE_THEME === (int) $type ) {
			return array(
				'active_installs' => 1,
				'description'     => 0,
				'sections'        => 0,
				'rating'          => 0,
				'ratings'         => 0,
				'downloaded'      => 0,
				'last_updated'    => 1,
				'homepage'        => 0,
				'tags'            => 0,
				'screenshot_url'  => 0,
				'versions'        => 0,
				'theme_url'       => 0,
			);
		}

		return array(
			'active_installs'   => 1,
			'short_description' => 0,
			'description'       => 0,
			'sections'          => 0,
			'icons'             => 0,
			'tags'              => 0,
			'versions'          => 0,
			'contributors'      => 0,
			'screenshots'       => 0,
			'banners'           => 0,
			'compatibility'     => 0,
			'reviews'           => 0,
			'rating'            => 0,
			'ratings'           => 0,
			'downloaded'        => 0,
			'last_updated'      => 1,
			'added'             => 0,
			'homepage'          => 0,
			'donate_link'       => 0,
			'tested'            => 0,
			'requires'          => 0,
			'requires_php'      => 0,
		);
	}

	/**
	 * URL of a directory query: the author's items, a search or a tag page.
	 *
	 * The value is encoded with rawurlencode() before add_query_arg(), which
	 * does not encode values: without it a search like «seo&request[per_page]=1»
	 * would add parameters of its own to the request.
	 *
	 * @param int    $type  Type constant.
	 * @param string $by    'author', 'search' or 'tag'.
	 * @param string $value Username, search text or tag slug.
	 * @param int    $page  Page number.
	 * @return string
	 */
	public static function query_url( $type, $by, $value, $page = 1 ) {
		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $type;
		$by       = in_array( $by, array( 'author', 'search', 'tag' ), true ) ? $by : 'search';
		$fields   = 'author' === $by ? self::catalog_fields( $type ) : self::listing_fields( $type );

		$args = array(
			'action'              => $is_theme ? 'query_themes' : 'query_plugins',
			'request[' . $by . ']' => rawurlencode( (string) $value ),
			'request[per_page]'   => self::PER_PAGE,
			'request[page]'       => max( 1, (int) $page ),
		);

		foreach ( $fields as $field => $on ) {
			$args[ 'request[fields][' . $field . ']' ] = $on;
		}

		return add_query_arg( $args, $is_theme ? self::THEMES_API : self::PLUGINS_API );
	}

	/**
	 * The author's plugins or themes with the reading of today.
	 *
	 * @param int    $type     Type constant.
	 * @param string $username WordPress.org username.
	 * @return array|WP_Error ['total' => int, 'items' => array]
	 */
	public function catalog( $type, $username ) {
		$username = sanitize_user( $username );

		if ( '' === $username ) {
			return new WP_Error( 'cresume_invalid_username', __( 'A valid username is required.', 'contributor-resume' ) );
		}

		$key   = Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'themes' : 'plugins';
		$items = array();
		$total = 0;

		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$data = $this->get_json( self::query_url( $type, 'author', $username, $page ) );

			if ( is_wp_error( $data ) ) {
				return $data;
			}

			if ( ! is_array( $data ) || ! isset( $data[ $key ], $data['info'] ) || ! is_array( $data[ $key ] ) ) {
				return self::bad_payload();
			}

			foreach ( $data[ $key ] as $raw ) {
				$item = is_array( $raw ) ? $this->normalize_item( $type, $raw ) : null;

				if ( $item ) {
					$items[ $item['slug'] ] = $item;
				}
			}

			$total = isset( $data['info']['results'] ) ? absint( $data['info']['results'] ) : count( $items );
			$pages = isset( $data['info']['pages'] ) ? absint( $data['info']['pages'] ) : 1;

			if ( $page >= $pages ) {
				break;
			}
		}

		return array(
			'total' => max( $total, count( $items ) ),
			'items' => array_values( $items ),
		);
	}

	/**
	 * Normalize one item of the author query.
	 *
	 * @param int   $type Type constant.
	 * @param array $raw  Raw API item.
	 * @return array|null
	 */
	private function normalize_item( $type, array $raw ) {
		$slug = isset( $raw['slug'] ) ? sanitize_key( $raw['slug'] ) : '';

		if ( '' === $slug ) {
			return null;
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $type;
		$ratings  = array();

		for ( $stars = 5; $stars >= 1; $stars-- ) {
			$ratings[ $stars ] = isset( $raw['ratings'][ $stars ] ) ? absint( $raw['ratings'][ $stars ] ) : 0;
		}

		$icon = self::icon_of( $is_theme, $raw );

		$updated = '';
		if ( ! empty( $raw['last_updated_time'] ) ) {
			$updated = $raw['last_updated_time'];
		} elseif ( ! empty( $raw['last_updated'] ) ) {
			$updated = $raw['last_updated'];
		}

		return array(
			'slug'    => $slug,
			'name'    => self::clean_text( isset( $raw['name'] ) ? $raw['name'] : $slug, 255 ),
			'icon'    => $icon,
			'added'   => self::clean_date( isset( $raw['added'] ) ? $raw['added'] : '' ),
			'tags'    => $is_theme ? array() : self::clean_tags( isset( $raw['tags'] ) ? $raw['tags'] : array() ),
			'reading' => array(
				'installs'         => isset( $raw['active_installs'] ) ? absint( $raw['active_installs'] ) : 0,
				'downloaded'       => isset( $raw['downloaded'] ) ? absint( $raw['downloaded'] ) : 0,
				'rating'           => isset( $raw['rating'] ) ? min( 100, absint( $raw['rating'] ) ) : 0,
				'num_ratings'      => isset( $raw['num_ratings'] ) ? absint( $raw['num_ratings'] ) : 0,
				'ratings'          => (string) wp_json_encode( $ratings ),
				// Themes have no support figures in the API: -1 is stored as NULL.
				'support_threads'  => ( ! $is_theme && isset( $raw['support_threads'] ) ) ? absint( $raw['support_threads'] ) : -1,
				'support_resolved' => ( ! $is_theme && isset( $raw['support_threads_resolved'] ) ) ? absint( $raw['support_threads_resolved'] ) : -1,
				'version'          => self::clean_text( isset( $raw['version'] ) ? $raw['version'] : '', 40 ),
				'tested'           => $is_theme ? '' : self::clean_text( isset( $raw['tested'] ) ? $raw['tested'] : '', 20 ),
				'last_updated'     => self::clean_datetime( $updated ),
			),
		);
	}

	/**
	 * The icon of a plugin, or the screenshot of a theme, as an https address
	 * of 255 characters at most, or ''.
	 *
	 * @param bool  $is_theme Whether it is a theme.
	 * @param array $raw      Raw API item.
	 * @return string
	 */
	private static function icon_of( $is_theme, array $raw ) {
		$icon = '';

		if ( $is_theme ) {
			$icon = isset( $raw['screenshot_url'] ) && is_string( $raw['screenshot_url'] ) ? $raw['screenshot_url'] : '';

			// The Themes API returns protocol-relative screenshot URLs.
			if ( 0 === strpos( $icon, '//' ) ) {
				$icon = 'https:' . $icon;
			}
		} elseif ( isset( $raw['icons'] ) && is_array( $raw['icons'] ) ) {
			foreach ( array( '2x', '1x', 'svg', 'default' ) as $size ) {
				if ( ! empty( $raw['icons'][ $size ] ) && is_string( $raw['icons'][ $size ] ) ) {
					$icon = $raw['icons'][ $size ];
					break;
				}
			}
		}

		$icon = esc_url_raw( $icon, array( 'https' ) );

		return strlen( $icon ) <= 255 ? $icon : '';
	}

	/**
	 * Search the directory to add a competitor (1.6.0): what a person types,
	 * matched by WordPress.org against slugs and names, in the order of the web
	 * search. Measured on 7 Nov 2026: the slug comes first («wpo-tweaks» and
	 * «wpo tweaks» find WPO Tweaks, whose name is DietPress; «/vigilante/»
	 * finds Vigilant), so no lookup by slug is needed. Closed plugins never
	 * come back. About 5 KB for 10 results.
	 *
	 * The answer is kept SEARCH_CACHE seconds per type and text, so typing the
	 * same search again asks nothing.
	 *
	 * @param int    $type  Type constant.
	 * @param string $query Text typed, already trimmed and cut to SEARCH_MAX.
	 * @return array|WP_Error ['results' => int, 'list' => [['slug', 'name',
	 *                        'icon', 'installs', 'rating', 'num_ratings', 'updated'
	 *                        (Y-m-d or ''), 'tested' (plugins, or '')], …]].
	 */
	public function search( $type, $query ) {
		$type  = Cresume_Stats_Store::TYPE_THEME === (int) $type ? Cresume_Stats_Store::TYPE_THEME : Cresume_Stats_Store::TYPE_PLUGIN;
		$query = (string) $query;
		// `2|`: the shape of 1.6.1 (with `updated` and `tested`), so an answer kept
		// by 1.6.0 is not read back without them.
		$key   = self::SEARCH_PREFIX . md5( '2|' . $type . '|' . mb_strtolower( $query, 'UTF-8' ) );
		$kept  = get_transient( $key );

		if ( is_array( $kept ) && isset( $kept['results'], $kept['list'] ) ) {
			return $kept;
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === $type;
		$args     = array(
			'action'            => $is_theme ? 'query_themes' : 'query_plugins',
			// Encoded here: add_query_arg() does not encode values (see query_url()).
			'request[search]'   => rawurlencode( $query ),
			'request[per_page]' => self::SEARCH_RESULTS,
			'request[page]'     => 1,
		);

		foreach ( self::search_fields( $type ) as $field => $on ) {
			$args[ 'request[fields][' . $field . ']' ] = $on;
		}

		$data = $this->get_json( add_query_arg( $args, $is_theme ? self::THEMES_API : self::PLUGINS_API ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$list_key = $is_theme ? 'themes' : 'plugins';

		if ( ! is_array( $data ) || ! isset( $data[ $list_key ], $data['info'] ) || ! is_array( $data[ $list_key ] ) ) {
			return self::bad_payload();
		}

		$list = array();

		foreach ( $data[ $list_key ] as $row ) {
			$slug = is_array( $row ) && isset( $row['slug'] ) && is_string( $row['slug'] ) ? $row['slug'] : '';

			if ( ! preg_match( '/^[a-z0-9-]{1,191}$/', $slug ) || isset( $list[ $slug ] ) ) {
				continue;
			}

			$list[ $slug ] = array(
				'slug'        => $slug,
				'name'        => self::clean_text( isset( $row['name'] ) && is_scalar( $row['name'] ) ? $row['name'] : $slug, 120 ),
				'icon'        => self::icon_of( $is_theme, $row ),
				'installs'    => isset( $row['active_installs'] ) ? absint( $row['active_installs'] ) : 0,
				'rating'      => isset( $row['rating'] ) ? min( 100, absint( $row['rating'] ) ) : 0,
				'num_ratings' => isset( $row['num_ratings'] ) ? absint( $row['num_ratings'] ) : 0,
				// 1.6.1: when it was last updated and, for plugins, the WordPress it is tested with.
				'updated'     => ! empty( $row['last_updated'] ) && is_scalar( $row['last_updated'] ) ? substr( self::clean_datetime( $row['last_updated'] ), 0, 10 ) : '',
				'tested'      => ! $is_theme && isset( $row['tested'] ) && is_scalar( $row['tested'] ) ? self::clean_text( $row['tested'], 20 ) : '',
			);

			if ( count( $list ) >= self::SEARCH_RESULTS ) {
				break;
			}
		}

		$out = array(
			'results' => isset( $data['info']['results'] ) ? absint( $data['info']['results'] ) : count( $list ),
			'list'    => array_values( $list ),
		);

		set_transient( $key, $out, self::SEARCH_CACHE );

		return $out;
	}

	/**
	 * Fields asked for in the search of competitors: what a result shows.
	 *
	 * @param int $type Type constant.
	 * @return array
	 */
	private static function search_fields( $type ) {
		if ( Cresume_Stats_Store::TYPE_THEME === (int) $type ) {
			return array(
				'active_installs' => 1,
				'rating'          => 1,
				'num_ratings'     => 1,
				'screenshot_url'  => 1,
				'description'     => 0,
				'sections'        => 0,
				'ratings'         => 0,
				'downloaded'      => 0,
				'last_updated'    => 1,
				'homepage'        => 0,
				'tags'            => 0,
				'versions'        => 0,
				'theme_url'       => 0,
			);
		}

		return array(
			'active_installs'   => 1,
			'rating'            => 1,
			'num_ratings'       => 1,
			'icons'             => 1,
			'last_updated'      => 1,
			'tested'            => 1,
			'short_description' => 0,
			'description'       => 0,
			'sections'          => 0,
			'tags'              => 0,
			'versions'          => 0,
			'contributors'      => 0,
			'screenshots'       => 0,
			'banners'           => 0,
			'compatibility'     => 0,
			'reviews'           => 0,
			'ratings'           => 0,
			'downloaded'        => 0,
			'added'             => 0,
			'homepage'          => 0,
			'donate_link'       => 0,
			'requires'          => 0,
			'requires_php'      => 0,
		);
	}

	/**
	 * Daily downloads, oldest first, up to yesterday (UTC).
	 *
	 * @param int    $type  Type constant.
	 * @param string $slug  Slug from the author query.
	 * @param int    $limit Days to ask for (1-730).
	 * @return array|WP_Error Y-m-d => downloads.
	 */
	public function downloads( $type, $slug, $limit ) {
		$limit = min( self::MAX_DOWNLOAD_DAYS, max( 1, (int) $limit ) );
		$base  = self::STATS_API . ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'themes' : 'plugin' ) . '/1.0/downloads.php';

		$data = $this->get_json(
			add_query_arg(
				array(
					'slug'  => rawurlencode( $slug ),
					'limit' => $limit,
				),
				$base
			)
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! is_array( $data ) ) {
			return self::bad_payload();
		}

		$series = array();

		foreach ( $data as $day => $downloads ) {
			// Values mix strings ("290") and integers (0).
			if ( is_string( $day ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) && is_numeric( $downloads ) ) {
				$series[ $day ] = absint( $downloads );
			}
		}

		ksort( $series );

		return $series;
	}

	/**
	 * Share of active sites per major.minor version (plugins only).
	 *
	 * @param string $slug Plugin slug.
	 * @return array|WP_Error version => share (%), empty when WordPress.org has none.
	 */
	public function versions( $slug ) {
		$data = $this->get_json( self::STATS_API . 'plugin/1.0/' . rawurlencode( $slug ) );

		if ( is_wp_error( $data ) ) {
			return 404 === self::status_of( $data ) ? array() : $data;
		}

		if ( ! is_array( $data ) ) {
			return self::bad_payload();
		}

		$shares = array();

		foreach ( $data as $version => $share ) {
			$version = (string) $version;

			if ( ( 'other' === $version || preg_match( '/^\d+(\.\d+)*$/', $version ) ) && is_numeric( $share ) ) {
				$shares[ $version ] = round( (float) $share, 2 );
			}
		}

		uksort(
			$shares,
			function ( $a, $b ) {
				if ( 'other' === $a ) {
					return 1;
				}
				if ( 'other' === $b ) {
					return -1;
				}
				return version_compare( $b, $a );
			}
		);

		return $shares;
	}

	/**
	 * Locales that have a language pack (the real list, not a percentage).
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @return string[]|WP_Error WordPress locales, e.g. es_ES.
	 */
	public function language_packs( $type, $slug ) {
		$base = self::TRANSLATIONS_API . ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'themes' : 'plugins' ) . '/1.0/';
		$data = $this->get_json( add_query_arg( 'slug', rawurlencode( $slug ), $base ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! is_array( $data ) || ! isset( $data['translations'] ) || ! is_array( $data['translations'] ) ) {
			return self::bad_payload();
		}

		$locales = array();

		foreach ( $data['translations'] as $pack ) {
			$locale = is_array( $pack ) && isset( $pack['language'] ) ? self::clean_locale( $pack['language'] ) : '';

			if ( '' !== $locale ) {
				$locales[ $locale ] = true;
			}
		}

		return array_keys( $locales );
	}

	/**
	 * Locales at 50 % or more on translate.wordpress.org that have no language
	 * pack yet.
	 *
	 * @param int      $type  Type constant.
	 * @param string   $slug  Slug.
	 * @param string[] $packs Locales that already have a pack.
	 * @return int|WP_Error
	 */
	public function partial_locales( $type, $slug, array $packs ) {
		$url = Cresume_Stats_Store::TYPE_THEME === (int) $type
			? self::TRANSLATE_API . 'wp-themes/' . rawurlencode( $slug ) . '/'
			: self::TRANSLATE_API . 'wp-plugins/' . rawurlencode( $slug ) . '/stable/';

		$data = $this->get_json( $url );

		if ( is_wp_error( $data ) ) {
			return 404 === self::status_of( $data ) ? 0 : $data;
		}

		if ( ! is_array( $data ) || ! isset( $data['translation_sets'] ) || ! is_array( $data['translation_sets'] ) ) {
			return self::bad_payload();
		}

		$partial = array();

		foreach ( $data['translation_sets'] as $set ) {
			if ( ! is_array( $set ) || empty( $set['wp_locale'] ) || ! isset( $set['percent_translated'] ) ) {
				continue;
			}

			$locale = self::clean_locale( $set['wp_locale'] );

			if ( '' !== $locale && (int) $set['percent_translated'] >= 50 && ! in_array( $locale, $packs, true ) ) {
				$partial[ $locale ] = true;
			}
		}

		return count( $partial );
	}

	/**
	 * Latest reviews from the RSS feed of the support forum.
	 *
	 * Review titles are written by anyone: they are kept as plain text, and
	 * only links that point to a WordPress.org support topic are kept.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @return array|WP_Error List of ['date', 'stars', 'title', 'link'], newest first.
	 */
	public function reviews( $type, $slug ) {
		$url  = self::SUPPORT_URL . ( Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'theme' : 'plugin' ) . '/' . rawurlencode( $slug ) . '/reviews/feed/';
		$body = $this->get_html( $url );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$previous = libxml_use_internal_errors( true );
		$doc      = new DOMDocument();
		// No LIBXML_NOENT: entities are never expanded, and LIBXML_NONET forbids network access.
		$loaded = '' !== trim( $body ) && $doc->loadXML( $body, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return self::bad_payload();
		}

		$reviews = array();

		foreach ( $doc->getElementsByTagName( 'item' ) as $node ) {
			$title = self::child_text( $node, 'title' );
			$link  = esc_url_raw( self::child_text( $node, 'link' ), array( 'https' ) );
			$time  = strtotime( self::child_text( $node, 'pubDate' ) );
			$stars = 0;

			if ( 0 !== strpos( $link, self::SUPPORT_URL . 'topic/' ) || ! $time ) {
				continue;
			}

			if ( preg_match( '/\((\d)\s+stars?\)\s*$/i', $title, $match ) ) {
				$stars = min( 5, (int) $match[1] );
				$title = preg_replace( '/\s*\(\d\s+stars?\)\s*$/i', '', $title );
			}

			$reviews[] = array(
				'date'  => gmdate( 'Y-m-d', $time ),
				'stars' => $stars,
				'title' => self::clean_text( $title, 200 ),
				'link'  => $link,
			);

			if ( count( $reviews ) >= self::MAX_REVIEWS ) {
				break;
			}
		}

		return $reviews;
	}

	/**
	 * Creation times of the unresolved topics of a plugin, newest first.
	 *
	 * The plugins API serves its support figures from a cache that lives up to
	 * a day (plugin_information, 24 hours), while this feed is built on every
	 * request and asks for the same topics as the API's count of unresolved
	 * ones, without its two-month window. Verified on 19 Oct 2026, see
	 * recursos/diseno-hilos-abiertos-feed-2026-10-19.md. Only times come back:
	 * the titles, written by anyone, are never kept.
	 *
	 * Redirects are not followed (wp-includes/class-wp-http.php:359-360 in
	 * 7.1.3): a forum served from another address, such as a plugin renamed
	 * or merged, is not the one asked for, and comes back as `cresume_moved`.
	 *
	 * @param string $slug Plugin slug from the author query.
	 * @return int[]|WP_Error UTC timestamps.
	 */
	public function unresolved( $slug ) {
		$url  = self::unresolved_url( $slug );
		$body = $this->get_html( $url, array( 'redirection' => 0 ) );

		if ( is_wp_error( $body ) ) {
			$status = self::status_of( $body );

			if ( $status >= 300 && $status < 400 ) {
				return new WP_Error( 'cresume_moved', __( 'The support forum of this plugin is served from another address.', 'contributor-resume' ), array( 'status' => $status ) );
			}

			return $body;
		}

		$times = self::parse_unresolved( $body, $url );

		return null === $times ? self::bad_payload() : $times;
	}

	/**
	 * Address of the unresolved feed of a plugin.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	public static function unresolved_url( $slug ) {
		return self::SUPPORT_URL . 'plugin/' . rawurlencode( $slug ) . '/unresolved/feed/';
	}

	/**
	 * Read the unresolved feed. Null when it is not the feed asked for or when
	 * one of its topics cannot be read: a topic skipped would be counted as
	 * resolved.
	 *
	 * @param string $body Response body.
	 * @param string $url  Address asked for.
	 * @return int[]|null UTC timestamps, in feed order.
	 */
	public static function parse_unresolved( $body, $url ) {
		$previous = libxml_use_internal_errors( true );
		$doc      = new DOMDocument();
		// No LIBXML_NOENT: entities are never expanded, and LIBXML_NONET forbids network access.
		$loaded = is_string( $body ) && '' !== trim( $body ) && $doc->loadXML( $body, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return null;
		}

		$channels = $doc->getElementsByTagName( 'channel' );

		// The feed of this view only: the general feed of the forum would pass
		// as a list of unresolved topics otherwise.
		if ( 1 !== $channels->length || self::own_text( $channels->item( 0 ), 'link' ) !== $url ) {
			return null;
		}

		$times = array();

		foreach ( $doc->getElementsByTagName( 'item' ) as $node ) {
			$link = self::own_text( $node, 'link' );
			$time = strtotime( self::own_text( $node, 'pubDate' ) );

			if ( 0 !== strpos( $link, self::SUPPORT_URL . 'topic/' ) || ! $time ) {
				return null;
			}

			$times[] = $time;
		}

		return $times;
	}

	/**
	 * Text of a direct child element, or ''. Unlike child_text() it does not
	 * look into grandchildren, so a channel without a link of its own does not
	 * borrow the link of its first item.
	 *
	 * @param DOMNode $node Parent node.
	 * @param string  $name Element name.
	 * @return string
	 */
	private static function own_text( $node, $name ) {
		foreach ( $node->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType && $name === $child->nodeName ) {
				return trim( $child->textContent );
			}
		}

		return '';
	}

	/**
	 * A search or a tag page: total results and the first 100, in order.
	 *
	 * @param int    $type  Type constant.
	 * @param string $by    'search' or 'tag'.
	 * @param string $value Search text or tag slug.
	 * @return array|WP_Error ['results' => int, 'list' => [[slug, installs, updated, name], …]],
	 *                        `updated` the day of the last update (Y-m-d) or '', and
	 *                        `name` the plain name (up to 120 characters) or ''.
	 */
	public function listing( $type, $by, $value ) {
		$data = $this->get_json( self::query_url( $type, $by, $value ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$key = Cresume_Stats_Store::TYPE_THEME === (int) $type ? 'themes' : 'plugins';

		if ( ! is_array( $data ) || ! isset( $data[ $key ], $data['info'] ) || ! is_array( $data[ $key ] ) ) {
			return self::bad_payload();
		}

		$list = array();

		foreach ( $data[ $key ] as $row ) {
			$slug = is_array( $row ) && isset( $row['slug'] ) ? sanitize_key( $row['slug'] ) : '';

			if ( '' === $slug ) {
				continue;
			}

			$updated = '';

			if ( ! empty( $row['last_updated'] ) && is_scalar( $row['last_updated'] ) ) {
				$updated = substr( self::clean_datetime( $row['last_updated'] ), 0, 10 );
			}

			// The name comes in every answer, even with the fields trimmed: the
			// suggestions of competitors (1.6.0) show it without asking again.
			$name = self::clean_text( isset( $row['name'] ) && is_scalar( $row['name'] ) ? $row['name'] : '', 120 );

			$list[] = array( $slug, isset( $row['active_installs'] ) ? absint( $row['active_installs'] ) : 0, $updated, $name );

			if ( count( $list ) >= self::PER_PAGE ) {
				break;
			}
		}

		return array(
			'results' => isset( $data['info']['results'] ) ? absint( $data['info']['results'] ) : count( $list ),
			'list'    => $list,
		);
	}

	/**
	 * Several plugins or themes by slug in one request: the competitors of the
	 * own items (Cresume_Stats_Rivals), read like the author's own catalog.
	 *
	 * Each slug comes back with its status on WordPress.org: 0 listed (with the
	 * item normalized as normalize_item() does for the catalog), 1 closed (with
	 * the day and the reason WordPress.org gives) or 2 not found. One closed or
	 * missing slug does not spoil the others: WordPress.org answers each one on
	 * its own (checked on 6 Nov 2026: «Plugin not found.», «Theme not found»,
	 * and `error: closed` with `closed_date` and `reason`).
	 *
	 * @param int      $type  Type constant.
	 * @param string[] $slugs Slugs; only the first INFO_MAX valid ones are asked for.
	 * @return array|WP_Error slug => ['status' => int, 'name' => string,
	 *                        'item' => array|null, 'closed_on' => string, 'reason' => string].
	 */
	public function info( $type, array $slugs ) {
		$clean = array();

		foreach ( $slugs as $slug ) {
			if ( is_string( $slug ) && preg_match( '/^[a-z0-9-]{1,191}$/', $slug ) ) {
				$clean[ $slug ] = true;
			}
		}

		$clean = array_slice( array_keys( $clean ), 0, self::INFO_MAX );

		if ( ! $clean ) {
			return array();
		}

		$is_theme = Cresume_Stats_Store::TYPE_THEME === (int) $type;
		$args     = array(
			'action'         => $is_theme ? 'theme_information' : 'plugin_information',
			// Slugs are [a-z0-9-] only (checked above), so the list needs no encoding.
			'request[slugs]' => implode( ',', $clean ),
		);

		foreach ( self::catalog_fields( $type ) as $field => $on ) {
			$args[ 'request[fields][' . $field . ']' ] = $on;
		}

		$data = $this->get_json( add_query_arg( $args, $is_theme ? self::THEMES_API : self::PLUGINS_API ) );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! is_array( $data ) ) {
			return self::bad_payload();
		}

		$out = array();

		foreach ( $clean as $slug ) {
			if ( ! isset( $data[ $slug ] ) || ! is_array( $data[ $slug ] ) ) {
				continue;
			}

			$raw  = $data[ $slug ];
			$name = self::clean_text( isset( $raw['name'] ) && is_scalar( $raw['name'] ) ? $raw['name'] : $slug, 255 );

			if ( isset( $raw['error'] ) ) {
				$closed = 'closed' === $raw['error'] || ! empty( $raw['closed'] );

				$out[ $slug ] = array(
					'status'    => $closed ? 1 : 2,
					'name'      => '' !== $name ? $name : $slug,
					'item'      => null,
					'closed_on' => $closed ? self::clean_date( isset( $raw['closed_date'] ) && is_scalar( $raw['closed_date'] ) ? $raw['closed_date'] : '' ) : '',
					'reason'    => $closed && isset( $raw['reason'] ) && is_scalar( $raw['reason'] ) ? substr( sanitize_key( (string) $raw['reason'] ), 0, 60 ) : '',
				);
				continue;
			}

			// The slug of the answer wins (`+` keeps the left key): the one asked
			// for only fills in when the answer has none.
			$item = $this->normalize_item( $type, $raw + array( 'slug' => $slug ) );

			// The answer for one slug has to be about that slug.
			if ( ! $item || $slug !== $item['slug'] ) {
				continue;
			}

			$out[ $slug ] = array(
				'status'    => 0,
				'name'      => $item['name'],
				'item'      => $item,
				'closed_on' => '',
				'reason'    => '',
			);
		}

		// Not one of the slugs asked for came back: the answer is not one of these.
		if ( ! $out ) {
			return self::bad_payload();
		}

		return $out;
	}

	/**
	 * Error for a response with an unexpected shape.
	 *
	 * @return WP_Error
	 */
	private static function bad_payload() {
		return new WP_Error( 'cresume_bad_payload', __( 'WordPress.org returned an unexpected response.', 'contributor-resume' ) );
	}

	/**
	 * HTTP status carried by an error of the API client, or 0.
	 *
	 * @param WP_Error $error Error.
	 * @return int
	 */
	private static function status_of( $error ) {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * Third-party text to plain, single-line text of bounded length.
	 *
	 * @param mixed $text Raw text.
	 * @param int   $max  Maximum characters.
	 * @return string
	 */
	private static function clean_text( $text, $max ) {
		$text = sanitize_text_field( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );

		return mb_substr( $text, 0, $max );
	}

	/**
	 * A Y-m-d date, or ''.
	 *
	 * @param mixed $date Raw date.
	 * @return string
	 */
	private static function clean_date( $date ) {
		$date = (string) $date;

		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
	}

	/**
	 * Any date the API returns («2026-08-28 7:17pm GMT», «2025-01-10 09:56:50»)
	 * as a UTC datetime, or ''.
	 *
	 * @param mixed $date Raw date.
	 * @return string
	 */
	private static function clean_datetime( $date ) {
		$time = '' !== (string) $date ? strtotime( (string) $date ) : false;

		return $time ? gmdate( 'Y-m-d H:i:s', $time ) : '';
	}

	/**
	 * Tags of a plugin: slug => label, at most 10.
	 *
	 * @param mixed $tags Raw tags.
	 * @return array
	 */
	private static function clean_tags( $tags ) {
		$clean = array();

		foreach ( (array) $tags as $slug => $label ) {
			$slug = sanitize_title( (string) $slug );

			if ( '' !== $slug && strlen( $slug ) <= 191 ) {
				$clean[ $slug ] = self::clean_text( $label, 191 );
			}

			if ( count( $clean ) >= 10 ) {
				break;
			}
		}

		return $clean;
	}

	/**
	 * A WordPress locale code (es_ES, de_DE_formal), or ''.
	 *
	 * @param mixed $locale Raw locale.
	 * @return string
	 */
	private static function clean_locale( $locale ) {
		$locale = (string) $locale;

		return preg_match( '/^[A-Za-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale ) ? $locale : '';
	}

	/**
	 * Text of the first child element with a given name.
	 *
	 * @param DOMElement $node Parent.
	 * @param string     $name Child name.
	 * @return string
	 */
	private static function child_text( $node, $name ) {
		$children = $node->getElementsByTagName( $name );

		return $children->length ? trim( $children->item( 0 )->textContent ) : '';
	}
}
