<?php
/**
 * Profile parser: recent activity timeline.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the recent activity feed.
 *
 * Markup per row:
 *   <div class="wp-p2-tlrow" data-type="forums" data-ts="1783615075" data-month="July 2026">
 *     <div class="when"><b>Jul 09</b> Thu · 16:37</div>
 *     <div class="body"><div class="badges"><span class="typebadge forums">Forums</span></div>
 *       <div class="title-ln">Posted a <a href="…">reply</a> to <i>…</i>…</div></div>
 */
class Cresume_Parser_Activity {

	/**
	 * How many recent items to keep.
	 *
	 * @var int
	 */
	const LIMIT = 8;

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'activity';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$rows = $xpath->query( '//div[contains(@class, "wp-p2-tlrow")]' );

		if ( ! $rows || 0 === $rows->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		$items = array();

		foreach ( $rows as $row ) {
			if ( count( $items ) >= self::LIMIT ) {
				break;
			}

			$type = sanitize_key( $row->getAttribute( 'data-type' ) );

			$when_nodes = $xpath->query( './/div[contains(@class, "when")]', $row );
			$when       = ( $when_nodes && $when_nodes->length > 0 ) ? sanitize_text_field( trim( preg_replace( '/\s+/', ' ', $when_nodes->item( 0 )->textContent ) ) ) : '';

			$title_nodes = $xpath->query( './/div[contains(@class, "title-ln")]', $row );
			$title       = '';
			$link        = '';

			if ( $title_nodes && $title_nodes->length > 0 ) {
				$title_node = $title_nodes->item( 0 );
				$title      = sanitize_text_field( trim( preg_replace( '/\s+/', ' ', $title_node->textContent ) ) );

				$link_nodes = $xpath->query( './/a/@href', $title_node );
				if ( $link_nodes && $link_nodes->length > 0 ) {
					$link = esc_url_raw( $link_nodes->item( 0 )->nodeValue );
				}
			}

			if ( '' === $title ) {
				continue;
			}

			$items[] = array(
				'type'  => $type,
				'when'  => $when,
				'title' => $title,
				'link'  => $link,
			);
		}

		if ( empty( $items ) ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => array( 'items' => $items ),
		);
	}
}
