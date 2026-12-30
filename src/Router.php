<?php
/**
 * Reads the language from the first path segment (/en/...), hides the prefix from WordPress while it
 * parses the request, then puts the real address back so canonical redirects stay inside the language.
 * The default language lives at the root.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Router {

	public static string $original_uri = '';

	/** True while WordPress parses a prefixed request, so home_url() stays unprefixed (core strips the home path from the request, and /en would eat the start of a slug such as "engineering"). */
	public static bool $parsing = false;

	/** Path after the language folder, and whether it is the language's home address. */
	private static string $rest = '';
	private static bool $root   = false;

	/** The requested path and query, unslashed and sanitised. */
	public static function request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	}

	public static function detect(): void {
		self::$original_uri = self::request_uri();
		Languages::set( Languages::default() );
		if ( ( defined( 'WP_ADMIN' ) && WP_ADMIN ) || ( defined( 'WP_CLI' ) && WP_CLI ) || '' === self::$original_uri ) {
			return;
		}
		$base  = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$path  = (string) wp_parse_url( self::$original_uri, PHP_URL_PATH );
		$query = (string) wp_parse_url( self::$original_uri, PHP_URL_QUERY );
		if ( '' !== $base ) {
			if ( 0 !== strpos( $path, $base ) ) {
				return;
			}
			$path = substr( $path, strlen( $base ) );
		}
		if ( ! preg_match( '#^/([A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?)(?=/|$)#', $path, $m ) ) {
			return;
		}
		$code = strtolower( $m[1] );
		if ( ! Languages::valid( $code ) ) {
			return;
		}
		$rest       = substr( $path, strlen( $m[0] ) );
		self::$rest = ( '' === $rest ? '/' : $rest ) . ( '' !== $query ? '?' . $query : '' );
		if ( Languages::default() === $code ) {
			// The default language has no folder. Such addresses exist after the default was changed.
			add_action( 'template_redirect', array( self::class, 'drop_default_folder' ), 1 );
			return;
		}
		self::$root = '' === $rest || '/' === $rest;
		add_action( 'template_redirect', array( self::class, 'leave_unready_home' ), 1 );
		Languages::set( $code );
		self::$parsing          = true;
		$_SERVER['REQUEST_URI'] = $base . ( '' === $rest ? '/' : $rest ) . ( '' !== $query ? '?' . $query : '' );
		add_action( 'parse_request', array( self::class, 'restore' ), 0 );
		do_action( 'aspeedy_ml/language_set', $code );
	}

	public static function drop_default_folder(): void {
		if ( is_404() ) {
			// Temporary (302): the default language can change again.
			wp_safe_redirect( untrailingslashit( (string) get_option( 'home' ) ) . self::$rest, 302 );
			exit;
		}
	}

	/**
	 * A language without a published home page has nothing to show at its home address. Send the visitor
	 * to the default language with a temporary redirect, so browsers ask again once the page exists.
	 */
	public static function leave_unready_home(): void {
		if ( self::$root && ! is_search() && ! is_preview() && ! Languages::ready( Languages::current() ) ) {
			wp_safe_redirect( Links::home( Languages::default() ), 302 );
			exit;
		}
	}

	public static function restore(): void {
		$_SERVER['REQUEST_URI'] = self::$original_uri;
		self::$parsing          = false;
	}
}
