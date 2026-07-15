<?php
/**
 * Profile parser: community membership (teams, languages).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the hero chip rows of the renewed profile.
 *
 * Markup:
 *   <div class="wp-p2-chip-row" data-scroll>
 *     <span class="wp-p2-chip-label">Teams</span>
 *     <span class="wp-p2-chip">Community</span> …
 *   <div class="wp-p2-chip-row" data-scroll>
 *     <span class="wp-p2-chip-label">Languages</span>
 *     <span class="wp-p2-chip">es_ES</span> …
 *
 * Teams here is current membership (badge teams), which is different from the
 * activity-based team focus percentages we already show.
 */
class Cresume_Parser_Community {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'community';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$teams     = array();
		$languages = array();

		$rows = $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " wp-p2-chip-row ")]' );

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$label_nodes = $xpath->query( './/span[contains(@class, "wp-p2-chip-label")]', $row );
				$label       = ( $label_nodes && $label_nodes->length > 0 ) ? strtolower( trim( $label_nodes->item( 0 )->textContent ) ) : '';

				$chip_nodes = $xpath->query( './/span[contains(concat(" ", normalize-space(@class), " "), " wp-p2-chip ")]', $row );
				$chips      = array();

				if ( $chip_nodes ) {
					foreach ( $chip_nodes as $chip ) {
						$value = sanitize_text_field( trim( $chip->textContent ) );
						if ( '' !== $value ) {
							$chips[] = $value;
						}
					}
				}

				if ( 'teams' === $label ) {
					$teams = $chips;
				} elseif ( 'languages' === $label ) {
					$languages = $chips;
				}
			}
		}

		if ( empty( $teams ) && empty( $languages ) ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'teams'     => $teams,
				'languages' => $languages,
			),
		);
	}
}
