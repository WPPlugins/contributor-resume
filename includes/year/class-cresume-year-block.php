<?php
/**
 * Year in review: block, shortcode and drawing helpers.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic block `contributor-resume/year` and its shortcode. The saved
 * markup is only the block comment with its year and style: everything else
 * is read from the photo and escaped when drawn.
 */
class Cresume_Year_Block {

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register' ) );
		add_shortcode( 'contributor_resume_year', array( $this, 'shortcode' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
	}

	/**
	 * Register the block and the front assets.
	 */
	public function register() {
		// Before the block: block.json names these handles as its editor style.
		wp_register_style( 'cresume-year', CRESUME_URL . 'assets/css/year.css', array(), CRESUME_VERSION );
		wp_register_script( 'cresume-year', CRESUME_URL . 'assets/js/year.js', array(), CRESUME_VERSION, true );

		register_block_type(
			CRESUME_DIR . 'blocks/year',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Editor script of the block.
	 */
	public function enqueue_editor() {
		wp_enqueue_script(
			'cresume-year-editor',
			CRESUME_URL . 'blocks/year/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-data' ),
			CRESUME_VERSION,
			true
		);

		wp_set_script_translations( 'cresume-year-editor', 'contributor-resume' );

		$current = (int) wp_date( 'Y' );
		$years   = array_unique( array_merge( array( $current ), Cresume_Year_Photo::frozen_years() ) );
		rsort( $years );

		wp_localize_script(
			'cresume-year-editor',
			'cresumeYearEditor',
			array(
				'years'       => array_map( 'strval', $years ),
				'settingsUrl' => current_user_can( 'manage_options' ) ? Cresume_Year_Admin::page_url() : '',
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'cresume_year_featured' ),
				'imageUrl'    => current_user_can( 'edit_posts' ) ? Cresume_Year_Admin::image_url( 'passport', '' ) : '',
				'gd'          => Cresume_Year_Image::available(),
			)
		);
	}

	/**
	 * Shortcode: [contributor_resume_year year="2026" style="passport"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'year'  => '',
				'style' => '',
			),
			$atts,
			'contributor_resume_year'
		);

		return $this->render(
			array(
				'year'  => sanitize_key( (string) $atts['year'] ),
				'style' => sanitize_key( (string) $atts['style'] ),
			)
		);
	}

	/**
	 * Render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = wp_parse_args(
			(array) $attributes,
			array(
				'year'  => '',
				'style' => '',
			)
		);

		$settings = Cresume_Year::all();
		$can_edit = current_user_can( 'edit_posts' );
		$username = Cresume_Year::username();

		if ( '' === $username ) {
			return $can_edit ? self::editor_notice( __( 'Set your WordPress.org username in the Contributor Résumé settings to draw your year.', 'contributor-resume' ) ) : '<!-- Contributor Résumé: no username configured -->';
		}

		$year  = Cresume_Year_Photo::resolve_year( (string) $attributes['year'], $settings['page_year'] );
		$style = in_array( $attributes['style'], Cresume_Year::styles(), true ) ? $attributes['style'] : $settings['style'];
		$photo = Cresume_Year_Photo::get( $year, $username );

		if ( ! $photo ) {
			return $can_edit
				? self::editor_notice(
					sprintf(
						/* translators: %d: year */
						__( 'There is no photo of %d. The photo of a year is frozen on 1 January with the year in review turned on; until then only the current year is drawn.', 'contributor-resume' ),
						$year
					)
				)
				: '<!-- Contributor Résumé: no year photo -->';
		}

		return self::draw( $photo, $style, $settings['show'], $can_edit, false );
	}

	/**
	 * Draw a photo in a style.
	 *
	 * @param array $photo    Photo.
	 * @param string $style   passport|impact|resume.
	 * @param array  $show    «What shows».
	 * @param bool   $can_edit Viewer can see the editor notes.
	 * @param bool   $preview  Settings preview: print every item (the
	 *                         checkboxes hide them with classes).
	 * @return string
	 */
	public static function draw( array $photo, $style, array $show, $can_edit, $preview ) {
		$style = in_array( $style, Cresume_Year::styles(), true ) ? $style : 'passport';

		wp_enqueue_style( 'cresume-year' );
		wp_enqueue_script( 'cresume-year' );

		if ( 'resume' === $style ) {
			wp_enqueue_style( 'cresume-resume' );
		}

		$on = array();
		foreach ( Cresume_Year::show_keys() as $key ) {
			$on[ $key ] = $preview || ! empty( $show[ $key ] );
		}

		$notes = array();

		if ( $can_edit && ! $preview ) {
			if ( empty( $photo['frozen'] ) && ! empty( $photo['until'] ) ) {
				$notes[] = __( 'Provisional: the figures of the current year change until 1 January, when the photo of the year is frozen. Only people who can edit see this note.', 'contributor-resume' );
			}
			if ( ! empty( $photo['pending'] ) ) {
				$notes[] = __( 'Some data is still being read from WordPress.org in the background; it shows up in a few minutes.', 'contributor-resume' );
			}
			if ( ! Cresume_Year::enabled() && empty( $photo['frozen'] ) ) {
				$notes[] = __( 'The year in review is off in the settings: the photo of this year will not be frozen on 1 January.', 'contributor-resume' );
			}
		}

		$html = Cresume_Renderer::render(
			'year/' . $style,
			array(
				'photo'   => $photo,
				'on'      => $on,
				'view'    => new Cresume_Year_View( $photo, $on ),
				'config'  => 'resume' === $style ? Cresume_Block::resolve_config( array() ) : array(),
				'preview' => (bool) $preview,
			)
		);

		if ( $notes ) {
			$html = self::editor_notice( implode( ' ', $notes ) ) . $html;
		}

		return $html;
	}

	/**
	 * A note only editors see.
	 *
	 * @param string $message Message (plain text).
	 * @return string
	 */
	public static function editor_notice( $message ) {
		return '<div class="cvr-state cvr-state--unavailable cvy-note"><p>' . esc_html( $message ) . '</p></div>';
	}
}
