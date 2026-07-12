<?php
/**
 * Profile parser: team focus (share of contributions across teams).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "Team focus" legend of profiles.wordpress.org.
 *
 * Markup:
 *   <ul class="spec-legend">
 *     <li><span class="spec-dot seg-polyglots"></span>
 *         <span class="leg-team">Polyglots</span><span class="leg-pct">55%</span></li> ...
 */
class Cresume_Parser_Team_Focus {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'team_focus';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array ['status' => ..., 'data' => ...]
	 */
	public function parse( $xpath ) {
		$items = $xpath->query( '//ul[contains(@class, "spec-legend")]//li' );

		if ( ! $items || 0 === $items->length ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		$teams = array();

		foreach ( $items as $item ) {
			$team_nodes = $xpath->query( './/span[contains(@class, "leg-team")]', $item );
			$pct_nodes  = $xpath->query( './/span[contains(@class, "leg-pct")]', $item );

			if ( ! $team_nodes || 0 === $team_nodes->length || ! $pct_nodes || 0 === $pct_nodes->length ) {
				continue;
			}

			$label = sanitize_text_field( trim( $pct_nodes->item( 0 )->textContent ) );

			// "<1%" becomes 1 for the bar width; the raw label is kept for display.
			$value = (float) preg_replace( '/[^0-9.]/', '', $label );
			if ( $value <= 0 && false !== strpos( $label, '<' ) ) {
				$value = 1;
			}

			$segment = '';
			$dot     = $xpath->query( './/span[contains(@class, "spec-dot")]', $item );
			if ( $dot && $dot->length > 0 ) {
				foreach ( explode( ' ', $dot->item( 0 )->getAttribute( 'class' ) ) as $class ) {
					if ( 0 === strpos( $class, 'seg-' ) ) {
						$segment = sanitize_key( substr( $class, 4 ) );
						break;
					}
				}
			}

			$teams[] = array(
				'team'      => sanitize_text_field( trim( $team_nodes->item( 0 )->textContent ) ),
				'pct'       => $value,
				'pct_label' => $label,
				'segment'   => $segment,
			);
		}

		if ( empty( $teams ) ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		// Highest share first: the résumé leads with the strongest specialization.
		usort(
			$teams,
			function ( $a, $b ) {
				return $b['pct'] <=> $a['pct'];
			}
		);

		return array(
			'status' => 'ok',
			'data'   => array( 'teams' => $teams ),
		);
	}
}
