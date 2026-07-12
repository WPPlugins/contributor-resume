<?php
/**
 * Shortcode with full block parity.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [contributor_resume] — same renderer and inheritance as the block.
 *
 * Examples:
 *   [contributor_resume]
 *   [contributor_resume sections="hero,plugins" columns="3" skin="mono"]
 *   [contributor_resume section="plugins"]
 */
class Cresume_Shortcode {

	/**
	 * Register hooks.
	 */
	public function init() {
		add_shortcode( 'contributor_resume', array( $this, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML.
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'username' => '',
				'github'   => '',
				'skin'     => '',
				'accent'   => '',
				'radius'   => '',
				'shadow'   => '',
				'columns'  => 0,
				'compact'  => '',
				'sections' => '',
				'section'  => '',
			),
			$atts,
			'contributor_resume'
		);

		$attributes = array(
			'username' => $atts['username'],
			'github'   => $atts['github'],
			'skin'     => $atts['skin'],
			'accent'   => $atts['accent'],
			'radius'   => $atts['radius'],
			'shadow'   => $atts['shadow'],
			'columns'  => absint( $atts['columns'] ),
			'compact'  => filter_var( $atts['compact'], FILTER_VALIDATE_BOOLEAN ),
			'sections' => array(),
		);

		$all_sections = Cresume_Snapshot::section_order();

		// section="plugins" → shorthand for exactly one section.
		$single = sanitize_key( str_replace( '-', '_', $atts['section'] ) );

		if ( $single ) {
			foreach ( $all_sections as $section_id ) {
				$attributes['sections'][ $section_id ] = ( $section_id === $single );
			}
		} elseif ( '' !== trim( $atts['sections'] ) ) {
			// sections="hero,plugins" → allowlist; everything else off.
			$wanted = array_map(
				function ( $id ) {
					return sanitize_key( str_replace( '-', '_', trim( $id ) ) );
				},
				explode( ',', $atts['sections'] )
			);

			foreach ( $all_sections as $section_id ) {
				$attributes['sections'][ $section_id ] = in_array( $section_id, $wanted, true );
			}
		}

		$block = new Cresume_Block();

		return $block->render( $attributes );
	}
}
