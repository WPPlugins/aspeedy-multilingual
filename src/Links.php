<?php
/**
 * Every link gets the language of the thing it points to. Idempotent: an address that already
 * carries a prefix is rewritten, never prefixed twice.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Links {

	public static function init(): void {
		add_filter( 'page_link', array( self::class, 'page_link' ), 20, 2 );
		add_filter( 'post_link', array( self::class, 'post_link' ), 20, 2 );
		add_filter( 'post_type_link', array( self::class, 'post_link' ), 20, 2 );
		add_filter( 'home_url', array( self::class, 'home_url' ), 20, 3 );
	}

	/** Rewrite a site address so it has the prefix of $lang (none for the default language). */
	public static function url_for_lang( string $url, string $lang ): string {
		$home = wp_parse_url( (string) get_option( 'home' ) );
		$p    = wp_parse_url( $url );
		if ( ! $home || ! $p || empty( $p['host'] ) || empty( $home['host'] ) || 0 !== strcasecmp( $p['host'], $home['host'] ) ) {
			return $url;
		}
		$base = rtrim( $home['path'] ?? '', '/' );
		$path = $p['path'] ?? '/';
		if ( '' !== $base && 0 !== strpos( $path, $base ) ) {
			return $url;
		}
		$rel = substr( $path, strlen( $base ) );
		if ( preg_match( '#^/([A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?)(?=/|$)#', $rel, $m ) ) {
			$code = strtolower( $m[1] );
			if ( Languages::valid( $code ) && Languages::default() !== $code ) {
				$rel = substr( $rel, strlen( $m[0] ) );
			}
		}
		if ( Languages::default() !== $lang && Languages::valid( $lang ) ) {
			$rel = '/' . $lang . ( '' === $rel || '/' === $rel ? '/' : $rel );
		}
		$out = ( $p['scheme'] ?? 'https' ) . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' ) . $base . $rel;
		if ( isset( $p['query'] ) ) {
			$out .= '?' . $p['query'];
		}
		if ( isset( $p['fragment'] ) ) {
			$out .= '#' . $p['fragment'];
		}
		return $out;
	}

	/** The home address of a language. */
	public static function home( string $lang ): string {
		return self::url_for_lang( trailingslashit( (string) get_option( 'home' ) ), $lang );
	}

	private static function for_object( $url, int $id, string $type ) {
		if ( ! in_array( $type, Settings::post_types(), true ) ) {
			return $url;
		}
		$lang = Translations::lang_of( $id );
		if ( 'page' === $type ) {
			// The front page of each language is that language's home address.
			$front = (int) get_option( 'page_on_front' );
			if ( $front && Translations::group_of( $id ) && Translations::group_of( $id ) === Translations::group_of( $front ) ) {
				return self::home( $lang );
			}
		}
		return self::url_for_lang( (string) $url, $lang );
	}

	public static function page_link( $link, $post_id ) {
		return self::for_object( $link, (int) $post_id, 'page' );
	}

	public static function post_link( $link, $post ) {
		return $post instanceof \WP_Post ? self::for_object( $link, (int) $post->ID, $post->post_type ) : $link;
	}

	public static function home_url( $url, $path, $scheme ) {
		if ( in_array( $scheme, array( 'rest', 'admin', 'login', 'login_post' ), true ) || Router::$parsing || Languages::current() === Languages::default() ) {
			return $url;
		}
		if ( is_string( $path ) && preg_match( '#^/?(wp-|xmlrpc|index\.php\?rest_route)#', $path ) ) {
			return $url;
		}
		return self::url_for_lang( $url, Languages::current() );
	}

	/**
	 * The published versions of the current page in every language. Empty when the context has no translations.
	 *
	 * @return array<string,string> language => address
	 */
	public static function alternates(): array {
		if ( ! is_singular() ) {
			$terms = Terms::alternates();
			return $terms ? (array) apply_filters( 'aspeedy_ml/alternates', $terms ) : array();
		}
		$id = get_queried_object_id();
		if ( ! $id || ! in_array( get_post_type( $id ), Settings::post_types(), true ) ) {
			return array();
		}
		$out   = array();
		$front = (int) get_option( 'page_on_front' );
		$fgrp  = $front ? Translations::group_of( $front ) : 0;
		foreach ( Translations::all( $id ) as $lang => $tid ) {
			if ( Languages::valid( $lang ) && 'publish' === get_post_status( $tid ) ) {
				$is_front     = $fgrp && Translations::group_of( $tid ) === $fgrp && 'page' === get_post_type( $tid );
				$out[ $lang ] = $is_front ? self::home( $lang ) : (string) get_permalink( $tid );
			}
		}
		return (array) apply_filters( 'aspeedy_ml/alternates', $out );
	}

	/** The address the visitor asked for, without WordPress filters. */
	public static function current_url(): string {
		$uri = Router::$original_uri ?: ( Router::request_uri() ?: '/' );
		$h   = wp_parse_url( (string) get_option( 'home' ) );
		return ( is_ssl() ? 'https' : ( $h['scheme'] ?? 'http' ) ) . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' ) . $uri;
	}
}
