<?php
/**
 * The same address in two languages: /contact/ and /en/contact/ can both exist.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Slugs {

	/** Last part of a page path that was not found, for the redirect guess. */
	private static string $missed = '';

	public static function init(): void {
		add_filter( 'wp_unique_post_slug', array( self::class, 'unique' ), 10, 6 );
		add_filter( 'request', array( self::class, 'resolve_pagename' ) );
		add_filter( 'pre_redirect_guess_404_permalink', array( self::class, 'guess' ) );
	}

	/**
	 * For a mistyped address WordPress redirects to a similar one, whatever its language.
	 * Make that guess inside the current language only.
	 *
	 * @param mixed $pre Result of an earlier filter, or null.
	 * @return mixed
	 */
	public static function guess( $pre ) {
		global $wpdb;
		$name = (string) ( get_query_var( 'name' ) ?: self::$missed );
		if ( null !== $pre || '' === $name ) {
			return $pre;
		}
		$types = array_filter( get_post_types( array( 'exclude_from_search' => false ) ), 'is_post_type_viewable' );
		$asked = array_filter( (array) get_query_var( 'post_type' ) );
		if ( $asked ) {
			$types = array_intersect( $types, $asked );
		}
		$translated = array_intersect( $types, Settings::post_types() );
		if ( ! $translated ) {
			return $pre;
		}
		$lang     = Languages::current();
		$table    = Translations::table();
		$null     = Languages::default() === $lang ? ' OR aml.lang IS NULL' : '';
		$quote    = static function ( array $values ): string {
			return "'" . implode( "','", array_map( 'esc_sql', $values ) ) . "'";
		};
		$types_in = $quote( $types );
		$trans_in = $quote( $translated );
		$status   = $quote( array_filter( get_post_stati(), 'is_post_status_viewable' ) );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, respected here.
		$where    = apply_filters( 'strict_redirect_guess_404_permalink', false )
			? $wpdb->prepare( 'p.post_name = %s', $name )
			: $wpdb->prepare( 'p.post_name LIKE %s', $wpdb->esc_like( $name ) . '%' );
		foreach ( array( 'year' => 'YEAR', 'monthnum' => 'MONTH', 'day' => 'DAYOFMONTH' ) as $var => $fn ) {
			if ( get_query_var( $var ) ) {
				$where .= $wpdb->prepare( " AND {$fn}(p.post_date) = %d", get_query_var( $var ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN %i aml ON (aml.object_type='post' AND aml.object_id=p.ID) WHERE {$where} AND p.post_type IN ({$types_in}) AND p.post_status IN ({$status}) AND (p.post_type NOT IN ({$trans_in}) OR aml.lang = %s{$null}) ORDER BY p.post_name = %s DESC, p.ID LIMIT 1", $table, $lang, $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- every part is escaped above.
		return $id ? get_permalink( $id ) : false;
	}

	/** Core adds -2 when a slug exists. Undo that when the other item is in another language. */
	public static function unique( $slug, $post_id, $status, $type, $parent, $original ) {
		global $wpdb;
		if ( $slug === $original || ! in_array( $type, Settings::post_types(), true ) ) {
			return $slug;
		}
		$lang = Translations::$creating;
		if ( '' === $lang ) {
			$row  = Translations::row( (int) $post_id );
			$lang = $row ? $row['lang'] : '';
		}
		if ( '' === $lang && isset( $_POST['aspeedy_ml_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$lang = sanitize_key( wp_unslash( $_POST['aspeedy_ml_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! Languages::valid( $lang ) ) {
			$lang = Languages::default();
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND post_parent = %d AND ID != %d AND post_status NOT IN ('trash','auto-draft')",
				$original,
				$type,
				(int) $parent,
				(int) $post_id
			)
		);
		Translations::prime( array_map( 'intval', $ids ) );
		foreach ( $ids as $other ) {
			if ( Translations::lang_of( (int) $other ) === $lang ) {
				return $slug;
			}
		}
		return $original;
	}

	/**
	 * Find a page by its path inside the current language, so a page in another language is never matched.
	 * Runs on the parsed request, before WP_Query looks the page up by path.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function resolve_pagename( $vars ) {
		global $wpdb;
		if ( is_admin() || wp_is_serving_rest_request() || empty( $vars['pagename'] ) || ! in_array( 'page', Settings::post_types(), true ) ) {
			return $vars;
		}
		$lang   = Languages::current();
		$table  = Translations::table();
		// Pages without a language yet belong to the default one.
		$unset  = (int) ( Languages::default() === $lang );
		$parent = 0;
		$id     = 0;
		$path   = (string) $vars['pagename'];
		foreach ( explode( '/', trim( $path, '/' ) ) as $slug ) {
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN %i aml ON (aml.object_type='post' AND aml.object_id=p.ID) WHERE p.post_name = %s AND p.post_type = 'page' AND p.post_parent = %d AND p.post_status NOT IN ('trash','auto-draft') AND (aml.lang = %s OR (%d = 1 AND aml.lang IS NULL)) LIMIT 1",
					$table,
					sanitize_title_for_query( $slug ),
					$parent,
					$lang,
					$unset
				)
			);
			if ( ! $id ) {
				break;
			}
			$parent = $id;
		}
		unset( $vars['pagename'] );
		if ( $id ) {
			$vars['page_id'] = $id;
		} else {
			$parts         = explode( '/', trim( (string) $path, '/' ) );
			self::$missed  = sanitize_title_for_query( (string) end( $parts ) );
			$vars['error'] = '404';
		}
		return $vars;
	}
}
