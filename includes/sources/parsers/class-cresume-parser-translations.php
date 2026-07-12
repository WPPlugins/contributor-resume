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
		$locale_nodes = $xpath->query( '//div[contains(@class, "pp-locale")]' );

		if ( ! $locale_nodes || 0 === $locale_nodes->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		// Locale count.
		$locales = 0;
		$gct     = $xpath->query( '//*[contains(@class, "pp-gct")]' );
		if ( $gct && $gct->length > 0 && preg_match( '/(\d+)/', $gct->item( 0 )->textContent, $m ) ) {
			$locales = (int) $m[1];
		}

		// Project count.
		$projects = 0;
		$note     = $xpath->query( '//*[contains(@class, "pp-note")]' );
		if ( $note && $note->length > 0 && preg_match( '/([\d,\.]+)/', $note->item( 0 )->textContent, $m ) ) {
			$projects = (int) preg_replace( '/[^0-9]/', '', $m[1] );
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
		$chip_nodes = $xpath->query( '//div[contains(@class, "pp-chips-projects")]//a[contains(@class, "pp-chip")]' );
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
