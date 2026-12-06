<?php
/**
 * Year in review: the post of each year.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the post of a closed year, once. The post stores only the block
 * with its year, never the HTML: what other people wrote (event names, team
 * names) is read from the photo and escaped each time it is drawn.
 */
class Cresume_Year_Publisher {

	/**
	 * Create the post of $year if the settings ask for it and it was not
	 * handled before (a post deleted by its author is not created again).
	 *
	 * @param int $year Closed year.
	 * @return int Post ID, 0 when nothing was created.
	 */
	public static function run( $year ) {
		$year     = absint( $year );
		$settings = Cresume_Year::all();
		$done     = (array) $settings['state']['done'];

		if ( empty( $settings['auto'] ) || 'post' !== $settings['publish'] || isset( $done[ $year ] ) ) {
			return 0;
		}

		$existing = self::post_for_year( $year );

		if ( $existing ) {
			$done[ $year ] = $existing;
			Cresume_Year::update_state( array( 'done' => $done ) );
			return 0;
		}

		$user = self::author( $settings );

		if ( ! $user ) {
			$done[ $year ] = 0;
			Cresume_Year::update_state(
				array(
					'done'   => $done,
					'notice' => 'no_author',
				)
			);
			return 0;
		}

		$status   = ( 'publish' === $settings['status'] && user_can( $user, 'publish_posts' ) ) ? 'publish' : 'draft';
		$category = absint( $settings['category'] );
		$postarr  = array(
			'post_type'    => 'post',
			'post_status'  => $status,
			'post_author'  => $user->ID,
			'post_title'   => wp_strip_all_tags( Cresume_Year::title_for( $year ) ),
			'post_content' => self::block_markup( $year ),
			'meta_input'   => array( Cresume_Year::META => $year ),
		);

		if ( $category && term_exists( $category, 'category' ) ) {
			$postarr['post_category'] = array( $category );
		}

		$post_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			Cresume_Year::update_state( array( 'notice' => 'insert_failed' ) );
			return 0;
		}

		$done[ $year ] = (int) $post_id;
		Cresume_Year::update_state(
			array(
				'done'   => $done,
				'notice' => '',
			)
		);

		if ( in_array( $settings['featured'], array( 'passport', 'impact' ), true ) && Cresume_Year_Image::available() ) {
			$attachment = Cresume_Year_Image::attach( $year, $settings['featured'], (int) $post_id );

			if ( $attachment ) {
				set_post_thumbnail( (int) $post_id, $attachment );
			}
		}

		if ( ! empty( $settings['notify'] ) ) {
			self::notify( $user, (int) $post_id, $year );
		}

		return (int) $post_id;
	}

	/**
	 * The person the post is created as: whoever saved the settings last,
	 * while they can still write posts on this site.
	 *
	 * @param array $settings Settings (Cresume_Year::all()).
	 * @return WP_User|false
	 */
	public static function author( array $settings ) {
		$user = ! empty( $settings['author'] ) ? get_userdata( absint( $settings['author'] ) ) : false;

		return $user && user_can( $user, 'edit_posts' ) ? $user : false;
	}

	/**
	 * Block markup of a year (only the block and its year).
	 *
	 * @param int $year Year.
	 * @return string
	 */
	public static function block_markup( $year ) {
		return '<!-- wp:contributor-resume/year {"year":"' . absint( $year ) . '"} /-->';
	}

	/**
	 * Post created for a year (any status but trash), or 0.
	 *
	 * @param int $year Year.
	 * @return int
	 */
	public static function post_for_year( $year ) {
		$ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// get_posts() already suppresses filters (wp-includes/post.php:2636 in 7.1.5), so no
				// language or membership plugin hides the post and a second one is made.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per hour in January, on a meta only this plugin writes.
				'meta_query'     => array(
					array(
						'key'   => Cresume_Year::META,
						'value' => absint( $year ),
					),
				),
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Email the person who set it up.
	 *
	 * @param WP_User $user    Recipient.
	 * @param int     $post_id Post ID.
	 * @param int     $year    Year.
	 */
	private static function notify( $user, $post_id, $year ) {
		if ( empty( $user->user_email ) ) {
			return;
		}

		$switched = switch_to_user_locale( $user->ID );

		$published = 'publish' === get_post_status( $post_id );
		$subject   = sprintf(
			/* translators: 1: site name, 2: year */
			__( '[%1$s] Your %2$d in WordPress is ready', 'contributor-resume' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$year
		);

		$lines = array(
			sprintf(
				/* translators: %s: post title */
				$published ? __( 'The post «%s» has been published.', 'contributor-resume' ) : __( 'The post «%s» is waiting as a draft for you to review it.', 'contributor-resume' ),
				wp_specialchars_decode( get_the_title( $post_id ), ENT_QUOTES )
			),
			'',
			__( 'Edit it:', 'contributor-resume' ) . ' ' . admin_url( 'post.php?post=' . $post_id . '&action=edit' ),
		);

		if ( $published ) {
			$lines[] = __( 'See it:', 'contributor-resume' ) . ' ' . get_permalink( $post_id );
		}

		$lines[] = '';
		$lines[] = __( 'Sent by Contributor Résumé, because you asked to be told when the post of the year was created.', 'contributor-resume' );

		wp_mail( $user->user_email, $subject, implode( "\n", $lines ) );

		if ( $switched ) {
			restore_previous_locale();
		}
	}
}
