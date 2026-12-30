<?php
/**
 * Which item is in which language, and which items are translations of each other.
 * Items in one translation group share a group_id (the ID of the first item).
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Translations {

	/** @var array<string, array|false> */
	private static array $rows = array();

	public static string $creating = '';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'aspeedy_ml_translations';
	}

	public static function init(): void {
		add_action( 'save_post', array( self::class, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( self::class, 'on_delete' ) );
		add_filter( 'the_posts', array( self::class, 'prime_posts' ), 10, 1 );
	}

	/**
	 * Load the rows of every post in a result with one query.
	 *
	 * @param array $posts Posts.
	 * @return array
	 */
	public static function prime_posts( $posts ) {
		if ( ! is_array( $posts ) || count( $posts ) < 2 ) {
			return $posts;
		}
		$types = Settings::post_types();
		$ids   = array();
		foreach ( $posts as $p ) {
			if ( $p instanceof \WP_Post && in_array( $p->post_type, $types, true ) && ! isset( self::$rows[ 'post:' . $p->ID ] ) ) {
				$ids[] = (int) $p->ID;
			}
		}
		if ( $ids ) {
			self::prime( $ids );
		}
		return $posts;
	}

	/**
	 * @param int[] $ids Object IDs.
	 */
	public static function prime( array $ids, string $type = 'post' ): void {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		$in    = implode( ',', $ids );
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, lang, group_id FROM %i WHERE object_type = %s AND object_id IN ({$in})", $table, $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list holds integers only.
		foreach ( $ids as $id ) {
			self::$rows[ $type . ':' . $id ] = false;
		}
		foreach ( (array) $found as $r ) {
			self::$rows[ $type . ':' . $r->object_id ] = array( 'lang' => $r->lang, 'group' => (int) $r->group_id );
		}
	}

	public static function row( int $id, string $type = 'post' ): ?array {
		$key = $type . ':' . $id;
		if ( ! isset( self::$rows[ $key ] ) ) {
			self::prime( array( $id ), $type );
		}
		return self::$rows[ $key ] ?: null;
	}

	/** Language of an item. Items without a row count as the default language. */
	public static function lang_of( int $id, string $type = 'post' ): string {
		$r = self::row( $id, $type );
		return $r ? $r['lang'] : Languages::default();
	}

	public static function group_of( int $id, string $type = 'post' ): int {
		$r = self::row( $id, $type );
		return $r ? $r['group'] : 0;
	}

	/**
	 * All translations of an item, itself included.
	 *
	 * @return array<string,int> language => ID
	 */
	public static function all( int $id, string $type = 'post' ): array {
		global $wpdb;
		$group = self::group_of( $id, $type );
		if ( ! $group ) {
			return array( self::lang_of( $id, $type ) => $id );
		}
		$key    = $type . ':' . $group;
		$cached = wp_cache_get( $key, 'aspeedy_ml' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, lang FROM %i WHERE object_type = %s AND group_id = %d", $table, $type, $group ) );
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r->lang ] = (int) $r->object_id;
		}
		wp_cache_set( $key, $out, 'aspeedy_ml' );
		return $out;
	}

	/** ID of the translation in a language, or 0. */
	public static function get( int $id, string $lang, string $type = 'post' ): int {
		$all = self::all( $id, $type );
		return (int) ( $all[ $lang ] ?? 0 );
	}

	public static function set( int $id, string $lang, int $group = 0, string $type = 'post' ): void {
		global $wpdb;
		$old = self::group_of( $id, $type );
		$wpdb->replace(
			self::table(),
			array(
				'object_type' => $type,
				'object_id'   => $id,
				'lang'        => $lang,
				'group_id'    => $group ?: ( $old ?: $id ),
			),
			array( '%s', '%d', '%s', '%d' )
		);
		self::forget( $id, $type, $old );
	}

	/** Take an item out of its group; it keeps its language. */
	public static function unlink( int $id, string $type = 'post' ): void {
		$lang = self::lang_of( $id, $type );
		$old  = self::group_of( $id, $type );
		self::set( $id, $lang, $id, $type );
		self::forget( $id, $type, $old );
	}

	/** Make $b a translation of $a. Returns false when the language slot is already taken. */
	public static function link( int $a, int $b, string $type = 'post' ): bool {
		if ( $a === $b ) {
			return false;
		}
		$lang_b = self::lang_of( $b, $type );
		$taken  = self::get( $a, $lang_b, $type );
		if ( $taken && $taken !== $b ) {
			return false;
		}
		if ( ! self::row( $a, $type ) ) {
			self::set( $a, self::lang_of( $a, $type ), $a, $type );
		}
		$group = self::group_of( $a, $type );
		self::unlink( $b, $type );
		self::set( $b, $lang_b, $group, $type );
		do_action( 'aspeedy_ml/translation_linked', $a, $b, $type );
		return true;
	}

	/** Remove an item from the table. */
	public static function delete( int $id, string $type = 'post' ): void {
		global $wpdb;
		$old = self::group_of( $id, $type );
		$wpdb->delete( self::table(), array( 'object_type' => $type, 'object_id' => $id ), array( '%s', '%d' ) );
		self::forget( $id, $type, $old );
	}

	/** Forget everything cached, after a bulk change to the table. */
	public static function flush(): void {
		self::$rows = array();
		if ( wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'aspeedy_ml' );
		} else {
			wp_cache_flush();
		}
	}

	private static function forget( int $id, string $type, int $old_group ): void {
		unset( self::$rows[ $type . ':' . $id ] );
		$new = self::group_of( $id, $type );
		wp_cache_delete( $type . ':' . $old_group, 'aspeedy_ml' );
		wp_cache_delete( $type . ':' . $new, 'aspeedy_ml' );
	}

	/**
	 * Create a draft copy of a post in another language and pair it with the source.
	 *
	 * @return int|\WP_Error
	 */
	public static function create_translation( int $source_id, string $lang ) {
		$src = get_post( $source_id );
		if ( ! $src || ! Languages::valid( $lang ) ) {
			return new \WP_Error( 'aspeedy_ml_bad_request', __( 'Unknown post or language.', 'aspeedy-multilingual' ) );
		}
		$existing = self::get( $source_id, $lang );
		if ( $existing ) {
			return $existing;
		}
		if ( ! self::row( $source_id ) ) {
			self::set( $source_id, Languages::default(), $source_id );
		}
		$parent = $src->post_parent ? self::get( (int) $src->post_parent, $lang ) : 0;

		self::$creating = $lang;
		$id             = wp_insert_post(
			array(
				'post_type'    => $src->post_type,
				'post_status'  => 'draft',
				'post_title'   => $src->post_title,
				'post_name'    => $src->post_name,
				'post_content' => wp_slash( $src->post_content ),
				'post_excerpt' => wp_slash( $src->post_excerpt ),
				'post_parent'  => $parent,
				'menu_order'   => $src->menu_order,
			),
			true
		);
		self::$creating = '';
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::set( (int) $id, $lang, self::group_of( $source_id ) );

		$copy = (array) apply_filters( 'aspeedy_ml/sync_fields', array( '_thumbnail_id', '_wp_page_template' ), $src );
		foreach ( $copy as $key ) {
			$val = get_post_meta( $source_id, $key, true );
			if ( '' !== $val && false !== $val ) {
				update_post_meta( (int) $id, $key, $val );
			}
		}
		Terms::copy_to_post( $source_id, (int) $id, $lang );
		do_action( 'aspeedy_ml/translation_linked', $source_id, (int) $id, 'post' );
		return (int) $id;
	}

	/** Make sure a saved item has a language. */
	public static function on_save( int $post_id, \WP_Post $post ): void {
		if ( ! in_array( $post->post_type, Settings::post_types(), true ) || in_array( $post->post_status, array( 'auto-draft', 'inherit' ), true ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( self::row( $post_id ) ) {
			return;
		}
		$lang = self::$creating;
		if ( '' === $lang && isset( $_POST['aspeedy_ml_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only reads a value that is validated against the language list.
			$lang = sanitize_key( wp_unslash( $_POST['aspeedy_ml_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! Languages::valid( $lang ) ) {
			$lang = Languages::default();
		}
		self::set( $post_id, $lang, $post_id );
	}

	public static function on_delete( int $post_id ): void {
		self::delete( $post_id );
	}
}
