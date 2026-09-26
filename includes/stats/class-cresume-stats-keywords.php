<?php
/**
 * Stats module: search keywords of the author.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search keywords are what people type in the plugin installer of wp-admin
 * and in the WordPress.org search. The author chooses them per plugin or
 * theme, like the tags box of the classic editor: the whole list is saved at
 * once and this class works out what comes in and what goes out.
 *
 * Plugin tags are not handled here: they follow the readme on their own.
 */
class Cresume_Stats_Keywords {

	/**
	 * Maximum characters of a keyword.
	 *
	 * @var int
	 */
	const MAX_LENGTH = 100;

	/**
	 * Split a list typed in the keywords box.
	 *
	 * Core splits tags on the comma and on the translated tag delimiter
	 * (wp-admin/includes/post.php:2275-2279). That string belongs to core's
	 * text domain, so instead of asking for it this splits on the commas the
	 * core translations use: ',', the Arabic comma, the ideographic comma and
	 * the full-width comma. Line breaks split too (the textarea without JS).
	 *
	 * @param string $list Raw list.
	 * @return string[]
	 */
	public static function split( $list ) {
		$parts = preg_split( '/[,\x{060C}\x{3001}\x{FF0C}\r\n]+/u', (string) $list );

		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Normalize one keyword: plain single-line text, single spaces, at most
	 * 100 characters. The term (unique key) is its lowercase form.
	 *
	 * @param string $text Raw keyword.
	 * @return array|null ['term' => string, 'label' => string], null if empty.
	 */
	public static function normalize( $text ) {
		$label = sanitize_text_field( (string) $text );
		$label = trim( (string) preg_replace( '/\s+/u', ' ', $label ) );
		$label = trim( mb_substr( $label, 0, self::MAX_LENGTH ) );

		if ( '' === $label ) {
			return null;
		}

		return array(
			'term'  => mb_strtolower( $label, 'UTF-8' ),
			'label' => $label,
		);
	}

	/**
	 * Labels of the search keywords of an item.
	 *
	 * @param int $item_id Item id.
	 * @return string[]
	 */
	public static function labels_for_item( $item_id ) {
		$labels = array();

		foreach ( Cresume_Stats_Store::item_keywords( $item_id, Cresume_Stats_Store::KIND_SEARCH ) as $keyword ) {
			$labels[] = $keyword->label;
		}

		return $labels;
	}

	/**
	 * Replace the search keywords of a tracked item with a new list.
	 *
	 * Each item can have up to Cresume_Stats_Collector::max_keywords_per_item()
	 * keywords (10 by default). Removals go first, so the slots they free can
	 * be used in the same save. What does not fit is returned, not saved.
	 *
	 * @param object $item   Tracked item row.
	 * @param array  $labels Keywords as typed.
	 * @return array ['added' => int, 'added_ids' => int[], 'removed' => int, 'rejected' => string[]]
	 */
	public static function save_for_item( $item, array $labels ) {
		$item_id = (int) $item->id;
		$type    = (int) $item->type;
		$wanted  = array();

		foreach ( $labels as $text ) {
			$keyword = self::normalize( $text );

			if ( $keyword && ! isset( $wanted[ $keyword['term'] ] ) ) {
				$wanted[ $keyword['term'] ] = $keyword['label'];
			}
		}

		$current = array();

		foreach ( Cresume_Stats_Store::item_keywords( $item_id, Cresume_Stats_Store::KIND_SEARCH ) as $keyword ) {
			$current[ $keyword->term ] = (int) $keyword->id;
		}

		$result = array(
			'added'     => 0,
			'added_ids' => array(),
			'removed'   => 0,
			'rejected'  => array(),
		);

		foreach ( $current as $term => $keyword_id ) {
			if ( ! isset( $wanted[ $term ] ) ) {
				Cresume_Stats_Store::unlink_keyword( $keyword_id, $item_id );
				++$result['removed'];
			}
		}

		$room = Cresume_Stats_Collector::max_keywords_per_item( $type ) - count( array_intersect_key( $current, $wanted ) );

		foreach ( $wanted as $term => $label ) {
			if ( isset( $current[ $term ] ) ) {
				continue;
			}

			if ( $room <= 0 ) {
				$result['rejected'][] = $label;
				continue;
			}

			$keyword_id = Cresume_Stats_Store::upsert_keyword( $type, Cresume_Stats_Store::KIND_SEARCH, $term, $label );

			if ( $keyword_id ) {
				Cresume_Stats_Store::link_keyword( $keyword_id, $item_id );
				++$result['added'];
				$result['added_ids'][] = $keyword_id;
				--$room;
			}
		}

		Cresume_Stats_Store::touch();

		return $result;
	}
}
