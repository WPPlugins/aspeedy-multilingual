<?php
/**
 * Ready-made language definitions, so nobody has to type locale or hreflang codes.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Presets {

	/**
	 * URL code => English name, native name, WordPress locale, hreflang.
	 *
	 * @return array<string, array{0:string,1:string,2:string,3:string}>
	 */
	public static function all(): array {
		return array(
			'ar'    => array( 'Arabic', 'العربية', 'ar', 'ar' ),
			'bn'    => array( 'Bengali', 'বাংলা', 'bn_BD', 'bn' ),
			'bg'    => array( 'Bulgarian', 'Български', 'bg_BG', 'bg' ),
			'zh'    => array( 'Chinese (Simplified)', '简体中文', 'zh_CN', 'zh-CN' ),
			'zh-tw' => array( 'Chinese (Traditional)', '繁體中文', 'zh_TW', 'zh-TW' ),
			'hr'    => array( 'Croatian', 'Hrvatski', 'hr', 'hr' ),
			'cs'    => array( 'Czech', 'Čeština', 'cs_CZ', 'cs' ),
			'da'    => array( 'Danish', 'Dansk', 'da_DK', 'da' ),
			'nl'    => array( 'Dutch', 'Nederlands', 'nl_NL', 'nl' ),
			'en'    => array( 'English', 'English', 'en_US', 'en' ),
			'et'    => array( 'Estonian', 'Eesti', 'et', 'et' ),
			'fi'    => array( 'Finnish', 'Suomi', 'fi', 'fi' ),
			'fr'    => array( 'French', 'Français', 'fr_FR', 'fr' ),
			'de'    => array( 'German', 'Deutsch', 'de_DE', 'de' ),
			'el'    => array( 'Greek', 'Ελληνικά', 'el', 'el' ),
			'he'    => array( 'Hebrew', 'עברית', 'he_IL', 'he' ),
			'hi'    => array( 'Hindi', 'हिन्दी', 'hi_IN', 'hi' ),
			'hu'    => array( 'Hungarian', 'Magyar', 'hu_HU', 'hu' ),
			'id'    => array( 'Indonesian', 'Bahasa Indonesia', 'id_ID', 'id' ),
			'it'    => array( 'Italian', 'Italiano', 'it_IT', 'it' ),
			'ja'    => array( 'Japanese', '日本語', 'ja', 'ja' ),
			'ko'    => array( 'Korean', '한국어', 'ko_KR', 'ko' ),
			'lv'    => array( 'Latvian', 'Latviešu', 'lv', 'lv' ),
			'lt'    => array( 'Lithuanian', 'Lietuvių', 'lt_LT', 'lt' ),
			'ms'    => array( 'Malay', 'Bahasa Melayu', 'ms_MY', 'ms' ),
			'nb'    => array( 'Norwegian', 'Norsk bokmål', 'nb_NO', 'nb' ),
			'fa'    => array( 'Persian', 'فارسی', 'fa_IR', 'fa' ),
			'pl'    => array( 'Polish', 'Polski', 'pl_PL', 'pl' ),
			'pt-br' => array( 'Portuguese (Brazil)', 'Português do Brasil', 'pt_BR', 'pt-BR' ),
			'pt'    => array( 'Portuguese (Portugal)', 'Português', 'pt_PT', 'pt-PT' ),
			'ro'    => array( 'Romanian', 'Română', 'ro_RO', 'ro' ),
			'ru'    => array( 'Russian', 'Русский', 'ru_RU', 'ru' ),
			'sr'    => array( 'Serbian', 'Српски', 'sr_RS', 'sr' ),
			'sk'    => array( 'Slovak', 'Slovenčina', 'sk_SK', 'sk' ),
			'sl'    => array( 'Slovenian', 'Slovenščina', 'sl_SI', 'sl' ),
			'es'    => array( 'Spanish', 'Español', 'es_ES', 'es' ),
			'sv'    => array( 'Swedish', 'Svenska', 'sv_SE', 'sv' ),
			'th'    => array( 'Thai', 'ไทย', 'th', 'th' ),
			'tr'    => array( 'Turkish', 'Türkçe', 'tr_TR', 'tr' ),
			'uk'    => array( 'Ukrainian', 'Українська', 'uk', 'uk' ),
			'ur'    => array( 'Urdu', 'اردو', 'ur', 'ur' ),
			'vi'    => array( 'Vietnamese', 'Tiếng Việt', 'vi', 'vi' ),
		);
	}

	/** One language as it is stored in the settings, or null. */
	public static function language( string $code ): ?array {
		$p = self::all()[ $code ] ?? null;
		return $p ? array(
			'name'     => $p[0],
			'native'   => $p[1],
			'locale'   => $p[2],
			'hreflang' => $p[3],
			'flag'     => Flags::default_for( $code ),
			'title'    => '',
			'tagline'  => '',
		) : null;
	}

	/** The preset that fits the language WordPress is installed in. */
	public static function code_for_locale( string $locale ): string {
		foreach ( self::all() as $code => $p ) {
			if ( $p[2] === $locale ) {
				return $code;
			}
		}
		$short = strtolower( strtok( $locale, '_' ) );
		return isset( self::all()[ $short ] ) ? $short : 'en';
	}
}
