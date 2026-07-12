<?php
/**
 * Template renderer with theme override support.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Templates are loaded from:
 * 1. Theme: {theme}/contributor-resume/{template}.php
 * 2. Plugin: contributor-resume/templates/{template}.php
 */
class Cresume_Renderer {

	/**
	 * Render a template and return the HTML.
	 *
	 * Internal variables are prefixed so template vars (including a 'data'
	 * key) never collide with them under EXTR_SKIP.
	 *
	 * @param string $template Template name relative to templates/, without .php (e.g. 'sections/hero').
	 * @param array  $cresume_template_vars Data made available to the template.
	 * @return string Rendered HTML.
	 */
	public static function render( $template, $cresume_template_vars = array() ) {
		$cresume_template_file = self::locate_template( $template );

		if ( ! $cresume_template_file ) {
			return '';
		}

		ob_start();
		self::load( $cresume_template_file, $cresume_template_vars );

		return ob_get_clean();
	}

	/**
	 * Output a template directly (the template escapes its own output).
	 *
	 * Use this instead of `echo self::render()` so late escaping stays visible
	 * inside the template and no unescaped string is echoed at the call site.
	 *
	 * @param string $template              Template name relative to templates/, without .php.
	 * @param array  $cresume_template_vars Data made available to the template.
	 */
	public static function output( $template, $cresume_template_vars = array() ) {
		$cresume_template_file = self::locate_template( $template );

		if ( $cresume_template_file ) {
			self::load( $cresume_template_file, $cresume_template_vars );
		}
	}

	/**
	 * Include a template file with its variables in scope.
	 *
	 * @param string $file Absolute template path.
	 * @param array  $vars Data for the template.
	 */
	private static function load( $file, $vars ) {
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Controlled, plugin-defined template vars; EXTR_SKIP protects existing scope.
		extract( $vars, EXTR_SKIP );

		include $file;
	}

	/**
	 * Locate a template file, theme first, then plugin.
	 *
	 * @param string $template Template name (without .php).
	 * @return string|false Full path or false.
	 */
	public static function locate_template( $template ) {
		$template_name = $template . '.php';

		$theme_template = locate_template( array( 'contributor-resume/' . $template_name ) );

		if ( $theme_template ) {
			return $theme_template;
		}

		$plugin_template = CRESUME_DIR . 'templates/' . $template_name;

		return file_exists( $plugin_template ) ? $plugin_template : false;
	}
}
