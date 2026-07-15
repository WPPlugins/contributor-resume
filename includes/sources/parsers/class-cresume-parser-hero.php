<?php
/**
 * Profile parser: hero (name, avatar, job, handle, location, joined, badges).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the wp-p2 hero header and the badge grid of profiles.wordpress.org.
 */
class Cresume_Parser_Hero {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'hero';
	}

	/**
	 * Parse the section out of the profile document.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array ['status' => ok|empty|unavailable, 'data' => array|null]
	 */
	public function parse( $xpath ) {
		$data = array(
			'name'     => '',
			'avatar'   => '',
			'job'      => '',
			'handle'   => '',
			'location' => '',
			'joined'   => '',
			'badges'   => array(),
			'links'    => array(),
		);

		$name_nodes = $xpath->query( '//h2[contains(@class, "wp-p2-hero-name")]' );
		if ( $name_nodes && $name_nodes->length > 0 ) {
			$data['name'] = sanitize_text_field( $name_nodes->item( 0 )->textContent );
		}

		$avatar_nodes = $xpath->query( '//div[@id="item-header-avatar"]//img/@src' );
		if ( $avatar_nodes && $avatar_nodes->length > 0 ) {
			$data['avatar'] = esc_url_raw( $avatar_nodes->item( 0 )->nodeValue );
		}

		$job_nodes = $xpath->query( '//p[contains(@class, "wp-p2-jobline")]' );
		if ( $job_nodes && $job_nodes->length > 0 ) {
			$data['job'] = sanitize_text_field( trim( $job_nodes->item( 0 )->textContent ) );
		}

		foreach ( array(
			'handle'   => 'wp-p2-handle',
			'location' => 'wp-p2-loc',
			'joined'   => 'wp-p2-joined',
		) as $key => $class ) {
			$nodes = $xpath->query( '//span[contains(@class, "' . $class . '")]' );
			if ( $nodes && $nodes->length > 0 ) {
				$data[ $key ] = sanitize_text_field( trim( $nodes->item( 0 )->textContent ) );
			}
		}

		// Badges: <span class="medal badge-{type}" title="Label · since ...">
		//   <span class="mi dashicons dashicons-x"></span><span class="mn">Label</span><span class="myear">'26</span>
		$badge_nodes = $xpath->query( '//span[contains(@class, "medal") and contains(@class, "badge-")]' );

		if ( $badge_nodes ) {
			foreach ( $badge_nodes as $node ) {
				$type = '';

				foreach ( explode( ' ', $node->getAttribute( 'class' ) ) as $class ) {
					if ( 0 === strpos( $class, 'badge-' ) ) {
						$type = sanitize_key( substr( $class, 6 ) );
						break;
					}
				}

				$label_nodes = $xpath->query( './/span[contains(@class, "mn")]', $node );
				$label       = ( $label_nodes && $label_nodes->length > 0 ) ? sanitize_text_field( trim( $label_nodes->item( 0 )->textContent ) ) : '';

				$year_nodes = $xpath->query( './/span[contains(@class, "myear")]', $node );
				$year       = ( $year_nodes && $year_nodes->length > 0 ) ? sanitize_text_field( trim( $year_nodes->item( 0 )->textContent ) ) : '';

				$icon = '';
				$icon_nodes = $xpath->query( './/span[contains(@class, "dashicons-")]', $node );
				if ( $icon_nodes && $icon_nodes->length > 0 ) {
					foreach ( explode( ' ', $icon_nodes->item( 0 )->getAttribute( 'class' ) ) as $class ) {
						if ( 0 === strpos( $class, 'dashicons-' ) && 'dashicons-' !== $class ) {
							$icon = sanitize_html_class( $class );
							break;
						}
					}
				}

				if ( $label || $type ) {
					$data['badges'][] = array(
						'type'  => $type,
						'label' => $label,
						'year'  => $year,
						'icon'  => $icon,
						'title' => sanitize_text_field( $node->getAttribute( 'title' ) ),
					);
				}
			}
		}

		// Profile links (wp-p2-links is static HTML; wp-p2-social is filled by
		// JS and therefore empty in what we fetch). Website goes through
		// profiles.wordpress.org/website-redirect/, GitHub is a direct link,
		// Slack is plain text ("Slack: @user") with a generic chat URL.
		$link_nodes = $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " wp-p2-links ")]//a' );

		if ( $link_nodes ) {
			foreach ( $link_nodes as $node ) {
				$href = trim( $node->getAttribute( 'href' ) );
				$text = sanitize_text_field( trim( $node->textContent ) );

				if ( '' === $href || '' === $text ) {
					continue;
				}

				if ( false !== strpos( $href, '/website-redirect/' ) ) {
					$data['links']['website'] = array(
						'url'   => esc_url_raw( $href ),
						'label' => $text,
					);
				} elseif ( false !== strpos( $href, 'github.com/' ) ) {
					$data['links']['github'] = array(
						'url'   => esc_url_raw( $href ),
						'label' => $text,
					);
				} elseif ( 0 === stripos( $text, 'slack' ) ) {
					$data['links']['slack'] = array(
						'url'   => esc_url_raw( $href ),
						'label' => $text,
					);
				}
			}
		}

		// Validation: a hero without a name is a failed parse, not an empty profile.
		if ( '' === $data['name'] ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => $data,
		);
	}
}
