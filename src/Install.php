<?php
/**
 * Table creation, upgrades and the first-run indexing of existing content.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Install {

	private const DB_VERSION = '3';

	public static function activate(): void {
		self::create_table();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', true );
		}
		// Post types are registered after activation runs, so index only the core ones now.
		self::reindex();
		Strings::rebuild();
		Sitemaps::sync_all();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'aspeedy_ml_db_version' ) !== self::DB_VERSION ) {
			self::create_table();
			// Content types are only known once init has run.
			add_action( 'init', array( self::class, 'upgrade_data' ), 99 );
		}
	}

	public static function upgrade_data(): void {
		self::reindex();
		Strings::rebuild();
		Sitemaps::sync_all();
	}

	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = Translations::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  object_type varchar(20) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  lang varchar(7) NOT NULL,
  group_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (object_type,object_id),
  KEY group_id (group_id),
  KEY lang_type (lang,object_type,object_id)
) {$charset};"
		);
		update_option( 'aspeedy_ml_db_version', self::DB_VERSION, true );
	}

	/**
	 * Give every existing item of a translatable type the default language, if it has none yet.
	 *
	 * @return int Rows added.
	 */
	public static function reindex(): int {
		global $wpdb;
		$table = Translations::table();
		$added = 0;
		$types = Settings::post_types();
		if ( $types ) {
			$list = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB -- the placeholders are generated above.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO %i (object_type, object_id, lang, group_id) SELECT 'post', ID, %s, ID FROM {$wpdb->posts} WHERE post_type IN ({$list}) AND post_status NOT IN ('auto-draft','inherit')",
					array_merge( array( $table, Languages::default() ), $types )
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
			$added += (int) $wpdb->rows_affected;
		}
		$taxonomies = Settings::taxonomies();
		if ( $taxonomies ) {
			$list = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB -- the placeholders are generated above.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO %i (object_type, object_id, lang, group_id) SELECT 'term', term_id, %s, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ({$list})",
					array_merge( array( $table, Languages::default() ), $taxonomies )
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB
			$added += (int) $wpdb->rows_affected;
		}
		Translations::flush();
		return $added;
	}
}
