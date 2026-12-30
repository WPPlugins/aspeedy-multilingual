<?php
/**
 * Limits front-end queries to the current language with one indexed join.
 * A query can ask for another language with 'aspeedy_ml_lang' => 'fr', all of them with 'all', or every
 * language that is set up (not one that was removed) with 'listed'.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Query {

	public static function init(): void {
		add_filter( 'posts_clauses', array( self::class, 'clauses' ), 10, 2 );
		add_filter( 'get_pages', array( self::class, 'pages' ), 10, 2 );
		add_action( 'pre_get_posts', array( self::class, 'admin_filter' ) );
	}

	private static function lang_for( \WP_Query $q ): string {
		$v = $q->get( 'aspeedy_ml_lang' );
		if ( $v ) {
			return 'all' === $v ? '' : sanitize_key( $v );
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() ) {
			return '';
		}
		return Languages::current();
	}

	public static function clauses( $clauses, $query ) {
		global $wpdb;
		$lang = self::lang_for( $query );
		if ( 'listed' !== $lang && ( '' === $lang || ! Languages::valid( $lang ) ) ) {
			return $clauses;
		}
		// Navigation menus are paired, but never hidden from queries: core looks for them to build its fallback menu.
		$types = array_values( array_diff( Settings::post_types(), array( 'wp_navigation' ) ) );
		if ( ! $types ) {
			return $clauses;
		}
		$table = Translations::table();
		$list  = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";

		$clauses['join']  .= " LEFT JOIN {$table} aml ON (aml.object_type = 'post' AND aml.object_id = {$wpdb->posts}.ID)";
		$clauses['where'] .= " AND ({$wpdb->posts}.post_type NOT IN ({$list}) OR " . self::condition( 'aml', $lang ) . ')';
		return $clauses;
	}

	/** SQL that matches the rows of one language, or of every language that is set up. */
	public static function condition( string $alias, string $lang ): string {
		$codes = 'listed' === $lang ? array_keys( Languages::all() ) : array( $lang );
		$in    = "'" . implode( "','", array_map( 'esc_sql', array_map( 'strval', $codes ) ) ) . "'";
		$null  = 'listed' === $lang || Languages::default() === $lang ? " OR {$alias}.lang IS NULL" : '';
		return "{$alias}.lang IN ({$in}){$null}";
	}

	/** get_pages() has its own SQL, so page lists are filtered afterwards. */
	public static function pages( $pages, $args ) {
		if ( is_admin() || wp_doing_ajax() || wp_is_serving_rest_request() || ! is_array( $pages ) || isset( $args['aspeedy_ml_lang'] ) ) {
			return $pages;
		}
		if ( ! in_array( 'page', Settings::post_types(), true ) ) {
			return $pages;
		}
		$ids = array();
		foreach ( $pages as $p ) {
			$ids[] = (int) $p->ID;
		}
		Translations::prime( $ids );
		$lang = Languages::current();
		return array_values(
			array_filter(
				$pages,
				static function ( $p ) use ( $lang ) {
					return Translations::lang_of( (int) $p->ID ) === $lang;
				}
			)
		);
	}

	/** Language filter on the admin list screens (?lang=xx). */
	public static function admin_filter( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || empty( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$lang = sanitize_key( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( Languages::valid( $lang ) ) {
			$query->set( 'aspeedy_ml_lang', $lang );
		}
	}
}
