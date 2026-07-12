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

		$bio_nodes = $xpath->query( '//div[contains(@class, "item-meta-about")]' );
		if ( $bio_nodes && $bio_nodes->length > 0 ) {
			$bio = $this->clean_multiline( $bio_nodes->item( 0 ) );
		}

		$int_nodes = $xpath->query( '//div[contains(@class, "item-meta-interests")]' );
		if ( $int_nodes && $int_nodes->length > 0 ) {
			$interests = sanitize_text_field( trim( $int_nodes->item( 0 )->textContent ) );
		}

		if ( '' === $bio && '' === $interests ) {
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
