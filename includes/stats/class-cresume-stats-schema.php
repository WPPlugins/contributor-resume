<?php
/**
 * Stats module: custom tables.
 *
 * @package Contributor_Resume
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Six tables per site, created only when the stats module is enabled on
 * that site (never on plugin activation). Every `day` column is a UTC date.
 *
 * - items:         one row per plugin or theme the module knows about: the
 *                  author's (role 1), a competitor of one of them (role 2) or
 *                  one that is neither any more (role 0).
 * - daily:         one row per item and day (downloads, installs, ratings…).
 * - keywords:      one row per search term (kind 1) or plugin tag (kind 2),
 *                  with the whole list of its last reading.
 * - keyword_items: which tracked items each keyword belongs to.
 * - rankings:      one row per keyword and day (positions, the top list, the
 *                  neighbours of each own position and the positions of the
 *                  competitors).
 * - events:        what changed between two readings (Cresume_Stats_Events).
 *
 * Which competitors each item has is not here but in the option of
 * Cresume_Stats_Rivals: «Delete the collected data» drops these tables, and a
 * choice of the user is not collected data.
 */
class Cresume_Stats_Schema {

	/**
	 * Schema version. Bump it when a table definition changes: install()
	 * runs dbDelta() again, plus any migration dbDelta cannot do.
	 *
	 * 2: `rankings.neighbors` and the `events` table (1.5.0).
	 * 3: `daily.support_api_resolved`, the resolved threads as WordPress.org
	 *    gave them before the forum check, and `daily.support_checked`, 1 when
	 *    the forum settled the figure of the day (1.5.3). Rows from before stay
	 *    NULL: their `support_resolved` is the figure of WordPress.org. They go
	 *    last, where dbDelta() adds them to an existing table, so an upgraded
	 *    table and a new one are the same.
	 * 4: competitors (1.6.0). `items.role` may be 2, a competitor of an own
	 *    item; `items.wporg_status` (0 listed, 1 closed, 2 not found),
	 *    `items.closed_on` and `items.closed_reason` say whether WordPress.org
	 *    still lists it; `rankings.rivals` keeps the positions of the
	 *    competitors apart from `positions`, which every reader takes as own
	 *    items; `keywords.listing` and `keywords.listed` keep the whole list of
	 *    the last reading of a keyword. All of them last in their table and NULL
	 *    for rows from before, like the columns of the v3.
	 *
	 * @var int
	 */
	const DB_VERSION = 4;

	/**
	 * Option holding the installed schema version (per site).
	 *
	 * @var string
	 */
	const VERSION_OPTION = 'cresume_stats_db_version';

	/**
	 * Table names after `{$wpdb->prefix}cresume_stats_`.
	 *
	 * @var string[]
	 */
	const TABLES = array( 'items', 'daily', 'keywords', 'keyword_items', 'rankings', 'events' );

	/**
	 * Whether the tables exist at the current schema version.
	 *
	 * @return bool
	 */
	public static function is_current() {
		return self::DB_VERSION === (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * Create or upgrade the tables when the stored version is behind. After an
	 * upgrade that failed (install()), automatic calls wait an hour before the
	 * next try instead of running dbDelta() on every admin request; $force is
	 * for the user's own actions (enabling the module, a new author).
	 *
	 * @param bool $force Try even within the hour after a failure.
	 */
	public static function maybe_upgrade( $force = false ) {
		if ( self::is_current() ) {
			return;
		}

		$state = Cresume_Stats::state();

		if ( ! $force && (int) $state['schema_failed'] > time() - HOUR_IN_SECONDS ) {
			return;
		}

		self::install();
	}

	/**
	 * Create or upgrade every table with dbDelta().
	 *
	 * `type` and `kind` are TINYINT so the unique keys on a utf8mb4 varchar(191)
	 * still fit the 767-byte index limit of older InnoDB row formats. The unique
	 * key of `events` (a date, two short varchars and two ids) takes 259 bytes.
	 *
	 * dbDelta() does not say whether an ALTER failed (no ALTER privilege, a
	 * lock timeout), so the version is only marked once every column is there;
	 * until then the module waits (Cresume_Stats_Collector::work()) and the
	 * failure is kept in the state for maybe_upgrade().
	 *
	 * @return bool Whether the tables are at the current version.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();

		$definitions = array(
			"CREATE TABLE {$wpdb->prefix}cresume_stats_items (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
type tinyint(3) unsigned NOT NULL DEFAULT 1,
slug varchar(191) NOT NULL DEFAULT '',
name varchar(255) NOT NULL DEFAULT '',
icon varchar(255) NOT NULL DEFAULT '',
role tinyint(3) unsigned NOT NULL DEFAULT 0,
added date DEFAULT NULL,
tags text,
reviews text,
reviews_seen int(10) unsigned DEFAULT NULL,
first_seen date DEFAULT NULL,
last_seen date DEFAULT NULL,
wporg_status tinyint(3) unsigned DEFAULT NULL,
closed_on date DEFAULT NULL,
closed_reason varchar(60) DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY type_slug (type,slug),
KEY role (role)
) {$collate};",
			"CREATE TABLE {$wpdb->prefix}cresume_stats_daily (
item_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
downloads int(10) unsigned DEFAULT NULL,
installs int(10) unsigned DEFAULT NULL,
downloaded bigint(20) unsigned DEFAULT NULL,
rating tinyint(3) unsigned DEFAULT NULL,
num_ratings int(10) unsigned DEFAULT NULL,
ratings varchar(100) DEFAULT NULL,
support_threads int(10) unsigned DEFAULT NULL,
support_resolved int(10) unsigned DEFAULT NULL,
version varchar(40) DEFAULT NULL,
tested varchar(20) DEFAULT NULL,
last_updated datetime DEFAULT NULL,
versions text,
lang_packs smallint(5) unsigned DEFAULT NULL,
lang_partial smallint(5) unsigned DEFAULT NULL,
support_api_resolved int(10) unsigned DEFAULT NULL,
support_checked tinyint(3) unsigned DEFAULT NULL,
PRIMARY KEY  (item_id,day),
KEY day (day)
) {$collate};",
			"CREATE TABLE {$wpdb->prefix}cresume_stats_keywords (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
type tinyint(3) unsigned NOT NULL DEFAULT 1,
kind tinyint(3) unsigned NOT NULL DEFAULT 1,
term varchar(191) NOT NULL DEFAULT '',
label varchar(191) NOT NULL DEFAULT '',
created datetime DEFAULT NULL,
listing mediumtext,
listed date DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY type_kind_term (type,kind,term)
) {$collate};",
			"CREATE TABLE {$wpdb->prefix}cresume_stats_keyword_items (
keyword_id bigint(20) unsigned NOT NULL,
item_id bigint(20) unsigned NOT NULL,
created datetime DEFAULT NULL,
PRIMARY KEY  (keyword_id,item_id),
KEY item_id (item_id)
) {$collate};",
			"CREATE TABLE {$wpdb->prefix}cresume_stats_rankings (
keyword_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
results int(10) unsigned DEFAULT NULL,
positions text,
top text,
neighbors text,
rivals text,
PRIMARY KEY  (keyword_id,day),
KEY day (day)
) {$collate};",
			"CREATE TABLE {$wpdb->prefix}cresume_stats_events (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
day date NOT NULL,
topic varchar(20) NOT NULL DEFAULT '',
code varchar(40) NOT NULL DEFAULT '',
item_id bigint(20) unsigned NOT NULL DEFAULT 0,
keyword_id bigint(20) unsigned NOT NULL DEFAULT 0,
data text,
PRIMARY KEY  (id),
UNIQUE KEY event (day,topic,code,item_id,keyword_id),
KEY topic_item (topic,item_id,day)
) {$collate};",
		);

		dbDelta( $definitions );

		if ( self::missing( $definitions ) ) {
			Cresume_Stats::update_state( array( 'schema_failed' => time() ) );

			return false;
		}

		update_option( self::VERSION_OPTION, self::DB_VERSION, false );

		$state = Cresume_Stats::state();

		if ( $state['schema_failed'] ) {
			Cresume_Stats::update_state( array( 'schema_failed' => 0 ) );
		}

		return true;
	}

	/**
	 * Columns of the definitions that the tables of this site lack, as
	 * «table.column». A table that does not exist lacks all of them.
	 *
	 * @param string[] $definitions CREATE TABLE statements of install().
	 * @return string[]
	 */
	private static function missing( array $definitions ) {
		global $wpdb;

		$have = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks the result of dbDelta() right after it ran; nothing to cache.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'cresume_stats_' ) . '%' ) );

		foreach ( (array) $rows as $row ) {
			$have[ strtolower( $row->t ) ][] = strtolower( $row->c );
		}

		$missing = array();

		foreach ( $definitions as $sql ) {
			if ( ! preg_match( '/CREATE TABLE (\S+) \(/', $sql, $match ) ) {
				continue;
			}

			$table = strtolower( $match[1] );

			// Column lines start in lower case; keys (PRIMARY, UNIQUE, KEY) do not.
			foreach ( explode( "\n", $sql ) as $line ) {
				if ( preg_match( '/^([a-z_]+) /', $line, $column ) && ( ! isset( $have[ $table ] ) || ! in_array( $column[1], $have[ $table ], true ) ) ) {
					$missing[] = $table . '.' . $column[1];
				}
			}
		}

		return $missing;
	}

	/**
	 * Drop every table of this site and forget the schema version.
	 *
	 * Used by uninstall (per site) and by "Delete history".
	 */
	public static function drop() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes this plugin's own tables on uninstall or when the user deletes the stats history.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cresume_stats_items, {$wpdb->prefix}cresume_stats_daily, {$wpdb->prefix}cresume_stats_keywords, {$wpdb->prefix}cresume_stats_keyword_items, {$wpdb->prefix}cresume_stats_rankings, {$wpdb->prefix}cresume_stats_events" );

		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Add this plugin's tables to the list core drops when a subsite is deleted
	 * (`wpmu_drop_tables`, wp-includes/ms-site.php:832). Harmless for sites
	 * that never enabled the module: core drops with IF EXISTS.
	 *
	 * The second argument is optional because a plugin may apply the filter
	 * with the list alone, and WP_Hook then calls this with one argument
	 * (wp-includes/class-wp-hook.php:352-353 in 7.1.4): a required parameter would
	 * end in an ArgumentCountError that takes down that other plugin's request.
	 * Without a subsite to name, the list goes back as it came: a site id of 0
	 * would give get_blog_prefix() the base prefix, which is the prefix of the
	 * main site's tables.
	 *
	 * @param string[] $tables  Tables core is about to drop.
	 * @param int      $site_id Site being deleted. 0 when the caller names none.
	 * @return string[]
	 */
	public static function filter_drop_tables( $tables, $site_id = 0 ) {
		global $wpdb;

		$tables = (array) $tables;

		// get_site() only exists on a network, and nothing stops a plugin from
		// applying this filter on a single site.
		if ( ! is_multisite() ) {
			return $tables;
		}

		$site_id = (int) $site_id;
		$site    = ( $site_id > 0 ) ? get_site( $site_id ) : null;

		// No subsite, or the main site of its network, whose tables are never
		// dropped by deleting a site.
		if ( ! $site || is_main_site( $site_id, (int) $site->network_id ) ) {
			return $tables;
		}

		$prefix = $wpdb->get_blog_prefix( $site_id );

		if ( $prefix === $wpdb->base_prefix ) {
			return $tables;
		}

		foreach ( self::TABLES as $name ) {
			$table = $prefix . 'cresume_stats_' . $name;

			if ( ! in_array( $table, $tables, true ) ) {
				$tables[] = $table;
			}
		}

		return $tables;
	}
}
