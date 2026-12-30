<?php
/**
 * Page-level SEO output in the language of the page: title, description, canonical, robots,
 * Open Graph with og:locale, Twitter card and a small WebPage JSON-LD with inLanguage.
 * Off automatically when Yoast, Rank Math, SEOPress or All in One SEO is active.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class SeoOutput {

	public const META = '_aspeedy_ml_seo';

	public static function init(): void {
		add_filter( 'pre_get_document_title', array( self::class, 'title' ), 20 );
		add_filter( 'get_canonical_url', array( self::class, 'canonical' ), 20, 2 );
		add_filter( 'wp_robots', array( self::class, 'robots' ), 20 );
		add_action( 'wp_head', array( self::class, 'head' ), 3 );
	}

	/** Is our own SEO output in charge? */
	public static function active(): bool {
		if ( 'off' === Settings::get( 'seo', 'auto' ) ) {
			return false;
		}
		foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'SEOPRESS_VERSION', 'AIOSEO_VERSION' ) as $const ) {
			if ( defined( $const ) ) {
				return false;
			}
		}
		return (bool) apply_filters( 'aspeedy_ml/seo_active', true );
	}

	/** Saved SEO fields of a post, with every key present. */
	public static function fields( int $post_id ): array {
		$m = get_post_meta( $post_id, self::META, true );
		return array_merge(
			array( 'title' => '', 'description' => '', 'canonical' => '', 'noindex' => 0, 'nofollow' => 0, 'og_title' => '', 'og_description' => '', 'og_image' => 0 ),
			is_array( $m ) ? $m : array()
		);
	}

	private static function post_id(): int {
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	public static function title( $title ) {
		$id = self::post_id();
		if ( ! $id || ! self::active() ) {
			return $title;
		}
		$f = self::fields( $id );
		return '' !== $f['title'] ? $f['title'] : $title;
	}

	public static function canonical( $url, $post ) {
		if ( ! self::active() || ! $post instanceof \WP_Post ) {
			return $url;
		}
		$f = self::fields( (int) $post->ID );
		return '' !== $f['canonical'] ? $f['canonical'] : $url;
	}

	public static function robots( $robots ) {
		$id = self::post_id();
		if ( ! $id || ! self::active() ) {
			return $robots;
		}
		$f = self::fields( $id );
		if ( $f['noindex'] ) {
			$robots['noindex'] = true;
			unset( $robots['max-image-preview'] );
		}
		if ( $f['nofollow'] ) {
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/** Description: the saved one, else the excerpt, else the start of the content. */
	public static function description( int $post_id ): string {
		$f = self::fields( $post_id );
		if ( '' !== $f['description'] ) {
			return $f['description'];
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}
		$text = '' !== $post->post_excerpt ? $post->post_excerpt : excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
		return mb_strlen( $text ) > 158 ? rtrim( mb_substr( $text, 0, 155 ) ) . '…' : $text;
	}

	public static function head(): void {
		$id = self::post_id();
		if ( ! $id || ! self::active() ) {
			return;
		}
		$f      = self::fields( $id );
		$lang   = Languages::current();
		$langs  = Languages::all();
		$title  = '' !== $f['title'] ? $f['title'] : wp_get_document_title();
		$desc   = self::description( $id );
		$url    = '' !== $f['canonical'] ? $f['canonical'] : (string) get_permalink( $id );
		$locale = Languages::locale( $lang );

		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		$og_title = '' !== $f['og_title'] ? $f['og_title'] : $title;
		$og_desc  = '' !== $f['og_description'] ? $f['og_description'] : $desc;
		$image    = '';
		if ( $f['og_image'] ) {
			$image = (string) wp_get_attachment_image_url( (int) $f['og_image'], 'full' );
		}
		if ( '' === $image && has_post_thumbnail( $id ) ) {
			$image = (string) get_the_post_thumbnail_url( $id, 'full' );
		}

		$tags = array(
			'og:locale'      => $locale,
			'og:type'        => 'post' === get_post_type( $id ) ? 'article' : 'website',
			'og:title'       => $og_title,
			'og:url'         => $url,
			'og:site_name'   => get_bloginfo( 'name' ),
		);
		if ( '' !== $og_desc ) {
			$tags['og:description'] = $og_desc;
		}
		foreach ( $tags as $prop => $val ) {
			echo '<meta property="' . esc_attr( $prop ) . '" content="' . esc_attr( $val ) . '">' . "\n";
		}
		foreach ( Translations::all( $id ) as $code => $tid ) {
			if ( $code !== $lang && Languages::valid( $code ) && 'publish' === get_post_status( $tid ) ) {
				echo '<meta property="og:locale:alternate" content="' . esc_attr( $langs[ $code ]['locale'] ) . '">' . "\n";
			}
		}
		if ( '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
		}
		echo '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $og_title ) . '">' . "\n";
		if ( '' !== $og_desc ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $og_desc ) . '">' . "\n";
		}

		$ld = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'WebPage',
			'name'        => $title,
			'url'         => $url,
			'inLanguage'  => $langs[ $lang ]['hreflang'] ?? $lang,
			'description' => $desc,
			'isPartOf'    => array(
				'@type' => 'WebSite',
				'name'  => get_bloginfo( 'name' ),
				'url'   => Links::home( $lang ),
			),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( array_filter( $ld ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with hex-escaped tags.
	}
}
