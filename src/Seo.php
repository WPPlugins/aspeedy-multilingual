<?php
/**
 * hreflang links for every published translation, with x-default.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Seo {

	public static function init(): void {
		add_action( 'wp_head', array( self::class, 'hreflang' ), 1 );
	}

	public static function hreflang(): void {
		if ( ! Settings::get( 'hreflang' ) ) {
			return;
		}
		$alts = (array) apply_filters( 'aspeedy_ml/hreflang_links', Links::alternates() );
		if ( count( $alts ) < 2 ) {
			return;
		}
		$langs = Languages::all();
		foreach ( $alts as $code => $url ) {
			$tag = $langs[ $code ]['hreflang'] ?? $code;
			echo '<link rel="alternate" hreflang="' . esc_attr( $tag ) . '" href="' . esc_url( $url ) . '">' . "\n";
		}
		$x = (string) Settings::get( 'x_default', 'default' );
		$x = ( 'default' === $x ) ? Languages::default() : $x;
		if ( isset( $alts[ $x ] ) ) {
			echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $alts[ $x ] ) . '">' . "\n";
		}
	}
}
