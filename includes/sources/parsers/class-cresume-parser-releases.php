<?php
/**
 * Profile parser: WordPress core releases contributed to.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "WordPress releases" spec block.
 *
 * Markup:
 *   <p class="sub">Contributed to 1 release</p>
 *   <div class="spec-versions">
 *     <span class="ver-chip"><span class="ver-sw seg-stone role-core_contrib"></span>
 *       <span class="ver-num">7.0</span></span> …
 *   <ul class="spec-legend"><li>…<span class="leg-team">Core Contributor</span>…</li></ul>
 */
class Cresume_Parser_Releases {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'releases';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$root = $xpath->query( '//section[contains(@class, "wp-p2-releases")]' );

		if ( ! $root || 0 === $root->length ) {
			return array(
				'status' => 'unavailable',
				'data'   => null,
			);
		}

		$context = $root->item( 0 );

		$versions = array();
		$chips    = $xpath->query( './/*[contains(concat(" ", normalize-space(@class), " "), " ver-chip ")]', $context );

		if ( $chips ) {
			foreach ( $chips as $chip ) {
				$num_nodes = $xpath->query( './/span[contains(@class, "ver-num")]', $chip );
				$num       = ( $num_nodes && $num_nodes->length > 0 ) ? sanitize_text_field( trim( $num_nodes->item( 0 )->textContent ) ) : '';

				if ( '' === $num ) {
					continue;
				}

				$role = '';
				$sw   = $xpath->query( './/span[contains(@class, "ver-sw")]', $chip );
				if ( $sw && $sw->length > 0 ) {
					foreach ( explode( ' ', $sw->item( 0 )->getAttribute( 'class' ) ) as $class ) {
						if ( 0 === strpos( $class, 'role-' ) ) {
							$role = sanitize_key( substr( $class, 5 ) );
							break;
						}
					}
				}

				$versions[] = array(
					'version' => $num,
					'role'    => $role,
				);
			}
		}

		if ( empty( $versions ) ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		// Roles (human labels), first one is the highest.
		$roles      = array();
		$role_nodes = $xpath->query( './/ul[contains(@class, "spec-legend")]//span[contains(@class, "leg-team")]', $context );
		if ( $role_nodes ) {
			foreach ( $role_nodes as $node ) {
				$label = sanitize_text_field( trim( $node->textContent ) );
				if ( '' !== $label ) {
					$roles[] = $label;
				}
			}
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'count'    => count( $versions ),
				'versions' => $versions,
				'roles'    => $roles,
			),
		);
	}
}
