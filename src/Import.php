<?php
/**
 * Import languages and translation links from WPML or Polylang.
 * Reads their data straight from the database, so the old plugin can (and must) be inactive.
 * Nothing of theirs is changed or deleted, and running an import again is safe.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the translation links are in the plugin's own table, which has no WordPress API. Results are cached where they are read more than once.

final class Import {

	public static function init(): void {
		add_action( 'admin_post_aspeedy_ml_import', array( self::class, 'action' ) );
	}

	public static function label( string $source ): string {
		return 'wpml' === $source ? 'WPML' : 'Polylang';
	}

	public static function is_active( string $source ): bool {
		return 'wpml' === $source ? defined( 'ICL_SITEPRESS_VERSION' ) : defined( 'POLYLANG_VERSION' );
	}

	public static function available( string $source ): bool {
		global $wpdb;
		if ( 'wpml' === $source ) {
			$table = $wpdb->prefix . 'icl_translations';
			return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		return (bool) $wpdb->get_var( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'language' LIMIT 1" );
	}

	private static function valid_code( string $code ): bool {
		return (bool) preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code );
	}

	private static function language( string $name, string $native, string $locale, string $code ): array {
		$locale = (string) preg_replace( '/[^A-Za-z0-9_]/', '', $locale );
		return array(
			'name'     => sanitize_text_field( $name ?: $code ),
			'native'   => sanitize_text_field( $native ?: ( $name ?: $code ) ),
			'locale'   => $locale ?: $code,
			'hreflang' => $code,
			'title'    => '',
			'tagline'  => '',
		);
	}

	/**
	 * @return array{languages:array,default:string,post:array,term:array,post_types:string[],taxonomies:string[]}
	 */
	public static function read( string $source ): array {
		return 'wpml' === $source ? self::read_wpml() : self::read_polylang();
	}

	private static function read_wpml(): array {
		global $wpdb;
		$p     = $wpdb->prefix;
		$out   = array( 'languages' => array(), 'default' => '', 'post' => array(), 'term' => array(), 'post_types' => array(), 'taxonomies' => array() );
		$posts = $wpdb->get_results( "SELECT t.trid g, t.language_code l, o.ID id, o.post_type kind FROM {$p}icl_translations t JOIN {$wpdb->posts} o ON o.ID = t.element_id AND t.element_type = CONCAT('post_', o.post_type) WHERE o.post_status NOT IN ('auto-draft','inherit') ORDER BY o.ID" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$terms = $wpdb->get_results( "SELECT t.trid g, t.language_code l, o.term_id id, o.taxonomy kind FROM {$p}icl_translations t JOIN {$wpdb->term_taxonomy} o ON o.term_taxonomy_id = t.element_id AND t.element_type = CONCAT('tax_', o.taxonomy) ORDER BY o.term_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$used  = array();
		foreach ( array( 'post' => $posts, 'term' => $terms ) as $type => $rows ) {
			foreach ( (array) $rows as $r ) {
				$code = strtolower( (string) $r->l );
				if ( ! self::valid_code( $code ) || ! self::wanted( $type, (string) $r->kind ) ) {
					continue;
				}
				$used[ $code ] = true;
				$out[ 'post' === $type ? 'post_types' : 'taxonomies' ][ $r->kind ] = $r->kind;
				$key = $r->kind . ':' . $r->g;
				if ( isset( $out[ $type ][ $key ][ $code ] ) ) {
					$key .= ':' . $r->id; // A second item for the same language stays on its own.
				}
				$out[ $type ][ $key ][ $code ] = (int) $r->id;
			}
		}

		$settings = (array) get_option( 'icl_sitepress_settings', array() );
		$default  = strtolower( (string) ( $settings['default_language'] ?? '' ) );
		if ( self::valid_code( $default ) ) {
			$used[ $default ] = true;
			$out['default']   = $default;
		}
		$info  = array();
		$table = $p . 'icl_languages';
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT code, english_name, default_locale FROM %i', $table ) ) as $l ) {
				$info[ strtolower( (string) $l->code ) ] = $l;
			}
		}
		$native = array();
		$table  = $p . 'icl_languages_translations';
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT language_code, name FROM %i WHERE language_code = display_language_code', $table ) ) as $l ) {
				$native[ strtolower( (string) $l->language_code ) ] = (string) $l->name;
			}
		}
		foreach ( array_keys( $used ) as $code ) {
			$out['languages'][ $code ] = self::language( (string) ( $info[ $code ]->english_name ?? '' ), $native[ $code ] ?? '', (string) ( $info[ $code ]->default_locale ?? '' ), $code );
		}
		return $out;
	}

	private static function read_polylang(): array {
		global $wpdb;
		$out  = array( 'languages' => array(), 'default' => '', 'post' => array(), 'term' => array(), 'post_types' => array(), 'taxonomies' => array() );
		$rows = $wpdb->get_results( "SELECT t.slug, t.name, tt.description FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'language' ORDER BY t.term_group, t.term_id" );
		foreach ( (array) $rows as $r ) {
			if ( ! self::valid_code( (string) $r->slug ) ) {
				continue;
			}
			$data                         = self::unpack( (string) $r->description );
			$out['languages'][ $r->slug ] = self::language( (string) $r->name, (string) $r->name, (string) ( $data['locale'] ?? '' ), (string) $r->slug );
		}
		$settings       = (array) get_option( 'polylang', array() );
		$default        = (string) ( $settings['default_lang'] ?? '' );
		$out['default'] = isset( $out['languages'][ $default ] ) ? $default : '';

		$queries = array(
			'post' => "SELECT o.ID id, o.post_type kind, t.slug l FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'language' JOIN {$wpdb->terms} t ON t.term_id = tt.term_id JOIN {$wpdb->posts} o ON o.ID = tr.object_id WHERE o.post_status NOT IN ('auto-draft','inherit') ORDER BY o.ID",
			// Term languages are slugs such as pll_en, related to the term ID.
			'term' => "SELECT o.term_id id, o.taxonomy kind, SUBSTRING(t.slug, 5) l FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'term_language' JOIN {$wpdb->terms} t ON t.term_id = tt.term_id JOIN {$wpdb->term_taxonomy} o ON o.term_id = tr.object_id WHERE o.taxonomy NOT IN ('language','term_language','post_translations','term_translations') ORDER BY o.term_id",
		);
		foreach ( $queries as $type => $sql ) {
			$items = array();
			foreach ( (array) $wpdb->get_results( $sql ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user input.
				if ( isset( $out['languages'][ $r->l ] ) && self::wanted( $type, (string) $r->kind ) ) {
					$items[ (int) $r->id ] = (string) $r->l;
					$out[ 'post' === $type ? 'post_types' : 'taxonomies' ][ $r->kind ] = $r->kind;
				}
			}
			$done   = array();
			$groups = $wpdb->get_col( $wpdb->prepare( "SELECT description FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $type . '_translations' ) );
			foreach ( (array) $groups as $description ) {
				$group = array();
				foreach ( self::unpack( (string) $description ) as $id ) {
					$id = is_scalar( $id ) ? (int) $id : 0;
					if ( isset( $items[ $id ] ) && ! isset( $done[ $id ] ) && ! isset( $group[ $items[ $id ] ] ) ) {
						$group[ $items[ $id ] ] = $id;
						$done[ $id ]            = true;
					}
				}
				if ( $group ) {
					$out[ $type ][] = $group;
				}
			}
			// Items without a translation still keep their language.
			foreach ( array_diff_key( $items, $done ) as $id => $lang ) {
				$out[ $type ][] = array( $lang => $id );
			}
		}
		return $out;
	}

	private static function unpack( string $data ): array {
		$v = is_serialized( $data ) ? unserialize( trim( $data ), array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		return is_array( $v ) ? $v : array();
	}

	/** Content types worth importing: public ones and navigation menus, not media. */
	private static function wanted( string $type, string $kind ): bool {
		if ( 'term' === $type ) {
			$t = get_taxonomy( $kind );
			return $t && $t->public && 'post_format' !== $kind;
		}
		if ( 'attachment' === $kind ) {
			return false;
		}
		$o = get_post_type_object( $kind );
		return $o && ( $o->public || 'wp_navigation' === $kind );
	}

	/**
	 * @return array{posts:int,terms:int}|\WP_Error
	 */
	public static function run( string $source, bool $replace_languages ) {
		global $wpdb;
		if ( self::is_active( $source ) ) {
			/* translators: %s: plugin name. */
			return new \WP_Error( 'aspeedy_ml_active', sprintf( __( 'Deactivate %s first. Two translation plugins cannot run together.', 'aspeedy-multilingual' ), self::label( $source ) ) );
		}
		if ( ! self::available( $source ) ) {
			/* translators: %s: plugin name. */
			return new \WP_Error( 'aspeedy_ml_nothing', sprintf( __( 'No %s data was found.', 'aspeedy-multilingual' ), self::label( $source ) ) );
		}
		$data = self::read( $source );
		if ( ! $data['languages'] ) {
			return new \WP_Error( 'aspeedy_ml_nothing', __( 'No languages were found to import.', 'aspeedy-multilingual' ) );
		}

		$s     = Settings::all();
		$langs = $replace_languages ? array() : (array) $s['languages'];
		foreach ( $data['languages'] as $code => $l ) {
			// Settings already made here, such as a site title per language, are kept.
			$langs[ $code ] = $s['languages'][ $code ] ?? $l;
		}
		$s['languages'] = $langs;
		if ( $replace_languages && $data['default'] ) {
			$s['default'] = $data['default'];
		}
		if ( ! isset( $langs[ $s['default'] ] ) ) {
			$s['default'] = (string) array_key_first( $langs );
		}
		$s['post_types'] = array_values( array_unique( array_merge( (array) $s['post_types'], array_values( $data['post_types'] ) ) ) );
		$s['taxonomies'] = array_values( array_unique( array_merge( (array) $s['taxonomies'], array_values( $data['taxonomies'] ) ) ) );
		Settings::save( $s );

		$table = Translations::table();
		// Drop rows in languages that no longer exist, so the reindex below can give those items the default.
		$in = implode( ',', array_fill( 0, count( $langs ), '%s' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE lang NOT IN ({$in})", array_merge( array( $table ), array_keys( $langs ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders -- generated placeholders.

		$count = array( 'post' => 0, 'term' => 0 );
		foreach ( array( 'post', 'term' ) as $type ) {
			foreach ( $data[ $type ] as $group ) {
				$ids  = array_map( 'intval', array_values( $group ) );
				$list = implode( ',', $ids );
				$gid  = min( $ids );
				// Items that were grouped with these before, but are not part of this group, stand alone.
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET group_id = object_id WHERE object_type = %s AND group_id IN ({$list}) AND object_id NOT IN ({$list})", $table, $type ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list holds integers only.
				foreach ( $group as $lang => $id ) {
					$wpdb->replace(
						$table,
						array(
							'object_type' => $type,
							'object_id'   => (int) $id,
							'lang'        => $lang,
							'group_id'    => $gid,
						),
						array( '%s', '%d', '%s', '%d' )
					);
					++$count[ $type ];
				}
			}
		}
		Translations::flush();
		Install::reindex();
		return array( 'posts' => $count['post'], 'terms' => $count['term'] );
	}

	/* ---------- Screen ---------- */

	public static function screen(): void {
		if ( isset( $_GET['posts'], $_GET['terms'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: 1: number of pages and posts, 2: number of categories and tags. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Import finished: %1$d pages and posts, %2$d categories and tags.', 'aspeedy-multilingual' ), absint( $_GET['posts'] ), absint( $_GET['terms'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		echo '<p>' . esc_html__( 'Brings over languages and translation links from WPML or Polylang. Your content is not copied or changed, and the other plugin\'s data stays where it is. Make a database backup first.', 'aspeedy-multilingual' ) . '</p>';
		echo '<p>' . esc_html__( 'Not imported: string translations, menus, media translations, SEO fields and WooCommerce data. Addresses stay the same only if the old setup used folders such as /en/ with no folder for the default language.', 'aspeedy-multilingual' ) . '</p>';
		$found = false;
		foreach ( array( 'wpml', 'polylang' ) as $source ) {
			if ( ! self::available( $source ) ) {
				continue;
			}
			$found = true;
			echo '<h2>' . esc_html( self::label( $source ) ) . '</h2>';
			if ( self::is_active( $source ) ) {
				/* translators: %s: plugin name. */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'Deactivate %s first. Its data stays in the database and can then be imported.', 'aspeedy-multilingual' ), self::label( $source ) ) ) . '</p></div>';
				continue;
			}
			$data = self::read( $source );
			/* translators: 1: list of languages, 2: number of pages and posts, 3: number of categories and tags. */
			echo '<p>' . esc_html( sprintf( __( 'Found languages: %1$s. Pages and posts: %2$d. Categories and tags: %3$d.', 'aspeedy-multilingual' ), implode( ', ', array_keys( $data['languages'] ) ), array_sum( array_map( 'count', $data['post'] ) ), array_sum( array_map( 'count', $data['term'] ) ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'aspeedy_ml_import' );
			echo '<input type="hidden" name="action" value="aspeedy_ml_import"><input type="hidden" name="source" value="' . esc_attr( $source ) . '">';
			/* translators: %s: plugin name. */
			echo '<p><label><input type="checkbox" name="replace" value="1" checked> ' . esc_html( sprintf( __( 'Replace my language list and default language with those of %s', 'aspeedy-multilingual' ), self::label( $source ) ) ) . '</label></p>';
			/* translators: %s: plugin name. */
			submit_button( sprintf( __( 'Import from %s', 'aspeedy-multilingual' ), self::label( $source ) ) );
			echo '</form>';
		}
		if ( ! $found ) {
			echo '<p><strong>' . esc_html__( 'No WPML or Polylang data was found on this site.', 'aspeedy-multilingual' ) . '</strong></p>';
		}
	}

	public static function action(): void {
		check_admin_referer( 'aspeedy_ml_import' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$source = isset( $_POST['source'] ) && 'wpml' === sanitize_key( wp_unslash( $_POST['source'] ) ) ? 'wpml' : 'polylang';
		$res    = self::run( $source, ! empty( $_POST['replace'] ) );
		if ( is_wp_error( $res ) ) {
			wp_die( esc_html( $res->get_error_message() ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=import&posts=' . $res['posts'] . '&terms=' . $res['terms'] ) );
		exit;
	}
}
