<?php
/**
 * One autoloaded option holds every setting.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'aspeedy_ml_settings';

	private static ?array $cache = null;

	/** A new site starts with the language WordPress is in; the owner adds the others. */
	public static function defaults(): array {
		// WPLANG, not get_locale(): the locale filter of this plugin reads these settings.
		$code = Presets::code_for_locale( (string) get_option( 'WPLANG' ) ?: 'en_US' );
		return array(
			'languages'         => array( $code => Presets::language( $code ) ),
			'default'           => $code,
			'post_types'        => array( 'page', 'post', 'wp_navigation' ),
			'taxonomies'        => array( 'category', 'post_tag' ),
			'menus'             => array(),
			'seo'               => 'auto',
			'hreflang'          => 1,
			'x_default'         => 'default',
			'untranslated'      => 'home',
			'delete_on_removal' => 0,
			'media'             => 1,
			'switcher_label'    => 'code',
			'switcher_flags'    => 0,
			'switcher_other'    => 0,
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * @param mixed $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}

	public static function save( array $settings ): void {
		update_option( self::OPTION, $settings, true );
		self::$cache = null;
	}

	/**
	 * Post types that have a language.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		return array_values( (array) apply_filters( 'aspeedy_ml/translatable_post_types', (array) self::get( 'post_types', array( 'page', 'post' ) ) ) );
	}

	/**
	 * Taxonomies whose terms have a language.
	 *
	 * @return string[]
	 */
	public static function taxonomies(): array {
		return array_values( (array) apply_filters( 'aspeedy_ml/translatable_taxonomies', (array) self::get( 'taxonomies', array( 'category', 'post_tag' ) ) ) );
	}
}
