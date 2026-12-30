<?php
/**
 * Categories, tags and other taxonomies: each term has a language and can be paired with its translations.
 * Terms use the same table as posts, with object_type 'term'.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Terms {

	/** Language of the term being created by create_translation(). */
	public static string $creating = '';

	public static function init(): void {
		add_filter( 'terms_clauses', array( self::class, 'clauses' ), 10, 3 );
		add_filter( 'term_link', array( self::class, 'link' ), 20, 3 );
		add_filter( 'get_terms', array( self::class, 'prime' ) );
		add_filter( 'get_the_terms', array( self::class, 'prime' ) );
		add_action( 'created_term', array( self::class, 'on_create' ), 10, 3 );
		add_action( 'delete_term', array( self::class, 'on_delete' ), 10, 3 );
		add_action( 'template_redirect', array( self::class, 'redirect_wrong_language' ), 9 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'admin_hooks' ) );
			add_action( 'edited_term', array( self::class, 'save_fields' ), 10, 3 );
			add_action( 'admin_post_aspeedy_ml_create_term', array( self::class, 'do_create' ) );
		}
	}

	/** @return string[] */
	public static function taxonomies(): array {
		return Settings::taxonomies();
	}

	public static function translatable( string $taxonomy ): bool {
		return in_array( $taxonomy, self::taxonomies(), true );
	}

	/* ---------- Front end ---------- */

	/**
	 * Limit term lists (category lists, tag clouds, dropdowns) to the current language.
	 * Direct lookups (by ID, slug, name or the post they belong to) are never filtered.
	 *
	 * @param array $clauses    SQL parts.
	 * @param array $taxonomies Queried taxonomies.
	 * @param array $args       Query arguments.
	 * @return array
	 */
	public static function clauses( $clauses, $taxonomies, $args ) {
		global $wpdb;
		$lang = self::lang_for( $args );
		if ( '' === $lang || ( 'listed' !== $lang && ! Languages::valid( $lang ) ) || ! array_intersect( (array) $taxonomies, self::taxonomies() ) ) {
			return $clauses;
		}
		// 'get' => 'all' is how core builds its cached category tree, which has to stay complete.
		if ( 'all' === ( $args['get'] ?? '' ) ) {
			return $clauses;
		}
		foreach ( array( 'object_ids', 'include', 'slug', 'name', 'term_taxonomy_id' ) as $direct ) {
			if ( ! empty( $args[ $direct ] ) ) {
				return $clauses;
			}
		}
		$table = Translations::table();
		$list  = "'" . implode( "','", array_map( 'esc_sql', self::taxonomies() ) ) . "'";

		$clauses['join']  .= " LEFT JOIN {$table} amlt ON (amlt.object_type = 'term' AND amlt.object_id = t.term_id)";
		$clauses['where'] .= " AND (tt.taxonomy NOT IN ({$list}) OR " . Query::condition( 'amlt', $lang ) . ')';
		return $clauses;
	}

	private static function lang_for( array $args ): string {
		if ( ! empty( $args['aspeedy_ml_lang'] ) ) {
			return 'all' === $args['aspeedy_ml_lang'] ? '' : sanitize_key( $args['aspeedy_ml_lang'] );
		}
		if ( is_admin() ) {
			// Only the term list screen itself, when a language view is chosen.
			global $pagenow;
			if ( 'edit-tags.php' === $pagenow && isset( $args['page'] ) && ! empty( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return sanitize_key( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			return '';
		}
		if ( wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() ) {
			return '';
		}
		return Languages::current();
	}

	public static function link( $url, $term, $taxonomy ) {
		if ( ! $term instanceof \WP_Term || ! self::translatable( (string) $taxonomy ) ) {
			return $url;
		}
		return Links::url_for_lang( (string) $url, Translations::lang_of( (int) $term->term_id, 'term' ) );
	}

	/** Load the rows of a whole term list with one query. */
	public static function prime( $terms ) {
		if ( is_array( $terms ) && count( $terms ) > 1 ) {
			$ids = array();
			foreach ( $terms as $t ) {
				if ( $t instanceof \WP_Term && self::translatable( $t->taxonomy ) ) {
					$ids[] = (int) $t->term_id;
				}
			}
			if ( $ids ) {
				Translations::prime( $ids, 'term' );
			}
		}
		return $terms;
	}

	/** The term whose archive is being shown, if its taxonomy is translatable. */
	public static function archive_term(): ?\WP_Term {
		if ( ! is_category() && ! is_tag() && ! is_tax() ) {
			return null;
		}
		$term = get_queried_object();
		return $term instanceof \WP_Term && self::translatable( $term->taxonomy ) ? $term : null;
	}

	/**
	 * The archive addresses of the current term in every language that has something to show.
	 *
	 * @return array<string,string> language => address
	 */
	public static function alternates(): array {
		$term = self::archive_term();
		if ( ! $term ) {
			return array();
		}
		$out = array();
		foreach ( Translations::all( (int) $term->term_id, 'term' ) as $lang => $id ) {
			$other = get_term( $id, $term->taxonomy );
			if ( ! Languages::valid( $lang ) || ! $other instanceof \WP_Term || ( ! $other->count && $id !== (int) $term->term_id && ! get_term_children( $id, $term->taxonomy ) ) ) {
				continue;
			}
			$url = get_term_link( $other );
			if ( ! is_wp_error( $url ) ) {
				$out[ $lang ] = $url;
			}
		}
		return $out;
	}

	/** An archive opened under another language's prefix moves to its own address. */
	public static function redirect_wrong_language(): void {
		$term = self::archive_term();
		if ( ! $term || Translations::lang_of( (int) $term->term_id, 'term' ) === Languages::current() ) {
			return;
		}
		$url = is_feed() ? get_term_feed_link( $term->term_id, $term->taxonomy ) : get_term_link( $term );
		if ( $url && ! is_wp_error( $url ) ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}

	/* ---------- Data ---------- */

	public static function on_create( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( ! self::translatable( $taxonomy ) || Translations::row( $term_id, 'term' ) ) {
			return;
		}
		$lang = self::$creating;
		if ( '' === $lang && isset( $_POST['aspeedy_ml_term_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only reads a value that is validated against the language list.
			$lang = sanitize_key( wp_unslash( $_POST['aspeedy_ml_term_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! Languages::valid( $lang ) ) {
			$lang = Languages::default();
		}
		Translations::set( $term_id, $lang, $term_id, 'term' );
	}

	public static function on_delete( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( self::translatable( $taxonomy ) ) {
			Translations::delete( $term_id, 'term' );
		}
	}

	/**
	 * Copy a term into another language and pair the two. Missing parent terms are created too.
	 *
	 * @return int|\WP_Error
	 */
	public static function create_translation( int $term_id, string $lang ) {
		$src = get_term( $term_id );
		if ( ! $src instanceof \WP_Term || ! self::translatable( $src->taxonomy ) || ! Languages::valid( $lang ) ) {
			return new \WP_Error( 'aspeedy_ml_bad_request', __( 'Unknown term or language.', 'aspeedy-multilingual' ) );
		}
		if ( ! Translations::row( $term_id, 'term' ) ) {
			Translations::set( $term_id, Languages::default(), $term_id, 'term' );
		}
		$existing = Translations::get( $term_id, $lang, 'term' );
		if ( $existing ) {
			return $existing;
		}
		$parent = 0;
		if ( $src->parent ) {
			$p      = self::create_translation( (int) $src->parent, $lang );
			$parent = is_wp_error( $p ) ? 0 : $p;
		}
		self::$creating = $lang;
		$res            = wp_insert_term(
			wp_slash( $src->name ),
			$src->taxonomy,
			array(
				'slug'        => $src->slug . '-' . $lang,
				'parent'      => $parent,
				'description' => wp_slash( $src->description ),
			)
		);
		self::$creating = '';
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (int) $res['term_id'];
		Translations::set( $id, $lang, Translations::group_of( $term_id, 'term' ), 'term' );
		do_action( 'aspeedy_ml/translation_linked', $term_id, $id, 'term' );
		return $id;
	}

	/** Give a new post translation the matching categories and tags of its source. */
	public static function copy_to_post( int $source_id, int $target_id, string $lang ): void {
		foreach ( get_object_taxonomies( (string) get_post_type( $source_id ) ) as $taxonomy ) {
			$ids = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $ids ) || ! $ids ) {
				continue;
			}
			if ( self::translatable( $taxonomy ) ) {
				$mapped = array();
				foreach ( $ids as $id ) {
					$other = Translations::get( (int) $id, $lang, 'term' );
					if ( $other ) {
						$mapped[] = $other;
					}
				}
				$ids = $mapped;
			}
			if ( $ids ) {
				wp_set_object_terms( $target_id, array_map( 'intval', $ids ), $taxonomy );
			}
		}
	}

	/* ---------- Admin ---------- */

	public static function admin_hooks(): void {
		foreach ( self::taxonomies() as $taxonomy ) {
			add_action( "{$taxonomy}_add_form_fields", array( self::class, 'add_fields' ) );
			add_action( "{$taxonomy}_edit_form_fields", array( self::class, 'edit_fields' ) );
			add_filter( "manage_edit-{$taxonomy}_columns", array( self::class, 'add_column' ) );
			add_filter( "manage_{$taxonomy}_custom_column", array( self::class, 'column' ), 10, 3 );
			add_filter( "views_edit-{$taxonomy}", array( self::class, 'views' ) );
		}
	}

	private static function language_select( string $selected ): void {
		echo '<select name="aspeedy_ml_term_lang" id="aspeedy_ml_term_lang">';
		foreach ( Languages::all() as $code => $l ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $selected, $code, false ) . '>' . esc_html( $l['name'] ) . '</option>';
		}
		echo '</select>';
	}

	public static function add_fields(): void {
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="form-field"><label for="aspeedy_ml_term_lang">' . esc_html__( 'Language', 'aspeedy-multilingual' ) . '</label>';
		self::language_select( Languages::valid( $lang ) ? $lang : Languages::default() );
		echo '</div>';
	}

	public static function edit_fields( \WP_Term $term ): void {
		$id   = (int) $term->term_id;
		$lang = Translations::lang_of( $id, 'term' );
		$have = Translations::all( $id, 'term' );
		echo '<tr class="form-field"><th scope="row"><label for="aspeedy_ml_term_lang">' . esc_html__( 'Language', 'aspeedy-multilingual' ) . '</label></th><td>';
		wp_nonce_field( 'aspeedy_ml_term', 'aspeedy_ml_term_nonce' );
		self::language_select( $lang );
		echo '</td></tr><tr class="form-field"><th scope="row">' . esc_html__( 'Translations', 'aspeedy-multilingual' ) . '</th><td>';
		foreach ( Languages::all() as $code => $l ) {
			if ( $code === $lang ) {
				continue;
			}
			echo '<p>' . esc_html( $l['name'] ) . ': ';
			if ( ! empty( $have[ $code ] ) ) {
				$other = get_term( (int) $have[ $code ], $term->taxonomy );
				if ( $other instanceof \WP_Term ) {
					echo '<a href="' . esc_url( (string) get_edit_term_link( $other->term_id, $term->taxonomy ) ) . '">' . esc_html( $other->name ) . '</a></p>';
					continue;
				}
			}
			echo '<a class="button button-small" href="' . esc_url( self::create_url( $id, $code ) ) . '">' . esc_html__( 'Add translation', 'aspeedy-multilingual' ) . '</a> ';
			$options = get_terms( array( 'taxonomy' => $term->taxonomy, 'hide_empty' => false, 'number' => 500, 'aspeedy_ml_lang' => $code ) );
			$free    = array();
			foreach ( is_wp_error( $options ) ? array() : $options as $o ) {
				if ( (int) $o->term_id !== $id && count( Translations::all( (int) $o->term_id, 'term' ) ) < 2 ) {
					$free[] = $o;
				}
			}
			if ( $free ) {
				echo '<label class="screen-reader-text" for="aspeedy_ml_term_link_' . esc_attr( $code ) . '">' . esc_html__( 'Link an existing item', 'aspeedy-multilingual' ) . '</label><select id="aspeedy_ml_term_link_' . esc_attr( $code ) . '" name="aspeedy_ml_term_link[' . esc_attr( $code ) . ']"><option value="0">' . esc_html__( 'Or link an existing item…', 'aspeedy-multilingual' ) . '</option>';
				foreach ( $free as $o ) {
					echo '<option value="' . esc_attr( $o->term_id ) . '">' . esc_html( $o->name ) . '</option>';
				}
				echo '</select>';
			}
			echo '</p>';
		}
		echo '</td></tr>';
	}

	public static function save_fields( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( ! isset( $_POST['aspeedy_ml_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aspeedy_ml_term_nonce'] ) ), 'aspeedy_ml_term' ) ) {
			return;
		}
		if ( ! self::translatable( $taxonomy ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$lang = isset( $_POST['aspeedy_ml_term_lang'] ) ? sanitize_key( wp_unslash( $_POST['aspeedy_ml_term_lang'] ) ) : '';
		if ( Languages::valid( $lang ) && Translations::lang_of( $term_id, 'term' ) !== $lang ) {
			$taken = Translations::get( $term_id, $lang, 'term' );
			if ( ! $taken || $taken === $term_id ) {
				Translations::set( $term_id, $lang, Translations::group_of( $term_id, 'term' ), 'term' );
			}
		}
		if ( ! empty( $_POST['aspeedy_ml_term_link'] ) && is_array( $_POST['aspeedy_ml_term_link'] ) ) {
			foreach ( wp_unslash( $_POST['aspeedy_ml_term_link'] ) as $code => $other ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and values are validated below.
				$other = absint( $other );
				if ( $other && Languages::valid( sanitize_key( $code ) ) && get_term( $other, $taxonomy ) instanceof \WP_Term ) {
					Translations::link( $term_id, $other, 'term' );
				}
			}
		}
	}

	public static function create_url( int $term_id, string $lang ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=aspeedy_ml_create_term&term=' . $term_id . '&lang=' . rawurlencode( $lang ) ), 'aspeedy_ml_create_term_' . $term_id . '_' . $lang );
	}

	public static function do_create(): void {
		$term_id = isset( $_GET['term'] ) ? absint( $_GET['term'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang    = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aspeedy_ml_create_term_' . $term_id . '_' . $lang );
		$term = get_term( $term_id );
		$tax  = $term instanceof \WP_Term ? get_taxonomy( $term->taxonomy ) : false;
		if ( ! $tax || ! current_user_can( $tax->cap->edit_terms ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$id = self::create_translation( $term_id, $lang );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect( (string) get_edit_term_link( (int) $id, $term->taxonomy ) );
		exit;
	}

	public static function add_column( array $cols ): array {
		$cols['aspeedy_ml'] = __( 'Languages', 'aspeedy-multilingual' );
		return $cols;
	}

	public static function column( $out, string $col, int $term_id ) {
		if ( 'aspeedy_ml' !== $col ) {
			return $out;
		}
		$lang  = Translations::lang_of( $term_id, 'term' );
		$have  = Translations::all( $term_id, 'term' );
		$parts = array();
		foreach ( Languages::all() as $code => $l ) {
			if ( $code === $lang ) {
				$parts[] = '<strong>' . esc_html( strtoupper( $code ) ) . '</strong>';
			} elseif ( ! empty( $have[ $code ] ) ) {
				$parts[] = '<a href="' . esc_url( (string) get_edit_term_link( (int) $have[ $code ] ) ) . '" title="' . esc_attr__( 'Edit translation', 'aspeedy-multilingual' ) . '">' . esc_html( strtoupper( $code ) ) . ' ✎</a>';
			} else {
				$parts[] = '<a href="' . esc_url( self::create_url( $term_id, $code ) ) . '" title="' . esc_attr__( 'Add translation', 'aspeedy-multilingual' ) . '">' . esc_html( strtoupper( $code ) ) . ' +</a>';
			}
		}
		return implode( ' &nbsp; ', $parts );
	}

	/** "All | Dutch | English" above the term list. */
	public static function views( array $views ): array {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return $views;
		}
		$cur   = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base  = admin_url( 'edit-tags.php?taxonomy=' . $screen->taxonomy . ( $screen->post_type ? '&post_type=' . $screen->post_type : '' ) );
		$items = array( '' => __( 'All languages', 'aspeedy-multilingual' ) ) + wp_list_pluck( Languages::all(), 'name' );
		foreach ( $items as $code => $name ) {
			$url                        = '' === $code ? $base : add_query_arg( 'lang', $code, $base );
			$views[ 'aml-' . ( $code ?: 'all' ) ] = '<a href="' . esc_url( $url ) . '"' . ( $cur === $code ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
		}
		return $views;
	}
}
