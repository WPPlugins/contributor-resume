<?php
/**
 * Profile parser: time commitment (hours per week + sponsorship).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "Time commitment" spec block.
 *
 * Markup:
 *   <p class="sub">21 hours per week</p>
 *   <ul class="spec-legend spon-legend"><li>…
 *     <span class="leg-team">On my own time</span><span class="leg-hours">21 hrs/wk</span></li></ul>
 */
class Cresume_Parser_Time {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'time';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$root = $xpath->query( '//section[contains(@class, "wp-p2-sponsors")]' );

		if ( ! $root || 0 === $root->length ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		$context = $root->item( 0 );

		$hours    = 0;
		$sub      = $xpath->query( './/*[contains(@class, "sub")]', $context );
		if ( $sub && $sub->length > 0 ) {
			if ( preg_match( '/(\d+)/', $sub->item( 0 )->textContent, $m ) ) {
				$hours = (int) $m[1];
			}
		}

		if ( $hours <= 0 ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		$sponsors = array();
		$rows     = $xpath->query( './/ul[contains(@class, "spon-legend")]//li', $context );

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$team_nodes  = $xpath->query( './/span[contains(@class, "leg-team")]', $row );
				$hours_nodes = $xpath->query( './/span[contains(@class, "leg-hours")]', $row );

				// Sponsoring organizations are linked to their Five for the Future
				// pledge (<a class="spon-chip" href="…/pledge/slug/">); "On my own
				// time" is a plain span with no link. Only keep pledge URLs on the
				// official program, never an arbitrary href.
				$url       = '';
				$url_nodes = $xpath->query( './/a[contains(@class, "spon-chip")]/@href', $row );
				if ( $url_nodes && $url_nodes->length > 0 ) {
					$candidate = esc_url_raw( trim( $url_nodes->item( 0 )->nodeValue ) );
					if ( false !== strpos( $candidate, 'wordpress.org/five-for-the-future/' ) ) {
						$url = $candidate;
					}
				}

				$sponsors[] = array(
					'label' => ( $team_nodes && $team_nodes->length > 0 ) ? sanitize_text_field( trim( $team_nodes->item( 0 )->textContent ) ) : '',
					'hours' => ( $hours_nodes && $hours_nodes->length > 0 ) ? sanitize_text_field( trim( $hours_nodes->item( 0 )->textContent ) ) : '',
					'url'   => $url,
				);
			}
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'hours'    => $hours,
				'sponsors' => $sponsors,
			),
		);
	}
}
