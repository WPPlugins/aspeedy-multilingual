<?php
/**
 * Core's sitemap renderer plus xhtml:link alternates for translated pages. On a small site the main
 * sitemap lists every address itself, so opening it shows the pages and not only more sitemap files.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class SitemapRenderer extends \WP_Sitemaps_Renderer {

	/**
	 * @param array $sitemaps The sitemaps core would list in its index.
	 */
	public function render_index( $sitemaps ) {
		$all = $this->every_address();
		if ( $all ) {
			$this->render_sitemap( $all );
			return;
		}
		parent::render_index( $sitemaps );
	}

	/** The script that draws the table when a person opens the file. A relative address keeps the page's protocol. */
	private static function view_script(): string {
		return wp_make_link_relative( ASPEEDY_ML_URL . 'assets/sitemap-view.js' ) . '?ver=' . ASPEEDY_ML_VERSION;
	}

	/**
	 * @param array $sitemaps Sitemaps of the index.
	 * @return string|false
	 */
	public function get_sitemap_index_xml( $sitemaps ) {
		$xml = parent::get_sitemap_index_xml( $sitemaps );
		return $xml ? preg_replace( '/<sitemapindex[^>]*>/', '$0<xhtml:script xmlns:xhtml="http://www.w3.org/1999/xhtml" src="' . esc_url( self::view_script() ) . '"></xhtml:script>', $xml, 1 ) : $xml;
	}

	/** Every entry of every sitemap, or nothing when there are too many for one readable file. */
	private function every_address(): array {
		$limit = (int) apply_filters( 'aspeedy_ml/single_sitemap_limit', 2000 );
		$all   = array();
		foreach ( wp_get_sitemap_providers() as $provider ) {
			$subtypes = array_keys( (array) $provider->get_object_subtypes() );
			foreach ( $subtypes ? $subtypes : array( '' ) as $name ) {
				$pages = (int) $provider->get_max_num_pages( (string) $name );
				for ( $page = 1; $page <= $pages; $page++ ) {
					$all = array_merge( $all, $provider->get_url_list( $page, (string) $name ) );
					if ( count( $all ) > $limit ) {
						return array();
					}
				}
			}
		}
		return $all;
	}

	/**
	 * @param array $url_list Entries.
	 * @return string|false
	 */
	public function get_sitemap_xml( $url_list ) {
		$xhtml  = 'http://www.w3.org/1999/xhtml';
		$image  = 'http://www.google.com/schemas/sitemap-image/1.1';
		$urlset = new \SimpleXMLElement(
			'<?xml version="1.0" encoding="UTF-8" ?>' . $this->stylesheet . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="' . $xhtml . '" xmlns:image="' . $image . '" />'
		);
		// Before the first address: the only place the sitemap schema allows an extra element.
		$urlset->addChild( 'xhtml:script', '', $xhtml )->addAttribute( 'src', self::view_script() );
		foreach ( $url_list as $item ) {
			$url = $urlset->addChild( 'url' );
			foreach ( array( 'loc', 'lastmod', 'changefreq', 'priority' ) as $key ) {
				if ( isset( $item[ $key ] ) ) {
					$url->addChild( $key, esc_xml( (string) $item[ $key ] ) );
				}
			}
			foreach ( (array) ( $item['aspeedy_alternates'] ?? array() ) as $hreflang => $href ) {
				$link = $url->addChild( 'xhtml:link', null, $xhtml );
				$link->addAttribute( 'rel', 'alternate' );
				$link->addAttribute( 'hreflang', (string) $hreflang );
				$link->addAttribute( 'href', esc_url_raw( (string) $href ) );
			}
			foreach ( (array) ( $item['aspeedy_images'] ?? array() ) as $src ) {
				$node = $url->addChild( 'image:image', null, $image );
				$node->addChild( 'image:loc', esc_xml( (string) $src ), $image );
			}
		}
		return $urlset->asXML();
	}
}
