<?php
/**
 * The first screen: how far each language is, and what is still missing.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Overview {

	private const PER_PAGE = 30;

	/**
	 * Every default-language page and post, with the state of its translations. One query.
	 *
	 * @return array<int,array{id:int,title:string,type:string,status:string,have:array<string,array{id:int,status:string}>}>
	 */
	public static function items(): array {
		global $wpdb;
		$types = array_values( array_diff( Settings::post_types(), array( 'wp_navigation' ) ) );
		if ( ! $types ) {
			return array();
		}
		$table = Translations::table();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_type, p.post_status, t.lang, t.group_id FROM {$wpdb->posts} p LEFT JOIN %i t ON (t.object_type = 'post' AND t.object_id = p.ID) WHERE p.post_type IN ({$in}) AND p.post_status IN ('publish','draft','pending','private','future') ORDER BY p.post_title, p.ID", array_merge( array( $table ), $types ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.

		$default = Languages::default();
		$groups  = array();
		foreach ( (array) $rows as $r ) {
			if ( $r->group_id ) {
				$groups[ $r->group_id ][ $r->lang ] = array( 'id' => (int) $r->ID, 'status' => $r->post_status );
			}
		}
		$items = array();
		foreach ( (array) $rows as $r ) {
			if ( ( $r->lang ?: $default ) !== $default ) {
				continue;
			}
			$items[] = array(
				'id'     => (int) $r->ID,
				'title'  => (string) $r->post_title,
				'type'   => $r->post_type,
				'status' => $r->post_status,
				'have'   => $r->group_id ? (array) $groups[ $r->group_id ] : array(),
			);
		}
		return $items;
	}

	/** Progress of one language over the published items of the default language. */
	public static function progress( array $items, string $lang ): array {
		$out = array( 'total' => 0, 'done' => 0, 'draft' => 0 );
		foreach ( $items as $i ) {
			if ( 'publish' !== $i['status'] ) {
				continue;
			}
			++$out['total'];
			if ( Languages::default() === $lang ) {
				++$out['done'];
			} elseif ( isset( $i['have'][ $lang ] ) ) {
				++$out[ 'publish' === $i['have'][ $lang ]['status'] ? 'done' : 'draft' ];
			}
		}
		return $out;
	}

	private static function card( string $code, array $language, array $items ): void {
		$p       = self::progress( $items, $code );
		$default = Languages::default() === $code;
		$percent = $p['total'] ? (int) floor( 100 * $p['done'] / $p['total'] ) : 0;
		echo '<div class="aml-card aml-lang-card"><div class="aml-lang-head"><span class="aml-code">' . esc_html( strtoupper( $code ) ) . '</span><div><strong>' . esc_html( $language['native'] ) . '</strong><br><span class="aml-muted">' . esc_html( $default ? '/' : '/' . $code . '/' ) . '</span></div>';
		if ( $default ) {
			echo '<span class="aml-badge aml-badge-info">' . esc_html__( 'Default', 'aspeedy-multilingual' ) . '</span>';
		}
		echo '</div>';
		echo '<div class="aml-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $percent . '"><span style="width:' . (int) $percent . '%"></span></div>';
		echo '<p class="aml-big">' . (int) $percent . '%</p><p class="aml-muted">';
		if ( $default ) {
			/* translators: %d: number of items. */
			echo esc_html( sprintf( __( '%d published pages and posts', 'aspeedy-multilingual' ), $p['total'] ) );
		} else {
			/* translators: 1: translated, 2: total. */
			echo esc_html( sprintf( __( '%1$d of %2$d published', 'aspeedy-multilingual' ), $p['done'], $p['total'] ) );
			if ( $p['draft'] ) {
				/* translators: %d: number of drafts. */
				echo ' · ' . esc_html( sprintf( __( '%d waiting as draft', 'aspeedy-multilingual' ), $p['draft'] ) );
			}
		}
		echo '</p>';
		if ( ! Languages::ready( $code ) ) {
			$front = (int) get_option( 'page_on_front' );
			$front = Translations::get( $front, Languages::default() ) ?: $front;
			$draft = Translations::get( $front, $code );
			echo '<p><span class="aml-badge aml-badge-warn">' . esc_html__( 'Not shown to visitors yet', 'aspeedy-multilingual' ) . '</span></p><p class="aml-muted">' . esc_html__( 'Publish the home page in this language.', 'aspeedy-multilingual' ) . '</p><p><a class="button button-primary" href="' . esc_url( $draft ? (string) get_edit_post_link( $draft, 'raw' ) : Admin::create_url( $front, $code ) ) . '">' . esc_html( $draft ? __( 'Finish the home page', 'aspeedy-multilingual' ) : __( 'Create the home page', 'aspeedy-multilingual' ) ) . '</a></p>';
		}
		echo '</div>';
	}

	public static function screen(): void {
		$languages = Languages::all();
		if ( count( $languages ) < 2 ) {
			echo '<div class="aml-card aml-welcome"><h2>' . esc_html__( 'Welcome. Add your second language to begin.', 'aspeedy-multilingual' ) . '</h2><p>' . esc_html__( 'Pick it from the list. The address, locale and hreflang codes are filled in for you.', 'aspeedy-multilingual' ) . '</p>';
			Admin::add_language_form();
			echo '</div>';
			self::sitemap();
			return;
		}

		$items = self::items();
		echo '<div class="aml-grid">';
		foreach ( $languages as $code => $language ) {
			self::card( (string) $code, $language, $items );
		}
		echo '<a class="aml-card aml-add" href="' . esc_url( admin_url( 'admin.php?page=aspeedy-ml&tab=languages#aml-add' ) ) . '"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>' . esc_html__( 'Add language', 'aspeedy-multilingual' ) . '</a></div>';

		self::sitemap();
		self::missing( $items );

		echo '<details class="aml-card"><summary>' . esc_html__( 'Tools', 'aspeedy-multilingual' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_reindex' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_reindex"><p class="aml-muted">' . esc_html__( 'Gives content that has no language yet the default language. Safe to run again.', 'aspeedy-multilingual' ) . '</p>';
		submit_button( __( 'Assign default language to existing content', 'aspeedy-multilingual' ), 'secondary' );
		echo '</form></details>';
	}

	/**
	 * Which sitemap search engines should be given: the WordPress one, or that of an SEO plugin that replaces it.
	 *
	 * @return array{url:string,by:string}
	 */
	private static function sitemap_address(): array {
		$server = function_exists( 'wp_sitemaps_get_server' ) ? wp_sitemaps_get_server() : null;
		if ( $server && $server->sitemaps_enabled() ) {
			return array( 'url' => (string) get_sitemap_url( 'index' ), 'by' => '' );
		}
		$others = array(
			'WPSEO_VERSION'     => array( 'Yoast SEO', '/sitemap_index.xml' ),
			'RANK_MATH_VERSION' => array( 'Rank Math', '/sitemap_index.xml' ),
			'SEOPRESS_VERSION'  => array( 'SEOPress', '/sitemaps.xml' ),
			'AIOSEO_VERSION'    => array( 'All in One SEO', '/sitemap.xml' ),
		);
		foreach ( $others as $constant => $plugin ) {
			if ( defined( $constant ) ) {
				return array( 'url' => untrailingslashit( (string) get_option( 'home' ) ) . $plugin[1], 'by' => $plugin[0] );
			}
		}
		return array( 'url' => '', 'by' => '' );
	}

	/** Addresses on this computer or a private network, which no search engine can open. */
	private static function private_address( string $url ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'localhost' === $host || preg_match( '/\.(local|localhost|test|invalid)$/', $host ) ) {
			return true;
		}
		return (bool) filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/** The sitemap of each language, for checking or for adding to Search Console one by one. */
	private static function language_sitemaps(): void {
		$rows = '';
		foreach ( wp_get_sitemap_providers() as $provider ) {
			if ( ! $provider instanceof LanguageSitemap ) {
				continue;
			}
			$language = Languages::all()[ $provider->code() ] ?? array();
			$links    = '';
			foreach ( $provider->get_sitemap_entries() as $entry ) {
				$links .= '<a href="' . esc_url( $entry['loc'] ) . '" target="_blank" rel="noopener">' . esc_html( $entry['loc'] ) . '</a><br>';
			}
			$rows .= '<tr><td><strong>' . esc_html( $language['name'] ?? $provider->code() ) . '</strong></td><td>' . ( $links ?: '<span class="aml-muted">' . esc_html__( 'Nothing published yet.', 'aspeedy-multilingual' ) . '</span>' ) . '</td></tr>';
		}
		if ( $rows ) {
			echo '<table class="aml-table"><thead><tr><th>' . esc_html__( 'Language', 'aspeedy-multilingual' ) . '</th><th>' . esc_html__( 'Its sitemap', 'aspeedy-multilingual' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
	}

	private static function sitemap(): void {
		$public = (bool) get_option( 'blog_public' );
		$map    = self::sitemap_address();
		$on     = $public && '' !== $map['url'];
		echo '<div class="aml-card"><h2>' . esc_html__( 'Sitemap', 'aspeedy-multilingual' ) . ' <span class="aml-badge ' . ( $on ? 'aml-badge-ok' : 'aml-badge-warn' ) . '">' . esc_html( $on ? __( 'On', 'aspeedy-multilingual' ) : __( 'Off', 'aspeedy-multilingual' ) ) . '</span></h2>';

		if ( ! $public ) {
			echo '<p>' . esc_html__( 'Search engines are asked not to index this site, so there is no sitemap to submit.', 'aspeedy-multilingual' ) . ' <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Change this under Settings, Reading', 'aspeedy-multilingual' ) . '</a></p></div>';
			return;
		}
		if ( '' === $map['url'] ) {
			echo '<p>' . esc_html__( 'Another plugin or the theme has switched the WordPress sitemap off.', 'aspeedy-multilingual' ) . '</p></div>';
			return;
		}

		echo '<div class="aml-sitemap"><label class="screen-reader-text" for="aml-sitemap-url">' . esc_html__( 'Sitemap address', 'aspeedy-multilingual' ) . '</label><input type="text" id="aml-sitemap-url" readonly value="' . esc_attr( $map['url'] ) . '" onfocus="this.select()"> <button type="button" class="button aml-copy" data-copied="' . esc_attr__( 'Copied', 'aspeedy-multilingual' ) . '">' . esc_html__( 'Copy link', 'aspeedy-multilingual' ) . '</button> <a class="button button-primary" href="' . esc_url( $map['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open sitemap', 'aspeedy-multilingual' ) . '</a></div>';

		if ( '' !== $map['by'] ) {
			/* translators: %s: SEO plugin name. */
			echo '<p class="aml-muted">' . esc_html( sprintf( __( 'This sitemap is made by %s, which replaces the WordPress one.', 'aspeedy-multilingual' ), $map['by'] ) ) . '</p>';
		} else {
			echo '<p class="aml-muted">' . esc_html__( 'This is the one address to submit in Google Search Console, under Sitemaps. It covers every language and updates itself. Each language also has its own file, below.', 'aspeedy-multilingual' ) . '</p>';
			self::language_sitemaps();
		}
		if ( self::private_address( $map['url'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This address only works on your own computer or network. Google cannot read it: submit the address from your live site.', 'aspeedy-multilingual' ) . '</p></div>';
		}

		if ( '' === $map['by'] ) {
			$hidden = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'numberposts' => 50, 'meta_key' => '_aspeedy_ml_noindex', 'aspeedy_ml_lang' => 'listed', 'suppress_filters' => false ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			if ( $hidden ) {
				/* translators: %d: number of pages. */
				echo '<details><summary>' . esc_html( sprintf( __( 'Left out because they are set to noindex: %d', 'aspeedy-multilingual' ), count( $hidden ) ) ) . '</summary><ul>';
				foreach ( $hidden as $p ) {
					echo '<li><a href="' . esc_url( (string) get_edit_post_link( $p->ID, 'raw' ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a> (' . esc_html( strtoupper( Translations::lang_of( (int) $p->ID ) ) ) . ')</li>';
				}
				echo '</ul></details>';
			}
		}
		echo '</div>';
	}

	/** Items that lack a published translation, published ones first. */
	private static function missing( array $items ): void {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'published'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view = in_array( $view, array( 'published', 'drafts' ), true ) ? $view : 'published';
		$page = isset( $_GET['mpage'] ) ? max( 1, absint( $_GET['mpage'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$lists = array( 'published' => array(), 'drafts' => array() );
		foreach ( $items as $item ) {
			$open = array();
			foreach ( array_keys( Languages::all() ) as $code ) {
				if ( Languages::default() !== $code && ( ! isset( $item['have'][ $code ] ) || 'publish' !== $item['have'][ $code ]['status'] ) ) {
					$open[] = $code;
				}
			}
			if ( $open ) {
				$item['open'] = $open;
				$lists[ 'publish' === $item['status'] ? 'published' : 'drafts' ][] = $item;
			}
		}

		echo '<div class="aml-card"><h2>' . esc_html__( 'Still to translate', 'aspeedy-multilingual' ) . '</h2><p class="aml-filters">';
		$labels = array(
			'published' => __( 'Published content', 'aspeedy-multilingual' ),
			'drafts'    => __( 'Drafts and other unpublished', 'aspeedy-multilingual' ),
		);
		foreach ( $labels as $key => $label ) {
			echo '<a class="' . ( $view === $key ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=aspeedy-ml&view=' . $key ) ) . '">' . esc_html( $label ) . ' <span>' . (int) count( $lists[ $key ] ) . '</span></a>';
		}
		echo '</p>';

		$rows = $lists[ $view ];
		if ( ! $rows ) {
			echo '<p class="aml-done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html( 'published' === $view ? __( 'Everything you have published is translated.', 'aspeedy-multilingual' ) : __( 'No unpublished content is waiting.', 'aspeedy-multilingual' ) ) . '</p></div>';
			return;
		}
		$pages = (int) ceil( count( $rows ) / self::PER_PAGE );
		$page  = min( $page, $pages );
		echo '<table class="aml-table"><thead><tr><th>' . esc_html__( 'Title', 'aspeedy-multilingual' ) . '</th><th>' . esc_html__( 'Type', 'aspeedy-multilingual' ) . '</th><th>' . esc_html__( 'Status', 'aspeedy-multilingual' ) . '</th><th>' . esc_html__( 'Translate into', 'aspeedy-multilingual' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $r ) {
			$type   = get_post_type_object( $r['type'] );
			$status = get_post_status_object( $r['status'] );
			$title  = '' !== $r['title'] ? $r['title'] : '#' . $r['id'];
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $r['id'], 'raw' ) ) . '">' . esc_html( $title ) . '</a></td><td>' . esc_html( $type ? $type->labels->singular_name : $r['type'] ) . '</td><td><span class="aml-badge ' . ( 'publish' === $r['status'] ? 'aml-badge-ok' : 'aml-badge-warn' ) . '">' . esc_html( $status ? $status->label : $r['status'] ) . '</span></td><td>';
			foreach ( $r['open'] as $code ) {
				if ( isset( $r['have'][ $code ] ) ) {
					echo '<a class="button button-small" href="' . esc_url( (string) get_edit_post_link( $r['have'][ $code ]['id'], 'raw' ) ) . '">' . esc_html( strtoupper( $code ) ) . ': ' . esc_html__( 'finish draft', 'aspeedy-multilingual' ) . '</a> ';
				} else {
					echo '<a class="button button-small" href="' . esc_url( Admin::create_url( $r['id'], $code ) ) . '">+ ' . esc_html( strtoupper( $code ) ) . '</a> ';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $pages > 1 ) {
			echo '<p class="aml-pages">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				echo '<a class="' . ( $i === $page ? 'is-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=aspeedy-ml&view=' . $view . '&mpage=' . $i ) ) . '">' . (int) $i . '</a>';
			}
			echo '</p>';
		}
		echo '</div>';
	}
}
