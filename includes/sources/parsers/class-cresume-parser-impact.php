<?php
/**
 * Profile parser: recent impact (contributions in the last 30d/90d/12m + score).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "Recent impact" tiles of profiles.wordpress.org.
 *
 * Markup per tile:
 *   <div class="impact-tile">
 *     <div class="win"><span>Last 30 days</span></div>
 *     <div class="main"><span class="n">242</span><span class="u">contributions</span></div>
 *     <div class="break">
 *       <div class="kv"><span class="k">high</span><b>132</b></div> ...
 */
class Cresume_Parser_Impact {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'impact';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array ['status' => ..., 'data' => ...]
	 */
	public function parse( $xpath ) {
		$tiles = $xpath->query( '//div[contains(@class, "impact-tile")]' );

		if ( ! $tiles || 0 === $tiles->length ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		$periods = array();

		foreach ( $tiles as $tile ) {
			$label_nodes = $xpath->query( './/div[contains(@class, "win")]//span', $tile );
			$total_nodes = $xpath->query( './/div[contains(@class, "main")]//span[contains(@class, "n")]', $tile );

			$period = array(
				'label' => ( $label_nodes && $label_nodes->length > 0 ) ? sanitize_text_field( trim( $label_nodes->item( 0 )->textContent ) ) : '',
				'total' => ( $total_nodes && $total_nodes->length > 0 ) ? $this->to_int( $total_nodes->item( 0 )->textContent ) : 0,
			);

			// loadHTML can nest sibling tiles, so a descendant kv query may reach
			// into later tiles. Keep the FIRST value seen for each key (the one
			// that belongs to this tile) and stop once all three are captured.
			$kv_nodes = $xpath->query( './/div[contains(@class, "kv")]', $tile );

			if ( $kv_nodes ) {
				$captured = 0;

				foreach ( $kv_nodes as $kv ) {
					$k_nodes = $xpath->query( './/span[contains(@class, "k")]', $kv );
					$v_nodes = $xpath->query( './/b', $kv );

					if ( ! $k_nodes || 0 === $k_nodes->length || ! $v_nodes || 0 === $v_nodes->length ) {
						continue;
					}

					$key = sanitize_key( trim( $k_nodes->item( 0 )->textContent ) );

					if ( in_array( $key, array( 'high', 'medium', 'score' ), true ) && ! isset( $period[ $key ] ) ) {
						$period[ $key ] = $this->to_int( $v_nodes->item( 0 )->textContent );
						$captured++;

						if ( $captured >= 3 ) {
							break;
						}
					}
				}
			}

			// The profile page can repeat a tile (e.g. a duplicate summary
			// widget); keep the first occurrence of each window only.
			if ( '' !== $period['label'] && ! isset( $periods[ $period['label'] ] ) ) {
				$periods[ $period['label'] ] = $period;
			}
		}

		$periods = array_values( $periods );

		if ( empty( $periods ) ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		// All-zero periods mean the profile exists but has no recent activity.
		$sum = 0;
		foreach ( $periods as $p ) {
			$sum += $p['total'];
		}

		return array(
			'status' => $sum > 0 ? 'ok' : 'empty',
			'data'   => array( 'periods' => $periods ),
		);
	}

	/**
	 * Parse a localized integer ("1,696" / "1.696") into an int.
	 *
	 * @param string $raw Raw text.
	 * @return int
	 */
	private function to_int( $raw ) {
		return (int) preg_replace( '/[^0-9]/', '', $raw );
	}
}
