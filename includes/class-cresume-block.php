<?php
/**
 * Block registration and rendering (with global-settings inheritance).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the résumé block and renders it. Empty block attributes inherit
 * from the global display settings, so unpersonalized blocks follow the
 * site-wide configuration.
 */
class Cresume_Block {

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Register the block from block.json.
	 */
	public function register_block() {
		register_block_type(
			CRESUME_DIR . 'blocks/resume',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Render callback shared by block, shortcode and admin live preview.
	 *
	 * @param array $attributes Raw attributes (block attrs or shortcode atts).
	 * @return string HTML.
	 */
	public function render( $attributes ) {
		$config = self::resolve_config( $attributes );

		if ( empty( $config['username'] ) ) {
			if ( $config['can_edit'] ) {
				return '<div class="cvr-state cvr-state--unavailable"><p>' .
					sprintf(
						wp_kses(
							/* translators: %s: settings page URL */
							__( 'Set your WordPress.org username in the <a href="%s">Contributor Résumé settings</a> or in the block sidebar.', 'contributor-resume' ),
							array( 'a' => array( 'href' => array() ) )
						),
						esc_url( Cresume_Settings::page_url() )
					) .
					'</p></div>';
			}

			return '<!-- Contributor Résumé: no username configured -->';
		}

		Cresume_Assets::enqueue_frontend( $config['animate'] );

		$snapshot = Cresume_Snapshot::get( $config['username'], $config['github'] );

		return Cresume_Renderer::render(
			'resume',
			array(
				'snapshot' => $snapshot,
				'config'   => $config,
			)
		);
	}

	/**
	 * Merge instance attributes over global settings ('' / 0 / [] = inherit).
	 *
	 * @param array $attributes Instance attributes.
	 * @return array Resolved config for the templates.
	 */
	public static function resolve_config( $attributes ) {
		$settings = Cresume_Settings::get_all();
		$attributes = wp_parse_args(
			(array) $attributes,
			array(
				'username' => '',
				'github'   => '',
				'skin'     => '',
				'accent'   => '',
				'radius'   => '',
				'shadow'   => '',
				'columns'  => 0,
				'compact'  => '',
				'sections' => array(),
			)
		);

		$sections_order = Cresume_Settings::get_section_order();
		$sections       = array();

		foreach ( $sections_order as $section_id ) {
			$globally_on = ! isset( $settings['sections'][ $section_id ] ) || false !== $settings['sections'][ $section_id ];

			if ( is_array( $attributes['sections'] ) && array() !== $attributes['sections'] ) {
				// Instance override present: it wins completely.
				$sections[ $section_id ] = ! isset( $attributes['sections'][ $section_id ] ) || false !== $attributes['sections'][ $section_id ];
			} else {
				$sections[ $section_id ] = $globally_on;
			}
		}

		return array(
			'username'         => '' !== $attributes['username'] ? sanitize_user( $attributes['username'] ) : $settings['wporg_username'],
			'github'           => '' !== $attributes['github'] ? sanitize_user( $attributes['github'] ) : $settings['github_username'],
			'skin'             => '' !== $attributes['skin'] ? sanitize_key( $attributes['skin'] ) : $settings['skin'],
			'accent'           => '' !== $attributes['accent'] ? $attributes['accent'] : $settings['accent'],
			'use_theme_accent' => '' === $attributes['accent'] && ! empty( $settings['use_theme_accent'] ),
			'radius'           => '' !== $attributes['radius'] ? $attributes['radius'] : $settings['radius'],
			'shadow'           => '' !== $attributes['shadow'] ? sanitize_key( $attributes['shadow'] ) : $settings['shadow'],
			'columns'          => $attributes['columns'] > 0 ? absint( $attributes['columns'] ) : $settings['columns'],
			'compact'          => '' !== $attributes['compact'] ? ( 'yes' === $attributes['compact'] || '1' === (string) $attributes['compact'] || true === $attributes['compact'] ) : ! empty( $settings['compact'] ),
			'dark_mode'        => $settings['dark_mode'],
			'animate'          => ! empty( $settings['animate_counters'] ),
			'sections'         => $sections,
			'section_opts'     => self::all_section_opts(),
			'can_edit'         => current_user_can( 'edit_posts' ),
		);
	}

	/**
	 * Effective options for every section that has them. Built from the
	 * defaults' keys so a new option-bearing section can never be silently
	 * missing here (the bug that ignored the favorites count).
	 *
	 * @return array
	 */
	private static function all_section_opts() {
		$opts = array();

		foreach ( array_keys( Cresume_Settings::default_section_opts() ) as $section_id ) {
			$opts[ $section_id ] = Cresume_Settings::section_opts( $section_id );
		}

		return $opts;
	}
}
