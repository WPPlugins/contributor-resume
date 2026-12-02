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
	 * Render a template and return the HTML, with its brackets made inert.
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

		return self::inert_brackets( (string) ob_get_clean() );
	}

	/**
	 * Keep the brackets of rendered HTML from being read as shortcodes.
	 *
	 * The résumé prints text that other people write on wordpress.org (topic
	 * titles, plugin and event names). The output of a block in post content
	 * or in a block widget goes through do_shortcode() (do_blocks() runs at
	 * priority 9, do_shortcode() at 11), core also looks for shortcodes inside
	 * attributes, and esc_html(), esc_attr() and esc_url() can all leave "["
	 * in place. So every "[" goes out as "&#091;": do_shortcode() does not see
	 * it, unescape_invalid_shortcodes() only turns "&#91;" back, and the
	 * browser reads it as "[" in text and in attributes.
	 *
	 * This is for HTML that is already escaped. Comments, CDATA, <script> and
	 * <style> are left as they are, because entities are not decoded there and
	 * a template override may print JSON. The plugin templates print none of
	 * them.
	 *
	 * @param string $html Escaped HTML.
	 * @return string
	 */
	public static function inert_brackets( $html ) {
		if ( false === strpos( $html, '[' ) ) {
			return $html;
		}

		$inert = preg_replace_callback(
			'#<!--.*?-->|<!\[CDATA\[.*?\]\]>|<script(?=[\s/>]).*?</script\s*>|<style(?=[\s/>]).*?</style\s*>|\[#is',
			function ( $found ) {
				return '[' === $found[0] ? '&#091;' : $found[0];
			},
			$html
		);

		// PCRE gives null when it hits a limit: then every bracket goes, skipped blocks included.
		return null === $inert ? str_replace( '[', '&#091;', $html ) : $inert;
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
	 * Output a section-title count that links to the full list (usually the
	 * matching panel of the wordpress.org profile), with a small external-link
	 * arrow like the profile itself uses. Escapes as it prints.
	 *
	 * @param int    $count Number shown.
	 * @param string $url   Full-list URL ('' prints a plain, unlinked count).
	 */
	public static function count_link( $count, $url = '' ) {
		if ( '' === $url ) {
			?>
			<span class="cvr-section__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
			<?php
			return;
		}
		?>
		<a class="cvr-section__count" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="nofollow noopener noreferrer">
			<?php echo esc_html( number_format_i18n( $count ) ); ?><svg class="cvr-ext" aria-hidden="true" viewBox="0 0 12 12" width="10" height="10"><path d="M3 9L9 3M5 3h4v4" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</a>
		<?php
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
