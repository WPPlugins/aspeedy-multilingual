<?php
/**
 * Language list and the language of the current request.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Languages {

	private static string $current = '';

	public static function all(): array {
		return (array) Settings::get( 'languages', array() );
	}

	public static function default(): string {
		$d = (string) Settings::get( 'default', 'en' );
		return isset( self::all()[ $d ] ) ? $d : (string) array_key_first( self::all() );
	}

	public static function current(): string {
		return '' !== self::$current ? self::$current : self::default();
	}

	public static function set( string $code ): void {
		self::$current = self::valid( $code ) ? $code : self::default();
	}

	public static function valid( string $code ): bool {
		return isset( self::all()[ $code ] );
	}

	/**
	 * Can visitors be sent to this language's home page? With a static front page, only once
	 * its translation is published.
	 */
	public static function ready( string $code ): bool {
		if ( self::default() === $code || 'page' !== get_option( 'show_on_front' ) ) {
			return true;
		}
		$front = (int) get_option( 'page_on_front' );
		if ( ! $front ) {
			return true;
		}
		$id = Translations::get( $front, $code );
		return $id && 'publish' === get_post_status( $id );
	}

	public static function locale( string $code ): string {
		return self::all()[ $code ]['locale'] ?? get_locale();
	}
}
