<?php
/**
 * Profile parser: favorites (plugins AND themes).
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses the #content-favorites panel (the plugins.info API cannot list
 * favorites by user — verified: browse=favorites returns 0 — so the profile
 * panel is the source). The panel holds one group per type:
 *
 *   <div class="pp-group">
 *     <div class="pp-group-head"><h3>Plugins</h3><span class="pp-gct">147 favorites</span></div>
 *     <ul class="pp-fav-grid"><li><a class="pp-fav-icon"><img></a>
 *       <div class="pp-fav-body"><h4><a href="…">Name</a></h4></div></li>…
 *   <div class="pp-group">
 *     <div class="pp-group-head"><h3>Themes</h3><span class="pp-gct">11 favorites</span></div>
 *     <ul class="pp-theme-grid"><li><a class="pp-theme-shot"><img></a>
 *       <div class="pp-theme-body"><h4><a href="…">Name</a></h4></div></li>…
 */
class Cresume_Parser_Favorites {

	/**
	 * Section ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'favorites';
	}

	/**
	 * Parse the section.
	 *
	 * @param DOMXPath $xpath Document xpath.
	 * @return array
	 */
	public function parse( $xpath ) {
		$panels = $xpath->query( '//*[@id="content-favorites"]' );

		if ( ! $panels || 0 === $panels->length ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		$panel  = $panels->item( 0 );
		$groups = array();
		$total  = 0;

		$group_nodes = $xpath->query( './/div[contains(concat(" ", normalize-space(@class), " "), " pp-group ")]', $panel );

		if ( $group_nodes ) {
			foreach ( $group_nodes as $group ) {
				$label_nodes = $xpath->query( './/*[contains(@class, "pp-group-head")]//h3', $group );
				$label       = ( $label_nodes && $label_nodes->length > 0 ) ? sanitize_text_field( trim( $label_nodes->item( 0 )->textContent ) ) : '';
				$key         = sanitize_key( $label );

				$items = array();
				$rows  = $xpath->query( './/ul[contains(@class, "pp-fav-grid") or contains(@class, "pp-theme-grid")]/li', $group );

				if ( $rows ) {
					foreach ( $rows as $row ) {
						$name_nodes = $xpath->query( './/h4//a', $row );

						if ( ! $name_nodes || 0 === $name_nodes->length ) {
							continue;
						}

						$name = sanitize_text_field( trim( $name_nodes->item( 0 )->textContent ) );

						if ( '' === $name ) {
							continue;
						}

						// Panel URLs are protocol-relative (//wordpress.org/…).
						$url = trim( $name_nodes->item( 0 )->getAttribute( 'href' ) );
						if ( 0 === strpos( $url, '//' ) ) {
							$url = 'https:' . $url;
						}

						$icon       = '';
						$icon_nodes = $xpath->query( './/a[contains(@class, "pp-fav-icon") or contains(@class, "pp-theme-shot")]//img/@src', $row );
						if ( $icon_nodes && $icon_nodes->length > 0 ) {
							$icon = trim( $icon_nodes->item( 0 )->nodeValue );
							if ( 0 === strpos( $icon, '//' ) ) {
								$icon = 'https:' . $icon;
							}
							$icon = esc_url_raw( $icon );
						}

						$items[] = array(
							'name' => $name,
							'url'  => esc_url_raw( $url ),
							'icon' => $icon,
						);
					}
				}

				if ( empty( $items ) ) {
					continue;
				}

				// Group counter ("147 favorites"), falling back to visible rows.
				$group_total = count( $items );
				$gct         = $xpath->query( './/*[contains(@class, "pp-gct")]', $group );
				if ( $gct && $gct->length > 0 && preg_match( '/(\d+)/', $gct->item( 0 )->textContent, $m ) ) {
					$group_total = max( $group_total, (int) $m[1] );
				}

				$groups[] = array(
					'key'   => $key ? $key : 'plugins',
					'label' => $label,
					'total' => $group_total,
					'items' => $items,
				);

				$total += $group_total;
			}
		}

		if ( empty( $groups ) ) {
			return array(
				'status' => 'empty',
				'data'   => null,
			);
		}

		return array(
			'status' => 'ok',
			'data'   => array(
				'total'  => $total,
				'groups' => $groups,
			),
		);
	}
}
