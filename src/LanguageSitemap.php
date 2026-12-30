<?php
/**
 * One sitemap per language (wp-sitemap-en-page-1.xml), so search engines can report on each separately.
 * The entries come from core's posts provider, limited to the language.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class LanguageSitemap extends \WP_Sitemaps_Provider {

	private string $code;
	private \WP_Sitemaps_Posts $posts;

	public function __construct( string $code ) {
		$this->code = $code;
		// Core only accepts letters in this part of a sitemap address (pt-br becomes ptbr).
		$this->name        = (string) preg_replace( '/[^a-z]/', 'x', str_replace( '-', '', $code ) );
		$this->object_type = 'post';
		$this->posts       = new \WP_Sitemaps_Posts();
	}

	public function code(): string {
		return $this->code;
	}

	/**
	 * Call core's provider with the queries limited to this language.
	 *
	 * @return mixed
	 */
	private function in_language( callable $run ) {
		$before         = Sitemaps::$lang;
		Sitemaps::$lang = $this->code;
		$result         = $run();
		Sitemaps::$lang = $before;
		return $result;
	}

	public function get_object_subtypes() {
		return $this->in_language(
			function () {
				return array_intersect_key( $this->posts->get_object_subtypes(), array_flip( Settings::post_types() ) );
			}
		);
	}

	public function get_url_list( $page_num, $object_subtype = '' ) {
		$list = $this->in_language(
			function () use ( $page_num, $object_subtype ) {
				return $this->posts->get_url_list( $page_num, $object_subtype );
			}
		);
		// When the front page shows the latest posts, core adds the root address: use this language's home.
		if ( Languages::default() !== $this->code && 'posts' === get_option( 'show_on_front' ) ) {
			foreach ( $list as $i => $entry ) {
				if ( trailingslashit( (string) get_option( 'home' ) ) === ( $entry['loc'] ?? '' ) ) {
					$list[ $i ]['loc'] = Links::home( $this->code );
				}
			}
		}
		return $list;
	}

	public function get_max_num_pages( $object_subtype = '' ) {
		return $this->in_language(
			function () use ( $object_subtype ) {
				return $this->posts->get_max_num_pages( $object_subtype );
			}
		);
	}
}
