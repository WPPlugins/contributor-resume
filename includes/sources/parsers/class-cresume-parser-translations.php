<?php
/**
 * Profile parser: translations (locales, roles, projects).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the "Translations" polyglots block.
 *
 * Markup:
 *   <div class="pp-gct">23 locales</div>
 *   <div class="pp-locale"><div class="pp-locale-head">
 *     <span class="pp-locale-code">es_ES</span>
 *     <span class="pp-locale-name">Español (Spanish)</span>
 *     <span class="pp-badge pp-badge-editor">…</span> …
 *   <p class="pp-note">Contributed translations to 3,383 projects.</p>
 *   <div class="pp-chips pp-chips-projects"><a class="pp-chip">WordPress for Android</a> …
 */
class Cresume_Parser_Translations {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'translations';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		// Anchor everything to the translations panel. The pp-gct / pp-note /
		// pp-locale class names are reused by other profile panels (plugins,
		// favorites…), so document-wide queries read the WRONG panel on
		// profiles whose panel order differs: that was the reported
		// "1 locale instead of 12" bug.
		$panels = $xpath->query( '//*[@id="content-translations"]' );

		if ( ! $panels || 0 === $panels->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		$panel = $panels->item( 0 );

		// Exact-class match: contains(@class, "pp-locale") would also match
		// pp-locale-head / pp-locale-code wrappers and duplicate every locale.
		$locale_nodes = $xpath->query( './/div[contains(concat(" ", normalize-space(@class), " "), " pp-locale ")]', $panel );

		if ( ! $locale_nodes || 0 === $locale_nodes->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		// Locale count (from this panel's counter, falling back to the rows).
		$locales = 0;
		$gct     = $xpath->query( './/*[contains(@class, "pp-gct")]', $panel );
		if ( $gct && $gct->length > 0 && preg_match( '/(\d+)/', $gct->item( 0 )->textContent, $m ) ) {
			$locales = (int) $m[1];
		}

		if ( $locales < 1 ) {
			$locales = $locale_nodes->length;
		}

		// Project count. EVERY locale prints its own "Contributed translations
		// to N projects." note (the pattern skips the "Translation editor for
		// N" lines), so sum them all: stopping at the first note reported only
		// the first locale's projects (342 instead of 423 on a 12-locale
		// profile — the 1.1.0 user report).
		$projects = 0;
		$notes    = $xpath->query( './/*[contains(@class, "pp-note")]', $panel );
		if ( $notes ) {
			foreach ( $notes as $note ) {
				if ( preg_match( '/translations\s+to\s+([\d,\.]+)/i', $note->textContent, $m ) ) {
					$projects += (int) preg_replace( '/[^0-9]/', '', $m[1] );
				}
			}
		}

		// Roles per locale.
		$roles = array();
		foreach ( $locale_nodes as $locale ) {
			$code_nodes = $xpath->query( './/*[contains(@class, "pp-locale-code")]', $locale );
			$code       = ( $code_nodes && $code_nodes->length > 0 ) ? sanitize_text_field( trim( $code_nodes->item( 0 )->textContent ) ) : '';

			if ( '' === $code ) {
				continue;
			}

			$name_nodes  = $xpath->query( './/*[contains(@class, "pp-locale-name")]', $locale );
			$badge_nodes = $xpath->query( './/*[contains(@class, "pp-badge")]', $locale );

			$badges = array();
			if ( $badge_nodes ) {
				foreach ( $badge_nodes as $badge ) {
					$label = sanitize_text_field( trim( $badge->textContent ) );
					if ( '' !== $label ) {
						$badges[] = $label;
					}
				}
			}

			$roles[] = array(
				'code'   => $code,
				'name'   => ( $name_nodes && $name_nodes->length > 0 ) ? sanitize_text_field( trim( $name_nodes->item( 0 )->textContent ) ) : $code,
				'badges' => array_values( array_unique( $badges ) ),
			);
		}

		// A handful of representative project chips.
		$chips      = array();
		$chip_nodes = $xpath->query( './/div[contains(@class, "pp-chips-projects")]//a[contains(@class, "pp-chip")]', $panel );
		if ( $chip_nodes ) {
			foreach ( $chip_nodes as $chip ) {
				$label = sanitize_text_field( trim( $chip->textContent ) );
				if ( '' !== $label && count( $chips ) < 12 ) {
					$chips[] = $label;
				}
			}
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'locales'  => $locales,
				'projects' => $projects,
				'roles'    => $roles,
				'chips'    => $chips,
			),
		);
	}
}
