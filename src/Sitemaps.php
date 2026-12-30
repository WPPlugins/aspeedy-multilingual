<?php
/**
 * WordPress core sitemaps, made multilingual: every language that is set up in the sitemap, noindex pages left out,
 * and xhtml:link alternates between translations.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Sitemaps {

	/** The language a per-language sitemap is being built for. */
	public static string $lang = '';

	public static function init(): void {
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'query_args' ) );
		add_filter( 'wp_sitemaps_posts_entry', array( self::class, 'entry' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( self::class, 'term_query_args' ) );
		add_action( 'wp_sitemaps_init', array( self::class, 'renderer' ) );
		add_action( 'wp_sitemaps_init', array( self::class, 'per_language' ) );
		add_filter( 'wp_sitemaps_post_types', array( self::class, 'shared_types' ) );
		add_action( 'template_redirect', array( self::class, 'old_addresses' ), 1 );
		add_action( 'added_post_meta', array( self::class, 'sync_noindex' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'sync_noindex' ), 10, 4 );
	}

	/**
	 * Keep the flag the sitemap query reads in step with the SEO fields, however they are saved
	 * (editor, import or script).
	 */
	public static function sync_noindex( $meta_id, $post_id, $key, $value ): void {
		if ( SeoOutput::META !== $key ) {
			return;
		}
		if ( is_array( $value ) && ! empty( $value['noindex'] ) ) {
			update_post_meta( (int) $post_id, '_aspeedy_ml_noindex', 1 );
		} else {
			delete_post_meta( (int) $post_id, '_aspeedy_ml_noindex' );
		}
	}

	/** Set the flag for SEO fields saved before it was kept automatically. */
	public static function sync_all(): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", SeoOutput::META ) );
		foreach ( (array) $ids as $id ) {
			self::sync_noindex( 0, (int) $id, SeoOutput::META, get_post_meta( (int) $id, SeoOutput::META, true ) );
		}
	}

	public static function query_args( $args ) {
		$args['aspeedy_ml_lang'] = self::$lang ?: 'listed';
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only for the sitemap, to leave out noindex pages.
		$args['meta_query']      = array_merge( (array) ( $args['meta_query'] ?? array() ), array( array( 'key' => '_aspeedy_ml_noindex', 'compare' => 'NOT EXISTS' ) ) );
		return $args;
	}

	/** Categories and tags of every language belong in the sitemap. */
	public static function term_query_args( $args ) {
		$args['aspeedy_ml_lang'] = 'listed';
		return $args;
	}

	public static function entry( $entry, $post ) {
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, Settings::post_types(), true ) ) {
			return $entry;
		}
		$alts  = array();
		$langs = Languages::all();
		foreach ( Translations::all( (int) $post->ID ) as $code => $tid ) {
			if ( ! isset( $langs[ $code ] ) || 'publish' !== get_post_status( $tid ) ) {
				continue;
			}
			$noindex = SeoOutput::fields( (int) $tid )['noindex'];
			if ( ! $noindex ) {
				$alts[ $langs[ $code ]['hreflang'] ?? $code ] = (string) get_permalink( $tid );
			}
		}
		if ( count( $alts ) > 1 ) {
			$entry['aspeedy_alternates'] = $alts;
		}
		$images = self::images( $post );
		if ( $images ) {
			$entry['aspeedy_images'] = $images;
		}
		return $entry;
	}

	/**
	 * The featured image and the images in the content.
	 *
	 * @return string[]
	 */
	private static function images( \WP_Post $post ): array {
		$found = array( (string) get_the_post_thumbnail_url( $post, 'full' ) );
		if ( preg_match_all( '/<img\s[^>]*?\bsrc=["\']([^"\']+)["\']/i', $post->post_content, $m ) ) {
			$found = array_merge( $found, $m[1] );
		}
		$found = array_filter(
			array_map( 'html_entity_decode', $found ),
			static function ( $src ) {
				return (bool) preg_match( '#^https?://#i', $src );
			}
		);
		return array_slice( array_values( array_unique( $found ) ), 0, 1000 );
	}

	/** Addresses other SEO plugins used, which search engines may still ask for after a change. */
	public static function old_addresses(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = (string) wp_parse_url( Router::request_uri(), PHP_URL_PATH ); // Only compared with fixed names.
		$server = wp_sitemaps_get_server();
		if ( $server && $server->sitemaps_enabled() && in_array( basename( $path ), array( 'sitemap_index.xml', 'page-sitemap.xml', 'post-sitemap.xml' ), true ) ) {
			wp_safe_redirect( (string) get_sitemap_url( 'index' ), 301 );
			exit;
		}
	}

	/** With two or more languages, translatable content gets one sitemap per language. */
	public static function per_language(): void {
		if ( count( Languages::all() ) < 2 ) {
			return;
		}
		foreach ( array_keys( Languages::all() ) as $code ) {
			$provider = new LanguageSitemap( (string) $code );
			wp_register_sitemap_provider( (string) preg_replace( '/[^a-z]/', 'x', str_replace( '-', '', (string) $code ) ), $provider );
		}
	}

	/** Those content types then leave core's combined sitemap, so no address is listed twice. */
	public static function shared_types( $types ) {
		if ( '' !== self::$lang || count( Languages::all() ) < 2 ) {
			return $types;
		}
		return array_diff_key( $types, array_flip( Settings::post_types() ) );
	}

	public static function renderer( $sitemaps ): void {
		if ( $sitemaps instanceof \WP_Sitemaps ) {
			$sitemaps->renderer = new SitemapRenderer();
		}
	}
}
