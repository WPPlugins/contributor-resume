<?php
/**
 * Profile parser: bio and interests.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "Bio" and "Interests" blocks inside #content-about.
 *
 * Markup:
 *   <div id="content-about">
 *     <h3>Bio</h3><div class="item-meta-about"><p>… multi-line …</p></div>
 *     <h3>Interests</h3><div class="item-meta-interests"><p>…</p></div>
 */
class Cresume_Parser_Bio {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'bio';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$bio       = '';
		$interests = '';
		$origin    = '';

		$bio_nodes = $xpath->query( '//div[contains(@class, "item-meta-about")]' );
		if ( $bio_nodes && $bio_nodes->length > 0 ) {
			$bio = $this->clean_multiline( $bio_nodes->item( 0 ) );
		}

		// "Interests" and "WordPress Origin Story" share the same
		// item-meta-interests class, so each is located via its own heading
		// instead of by class index.
		$int_nodes = $xpath->query( '//div[@id="content-about"]//h3[normalize-space() = "Interests"]/following-sibling::div[1]' );
		if ( $int_nodes && $int_nodes->length > 0 ) {
			$interests = sanitize_text_field( trim( $int_nodes->item( 0 )->textContent ) );
		}

		$origin_nodes = $xpath->query( '//div[@id="content-about"]//h3[normalize-space() = "WordPress Origin Story"]/following-sibling::div[1]' );
		if ( $origin_nodes && $origin_nodes->length > 0 ) {
			$origin = $this->clean_multiline( $origin_nodes->item( 0 ) );
		}

		if ( '' === $bio && '' === $interests && '' === $origin ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'bio'       => $bio,
				'interests' => $interests,
				'origin'    => $origin,
			),
		);
	}

	/**
	 * Turn a <p> with <br> line breaks into newline-separated, sanitized text.
	 *
	 * @param DOMNode $node Container node.
	 * @return string
	 */
	private function clean_multiline( $node ) {
		$html = '';

		$inner = $node->ownerDocument;
		foreach ( $node->childNodes as $child ) {
			$html .= $inner->saveHTML( $child );
		}

		$html  = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$text  = wp_strip_all_tags( $html );
		$lines = array_filter( array_map( 'trim', explode( "\n", $text ) ) );

		return implode( "\n", array_map( 'sanitize_text_field', $lines ) );
	}
}
