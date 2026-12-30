<?php
/**
 * Language switcher: one server-side renderer behind the block, the shortcode and the template function.
 * Two languages sit side by side; three or more become a dropdown built on <details>. Its small inline
 * stylesheet is loaded only on pages that use it. Only the dropdown adds a few lines of JavaScript, to close
 * itself on a click outside or the Escape key; it opens and works without them.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Switcher {

	private const HANDLE = 'aspeedy-ml-switcher';

	private static bool $js_done = false;

	private static function css(): string {
		return '.aspeedy-ml-switcher .aml-flag{display:inline-block;flex:none;width:1.5em;height:1em;vertical-align:-.15em;object-fit:cover;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.28)}.aspeedy-ml-switcher .aml-flag+.aml-text{margin-inline-start:.45em}.aspeedy-ml-switcher a.aml-flag-only{display:inline-flex;align-items:center;text-decoration:none}.aspeedy-ml-switcher .is-current a.aml-flag-only{text-decoration:none}.aspeedy-ml-switcher .is-current a.aml-flag-only .aml-flag{box-shadow:0 0 0 2px currentColor}.aspeedy-ml-switcher summary .aml-flag{margin-inline-end:.1em}'
			. '.aspeedy-ml-switcher ul{display:flex;gap:.9em;list-style:none;margin:0;padding:0}.aspeedy-ml-switcher a{color:inherit;text-decoration:none;opacity:.75}.aspeedy-ml-switcher .is-current a{opacity:1;font-weight:700;text-decoration:underline;text-underline-offset:.35em}.aspeedy-ml-switcher a:hover{opacity:1}'
			. '.aspeedy-ml-switcher details{position:relative}.aspeedy-ml-switcher summary{display:inline-flex;align-items:center;gap:.5em;list-style:none;cursor:pointer;padding:.3em .8em;border:1px solid color-mix(in srgb,currentColor 40%,transparent);border-radius:999px;font-weight:700;white-space:nowrap}.aspeedy-ml-switcher summary::-webkit-details-marker{display:none}.aspeedy-ml-switcher summary::after{content:"";width:.4em;height:.4em;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-.1em) rotate(45deg)}'
			. '.aspeedy-ml-switcher.is-dropdown ul.aml-menu{position:absolute;inset-inline-end:0;top:calc(100% + .4em);z-index:100000;flex-direction:column;gap:2px;min-width:max(100%,9em);padding:.35em;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.18)}'
			. '.aspeedy-ml-switcher.is-dropdown .aml-menu a.aml-link{display:block;padding:.45em .9em;border:0;border-radius:6px;background:transparent;color:#1d2327;opacity:1;text-align:start;text-decoration:none;white-space:nowrap}.aspeedy-ml-switcher.is-dropdown .aml-menu a.aml-link:hover,.aspeedy-ml-switcher.is-dropdown .aml-menu a.aml-link[aria-current]{background:#f0f0f1;color:#1d2327}';
	}

	/** Printed in the footer, and only when a dropdown is on the page. */
	private static function close_script(): void {
		if ( self::$js_done ) {
			return;
		}
		self::$js_done = true;
		wp_register_script( 'aspeedy-ml-switcher', false, array(), ASPEEDY_ML_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'aspeedy-ml-switcher' );
		// pointerdown rather than click: iOS does not send clicks on plain page areas to the document.
		wp_add_inline_script(
			'aspeedy-ml-switcher',
			'(function(){function c(t,f){document.querySelectorAll(".aspeedy-ml-switcher details[open]").forEach(function(d){if(!t||!d.contains(t)){d.open=false;if(f){d.querySelector("summary").focus()}}})}'
			. 'document.addEventListener("pointerdown",function(e){c(e.target)});'
			. 'document.addEventListener("keydown",function(e){if("Escape"===e.key){c(null,true)}})})();'
		);
	}

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_shortcode( 'aspeedy_ml_switcher', array( self::class, 'shortcode' ) );
		add_filter( 'render_block_core/navigation', array( self::class, 'replace_placeholder' ), 10, 2 );
	}

	/**
	 * Themes can ship a placeholder language menu: a Navigation block with the CSS class "asi-lang".
	 * On the front end it is replaced by the real switcher.
	 *
	 * @param string $html  Rendered block.
	 * @param array  $block Block data.
	 */
	public static function replace_placeholder( $html, $block ) {
		$class = $block['attrs']['className'] ?? '';
		if ( is_admin() || false === strpos( (string) $class, 'asi-lang' ) ) {
			return $html;
		}
		$out = self::render();
		return '' === $out ? '' : '<div class="asi-lang">' . $out . '</div>';
	}

	public static function register(): void {
		// The block names this style, so it also reaches the editor preview.
		wp_register_style( self::HANDLE, false, array(), ASPEEDY_ML_VERSION );
		wp_add_inline_style( self::HANDLE, self::css() );
		register_block_type( ASPEEDY_ML_DIR . 'blocks/language-switcher' );
	}

	/** @param array|string $atts Shortcode attributes. */
	public static function shortcode( $atts ): string {
		return self::render( shortcode_atts( array( 'display' => 'default', 'flags' => 'default', 'show_current' => 'default' ), (array) $atts, 'aspeedy_ml_switcher' ) );
	}

	/**
	 * @return array<int,array{code:string,label:string,url:string,current:bool,hreflang:string}>
	 */
	public static function items( string $display = 'native', bool $show_current = true ): array {
		$alts    = Links::alternates();
		$mapped  = (bool) $alts;
		$current = Languages::current();
		$items   = array();
		foreach ( Languages::all() as $code => $lang ) {
			$is_current = $code === $current;
			if ( $is_current && ! $show_current ) {
				continue;
			}
			if ( $mapped ) {
				if ( isset( $alts[ $code ] ) ) {
					$url = $alts[ $code ];
				} elseif ( ! $is_current && ( 'hide' === Settings::get( 'untranslated', 'home' ) || ! Languages::ready( $code ) ) ) {
					continue;
				} else {
					$url = Links::home( $code );
				}
			} elseif ( $is_current || Languages::ready( $code ) ) {
				$url = Links::url_for_lang( Links::current_url(), $code );
			} else {
				continue;
			}
			$label = 'code' === $display ? strtoupper( $code ) : ( 'name' === $display ? $lang['name'] : $lang['native'] );
			$items[] = array(
				'code'     => $code,
				'label'    => (string) $label,
				'full'     => (string) $lang['native'],
				'flag'     => Flags::url( $code ),
				'url'      => $url,
				'current'  => $is_current,
				'hreflang' => $lang['hreflang'] ?? $code,
			);
		}
		return (array) apply_filters( 'aspeedy_ml/switcher_items', $items );
	}

	/**
	 * @param array $args display (native|name|code|flag; anything else follows the admin setting),
	 *                    flags (1|0|default: a flag next to the name), show_current (1|0|default).
	 */
	public static function render( array $args = array() ): string {
		$display = (string) ( $args['display'] ?? '' );
		if ( ! in_array( $display, array( 'native', 'name', 'code', 'flag' ), true ) ) {
			$set     = (string) Settings::get( 'switcher_label', 'code' );
			$display = in_array( $set, array( 'native', 'name', 'flag' ), true ) ? $set : 'code';
		}
		$flags = self::option( $args['flags'] ?? 'default', (bool) Settings::get( 'switcher_flags', 0 ) );
		$show  = self::option( $args['show_current'] ?? 'default', ! Settings::get( 'switcher_other', 0 ) );
		// "flag" shows the picture only. It needs the language to have a flag, so the text is the fallback.
		$items = self::items( 'flag' === $display ? 'native' : $display, $show );
		if ( count( $items ) < 1 || count( Languages::all() ) < 2 ) {
			return '';
		}
		wp_enqueue_style( self::HANDLE );
		$dropdown = count( $items ) > 2;
		$list     = '';
		$current  = esc_html__( 'Language', 'aspeedy-multilingual' );
		foreach ( $items as $i ) {
			$flag_only = 'flag' === $display && '' !== $i['flag'];
			$inner     = self::inner( $i, $flag_only, $flags || $flag_only );
			if ( $i['current'] ) {
				$current = $inner;
			}
			$class  = trim( ( $dropdown ? 'aml-link ' : '' ) . ( $flag_only ? 'aml-flag-only' : '' ) );
			$list  .= '<li class="' . ( $i['current'] ? 'is-current' : '' ) . '"><a' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' href="' . esc_url( $i['url'] ) . '" hreflang="' . esc_attr( $i['hreflang'] ) . '" lang="' . esc_attr( $i['hreflang'] ) . '"'
				. ( $flag_only ? ' aria-label="' . esc_attr( $i['full'] ) . '" title="' . esc_attr( $i['full'] ) . '"' : '' )
				. ( $i['current'] ? ' aria-current="true"' : '' ) . '>' . $inner . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in inner().
		}
		if ( $dropdown ) {
			self::close_script();
		}
		$html  = '<nav class="aspeedy-ml-switcher' . ( $dropdown ? ' is-dropdown' : '' ) . '" aria-label="' . esc_attr__( 'Language', 'aspeedy-multilingual' ) . '">';
		$html .= $dropdown ? '<details><summary>' . $current . '</summary><ul class="aml-menu">' . $list . '</ul></details>' : '<ul>' . $list . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in inner().
		return $html . '</nav>';
	}

	/** An option that is "1", "0" or "default" (also true or false). */
	private static function option( $value, bool $default ): bool {
		if ( 'default' === $value || null === $value || '' === $value ) {
			return $default;
		}
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/** The inside of one link: the flag, the name, or both. Escaped. */
	private static function inner( array $item, bool $flag_only, bool $with_flag ): string {
		$img = '';
		if ( $with_flag && '' !== $item['flag'] ) {
			$img = '<img class="aml-flag" src="' . esc_url( $item['flag'] ) . '" alt="" width="24" height="16" loading="lazy" decoding="async">';
		}
		if ( $flag_only && '' !== $img ) {
			return $img;
		}
		return $img . '<span class="aml-text">' . esc_html( $item['label'] ) . '</span>';
	}
}
