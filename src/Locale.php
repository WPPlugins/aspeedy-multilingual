<?php
/**
 * Front-end locale, per-language site title and tagline, the front page and the navigation menu of each language.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Locale {

	public static function init(): void {
		add_filter( 'locale', array( self::class, 'locale' ), 20 );
		add_filter( 'option_blogname', array( self::class, 'blogname' ) );
		add_filter( 'option_blogdescription', array( self::class, 'tagline' ) );
		add_filter( 'option_page_on_front', array( self::class, 'front_page' ) );
		add_filter( 'option_page_for_posts', array( self::class, 'front_page' ) );
		add_filter( 'render_block_data', array( self::class, 'navigation' ) );
	}

	private static function frontend(): bool {
		return ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron();
	}

	public static function locale( $locale ) {
		if ( self::frontend() && ! wp_is_serving_rest_request() ) {
			return Languages::locale( Languages::current() );
		}
		return $locale;
	}

	public static function blogname( $value ) {
		$t = Languages::all()[ Languages::current() ]['title'] ?? '';
		return ( self::frontend() && '' !== $t ) ? $t : $value;
	}

	public static function tagline( $value ) {
		$t = Languages::all()[ Languages::current() ]['tagline'] ?? '';
		return ( self::frontend() && '' !== $t ) ? $t : $value;
	}

	/** Use the translation of the front page and posts page in the current language. */
	public static function front_page( $id ) {
		if ( ! self::frontend() || ! $id || Languages::current() === Languages::default() && Translations::lang_of( (int) $id ) === Languages::default() ) {
			return $id;
		}
		$t = Translations::get( (int) $id, Languages::current() );
		return $t ? $t : $id;
	}

	/** Swap a navigation block for its translation in the current language. */
	public static function navigation( $block ) {
		if ( ! self::frontend() || 'core/navigation' !== ( $block['blockName'] ?? '' ) ) {
			return $block;
		}
		$lang = Languages::current();
		$menus = (array) Settings::get( 'menus', array() );
		// A language without its own menu gets the default language's menu, not whatever core falls back to.
		$menu = (int) ( $menus[ $lang ] ?? $menus[ Languages::default() ] ?? 0 );
		if ( empty( $block['attrs']['ref'] ) ) {
			// A menu with no fixed choice uses the menu set for this language.
			if ( $menu && 'publish' === get_post_status( $menu ) && empty( $block['attrs']['className'] ) ) {
				$block['attrs']['ref'] = $menu;
			}
			return $block;
		}
		$t = Translations::get( (int) $block['attrs']['ref'], $lang );
		if ( $t ) {
			$block['attrs']['ref'] = $t;
		}
		return $block;
	}
}
