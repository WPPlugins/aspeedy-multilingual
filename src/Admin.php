<?php
/**
 * Admin: settings screens, the translation box in the editor, and the language column in the lists.
 * Plain PHP forms, no admin JavaScript.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_aspeedy_ml_languages', array( self::class, 'save_languages' ) );
		add_action( 'admin_post_aspeedy_ml_content', array( self::class, 'save_content' ) );
		add_action( 'admin_post_aspeedy_ml_reindex', array( self::class, 'do_reindex' ) );
		add_action( 'admin_post_aspeedy_ml_create', array( self::class, 'do_create' ) );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'save_post', array( self::class, 'save_box' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filter_dropdown' ) );
		add_action( 'admin_init', array( self::class, 'columns' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASPEEDY_ML_FILE ), array( self::class, 'action_links' ) );
	}

	/* ---------- Menu and screens ---------- */

	/** "Settings" link on the Plugins screen. */
	public static function action_links( array $links ): array {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=aspeedy-ml' ) ) . '">' . esc_html__( 'Settings', 'aspeedy-multilingual' ) . '</a>' );
		}
		return $links;
	}

	public static function menu(): void {
		add_menu_page( __( 'aSpeedy Multilingual', 'aspeedy-multilingual' ), __( 'Multilingual', 'aspeedy-multilingual' ), 'manage_options', 'aspeedy-ml', array( self::class, 'screen' ), 'dashicons-translation', 80 );
	}

	public static function assets( string $hook ): void {
		if ( 'toplevel_page_aspeedy-ml' === $hook ) {
			wp_enqueue_style( 'aspeedy-ml-admin', ASPEEDY_ML_URL . 'assets/admin.css', array(), ASPEEDY_ML_VERSION );
			wp_register_script( 'aspeedy-ml-admin', false, array(), ASPEEDY_ML_VERSION, array( 'in_footer' => true ) );
			wp_enqueue_script( 'aspeedy-ml-admin' );
			// execCommand, because the clipboard API is missing on sites without https.
			wp_add_inline_script( 'aspeedy-ml-admin', 'document.addEventListener("click",function(e){var b=e.target.closest(".aml-copy");if(!b){return}document.getElementById("aml-sitemap-url").select();document.execCommand("copy");b.textContent=b.dataset.copied});' );
		}
	}

	private static function tabs(): array {
		return array(
			'overview'  => __( 'Overview', 'aspeedy-multilingual' ),
			'languages' => __( 'Languages', 'aspeedy-multilingual' ),
			'content'   => __( 'Settings', 'aspeedy-multilingual' ),
			'strings'   => __( 'String translation', 'aspeedy-multilingual' ),
			'import'    => __( 'Import', 'aspeedy-multilingual' ),
		);
	}

	public static function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
		echo '<div class="wrap aml-wrap"><div class="aml-header"><span class="dashicons dashicons-translation" aria-hidden="true"></span><div><h1>' . esc_html__( 'aSpeedy Multilingual', 'aspeedy-multilingual' ) . '</h1><p>' . esc_html__( 'Fast multilingual sites, without heavy scripts.', 'aspeedy-multilingual' ) . '</p></div><span class="aml-version">' . esc_html( ASPEEDY_ML_VERSION ) . '</span></div>';
		// WordPress moves admin notices to just after this marker.
		echo '<hr class="wp-header-end">';
		echo '<nav class="aml-tabs">';
		foreach ( self::tabs() as $key => $label ) {
			echo '<a class="' . ( $tab === $key ? 'is-active' : '' ) . '"' . ( $tab === $key ? ' aria-current="page"' : '' ) . ' href="' . esc_url( admin_url( 'admin.php?page=aspeedy-ml&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$n = absint( $_GET['done'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible inline"><p>' . esc_html( isset( $_GET['reindexed'] ) ? sprintf( /* translators: %d: items. */ __( '%d items were given the default language.', 'aspeedy-multilingual' ), $n ) : __( 'Saved.', 'aspeedy-multilingual' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( isset( $_GET['kept'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The default language was not changed. Tick the confirmation box to change it.', 'aspeedy-multilingual' ) . '</p></div>';
		}
		call_user_func( array( self::class, 'tab_' . $tab ) );
		echo '</div>';
	}

	private static function tab_overview(): void {
		Overview::screen();
	}

	/* ---------- Languages ---------- */

	/** The "pick a language" list with its button. Must be printed inside a form, or alone. */
	private static function language_picker(): void {
		$have = Languages::all();
		echo '<div class="aml-add-row"><label class="screen-reader-text" for="aml-preset">' . esc_html__( 'Language to add', 'aspeedy-multilingual' ) . '</label><select id="aml-preset" name="preset"><option value="">' . esc_html__( 'Choose a language…', 'aspeedy-multilingual' ) . '</option>';
		foreach ( Presets::all() as $code => $p ) {
			if ( ! isset( $have[ $code ] ) ) {
				echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $p[0] . ' — ' . $p[1] ) . '</option>';
			}
		}
		echo '</select> <button type="submit" class="button button-primary">' . esc_html__( 'Add language', 'aspeedy-multilingual' ) . '</button></div>';
		if ( current_user_can( 'install_languages' ) ) {
			echo '<p><label><input type="checkbox" name="pack" value="1" checked> ' . esc_html__( 'Also download the WordPress translation for it from wordpress.org', 'aspeedy-multilingual' ) . '</label></p>';
		}
	}

	/** A complete form that only adds a language, keeping the others as they are. */
	public static function add_language_form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_languages' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_languages"><input type="hidden" name="add_only" value="1">';
		self::language_picker();
		echo '</form>';
	}

	private static function field( string $name, string $value, string $label ): void {
		echo '<label>' . esc_html( $label ) . '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"></label>';
	}

	/** A select with the flags that ship with the plugin, and a small preview. */
	private static function flag_field( string $name, string $value ): void {
		echo '<label>' . esc_html__( 'Flag', 'aspeedy-multilingual' ) . '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'No flag', 'aspeedy-multilingual' ) . '</option>';
		foreach ( Flags::choices() as $country => $label ) {
			echo '<option value="' . esc_attr( $country ) . '"' . selected( $value, $country, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
	}

	private static function tab_languages(): void {
		$def = Languages::default();
		echo '<p class="aml-muted">' . esc_html__( 'The default language lives at the root of the site (/). Other languages get a folder such as /en/.', 'aspeedy-multilingual' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_languages' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_languages">';
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Changing the default language changes the addresses of your pages, which can hurt search rankings.', 'aspeedy-multilingual' ) . ' <label><input type="checkbox" name="confirm_default" value="1"> ' . esc_html__( 'I want to change the default language', 'aspeedy-multilingual' ) . '</label></p></div>';
		// The first submit button is the one the Enter key presses, so Enter saves.
		echo '<button type="submit" class="screen-reader-text" tabindex="-1">' . esc_html__( 'Save Changes', 'aspeedy-multilingual' ) . '</button>';
		$i = 0;
		foreach ( Languages::all() as $code => $l ) {
			$n = 'lang[' . $i . ']';
			echo '<div class="aml-card aml-lang-edit"><div class="aml-lang-head"><span class="aml-code">' . esc_html( strtoupper( $code ) ) . '</span><div><strong>' . esc_html( $l['name'] ) . '</strong><br><span class="aml-muted">' . esc_html( $code === $def ? '/' : '/' . $code . '/' ) . '</span></div>';
			if ( $code !== $def ) {
				echo '<label class="aml-remove"><input type="checkbox" name="' . esc_attr( $n ) . '[remove]" value="1"> ' . esc_html__( 'Remove', 'aspeedy-multilingual' ) . '</label>';
			}
			echo '</div><input type="hidden" name="' . esc_attr( $n ) . '[code]" value="' . esc_attr( $code ) . '">';
			echo '<label class="aml-default"><input type="radio" name="default" value="' . esc_attr( $code ) . '"' . checked( $def, $code, false ) . '> ' . esc_html__( 'Default language', 'aspeedy-multilingual' ) . '</label><div class="aml-fields">';
			self::field( $n . '[name]', (string) ( $l['name'] ?? '' ), __( 'Name', 'aspeedy-multilingual' ) );
			self::field( $n . '[native]', (string) ( $l['native'] ?? '' ), __( 'Native name', 'aspeedy-multilingual' ) );
			self::flag_field( $n . '[flag]', Flags::country( $code ) );
			self::field( $n . '[title]', (string) ( $l['title'] ?? '' ), __( 'Site title (optional)', 'aspeedy-multilingual' ) );
			self::field( $n . '[tagline]', (string) ( $l['tagline'] ?? '' ), __( 'Tagline (optional)', 'aspeedy-multilingual' ) );
			echo '</div><details><summary>' . esc_html__( 'Technical codes', 'aspeedy-multilingual' ) . '</summary><div class="aml-fields">';
			self::field( $n . '[locale]', (string) ( $l['locale'] ?? '' ), __( 'Locale', 'aspeedy-multilingual' ) );
			self::field( $n . '[hreflang]', (string) ( $l['hreflang'] ?? '' ), 'hreflang' );
			echo '</div></details></div>';
			++$i;
		}

		echo '<div class="aml-card" id="aml-add"><h2>' . esc_html__( 'Add a language', 'aspeedy-multilingual' ) . '</h2>';
		self::language_picker();
		$n = 'lang[' . $i . ']';
		echo '<details><summary>' . esc_html__( 'My language is not in the list', 'aspeedy-multilingual' ) . '</summary><div class="aml-fields">';
		self::field( $n . '[code]', '', __( 'URL code (for example ca)', 'aspeedy-multilingual' ) );
		self::field( $n . '[name]', '', __( 'Name', 'aspeedy-multilingual' ) );
		self::field( $n . '[native]', '', __( 'Native name', 'aspeedy-multilingual' ) );
		self::flag_field( $n . '[flag]', '' );
		self::field( $n . '[locale]', '', __( 'Locale', 'aspeedy-multilingual' ) );
		self::field( $n . '[hreflang]', '', 'hreflang' );
		echo '</div></details></div>';
		submit_button();
		echo '</form>';
	}

	public static function save_languages(): void {
		check_admin_referer( 'aspeedy_ml_languages' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$s   = Settings::all();
		$out = empty( $_POST['add_only'] ) ? array() : (array) $s['languages'];
		$in  = isset( $_POST['lang'] ) && is_array( $_POST['lang'] ) ? wp_unslash( $_POST['lang'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		foreach ( $in as $row ) {
			$code = isset( $row['code'] ) ? strtolower( sanitize_text_field( $row['code'] ) ) : '';
			if ( ! preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code ) || ! empty( $row['remove'] ) ) {
				continue;
			}
			$name         = sanitize_text_field( $row['name'] ?? '' ) ?: $code;
			$out[ $code ] = array(
				'name'     => $name,
				'native'   => sanitize_text_field( $row['native'] ?? '' ) ?: $name,
				'locale'   => preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( $row['locale'] ?? '' ) ) ?: $code,
				'hreflang' => preg_replace( '/[^A-Za-z0-9-]/', '', (string) ( $row['hreflang'] ?? '' ) ) ?: $code,
				'flag'     => Flags::clean( (string) ( $row['flag'] ?? '' ) ),
				'title'    => sanitize_text_field( $row['title'] ?? '' ),
				'tagline'  => sanitize_text_field( $row['tagline'] ?? '' ),
			);
		}
		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$added  = Presets::language( $preset );
		if ( $added && ! isset( $out[ $preset ] ) ) {
			$out[ $preset ] = $added;
			if ( ! empty( $_POST['pack'] ) && 'en_US' !== $added['locale'] && current_user_can( 'install_languages' ) ) {
				require_once ABSPATH . 'wp-admin/includes/translation-install.php';
				wp_download_language_pack( $added['locale'] );
			}
		}
		if ( ! $out ) {
			wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=languages' ) );
			exit;
		}
		$default = isset( $_POST['default'] ) ? sanitize_key( wp_unslash( $_POST['default'] ) ) : Languages::default();
		$kept = false;
		if ( $default !== Languages::default() && isset( $out[ Languages::default() ] ) && empty( $_POST['confirm_default'] ) ) {
			$default = Languages::default();
			$kept    = true;
		}
		if ( ! isset( $out[ $default ] ) ) {
			$default = (string) array_key_first( $out );
		}
		$s['languages'] = $out;
		$s['default']   = $default;
		Settings::save( $s );
		Strings::rebuild();
		$tab = empty( $_POST['add_only'] ) ? 'languages' : 'overview';
		wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=' . $tab . '&done=1' . ( $kept ? '&kept=1' : '' ) ) );
		exit;
	}

	/* ---------- Settings ---------- */

	private static function tab_content(): void {
		$s     = Settings::all();
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$types['wp_navigation'] = get_post_type_object( 'wp_navigation' ) ?: (object) array( 'label' => __( 'Navigation menus', 'aspeedy-multilingual' ) );
		echo '<div class="aml-card"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_content' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_content"><table class="form-table"><tr><th>' . esc_html__( 'Translatable content', 'aspeedy-multilingual' ) . '</th><td>';
		foreach ( $types as $slug => $obj ) {
			echo '<label style="display:block"><input type="checkbox" name="types[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, (array) $s['post_types'], true ), true, false ) . '> ' . esc_html( $obj->label ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Navigation menus: make one menu per language and pair them, and the header shows the right one.', 'aspeedy-multilingual' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Translatable categories and tags', 'aspeedy-multilingual' ) . '</th><td>';
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $slug => $tax ) {
			if ( 'post_format' !== $slug ) {
				echo '<label style="display:block"><input type="checkbox" name="taxonomies[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, (array) $s['taxonomies'], true ), true, false ) . '> ' . esc_html( $tax->label ) . '</label>';
			}
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Language switcher', 'aspeedy-multilingual' ) . '</th><td>';
		foreach ( array(
			'code'   => __( 'Short name (NL, EN)', 'aspeedy-multilingual' ),
			'native' => __( 'Full name in its own language (Nederlands, English)', 'aspeedy-multilingual' ),
			'name'   => __( 'Full name in English (Dutch, English)', 'aspeedy-multilingual' ),
			'flag'   => __( 'Flag only', 'aspeedy-multilingual' ),
		) as $value => $label ) {
			echo '<label style="display:block"><input type="radio" name="switcher_label" value="' . esc_attr( $value ) . '"' . checked( $s['switcher_label'], $value, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '<label style="display:block;margin-top:10px"><input type="checkbox" name="switcher_flags" value="1"' . checked( ! empty( $s['switcher_flags'] ), true, false ) . '> ' . esc_html__( 'Also show a flag next to the name', 'aspeedy-multilingual' ) . '</label>';
		echo '<label style="display:block"><input type="checkbox" name="switcher_other" value="1"' . checked( ! empty( $s['switcher_other'] ), true, false ) . '> ' . esc_html__( 'Show only the other languages, not the one the visitor is on', 'aspeedy-multilingual' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Two languages are shown side by side. With three or more, the switcher becomes a dropdown. A flag is a country, not a language: choose the flag of each language under Languages.', 'aspeedy-multilingual' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Media', 'aspeedy-multilingual' ) . '</th><td><label><input type="checkbox" name="media" value="1"' . checked( ! empty( $s['media'] ), true, false ) . '> ' . esc_html__( 'Translate alt text, title and caption of media', 'aspeedy-multilingual' ) . '</label><p class="description">' . esc_html__( 'Open an image in the Media Library to fill in each language.', 'aspeedy-multilingual' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Main menu per language', 'aspeedy-multilingual' ) . '</th><td>';
		$navs = get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) );
		foreach ( Languages::all() as $code => $l ) {
			echo '<p><label>' . esc_html( $l['name'] ) . ' <select name="menus[' . esc_attr( $code ) . ']"><option value="0">' . esc_html__( 'Use the menu in the header', 'aspeedy-multilingual' ) . '</option>';
			foreach ( $navs as $n ) {
				echo '<option value="' . esc_attr( $n->ID ) . '"' . selected( (int) ( ( (array) ( $s['menus'] ?? array() ) )[ $code ] ?? 0 ), $n->ID, false ) . '>' . esc_html( ( $n->post_title ?: '#' . $n->ID ) . ' (#' . $n->ID . ')' ) . '</option>';
			}
			echo '</select></label></p>';
		}
		echo '<p class="description">' . esc_html__( 'Create the menus in the Site Editor under Navigation. The header shows the menu chosen for the visitor language.', 'aspeedy-multilingual' ) . '</p></td></tr><tr><th>' . esc_html__( 'hreflang', 'aspeedy-multilingual' ) . '</th><td><label><input type="checkbox" name="hreflang" value="1"' . checked( ! empty( $s['hreflang'] ), true, false ) . '> ' . esc_html__( 'Print hreflang links (and x-default) between translations', 'aspeedy-multilingual' ) . '</label></td></tr>';
		echo '<tr><th><label for="xd">' . esc_html__( 'x-default points to', 'aspeedy-multilingual' ) . '</label></th><td><select id="xd" name="x_default"><option value="default">' . esc_html__( 'The default language', 'aspeedy-multilingual' ) . '</option>';
		foreach ( Languages::all() as $code => $l ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $s['x_default'], $code, false ) . '>' . esc_html( $l['name'] ) . '</option>';
		}
		echo '</select></td></tr><tr><th><label for="un">' . esc_html__( 'Switcher, page not translated', 'aspeedy-multilingual' ) . '</label></th><td><select id="un" name="untranslated"><option value="home"' . selected( $s['untranslated'], 'home', false ) . '>' . esc_html__( 'Link to the home page of that language', 'aspeedy-multilingual' ) . '</option><option value="hide"' . selected( $s['untranslated'], 'hide', false ) . '>' . esc_html__( 'Hide that language', 'aspeedy-multilingual' ) . '</option></select></td></tr>';
		echo '<tr><th><label for="seo">' . esc_html__( 'SEO fields', 'aspeedy-multilingual' ) . '</label></th><td><select id="seo" name="seo"><option value="auto"' . selected( $s['seo'] ?? 'auto', 'auto', false ) . '>' . esc_html__( 'Automatic: on, unless Yoast, Rank Math, SEOPress or All in One SEO is active', 'aspeedy-multilingual' ) . '</option><option value="off"' . selected( $s['seo'] ?? 'auto', 'off', false ) . '>' . esc_html__( 'Off', 'aspeedy-multilingual' ) . '</option></select><p class="description">' . esc_html__( 'Adds a per-language SEO box to pages and writes the title, description, canonical, robots, Open Graph and structured data.', 'aspeedy-multilingual' ) . '</p></td></tr><tr><th>' . esc_html__( 'Uninstall', 'aspeedy-multilingual' ) . '</th><td><label><input type="checkbox" name="delete_on_removal" value="1"' . checked( ! empty( $s['delete_on_removal'] ), true, false ) . '> ' . esc_html__( 'Delete all plugin data when the plugin is deleted', 'aspeedy-multilingual' ) . '</label></td></tr></table>';
		submit_button();
		echo '</form></div>';
	}

	public static function save_content(): void {
		check_admin_referer( 'aspeedy_ml_content' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$s                      = Settings::all();
		$s['post_types']        = isset( $_POST['types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['types'] ) ) : array();
		$s['taxonomies']        = isset( $_POST['taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['taxonomies'] ) ) : array();
		$s['menus']             = array();
		if ( isset( $_POST['menus'] ) && is_array( $_POST['menus'] ) ) {
			foreach ( wp_unslash( $_POST['menus'] ) as $code => $mid ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
				if ( Languages::valid( sanitize_key( $code ) ) && absint( $mid ) ) {
					$s['menus'][ sanitize_key( $code ) ] = absint( $mid );
				}
			}
		}
		$s['seo']               = ( isset( $_POST['seo'] ) && 'off' === sanitize_key( wp_unslash( $_POST['seo'] ) ) ) ? 'off' : 'auto';
		$s['hreflang']          = empty( $_POST['hreflang'] ) ? 0 : 1;
		$s['media']             = empty( $_POST['media'] ) ? 0 : 1;
		$label                  = isset( $_POST['switcher_label'] ) ? sanitize_key( wp_unslash( $_POST['switcher_label'] ) ) : 'code';
		$s['switcher_label']    = in_array( $label, array( 'code', 'native', 'name', 'flag' ), true ) ? $label : 'code';
		$s['switcher_flags']    = empty( $_POST['switcher_flags'] ) ? 0 : 1;
		$s['switcher_other']    = empty( $_POST['switcher_other'] ) ? 0 : 1;
		$xd                     = isset( $_POST['x_default'] ) ? sanitize_key( wp_unslash( $_POST['x_default'] ) ) : 'default';
		$s['x_default']         = ( 'default' === $xd || Languages::valid( $xd ) ) ? $xd : 'default';
		$un                     = isset( $_POST['untranslated'] ) ? sanitize_key( wp_unslash( $_POST['untranslated'] ) ) : 'home';
		$s['untranslated']      = 'hide' === $un ? 'hide' : 'home';
		$s['delete_on_removal'] = empty( $_POST['delete_on_removal'] ) ? 0 : 1;
		Settings::save( $s );
		Install::reindex();
		wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=content&done=1' ) );
		exit;
	}

	private static function tab_strings(): void {
		echo '<div class="aml-card">';
		Strings::screen();
		echo '</div>';
	}

	private static function tab_import(): void {
		echo '<div class="aml-card">';
		Import::screen();
		echo '</div>';
	}

	public static function do_reindex(): void {
		check_admin_referer( 'aspeedy_ml_reindex' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$n = Install::reindex();
		wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=overview&reindexed=1&done=' . $n ) );
		exit;
	}

	/* ---------- Create translation ---------- */

	public static function create_url( int $post_id, string $lang ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=aspeedy_ml_create&post=' . $post_id . '&lang=' . rawurlencode( $lang ) ), 'aspeedy_ml_create_' . $post_id . '_' . $lang );
	}

	public static function do_create(): void {
		$post = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'aspeedy_ml_create_' . $post . '_' . $lang );
		if ( ! $post || ! current_user_can( 'edit_post', $post ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$id = Translations::create_translation( $post, $lang );
		if ( is_wp_error( $id ) ) {
			wp_die( esc_html( $id->get_error_message() ) );
		}
		wp_safe_redirect( (string) get_edit_post_link( (int) $id, 'raw' ) );
		exit;
	}

	/* ---------- Editor box ---------- */

	public static function boxes(): void {
		foreach ( Settings::post_types() as $type ) {
			if ( 'wp_navigation' === $type ) {
				continue;
			}
			add_meta_box( 'aspeedy-ml', __( 'Language and translations', 'aspeedy-multilingual' ), array( self::class, 'box' ), $type, 'side', 'high' );
		}
	}

	public static function box( \WP_Post $post ): void {
		wp_nonce_field( 'aspeedy_ml_box', 'aspeedy_ml_box_nonce' );
		$lang = Translations::row( $post->ID ) ? Translations::lang_of( $post->ID ) : ( isset( $_GET['lang'] ) && Languages::valid( sanitize_key( wp_unslash( $_GET['lang'] ) ) ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : Languages::default() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p><label for="aspeedy_ml_lang"><strong>' . esc_html__( 'Language of this item', 'aspeedy-multilingual' ) . '</strong></label><br><select id="aspeedy_ml_lang" name="aspeedy_ml_lang" style="width:100%">';
		foreach ( Languages::all() as $code => $l ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $lang, $code, false ) . '>' . esc_html( $l['name'] ) . '</option>';
		}
		echo '</select></p><p><strong>' . esc_html__( 'Translations', 'aspeedy-multilingual' ) . '</strong></p>';
		$have = Translations::all( $post->ID );
		foreach ( Languages::all() as $code => $l ) {
			if ( $code === $lang ) {
				continue;
			}
			echo '<p>' . esc_html( $l['name'] ) . ': ';
			if ( ! empty( $have[ $code ] ) ) {
				echo '<a href="' . esc_url( (string) get_edit_post_link( (int) $have[ $code ], 'raw' ) ) . '">' . esc_html__( 'Edit', 'aspeedy-multilingual' ) . '</a> (' . esc_html( get_post_status( $have[ $code ] ) ) . ')</p>';
				continue;
			}
			if ( 'auto-draft' !== $post->post_status ) {
				echo '<a class="button button-small" href="' . esc_url( self::create_url( $post->ID, $code ) ) . '">' . esc_html__( 'Add translation', 'aspeedy-multilingual' ) . '</a>';
			}
			$options = get_posts( array( 'post_type' => $post->post_type, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC', 'aspeedy_ml_lang' => $code, 'suppress_filters' => false ) );
			$free    = array();
			foreach ( $options as $o ) {
				if ( $o->ID === $post->ID ) {
					continue;
				}
				if ( Translations::group_of( $o->ID ) === 0 || count( Translations::all( $o->ID ) ) < 2 ) {
					$free[] = $o;
				}
			}
			if ( $free ) {
				echo '<br><label class="screen-reader-text" for="aspeedy_ml_link_' . esc_attr( $code ) . '">' . esc_html__( 'Link an existing item', 'aspeedy-multilingual' ) . '</label><select id="aspeedy_ml_link_' . esc_attr( $code ) . '" name="aspeedy_ml_link[' . esc_attr( $code ) . ']" style="width:100%"><option value="0">' . esc_html__( 'Or link an existing item…', 'aspeedy-multilingual' ) . '</option>';
				foreach ( $free as $o ) {
					echo '<option value="' . esc_attr( $o->ID ) . '">' . esc_html( $o->post_title ?: '#' . $o->ID ) . '</option>';
				}
				echo '</select>';
			}
			echo '</p>';
		}
	}

	public static function save_box( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['aspeedy_ml_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aspeedy_ml_box_nonce'] ) ), 'aspeedy_ml_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$lang = isset( $_POST['aspeedy_ml_lang'] ) ? sanitize_key( wp_unslash( $_POST['aspeedy_ml_lang'] ) ) : '';
		if ( Languages::valid( $lang ) && Translations::row( $post_id ) && Translations::lang_of( $post_id ) !== $lang ) {
			$taken = Translations::get( $post_id, $lang );
			if ( ! $taken || $taken === $post_id ) {
				Translations::set( $post_id, $lang, Translations::group_of( $post_id ) );
			}
		}
		if ( ! empty( $_POST['aspeedy_ml_link'] ) && is_array( $_POST['aspeedy_ml_link'] ) ) {
			foreach ( wp_unslash( $_POST['aspeedy_ml_link'] ) as $code => $other ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys and values are validated below.
				$other = absint( $other );
				if ( $other && Languages::valid( sanitize_key( $code ) ) && current_user_can( 'edit_post', $other ) && get_post_type( $other ) === $post->post_type ) {
					Translations::link( $post_id, $other );
				}
			}
		}
	}

	/* ---------- Lists ---------- */

	public static function columns(): void {
		foreach ( Settings::post_types() as $type ) {
			if ( 'wp_navigation' === $type ) {
				continue;
			}
			add_filter( "manage_{$type}_posts_columns", array( self::class, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( self::class, 'column' ), 10, 2 );
		}
	}

	public static function add_column( array $cols ): array {
		$cols['aspeedy_ml'] = __( 'Languages', 'aspeedy-multilingual' );
		return $cols;
	}

	public static function column( string $col, int $post_id ): void {
		if ( 'aspeedy_ml' !== $col ) {
			return;
		}
		$lang = Translations::lang_of( $post_id );
		$have = Translations::all( $post_id );
		$out  = array();
		foreach ( Languages::all() as $code => $l ) {
			if ( $code === $lang ) {
				$out[] = '<strong>' . esc_html( strtoupper( $code ) ) . '</strong>';
			} elseif ( ! empty( $have[ $code ] ) ) {
				$out[] = '<a href="' . esc_url( (string) get_edit_post_link( (int) $have[ $code ], 'raw' ) ) . '" title="' . esc_attr__( 'Edit translation', 'aspeedy-multilingual' ) . '">' . esc_html( strtoupper( $code ) ) . ' ✎</a>';
			} else {
				$out[] = '<a href="' . esc_url( self::create_url( $post_id, $code ) ) . '" title="' . esc_attr__( 'Add translation', 'aspeedy-multilingual' ) . '">' . esc_html( strtoupper( $code ) ) . ' +</a>';
			}
		}
		echo implode( ' &nbsp; ', $out ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	public static function filter_dropdown( string $post_type ): void {
		if ( ! in_array( $post_type, Settings::post_types(), true ) ) {
			return;
		}
		$cur = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<label class="screen-reader-text" for="aspeedy_ml_filter">' . esc_html__( 'Filter by language', 'aspeedy-multilingual' ) . '</label><select name="lang" id="aspeedy_ml_filter"><option value="">' . esc_html__( 'All languages', 'aspeedy-multilingual' ) . '</option>';
		foreach ( Languages::all() as $code => $l ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $cur, $code, false ) . '>' . esc_html( $l['name'] ) . '</option>';
		}
		echo '</select>';
	}
}
