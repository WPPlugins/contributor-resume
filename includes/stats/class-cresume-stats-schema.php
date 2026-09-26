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
 * Five tables per site, created only when the stats module is enabled on
 * that site (never on plugin activation). Every `day` column is a UTC date.
 *
 * - items:         one row per plugin or theme the module knows about.
 * - daily:         one row per item and day (downloads, installs, ratings…).
 * - keywords:      one row per search term (kind 1) or plugin tag (kind 2).
 * - keyword_items: which tracked items each keyword belongs to.
 * - rankings:      one row per keyword and day (positions and the top list).
 */
class Cresume_Stats_Schema {

	/**
	 * Schema version. Bump it when a table definition changes: install()
	 * runs dbDelta() again, plus any migration dbDelta cannot do.
	 *
	 * @var int
	 */
	const DB_VERSION = 1;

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
	const TABLES = array( 'items', 'daily', 'keywords', 'keyword_items', 'rankings' );

	/**
	 * Whether the tables exist at the current schema version.
	 *
	 * @return bool
	 */
	public static function is_current() {
		return self::DB_VERSION === (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * Create or upgrade the tables when the stored version is behind.
	 */
	public static function maybe_upgrade() {
		if ( ! self::is_current() ) {
			self::install();
		}
	}

	/**
	 * Create or upgrade every table with dbDelta().
	 *
	 * `type` and `kind` are TINYINT so the unique keys on a utf8mb4 varchar(191)
	 * still fit the 767-byte index limit of older InnoDB row formats.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();

		dbDelta(
			array(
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
PRIMARY KEY  (keyword_id,day),
KEY day (day)
) {$collate};",
			)
		);

		update_option( self::VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Drop every table of this site and forget the schema version.
	 *
	 * Used by uninstall (per site) and by "Delete history".
	 */
	public static function drop() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes this plugin's own tables on uninstall or when the user deletes the stats history.
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}cresume_stats_items, {$wpdb->prefix}cresume_stats_daily, {$wpdb->prefix}cresume_stats_keywords, {$wpdb->prefix}cresume_stats_keyword_items, {$wpdb->prefix}cresume_stats_rankings" );

		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Add this plugin's tables to the list core drops when a subsite is deleted
	 * (`wpmu_drop_tables`, wp-includes/ms-site.php:832). Harmless for sites
	 * that never enabled the module: core drops with IF EXISTS.
	 *
	 * @param string[] $tables  Tables core is about to drop.
	 * @param int      $site_id Site being deleted.
	 * @return string[]
	 */
	public static function filter_drop_tables( $tables, $site_id ) {
		global $wpdb;

		$prefix = $wpdb->get_blog_prefix( $site_id );

		foreach ( self::TABLES as $name ) {
			$tables[] = $prefix . 'cresume_stats_' . $name;
		}

		return $tables;
	}
}
