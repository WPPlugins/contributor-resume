<?php
/**
 * Stats module: every database access of the module.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All SQL of the stats module lives here, and only here.
 *
 * Every query is a complete literal: the only interpolation is
 * `{$wpdb->prefix}cresume_stats_*`, and every value goes through a
 * placeholder. Upserts repeat their placeholders instead of using VALUES(),
 * deprecated since MySQL 8.0.20. Nullable columns receive a sentinel that
 * NULLIF() turns into NULL ('' for text and dates, -1 for numbers), because
 * $wpdb->prepare() cannot bind a NULL.
 */
class Cresume_Stats_Store {

	/**
	 * Item and keyword types.
	 */
	const TYPE_PLUGIN = 1;
	const TYPE_THEME  = 2;

	/**
	 * Keyword kinds: a search term the author tracks, or one of the plugin's
	 * own tags (its tag page on WordPress.org).
	 */
	const KIND_SEARCH = 1;
	const KIND_TAG    = 2;

	/**
	 * Object cache group for read queries.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'cresume_stats';

	/**
	 * Type key used in URLs, CSV and the WordPress.org APIs.
	 *
	 * @param int $type Type constant.
	 * @return string 'plugin' or 'theme'.
	 */
	public static function type_key( $type ) {
		return self::TYPE_THEME === (int) $type ? 'theme' : 'plugin';
	}

	/**
	 * Invalidate every cached read of the module (call after writing).
	 */
	public static function touch() {
		wp_cache_set( 'last_changed', microtime(), self::CACHE_GROUP );
	}

	/**
	 * Start a transaction: the 729-day backfill of an item commits once
	 * instead of once per day. A no-op on MyISAM.
	 */
	public static function begin() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control for this plugin's own tables, no data read.
		$wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Commit the transaction opened by begin().
	 */
	public static function commit() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control for this plugin's own tables, no data read.
		$wpdb->query( 'COMMIT' );
	}

	/*
	 * Items.
	 */

	/**
	 * Insert or update a tracked item and return its id.
	 *
	 * @param int    $type Type constant.
	 * @param array  $item Normalized item (slug, name, icon, added, tags).
	 * @param string $day  UTC day of the reading (Y-m-d).
	 * @return int Item id (0 on failure).
	 */
	public static function upsert_item( $type, array $item, $day ) {
		global $wpdb;

		$tags = wp_json_encode( (object) $item['tags'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_items (type, slug, name, icon, role, added, tags, first_seen, last_seen)
				VALUES (%d, %s, %s, %s, 1, NULLIF(%s, ''), %s, %s, %s)
				ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = %s, icon = %s, role = 1, added = NULLIF(%s, ''), tags = %s, last_seen = %s",
				$type,
				$item['slug'],
				$item['name'],
				$item['icon'],
				$item['added'],
				$tags,
				$day,
				$day,
				$item['name'],
				$item['icon'],
				$item['added'],
				$tags,
				$day
			)
		);

		$id = (int) $wpdb->insert_id;

		if ( ! $id ) {
			$row = self::find_item( $type, $item['slug'] );
			$id  = $row ? (int) $row->id : 0;
		}

		return $id;
	}

	/**
	 * Stop tracking the items of a type that the catalog did not return today
	 * (plugin closed or transferred, or out of the cap). History is kept.
	 *
	 * @param int    $type Type constant.
	 * @param string $day  UTC day of the catalog (Y-m-d).
	 */
	public static function demote_untracked( $type, $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}cresume_stats_items SET role = 0 WHERE type = %d AND role = 1 AND ( last_seen IS NULL OR last_seen < %s )",
				$type,
				$day
			)
		);
	}

	/**
	 * Stop tracking every item (the author of the stats changed). History stays;
	 * the next catalog tracks the new author's items.
	 */
	public static function demote_all() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query( "UPDATE {$wpdb->prefix}cresume_stats_items SET role = 0 WHERE role = 1" );
	}

	/**
	 * Tracked items, all types.
	 *
	 * @return object[]
	 */
	public static function tracked_items() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current list.
		return (array) $wpdb->get_results(
			"SELECT id, type, slug, name, icon, added, tags, reviews, reviews_seen, first_seen, last_seen FROM {$wpdb->prefix}cresume_stats_items WHERE role = 1 ORDER BY id"
		);
	}

	/**
	 * Tracked items of one type.
	 *
	 * @param int $type Type constant.
	 * @return object[]
	 */
	public static function tracked_items_of_type( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current list.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, slug, name, icon, added, tags, reviews, reviews_seen, first_seen, last_seen FROM {$wpdb->prefix}cresume_stats_items WHERE role = 1 AND type = %d ORDER BY id",
				$type
			)
		);
	}

	/**
	 * One item by id.
	 *
	 * @param int $id Item id.
	 * @return object|null
	 */
	public static function item( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current row.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, type, slug, name, icon, role, added, tags, reviews, reviews_seen, first_seen, last_seen FROM {$wpdb->prefix}cresume_stats_items WHERE id = %d",
				$id
			)
		);
	}

	/**
	 * One item by type and slug.
	 *
	 * @param int    $type Type constant.
	 * @param string $slug Slug.
	 * @return object|null
	 */
	public static function find_item( $type, $slug ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current row.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, type, slug, name, icon, role, added, tags, reviews, reviews_seen, first_seen, last_seen FROM {$wpdb->prefix}cresume_stats_items WHERE type = %d AND slug = %s",
				$type,
				$slug
			)
		);
	}

	/**
	 * Every item of a type, tracked or not (names for old positions in CSV).
	 *
	 * @param int $type Type constant.
	 * @return object[]
	 */
	public static function all_items_of_type( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; read once for a CSV download.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, type, slug, name, role FROM {$wpdb->prefix}cresume_stats_items WHERE type = %d ORDER BY id",
				$type
			)
		);
	}

	/**
	 * Number of tracked items of a type.
	 *
	 * @param int $type Type constant.
	 * @return int
	 */
	public static function count_tracked( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a single count for the status card.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}cresume_stats_items WHERE role = 1 AND type = %d",
				$type
			)
		);
	}

	/**
	 * Store the latest reviews of an item and the rating count they match.
	 *
	 * @param int    $item_id     Item id.
	 * @param string $json        JSON list of reviews.
	 * @param int    $num_ratings Rating count when they were read.
	 */
	public static function update_reviews( $item_id, $json, $num_ratings ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}cresume_stats_items SET reviews = %s, reviews_seen = %d WHERE id = %d",
				$json,
				$num_ratings,
				$item_id
			)
		);
	}

	/*
	 * Daily rows.
	 */

	/**
	 * The forum settled the open threads of a reading
	 * (Cresume_Stats_Collector::unit_support()): their resolved threads, never
	 * above the total, and the mark that the figure of the day is the forum's.
	 *
	 * @param int    $item_id  Item id.
	 * @param string $day      UTC day (Y-m-d).
	 * @param int    $resolved Resolved threads.
	 */
	public static function set_support_checked( $item_id, $day, $resolved ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}cresume_stats_daily SET support_resolved = %d, support_checked = 1 WHERE item_id = %d AND day = %s AND support_threads >= %d",
				$resolved,
				$item_id,
				$day,
				$resolved
			)
		);
	}

	/**
	 * Write the reading of the day taken from the catalog. The resolved threads
	 * go to `support_resolved`, which the forum check may lower afterwards, and
	 * to `support_api_resolved`, which keeps the figure of WordPress.org; a new
	 * reading of the day has not been checked with the forum yet.
	 *
	 * @param int    $item_id Item id.
	 * @param string $day     UTC day (Y-m-d).
	 * @param array  $r       Normalized reading.
	 */
	public static function upsert_reading( $item_id, $day, array $r ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_daily (item_id, day, installs, downloaded, rating, num_ratings, ratings, support_threads, support_resolved, support_api_resolved, version, tested, last_updated)
				VALUES (%d, %s, %d, %d, %d, %d, %s, NULLIF(%d, -1), NULLIF(%d, -1), NULLIF(%d, -1), %s, NULLIF(%s, ''), NULLIF(%s, ''))
				ON DUPLICATE KEY UPDATE installs = %d, downloaded = %d, rating = %d, num_ratings = %d, ratings = %s, support_threads = NULLIF(%d, -1), support_resolved = NULLIF(%d, -1), support_api_resolved = NULLIF(%d, -1), support_checked = NULL, version = %s, tested = NULLIF(%s, ''), last_updated = NULLIF(%s, '')",
				$item_id,
				$day,
				$r['installs'],
				$r['downloaded'],
				$r['rating'],
				$r['num_ratings'],
				$r['ratings'],
				$r['support_threads'],
				$r['support_resolved'],
				$r['support_resolved'],
				$r['version'],
				$r['tested'],
				$r['last_updated'],
				$r['installs'],
				$r['downloaded'],
				$r['rating'],
				$r['num_ratings'],
				$r['ratings'],
				$r['support_threads'],
				$r['support_resolved'],
				$r['support_resolved'],
				$r['version'],
				$r['tested'],
				$r['last_updated']
			)
		);
	}

	/**
	 * Write the downloads of one day.
	 *
	 * @param int    $item_id   Item id.
	 * @param string $day       UTC day (Y-m-d).
	 * @param int    $downloads Downloads that day.
	 */
	public static function upsert_downloads( $item_id, $day, $downloads ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_daily (item_id, day, downloads) VALUES (%d, %s, %d)
				ON DUPLICATE KEY UPDATE downloads = %d",
				$item_id,
				$day,
				$downloads,
				$downloads
			)
		);
	}

	/**
	 * Write the version adoption of a day ('' when WordPress.org has none).
	 *
	 * @param int    $item_id Item id.
	 * @param string $day     UTC day (Y-m-d).
	 * @param string $json    JSON object version => share, or ''.
	 */
	public static function update_versions( $item_id, $day, $json ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_daily (item_id, day, versions) VALUES (%d, %s, NULLIF(%s, ''))
				ON DUPLICATE KEY UPDATE versions = NULLIF(%s, '')",
				$item_id,
				$day,
				$json,
				$json
			)
		);
	}

	/**
	 * Write the number of language packs of a day.
	 *
	 * @param int    $item_id Item id.
	 * @param string $day     UTC day (Y-m-d).
	 * @param int    $count   Language packs available.
	 */
	public static function update_lang_packs( $item_id, $day, $count ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_daily (item_id, day, lang_packs) VALUES (%d, %s, %d)
				ON DUPLICATE KEY UPDATE lang_packs = %d",
				$item_id,
				$day,
				$count,
				$count
			)
		);
	}

	/**
	 * Write the number of locales in progress (50 % or more, no pack yet).
	 *
	 * @param int    $item_id Item id.
	 * @param string $day     UTC day (Y-m-d).
	 * @param int    $count   Locales in progress.
	 */
	public static function update_lang_partial( $item_id, $day, $count ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_daily (item_id, day, lang_partial) VALUES (%d, %s, %d)
				ON DUPLICATE KEY UPDATE lang_partial = %d",
				$item_id,
				$day,
				$count,
				$count
			)
		);
	}

	/**
	 * Last day with a downloads figure for an item.
	 *
	 * @param int $item_id Item id.
	 * @return string Y-m-d, or '' when there is none yet.
	 */
	public static function last_download_day( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current value.
		return (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(day) FROM {$wpdb->prefix}cresume_stats_daily WHERE item_id = %d AND downloads IS NOT NULL",
				$item_id
			)
		);
	}

	/**
	 * Last day with a downloads figure for any tracked item of this site.
	 *
	 * @return string Y-m-d, or '' when there is none yet.
	 */
	public static function last_download_day_of_site() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (string) $wpdb->get_var(
			"SELECT MAX(d.day) FROM {$wpdb->prefix}cresume_stats_daily d
			INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = d.item_id
			WHERE i.role = 1 AND d.downloads IS NOT NULL"
		);
	}

	/**
	 * Last day with a locales-in-progress figure for an item.
	 *
	 * @param int $item_id Item id.
	 * @return string Y-m-d, or ''.
	 */
	public static function last_partial_day( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current value.
		return (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(day) FROM {$wpdb->prefix}cresume_stats_daily WHERE item_id = %d AND lang_partial IS NOT NULL",
				$item_id
			)
		);
	}

	/**
	 * The row of one item and day.
	 *
	 * @param int    $item_id Item id.
	 * @param string $day     UTC day (Y-m-d).
	 * @return object|null
	 */
	public static function daily_row( $item_id, $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current row.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT item_id, day, downloads, installs, downloaded, rating, num_ratings, ratings, support_threads, support_resolved, support_api_resolved, support_checked, version, tested, last_updated, versions, lang_packs, lang_partial FROM {$wpdb->prefix}cresume_stats_daily WHERE item_id = %d AND day = %s",
				$item_id,
				$day
			)
		);
	}

	/**
	 * Daily rows of one item between two days, oldest first (CSV export).
	 *
	 * @param int    $item_id Item id.
	 * @param string $from    First UTC day (Y-m-d).
	 * @param string $to      Last UTC day (Y-m-d).
	 * @return object[]
	 */
	public static function daily_rows( $item_id, $from, $to ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; streamed once into a CSV download.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT item_id, day, downloads, installs, downloaded, rating, num_ratings, ratings, support_threads, support_resolved, version, tested, last_updated, versions, lang_packs, lang_partial FROM {$wpdb->prefix}cresume_stats_daily WHERE item_id = %d AND day >= %s AND day <= %s ORDER BY day",
				$item_id,
				$from,
				$to
			)
		);
	}

	/*
	 * Keywords.
	 */

	/**
	 * Insert a keyword (or refresh its label) and return its id.
	 *
	 * @param int    $type  Type constant.
	 * @param int    $kind  Kind constant.
	 * @param string $term  Normalized term (lowercase search or tag slug).
	 * @param string $label Display label.
	 * @return int Keyword id (0 on failure).
	 */
	public static function upsert_keyword( $type, $kind, $term, $label ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_keywords (type, kind, term, label, created) VALUES (%d, %d, %s, %s, %s)
				ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), label = %s",
				$type,
				$kind,
				$term,
				$label,
				current_time( 'mysql', true ),
				$label
			)
		);

		$id = (int) $wpdb->insert_id;

		if ( ! $id ) {
			$row = self::find_keyword( $type, $kind, $term );
			$id  = $row ? (int) $row->id : 0;
		}

		return $id;
	}

	/**
	 * One keyword by id.
	 *
	 * @param int $id Keyword id.
	 * @return object|null
	 */
	public static function keyword( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current row.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, type, kind, term, label FROM {$wpdb->prefix}cresume_stats_keywords WHERE id = %d",
				$id
			)
		);
	}

	/**
	 * One keyword by its unique key.
	 *
	 * @param int    $type Type constant.
	 * @param int    $kind Kind constant.
	 * @param string $term Normalized term.
	 * @return object|null
	 */
	public static function find_keyword( $type, $kind, $term ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the caller needs the current row.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, type, kind, term, label FROM {$wpdb->prefix}cresume_stats_keywords WHERE type = %d AND kind = %d AND term = %s",
				$type,
				$kind,
				$term
			)
		);
	}

	/**
	 * Attach a keyword to an item (no-op when already attached).
	 *
	 * @param int $keyword_id Keyword id.
	 * @param int $item_id    Item id.
	 */
	public static function link_keyword( $keyword_id, $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}cresume_stats_keyword_items (keyword_id, item_id, created) VALUES (%d, %d, %s)",
				$keyword_id,
				$item_id,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Detach a keyword from an item. Its ranking history stays.
	 *
	 * @param int $keyword_id Keyword id.
	 * @param int $item_id    Item id.
	 */
	public static function unlink_keyword( $keyword_id, $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}cresume_stats_keyword_items WHERE keyword_id = %d AND item_id = %d",
				$keyword_id,
				$item_id
			)
		);
	}

	/**
	 * Keywords of one kind attached to an item.
	 *
	 * @param int $item_id Item id.
	 * @param int $kind    Kind constant.
	 * @return object[]
	 */
	public static function item_keywords( $item_id, $kind ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the caller needs the current list.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.id, k.type, k.kind, k.term, k.label FROM {$wpdb->prefix}cresume_stats_keywords k
				INNER JOIN {$wpdb->prefix}cresume_stats_keyword_items ki ON ki.keyword_id = k.id
				WHERE ki.item_id = %d AND k.kind = %d ORDER BY k.label",
				$item_id,
				$kind
			)
		);
	}

	/**
	 * Keywords of one kind attached to at least one tracked item.
	 *
	 * @param int $kind Kind constant.
	 * @return object[]
	 */
	public static function active_keywords( $kind ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the collector needs the current list.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT k.id, k.type, k.kind, k.term, k.label FROM {$wpdb->prefix}cresume_stats_keywords k
				INNER JOIN {$wpdb->prefix}cresume_stats_keyword_items ki ON ki.keyword_id = k.id
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = ki.item_id
				WHERE k.kind = %d AND i.role = 1 ORDER BY k.id",
				$kind
			)
		);
	}

	/**
	 * Tracked items a keyword is attached to.
	 *
	 * @param int $keyword_id Keyword id.
	 * @return int[]
	 */
	public static function keyword_item_ids( $keyword_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the collector needs the current list.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ki.item_id FROM {$wpdb->prefix}cresume_stats_keyword_items ki
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = ki.item_id
				WHERE ki.keyword_id = %d AND i.role = 1",
				$keyword_id
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Every keyword and the items it is attached to, in one query. A ranking
	 * holds the position of every tracked item its listing shows, attached to
	 * the keyword or not: this tells which of those positions the author follows.
	 * Items that are no longer tracked keep their keywords, so their history can
	 * still be exported.
	 *
	 * @return array keyword_id => [ item_id => true ].
	 */
	public static function linked_pairs() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the caller needs the current list.
		$rows = (array) $wpdb->get_results( "SELECT keyword_id, item_id FROM {$wpdb->prefix}cresume_stats_keyword_items" );

		$pairs = array();

		foreach ( $rows as $row ) {
			$pairs[ (int) $row->keyword_id ][ (int) $row->item_id ] = true;
		}

		return $pairs;
	}

	/**
	 * Search keywords of a type attached to tracked items (the cap counts
	 * these; a keyword shared by two items is one search).
	 *
	 * @param int $type Type constant.
	 * @return int
	 */
	public static function count_search_keywords( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the cap check needs the current count.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT k.id) FROM {$wpdb->prefix}cresume_stats_keywords k
				INNER JOIN {$wpdb->prefix}cresume_stats_keyword_items ki ON ki.keyword_id = k.id
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = ki.item_id
				WHERE k.kind = 1 AND k.type = %d AND i.role = 1",
				$type
			)
		);
	}

	/*
	 * Rankings.
	 */

	/**
	 * Last day a keyword was ranked.
	 *
	 * @param int $keyword_id Keyword id.
	 * @return string Y-m-d, or ''.
	 */
	public static function last_ranking_day( $keyword_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the collector needs the current value.
		return (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(day) FROM {$wpdb->prefix}cresume_stats_rankings WHERE keyword_id = %d",
				$keyword_id
			)
		);
	}

	/**
	 * Write the ranking of a keyword for a day.
	 *
	 * @param int    $keyword_id Keyword id.
	 * @param string $day        UTC day (Y-m-d).
	 * @param int    $results    Total results WordPress.org reports.
	 * @param string $positions  JSON object item_id => position (0 = not in the first 100).
	 * @param string $top        JSON list of [slug, installs].
	 * @param string $neighbors  JSON object item_id => list of [position, slug, installs], the
	 *                           entries around each own position, or '' for none.
	 */
	public static function upsert_ranking( $keyword_id, $day, $results, $positions, $top, $neighbors = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}cresume_stats_rankings (keyword_id, day, results, positions, top, neighbors) VALUES (%d, %s, %d, %s, %s, NULLIF(%s, ''))
				ON DUPLICATE KEY UPDATE results = %d, positions = %s, top = %s, neighbors = NULLIF(%s, '')",
				$keyword_id,
				$day,
				$results,
				$positions,
				$top,
				$neighbors,
				$results,
				$positions,
				$top,
				$neighbors
			)
		);
	}

	/*
	 * Reads for the Stats screen, the widget and the CSV export. They are
	 * cached by Cresume_Stats_Query::cached() (object cache keyed by the
	 * `last_changed` value that touch() renews), hence the NoCaching notes.
	 */

	/**
	 * Latest reading (the last day with active installs) of every tracked item
	 * of a type.
	 *
	 * @param int $type Type constant.
	 * @return object[]
	 */
	public static function latest_readings( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.id, i.type, i.slug, i.name, i.icon, i.added, i.tags, i.reviews, d.day, d.installs, d.downloaded, d.rating, d.num_ratings, d.ratings, d.support_threads, d.support_resolved, d.version, d.tested, d.last_updated, d.lang_packs
				FROM {$wpdb->prefix}cresume_stats_items i
				LEFT JOIN (
					SELECT item_id, MAX(day) AS last_day FROM {$wpdb->prefix}cresume_stats_daily WHERE installs IS NOT NULL GROUP BY item_id
				) m ON m.item_id = i.id
				LEFT JOIN {$wpdb->prefix}cresume_stats_daily d ON d.item_id = i.id AND d.day = m.last_day
				WHERE i.role = 1 AND i.type = %d
				ORDER BY i.id",
				$type
			)
		);
	}

	/**
	 * Latest version adoption and locales in progress of every tracked item
	 * of a type (they are not collected every day, so they are read apart).
	 *
	 * @param int $type Type constant.
	 * @return object[] item_id, versions, lang_partial.
	 */
	public static function latest_slow_fields( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.id AS item_id,
					( SELECT d.versions FROM {$wpdb->prefix}cresume_stats_daily d WHERE d.item_id = i.id AND d.versions IS NOT NULL ORDER BY d.day DESC LIMIT 1 ) AS versions,
					( SELECT d.lang_partial FROM {$wpdb->prefix}cresume_stats_daily d WHERE d.item_id = i.id AND d.lang_partial IS NOT NULL ORDER BY d.day DESC LIMIT 1 ) AS lang_partial
				FROM {$wpdb->prefix}cresume_stats_items i
				WHERE i.role = 1 AND i.type = %d",
				$type
			)
		);
	}

	/**
	 * Downloads of every tracked item of a type between two days, per day.
	 *
	 * @param int    $type Type constant.
	 * @param string $from First UTC day.
	 * @param string $to   Last UTC day.
	 * @return object[] item_id, day, downloads.
	 */
	public static function downloads_between( $type, $from, $to ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.item_id, d.day, d.downloads FROM {$wpdb->prefix}cresume_stats_daily d
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = d.item_id
				WHERE i.role = 1 AND i.type = %d AND d.downloads IS NOT NULL AND d.day >= %s AND d.day <= %s
				ORDER BY d.day",
				$type,
				$from,
				$to
			)
		);
	}

	/**
	 * First day with downloads of every tracked item of a type, and the sum of
	 * every day stored (up to two years).
	 *
	 * @param int $type Type constant.
	 * @return object[] item_id, first_day, total.
	 */
	public static function first_download_days( $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.item_id, MIN(d.day) AS first_day, SUM(d.downloads) AS total FROM {$wpdb->prefix}cresume_stats_daily d
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = d.item_id
				WHERE i.role = 1 AND i.type = %d AND d.downloads IS NOT NULL
				GROUP BY d.item_id",
				$type
			)
		);
	}

	/**
	 * Every reading of one item (days with active installs), oldest first.
	 *
	 * @param int $item_id Item id.
	 * @return object[] day, installs, version.
	 */
	public static function readings_of_item( $item_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT day, installs, version FROM {$wpdb->prefix}cresume_stats_daily WHERE item_id = %d AND installs IS NOT NULL ORDER BY day",
				$item_id
			)
		);
	}

	/**
	 * Versions seen per day for the tracked items of a type (release days
	 * since tracking started).
	 *
	 * @param int    $type Type constant.
	 * @param string $from First UTC day.
	 * @param string $to   Last UTC day.
	 * @return object[] item_id, day, version.
	 */
	public static function versions_between( $type, $from, $to ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.item_id, d.day, d.version FROM {$wpdb->prefix}cresume_stats_daily d
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = d.item_id
				WHERE i.role = 1 AND i.type = %d AND d.version IS NOT NULL AND d.day >= %s AND d.day <= %s
				ORDER BY d.day",
				$type,
				$from,
				$to
			)
		);
	}

	/**
	 * Keywords of a kind attached to the tracked items of a type, one row per
	 * keyword and item.
	 *
	 * @param int $kind Kind constant.
	 * @param int $type Type constant.
	 * @return object[] keyword_id, term, label, item_id.
	 */
	public static function keyword_links( $kind, $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.id AS keyword_id, k.term, k.label, ki.item_id FROM {$wpdb->prefix}cresume_stats_keywords k
				INNER JOIN {$wpdb->prefix}cresume_stats_keyword_items ki ON ki.keyword_id = k.id
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = ki.item_id
				WHERE k.kind = %d AND k.type = %d AND i.role = 1
				ORDER BY k.label",
				$kind,
				$type
			)
		);
	}

	/**
	 * Latest ranking of every keyword of a kind and type.
	 *
	 * @param int $kind Kind constant.
	 * @param int $type Type constant.
	 * @return object[] keyword_id, day, results, positions, top.
	 */
	public static function latest_rankings( $kind, $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, r.day, r.results, r.positions, r.top FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN (
					SELECT r2.keyword_id, MAX(r2.day) AS last_day FROM {$wpdb->prefix}cresume_stats_rankings r2
					INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r2.keyword_id
					WHERE k.kind = %d AND k.type = %d
					GROUP BY r2.keyword_id
				) m ON m.keyword_id = r.keyword_id AND m.last_day = r.day",
				$kind,
				$type
			)
		);
	}

	/**
	 * First ranking on or after a day of every keyword of a kind and type
	 * (the starting point of the «change» column).
	 *
	 * @param int    $kind Kind constant.
	 * @param int    $type Type constant.
	 * @param string $from UTC day.
	 * @return object[] keyword_id, day, positions.
	 */
	public static function first_rankings_since( $kind, $type, $from ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, r.day, r.positions FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN (
					SELECT r2.keyword_id, MIN(r2.day) AS first_day FROM {$wpdb->prefix}cresume_stats_rankings r2
					INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r2.keyword_id
					WHERE k.kind = %d AND k.type = %d AND r2.day >= %s
					GROUP BY r2.keyword_id
				) m ON m.keyword_id = r.keyword_id AND m.first_day = r.day",
				$kind,
				$type,
				$from
			)
		);
	}

	/**
	 * The ranking before the latest one of every keyword of a kind and type
	 * (the starting point of the «change» column when the period holds no
	 * earlier reading; see Cresume_Stats_Query::build_rankings()).
	 *
	 * @param int $kind Kind constant.
	 * @param int $type Type constant.
	 * @return object[] keyword_id, day, positions.
	 */
	public static function rankings_before_latest( $kind, $type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; cached by Cresume_Stats_Query::cached().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, r.day, r.positions FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN (
					SELECT r2.keyword_id, MAX(r2.day) AS prev_day FROM {$wpdb->prefix}cresume_stats_rankings r2
					INNER JOIN (
						SELECT r3.keyword_id, MAX(r3.day) AS last_day FROM {$wpdb->prefix}cresume_stats_rankings r3
						INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r3.keyword_id
						WHERE k.kind = %d AND k.type = %d
						GROUP BY r3.keyword_id
					) l ON l.keyword_id = r2.keyword_id AND r2.day < l.last_day
					GROUP BY r2.keyword_id
				) m ON m.keyword_id = r.keyword_id AND m.prev_day = r.day",
				$kind,
				$type
			)
		);
	}

	/**
	 * Every ranking of a kind and type between two days (CSV export).
	 *
	 * @param int    $kind Kind constant.
	 * @param int    $type Type constant.
	 * @param string $from First UTC day.
	 * @param string $to   Last UTC day.
	 * @return object[] keyword_id, label, day, results, positions, top.
	 */
	public static function rankings_between( $kind, $type, $from, $to ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; streamed once into a CSV download.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, k.label, k.term, r.day, r.results, r.positions, r.top FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r.keyword_id
				WHERE k.kind = %d AND k.type = %d AND r.day >= %s AND r.day <= %s
				ORDER BY r.day, k.label",
				$kind,
				$type,
				$from,
				$to
			)
		);
	}

	/**
	 * Keep the daily top list and the neighbours of searches for 90 days and
	 * one per week (Mondays) after that. Own positions are never thinned.
	 *
	 * @param string $before UTC day (Y-m-d): rows older than this are thinned.
	 */
	public static function thin_search_tops( $before ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r.keyword_id
				SET r.top = NULL, r.neighbors = NULL
				WHERE k.kind = 1 AND r.day < %s AND WEEKDAY(r.day) <> 0 AND r.top IS NOT NULL",
				$before
			)
		);
	}

	/*
	 * Events (what changed between two readings, see Cresume_Stats_Events).
	 */

	/**
	 * Store an event. The unique key makes detection idempotent: the same event
	 * of the same day is never stored twice, so ids stay put and a repeated
	 * collection adds nothing.
	 *
	 * @param string $day        UTC day (Y-m-d) of the collection.
	 * @param string $topic      Topic (one of Cresume_Stats_Events::TOPICS).
	 * @param string $code       Code within the topic.
	 * @param int    $item_id    Item id (0 when the event is not about one item).
	 * @param int    $keyword_id Keyword id (0 when it is not about a keyword).
	 * @param array  $data       Small set of figures for the message.
	 * @return int Id of the new event, or 0 when it already existed (or failed).
	 */
	public static function insert_event( $day, $topic, $code, $item_id, $keyword_id, array $data ) {
		global $wpdb;

		$json = wp_json_encode( (object) $data );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}cresume_stats_events (day, topic, code, item_id, keyword_id, data) VALUES (%s, %s, %s, %d, %d, %s)",
				$day,
				$topic,
				$code,
				$item_id,
				$keyword_id,
				false === $json ? '{}' : $json
			)
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Events stored after an id and not older than a day, oldest first. The
	 * shape is the one the `cresume_stats_events` action passes.
	 *
	 * @param int    $after_id  Last id already used.
	 * @param string $since_day First UTC day (Y-m-d) to include.
	 * @param int    $limit     Maximum events.
	 * @return array[] id, day, topic, code, item_id, keyword_id, data (array).
	 */
	public static function events_after( $after_id, $since_day, $limit = 500 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a mail needs the current list.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, day, topic, code, item_id, keyword_id, data FROM {$wpdb->prefix}cresume_stats_events WHERE id > %d AND day >= %s ORDER BY id LIMIT %d",
				$after_id,
				$since_day,
				$limit
			)
		);

		return self::decode_events( $rows );
	}

	/**
	 * Events of tracked items of a type, newest first, for the Alerts view of
	 * the Stats screen. Same shape as events_after().
	 *
	 * What the screen lists is what an email would tell. The positions of a
	 * keyword count only while it is attached to that item (events_count() and
	 * this method apply the same rule in the query, so the pages add up to the
	 * count; filtering the rows afterwards would leave short pages), and an
	 * event of an item that is no longer tracked is left out.
	 *
	 * Both filters travel as placeholders of one literal query: '' (all topics)
	 * and 0 (all items) make their condition true, with no SQL fragment built
	 * in a variable.
	 *
	 * @param int    $type      Type constant (TYPE_PLUGIN or TYPE_THEME).
	 * @param string $since_day First UTC day (Y-m-d) to include.
	 * @param string $topic     One of Cresume_Stats_Events::TOPICS, or '' for all.
	 * @param int    $limit     Events per page (1 to 200).
	 * @param int    $offset    Events to skip.
	 * @param int    $item_id   One tracked item, or 0 for all of the type.
	 * @return array[] id, day, topic, code, item_id, keyword_id, data (array).
	 */
	public static function events_page( $type, $since_day, $topic, $limit, $offset, $item_id = 0 ) {
		global $wpdb;

		$topic   = self::known_topic( $topic );
		$limit   = max( 1, min( 200, (int) $limit ) );
		$offset  = max( 0, (int) $offset );
		$item_id = max( 0, (int) $item_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the screen needs the current list.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.id, e.day, e.topic, e.code, e.item_id, e.keyword_id, e.data FROM {$wpdb->prefix}cresume_stats_events e
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = e.item_id
				WHERE i.role = 1 AND i.type = %d AND e.day >= %s
				AND ( %s = '' OR e.topic = %s )
				AND ( %d = 0 OR e.item_id = %d )
				AND ( e.topic NOT IN ('searches', 'tags') OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}cresume_stats_keyword_items ki WHERE ki.keyword_id = e.keyword_id AND ki.item_id = e.item_id ) )
				ORDER BY e.day DESC, e.id DESC LIMIT %d OFFSET %d",
				$type,
				$since_day,
				$topic,
				$topic,
				$item_id,
				$item_id,
				$limit,
				$offset
			)
		);

		return self::decode_events( (array) $rows );
	}

	/**
	 * How many events events_page() lists in all, with the same rule and filters.
	 *
	 * @param int    $type      Type constant (TYPE_PLUGIN or TYPE_THEME).
	 * @param string $since_day First UTC day (Y-m-d) to include.
	 * @param string $topic     One of Cresume_Stats_Events::TOPICS, or '' for all.
	 * @param int    $item_id   One tracked item, or 0 for all of the type.
	 * @return int
	 */
	public static function events_count( $type, $since_day, $topic, $item_id = 0 ) {
		global $wpdb;

		$topic   = self::known_topic( $topic );
		$item_id = max( 0, (int) $item_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the screen needs the current count.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}cresume_stats_events e
				INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = e.item_id
				WHERE i.role = 1 AND i.type = %d AND e.day >= %s
				AND ( %s = '' OR e.topic = %s )
				AND ( %d = 0 OR e.item_id = %d )
				AND ( e.topic NOT IN ('searches', 'tags') OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}cresume_stats_keyword_items ki WHERE ki.keyword_id = e.keyword_id AND ki.item_id = e.item_id ) )",
				$type,
				$since_day,
				$topic,
				$topic,
				$item_id,
				$item_id
			)
		);
	}

	/**
	 * A topic of Cresume_Stats_Events::TOPICS, or '' (all of them) for anything else.
	 *
	 * @param mixed $topic Value to check.
	 * @return string
	 */
	private static function known_topic( $topic ) {
		return ( is_string( $topic ) && in_array( $topic, Cresume_Stats_Events::TOPICS, true ) ) ? $topic : '';
	}

	/**
	 * Rows of the events table as the events the rest of the plugin handles.
	 *
	 * @param object[] $rows Rows: id, day, topic, code, item_id, keyword_id, data.
	 * @return array[] id, day, topic, code, item_id, keyword_id, data (array).
	 */
	private static function decode_events( array $rows ) {
		$events = array();

		foreach ( $rows as $row ) {
			$data     = json_decode( (string) $row->data, true );
			$events[] = array(
				'id'         => (int) $row->id,
				'day'        => (string) $row->day,
				'topic'      => (string) $row->topic,
				'code'       => (string) $row->code,
				'item_id'    => (int) $row->item_id,
				'keyword_id' => (int) $row->keyword_id,
				'data'       => is_array( $data ) ? $data : array(),
			);
		}

		return $events;
	}

	/**
	 * Highest event id stored.
	 *
	 * @return int 0 when there are no events.
	 */
	public static function max_event_id() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a mail needs the current value.
		return (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}cresume_stats_events" );
	}

	/**
	 * Whether an event of a topic and code about an item exists from a day on.
	 *
	 * @param string $topic     Topic.
	 * @param string $code      Code.
	 * @param int    $item_id   Item id.
	 * @param string $since_day First UTC day (Y-m-d) to look at.
	 * @return bool
	 */
	public static function event_since( $topic, $code, $item_id, $since_day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the detector needs the current answer.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->prefix}cresume_stats_events WHERE topic = %s AND code = %s AND item_id = %d AND day >= %s LIMIT 1",
				$topic,
				$code,
				$item_id,
				$since_day
			)
		);

		return null !== $found;
	}

	/**
	 * Keywords and items that already have an event of a change of position of
	 * a day (the codes of Cresume_Stats_Events::position_code(), not who overtook
	 * whom, which have a code of their own). The code is part of the unique key,
	 * so without this a collection repeated the same day could store a second
	 * event of the same keyword and item with another code.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return array keyword_id => [ item_id => true ].
	 */
	public static function position_events_of_day( $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the detector needs the current rows.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT keyword_id, item_id FROM {$wpdb->prefix}cresume_stats_events WHERE day = %s AND topic IN ('searches', 'tags') AND code NOT IN ('overtaken', 'overtook')",
				$day
			)
		);

		$pairs = array();

		foreach ( $rows as $row ) {
			$pairs[ (int) $row->keyword_id ][ (int) $row->item_id ] = true;
		}

		return $pairs;
	}

	/**
	 * Delete the events older than a day.
	 *
	 * @param string $day UTC day (Y-m-d): events before it are deleted.
	 */
	public static function delete_events_before( $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; a write, nothing to cache.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}cresume_stats_events WHERE day < %s",
				$day
			)
		);
	}

	/**
	 * The latest reading before a day (the last row with active installs) of
	 * every tracked item, in one query.
	 *
	 * @param string $day UTC day (Y-m-d): readings before it count.
	 * @return object[] item_id, day, installs, rating, num_ratings, support_threads, support_resolved, support_api_resolved, support_checked.
	 */
	public static function previous_readings( $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the detector needs the current rows.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.item_id, d.day, d.installs, d.rating, d.num_ratings, d.support_threads, d.support_resolved, d.support_api_resolved, d.support_checked FROM {$wpdb->prefix}cresume_stats_daily d
				INNER JOIN (
					SELECT d2.item_id, MAX(d2.day) AS last_day FROM {$wpdb->prefix}cresume_stats_daily d2
					INNER JOIN {$wpdb->prefix}cresume_stats_items i ON i.id = d2.item_id
					WHERE i.role = 1 AND d2.installs IS NOT NULL AND d2.day < %s
					GROUP BY d2.item_id
				) m ON m.item_id = d.item_id AND m.last_day = d.day",
				$day
			)
		);
	}

	/**
	 * Every ranking of a day with its keyword.
	 *
	 * @param string $day UTC day (Y-m-d).
	 * @return object[] keyword_id, kind, type, term, label, positions, neighbors.
	 */
	public static function rankings_of_day( $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables of this plugin; the detector needs the current rows.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, k.kind, k.type, k.term, k.label, r.positions, r.neighbors FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN {$wpdb->prefix}cresume_stats_keywords k ON k.id = r.keyword_id
				WHERE r.day = %s
				ORDER BY r.keyword_id",
				$day
			)
		);
	}

	/**
	 * The latest ranking before a day of every keyword, in one query.
	 *
	 * @param string $day UTC day (Y-m-d): rankings before it count.
	 * @return object[] keyword_id, day, positions, neighbors.
	 */
	public static function previous_rankings( $day ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table of this plugin; the detector needs the current rows.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.keyword_id, r.day, r.positions, r.neighbors FROM {$wpdb->prefix}cresume_stats_rankings r
				INNER JOIN (
					SELECT r2.keyword_id, MAX(r2.day) AS last_day FROM {$wpdb->prefix}cresume_stats_rankings r2
					WHERE r2.day < %s
					GROUP BY r2.keyword_id
				) m ON m.keyword_id = r.keyword_id AND m.last_day = r.day",
				$day
			)
		);
	}
}
