<?php
/**
 * Snapshot: the unified contributor data assembled from source caches.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assembles the résumé data on demand from per-source caches (microseconds,
 * zero HTTP). Every section carries a status the renderer understands:
 * ok | empty | unavailable | pending.
 */
class Cresume_Snapshot {

	/**
	 * Source instances, lazily built.
	 *
	 * @var array|null
	 */
	private static $sources = null;

	/**
	 * Registered sources map: id => instance.
	 *
	 * @return array
	 */
	public static function sources() {
		if ( null === self::$sources ) {
			self::$sources = array(
				Cresume_Source_Profile::ID => new Cresume_Source_Profile(),
				Cresume_Source_Plugins::ID => new Cresume_Source_Plugins(),
				Cresume_Source_Themes::ID  => new Cresume_Source_Themes(),
				Cresume_Source_Photos::ID  => new Cresume_Source_Photos(),
				Cresume_Source_Credits::ID => new Cresume_Source_Credits(),
				Cresume_Source_Events::ID  => new Cresume_Source_Events(),
				Cresume_Source_Github::ID  => new Cresume_Source_Github(),
				Cresume_Source_Forums::ID  => new Cresume_Source_Forums(),
				// Only the year in review reads it (Cresume_Refresh::warm_up() skips it).
				Cresume_Source_Polyglots::ID => new Cresume_Source_Polyglots(),
			);
		}

		return self::$sources;
	}

	/**
	 * Get a source instance by ID.
	 *
	 * @param string $id Source ID.
	 * @return object|null
	 */
	public static function source( $id ) {
		$sources = self::sources();

		return isset( $sources[ $id ] ) ? $sources[ $id ] : null;
	}

	/**
	 * Sections that come from the single profile parse.
	 *
	 * @return array
	 */
	public static function profile_sections() {
		return array( 'hero', 'impact', 'team_focus', 'community', 'releases', 'translations', 'favorites', 'time', 'bio', 'job', 'activity' );
	}

	/**
	 * Section IDs in default display order.
	 *
	 * @return array
	 */
	public static function section_order() {
		return array(
			'hero',
			'bio',
			'time',
			'job',
			'impact',
			'team_focus',
			'community',
			'events',
			'activity',
			'releases',
			'credits',
			'plugins',
			'themes',
			'favorites',
			'translations',
			'forums',
			'photos',
			'github',
		);
	}

	/**
	 * Human labels for each section (settings toggles + editor UI).
	 *
	 * @return array
	 */
	public static function section_labels() {
		return array(
			'hero'         => __( 'Profile hero', 'contributor-resume' ),
			'impact'       => __( 'Recent impact', 'contributor-resume' ),
			'team_focus'   => __( 'Team focus', 'contributor-resume' ),
			'releases'     => __( 'WordPress releases', 'contributor-resume' ),
			'plugins'      => __( 'Plugins', 'contributor-resume' ),
			'themes'       => __( 'Themes', 'contributor-resume' ),
			'photos'       => __( 'Photos', 'contributor-resume' ),
			'translations' => __( 'Translations', 'contributor-resume' ),
			'forums'       => __( 'Support forums', 'contributor-resume' ),
			'credits'      => __( 'Core credits', 'contributor-resume' ),
			'github'       => __( 'GitHub', 'contributor-resume' ),
			'time'         => __( 'Time commitment', 'contributor-resume' ),
			'bio'          => __( 'Bio', 'contributor-resume' ),
			'job'          => __( 'Work', 'contributor-resume' ),
			'activity'     => __( 'Recent activity', 'contributor-resume' ),
			'community'    => __( 'Community', 'contributor-resume' ),
			'events'       => __( 'Events', 'contributor-resume' ),
			'favorites'    => __( 'Favorites', 'contributor-resume' ),
		);
	}

	/**
	 * Motivational empty states: section => [message, cta, url].
	 * Shown only to editors; visitors never see empty sections.
	 *
	 * @return array
	 */
	public static function empty_states() {
		return array(
			'plugins'      => array(
				'message' => __( 'No plugins published yet — got an idea to share with millions of sites?', 'contributor-resume' ),
				'cta'     => __( 'Learn plugin development', 'contributor-resume' ),
				'url'     => 'https://developer.wordpress.org/plugins/',
			),
			'themes'       => array(
				'message' => __( 'No themes yet — design one and put your name on wordpress.org.', 'contributor-resume' ),
				'cta'     => __( 'Learn theme development', 'contributor-resume' ),
				'url'     => 'https://developer.wordpress.org/themes/',
			),
			'photos'       => array(
				'message' => __( 'No photos yet — your first shot could end up on thousands of sites.', 'contributor-resume' ),
				'cta'     => __( 'Submit a photo', 'contributor-resume' ),
				'url'     => 'https://wordpress.org/photos/submit/',
			),
			'translations' => array(
				'message' => __( 'No translations yet — help WordPress speak your language.', 'contributor-resume' ),
				'cta'     => __( 'Start translating', 'contributor-resume' ),
				'url'     => 'https://translate.wordpress.org/',
			),
			'forums'       => array(
				'message' => __( 'No support activity yet — answering one question helps forever.', 'contributor-resume' ),
				'cta'     => __( 'Visit the forums', 'contributor-resume' ),
				'url'     => 'https://wordpress.org/support/',
			),
			'credits'      => array(
				'message' => __( 'Not in core credits yet — good first bugs are waiting.', 'contributor-resume' ),
				'cta'     => __( 'Contribute to core', 'contributor-resume' ),
				'url'     => 'https://make.wordpress.org/core/',
			),
			'github'       => array(
				'message' => __( 'Add a GitHub username in the block or settings to show your open source work.', 'contributor-resume' ),
				'cta'     => __( 'Open settings', 'contributor-resume' ),
				'url'     => '',
			),
			'events'       => array(
				'message' => __( 'No events yet — attend or speak at a WordCamp or meetup near you.', 'contributor-resume' ),
				'cta'     => __( 'Find an event', 'contributor-resume' ),
				'url'     => 'https://events.wordpress.org/',
			),
			'favorites'    => array(
				'message' => __( 'No favorites yet — mark the plugins and themes you love on wordpress.org.', 'contributor-resume' ),
				'cta'     => __( 'Browse plugins', 'contributor-resume' ),
				'url'     => 'https://wordpress.org/plugins/',
			),
		);
	}

	/**
	 * Assemble the snapshot for a pair of usernames.
	 *
	 * @param string $wporg  WordPress.org username.
	 * @param string $github GitHub username (optional).
	 * @return array
	 */
	public static function get( $wporg, $github = '' ) {
		$wporg    = sanitize_user( $wporg );
		$github   = trim( (string) $github );
		$sections = array();

		// Profile-backed sections come from one cached parse.
		$profile = self::source( 'profile' )->get_data( array( 'username' => $wporg ) );

		foreach ( self::profile_sections() as $section_id ) {
			$sections[ $section_id ] = self::from_profile( $profile, $section_id );
		}

		// API-backed sections, each a list with a total.
		$sections['plugins'] = self::from_list( self::source( 'plugins' )->get_data( array( 'username' => $wporg ) ) );
		$sections['themes']  = self::from_list( self::source( 'themes' )->get_data( array( 'username' => $wporg ) ) );
		$sections['photos']  = self::from_list( self::source( 'photos' )->get_data( array( 'username' => $wporg ) ) );

		// Credits and events: count-based.
		$sections['credits'] = self::from_count( self::source( 'credits' )->get_data( array( 'username' => $wporg ) ), 'count' );
		$sections['events']  = self::from_count( self::source( 'events' )->get_data( array( 'username' => $wporg ) ), 'count' );

		// Forums: counters.
		$forums = self::source( 'forums' )->get_data( array( 'username' => $wporg ) );
		if ( is_wp_error( $forums ) ) {
			$sections['forums'] = self::error_section( $forums );
		} else {
			$has                = ( isset( $forums['topics'] ) ? $forums['topics'] : 0 ) + ( isset( $forums['replies'] ) ? $forums['replies'] : 0 );
			$sections['forums'] = array(
				'status' => $has > 0 ? 'ok' : 'empty',
				'data'   => $forums,
			);
		}

		// GitHub: only when a username is provided.
		if ( $github ) {
			$gh = self::source( 'github' )->get_data( array( 'username' => $github ) );
			if ( is_wp_error( $gh ) ) {
				$sections['github'] = self::error_section( $gh );
			} else {
				$sections['github'] = array( 'status' => 'ok', 'data' => $gh );
			}
		} else {
			$sections['github'] = array( 'status' => 'empty', 'data' => null );
		}

		return array(
			'schema'    => 1,
			'usernames' => array( 'wporg' => $wporg, 'github' => $github ),
			'sections'  => $sections,
		);
	}

	/**
	 * Extract a section from the profile source response.
	 *
	 * @param array|WP_Error $profile    Profile response.
	 * @param string         $section_id Section ID.
	 * @return array
	 */
	private static function from_profile( $profile, $section_id ) {
		if ( is_wp_error( $profile ) ) {
			return self::error_section( $profile );
		}

		return isset( $profile['sections'][ $section_id ] )
			? $profile['sections'][ $section_id ]
			: array( 'status' => 'unavailable', 'data' => null );
	}

	/**
	 * Wrap a list source (total + items) into a section.
	 *
	 * @param array|WP_Error $result Source result.
	 * @return array
	 */
	private static function from_list( $result ) {
		if ( is_wp_error( $result ) ) {
			return self::error_section( $result );
		}

		$total = isset( $result['total'] ) ? (int) $result['total'] : 0;

		return array(
			'status' => $total > 0 ? 'ok' : 'empty',
			'data'   => $result,
		);
	}

	/**
	 * Wrap a count source into a section.
	 *
	 * @param array|WP_Error $result Source result.
	 * @param string         $key    Count key.
	 * @return array
	 */
	private static function from_count( $result, $key ) {
		if ( is_wp_error( $result ) ) {
			return self::error_section( $result );
		}

		$count = isset( $result[ $key ] ) ? (int) $result[ $key ] : 0;

		return array(
			'status' => $count > 0 ? 'ok' : 'empty',
			'data'   => $result,
		);
	}

	/**
	 * Map a data-layer WP_Error to a section status.
	 *
	 * @param WP_Error $error Error.
	 * @return array
	 */
	private static function error_section( $error ) {
		return array(
			'status' => 'cresume_pending' === $error->get_error_code() ? 'pending' : 'unavailable',
			'data'   => null,
		);
	}

	/**
	 * Human labels for each source (settings table).
	 *
	 * @return array
	 */
	public static function source_labels() {
		return array(
			'profile' => __( 'WordPress.org profile', 'contributor-resume' ),
			'plugins' => __( 'Plugins', 'contributor-resume' ),
			'themes'  => __( 'Themes', 'contributor-resume' ),
			'photos'  => __( 'Photos', 'contributor-resume' ),
			'credits' => __( 'Core credits', 'contributor-resume' ),
			'events'  => __( 'Events', 'contributor-resume' ),
			'forums'  => __( 'Support forums', 'contributor-resume' ),
			'github'  => __( 'GitHub', 'contributor-resume' ),
		);
	}

	/**
	 * Primary cache key that represents a source's freshness for a user.
	 *
	 * @param string $source_id Source ID.
	 * @param string $wporg     WordPress.org username.
	 * @param string $github    GitHub username.
	 * @return string
	 */
	private static function primary_key( $source_id, $wporg, $github ) {
		$wporg = strtolower( $wporg );

		switch ( $source_id ) {
			case 'profile':
				return 'cresume_profile_' . $wporg;
			case 'plugins':
				return 'cresume_plugins_' . $wporg . '_n24';
			case 'themes':
				return 'cresume_themes_' . $wporg . '_n24';
			case 'photos':
				return 'cresume_photos_' . $wporg . '_n24';
			case 'credits':
				return 'cresume_credits_user_' . $wporg;
			case 'events':
				return 'cresume_events_' . $wporg;
			case 'forums':
				return 'cresume_forums_' . $wporg;
			case 'github':
				return 'cresume_github_' . strtolower( $github );
			default:
				return '';
		}
	}

	/**
	 * Per-source status for the settings table (0 HTTP; reads caches only).
	 *
	 * @param string $wporg  WordPress.org username.
	 * @param string $github GitHub username.
	 * @return array source_id => ['label','status','fetched_at','age']
	 */
	public static function source_states( $wporg, $github = '' ) {
		$states = array();

		foreach ( self::source_labels() as $source_id => $label ) {
			if ( 'github' === $source_id && '' === $github ) {
				$states[ $source_id ] = array(
					'label'      => $label,
					'status'     => 'disabled',
					'fetched_at' => 0,
					'age'        => '',
				);
				continue;
			}

			$key    = self::primary_key( $source_id, $wporg, $github );
			$entry  = $key ? Cresume_Cache::get_entry( $key ) : null;
			$status = 'pending';

			if ( $entry ) {
				if ( is_array( $entry['data'] ) && ! empty( $entry['data']['__negative'] ) ) {
					$status = 'unavailable';
				} else {
					$status = 'ok';
				}
			}

			$states[ $source_id ] = array(
				'label'      => $label,
				'status'     => $status,
				'fetched_at' => $entry ? $entry['fetched_at'] : 0,
				'age'        => ( $entry && $entry['fetched_at'] ) ? human_time_diff( $entry['fetched_at'] ) : '',
			);
		}

		return $states;
	}
}
