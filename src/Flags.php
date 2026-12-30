<?php
/**
 * Flags for the language switcher. A flag is a country and a language is not, so every language has its own choice,
 * with a sensible default for each ready-made language.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Flags {

	/** URL code of a ready-made language => country of the flag it starts with. */
	private const DEFAULTS = array(
		'ar' => 'sa', 'bn' => 'bd', 'bg' => 'bg', 'zh' => 'cn', 'zh-tw' => 'tw', 'hr' => 'hr', 'cs' => 'cz', 'da' => 'dk',
		'nl' => 'nl', 'en' => 'gb', 'et' => 'ee', 'fi' => 'fi', 'fr' => 'fr', 'de' => 'de', 'el' => 'gr', 'he' => 'il',
		'hi' => 'in', 'hu' => 'hu', 'id' => 'id', 'it' => 'it', 'ja' => 'jp', 'ko' => 'kr', 'lv' => 'lv', 'lt' => 'lt',
		'ms' => 'my', 'nb' => 'no', 'fa' => 'ir', 'pl' => 'pl', 'pt-br' => 'br', 'pt' => 'pt', 'ro' => 'ro', 'ru' => 'ru',
		'sr' => 'rs', 'sk' => 'sk', 'sl' => 'si', 'es' => 'es', 'sv' => 'se', 'th' => 'th', 'tr' => 'tr', 'uk' => 'ua',
		'ur' => 'pk', 'vi' => 'vn',
	);

	/** @var array<string,string>|null */
	private static ?array $names = null;

	/**
	 * The flags that ship with the plugin: country code => name.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		if ( null === self::$names ) {
			$raw         = file_get_contents( ASPEEDY_ML_DIR . 'assets/flags/_names.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of this plugin.
			$list        = $raw ? json_decode( $raw, true ) : array();
			self::$names = is_array( $list ) ? $list : array();
			asort( self::$names );
		}
		return self::$names;
	}

	/** The flag a ready-made language starts with, or an empty string. */
	public static function default_for( string $code ): string {
		return self::DEFAULTS[ $code ] ?? '';
	}

	/** Only a code that has a flag file passes. */
	public static function clean( string $country ): string {
		$country = strtolower( preg_replace( '/[^a-z]/i', '', $country ) );
		return isset( self::choices()[ $country ] ) ? $country : '';
	}

	/**
	 * The flag of a language: its own choice, else the default for its code.
	 *
	 * @param string $code URL code of the language.
	 * @return string Country code, or an empty string for no flag.
	 */
	public static function country( string $code ): string {
		$lang = Languages::all()[ $code ] ?? array();
		if ( isset( $lang['flag'] ) ) {
			return self::clean( (string) $lang['flag'] );
		}
		return self::clean( self::default_for( $code ) );
	}

	/** Address of the flag image of a language, or an empty string. */
	public static function url( string $code ): string {
		$country = self::country( $code );
		return '' === $country ? '' : ASPEEDY_ML_URL . 'assets/flags/' . $country . '.svg';
	}
}
