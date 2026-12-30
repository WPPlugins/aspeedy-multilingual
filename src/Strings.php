<?php
/**
 * String translation: translate fixed texts of the theme and plugins (header button, labels, ...) per language.
 *
 * Strings are found by scanning source files for gettext calls. The translations are kept in one autoloaded
 * option, which WordPress already loads on every request, so the front end runs no extra query and the
 * plugin writes no files.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Strings {

	private const INDEX = 'aspeedy_ml_string_index';
	private const SAVED = 'aspeedy_ml_strings';
	private const SRC   = 'aspeedy_ml_string_sources';
	private const MAPS  = 'aspeedy_ml_string_maps';

	private static array $map    = array();
	private static string $loaded = '';

	public static function init(): void {
		add_filter( 'gettext', array( self::class, 'translate' ), 20, 3 );
		add_filter( 'gettext_with_context', array( self::class, 'translate_ctx' ), 20, 4 );
		if ( is_admin() ) {
			add_action( 'admin_post_aspeedy_ml_scan', array( self::class, 'scan_action' ) );
			add_action( 'admin_post_aspeedy_ml_strings_save', array( self::class, 'save_action' ) );
		}
	}

	/* ---------- Front end ---------- */

	private static function map(): array {
		$lang = Languages::current();
		if ( self::$loaded !== $lang ) {
			self::$loaded = $lang;
			$maps         = (array) get_option( self::MAPS, array() );
			self::$map    = (array) ( $maps[ $lang ] ?? array() );
		}
		return self::$map;
	}

	private static function front(): bool {
		return ! is_admin() && ! wp_doing_ajax() && ! wp_is_serving_rest_request();
	}

	public static function translate( $translation, $text, $domain ) {
		if ( ! self::front() ) {
			return $translation;
		}
		$m = self::map();
		return $m ? ( $m[ $domain . "\x04" . $text ] ?? $translation ) : $translation;
	}

	public static function translate_ctx( $translation, $text, $context, $domain ) {
		if ( ! self::front() ) {
			return $translation;
		}
		$m = self::map();
		return $m ? ( $m[ $domain . "\x04" . $context . "\x04" . $text ] ?? $translation ) : $translation;
	}

	/* ---------- Storage ---------- */

	/** Turn the saved translations of one language into the lookup table the front end reads. */
	private static function compile( string $lang ): void {
		$saved = (array) get_option( self::SAVED, array() );
		$index = (array) get_option( self::INDEX, array() );
		$out   = array();
		foreach ( (array) ( $saved[ $lang ] ?? array() ) as $hash => $tr ) {
			if ( '' === $tr || ! isset( $index[ $hash ] ) ) {
				continue;
			}
			$s   = $index[ $hash ];
			$key = '' !== $s['ctx'] ? $s['domain'] . "\x04" . $s['ctx'] . "\x04" . $s['text'] : $s['domain'] . "\x04" . $s['text'];
			$out[ $key ] = $tr;
		}
		$maps          = (array) get_option( self::MAPS, array() );
		$maps[ $lang ] = $out;
		update_option( self::MAPS, $maps, true );
		self::$loaded = '';
	}

	/** Build every language again, and remove the files that early builds wrote to the uploads folder. */
	public static function rebuild(): void {
		if ( false === get_option( self::MAPS ) ) {
			add_option( self::MAPS, array(), '', true );
		}
		foreach ( array_keys( Languages::all() ) as $lang ) {
			self::compile( (string) $lang );
		}
		$u   = wp_upload_dir( null, false );
		$dir = trailingslashit( $u['basedir'] ) . 'aspeedy-ml/strings';
		if ( is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/*.php' ) as $file ) {
				wp_delete_file( $file );
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			@rmdir( dirname( $dir ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}

	/* ---------- Scanner ---------- */

	/** Places strings can come from: the active theme and every active plugin that has a text domain. */
	public static function sources(): array {
		$out   = array();
		$theme = wp_get_theme();
		$td    = (string) $theme->get( 'TextDomain' );
		if ( '' !== $td ) {
			$out[ 'theme:' . get_stylesheet() ] = array( 'label' => sprintf( /* translators: %s: theme name. */ __( 'Theme: %s', 'aspeedy-multilingual' ), $theme->get( 'Name' ) ), 'dir' => get_stylesheet_directory(), 'domain' => $td );
		}
		if ( get_template() !== get_stylesheet() ) {
			$p   = wp_get_theme( get_template() );
			$ptd = (string) $p->get( 'TextDomain' );
			if ( '' !== $ptd ) {
				$out[ 'theme:' . get_template() ] = array( 'label' => sprintf( /* translators: %s: theme name. */ __( 'Parent theme: %s', 'aspeedy-multilingual' ), $p->get( 'Name' ) ), 'dir' => get_template_directory(), 'domain' => $ptd );
			}
		}
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$path = WP_PLUGIN_DIR . '/' . $file;
			if ( ! is_readable( $path ) || false === strpos( $file, '/' ) ) {
				continue;
			}
			$d = get_plugin_data( $path, false, false );
			if ( ! empty( $d['TextDomain'] ) ) {
				$out[ 'plugin:' . dirname( $file ) ] = array( 'label' => sprintf( /* translators: %s: plugin name. */ __( 'Plugin: %s', 'aspeedy-multilingual' ), $d['Name'] ), 'dir' => WP_PLUGIN_DIR . '/' . dirname( $file ), 'domain' => $d['TextDomain'] );
			}
		}
		return $out;
	}

	private static function scan_dir( string $dir, string $domain ): array {
		$found = array();
		if ( ! is_dir( $dir ) ) {
			return $found;
		}
		$quote = "'((?:[^'\\\\]|\\\\.)*)'";
		$dom   = preg_quote( $domain, '/' );
		$res   = array(
			array( '/\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*' . $quote . '\s*,\s*\'' . $dom . '\'/', false ),
			array( '/\b(?:_x|esc_html_x|esc_attr_x)\(\s*' . $quote . '\s*,\s*' . $quote . '\s*,\s*\'' . $dom . '\'/', true ),
		);
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
				static function ( $f ) {
					return ! in_array( $f->getFilename(), array( 'node_modules', 'vendor', 'languages', '.git', 'tests' ), true );
				}
			)
		);
		$n = 0;
		foreach ( $it as $file ) {
			if ( 'php' !== $file->getExtension() || ++$n > 3000 ) {
				continue;
			}
			$src = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			foreach ( $res as $r ) {
				if ( preg_match_all( $r[0], $src, $m, PREG_SET_ORDER ) ) {
					foreach ( $m as $hit ) {
						$text = stripcslashes( $hit[1] );
						$ctx  = $r[1] ? stripcslashes( $hit[2] ) : '';
						if ( '' !== trim( $text ) ) {
							$found[ md5( $domain . "\x04" . $ctx . "\x04" . $text ) ] = array( 'domain' => $domain, 'ctx' => $ctx, 'text' => $text );
						}
					}
				}
			}
		}
		return $found;
	}

	public static function scan_action(): void {
		check_admin_referer( 'aspeedy_ml_scan' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$all    = self::sources();
		$chosen = isset( $_POST['sources'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['sources'] ) ) : array();
		$chosen = array_values( array_intersect( $chosen, array_keys( $all ) ) );
		update_option( self::SRC, $chosen, false );
		$index = array();
		foreach ( $chosen as $key ) {
			$index += self::scan_dir( $all[ $key ]['dir'], $all[ $key ]['domain'] );
		}
		update_option( self::INDEX, $index, false );
		wp_safe_redirect( admin_url( 'admin.php?page=aspeedy-ml&tab=strings&scanned=' . count( $index ) ) );
		exit;
	}

	/* ---------- Screen ---------- */

	public static function screen(): void {
		$langs   = Languages::all();
		$lang    = isset( $_GET['slang'] ) ? sanitize_key( wp_unslash( $_GET['slang'] ) ) : (string) array_key_first( $langs ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang    = isset( $langs[ $lang ] ) ? $lang : (string) array_key_first( $langs );
		$q       = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page    = isset( $_GET['spage'] ) ? max( 1, absint( $_GET['spage'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$index   = (array) get_option( self::INDEX, array() );
		$saved   = (array) ( ( (array) get_option( self::SAVED, array() ) )[ $lang ] ?? array() );
		$chosen  = (array) get_option( self::SRC, array() );
		$sources = self::sources();

		if ( isset( $_GET['scanned'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %d: number of strings. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( 'Scan finished: %d strings found.', 'aspeedy-multilingual' ), absint( $_GET['scanned'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		echo '<p>' . esc_html__( 'Translate the fixed texts of your theme and plugins, such as buttons and labels. Texts you typed in pages are translated on the page itself.', 'aspeedy-multilingual' ) . '</p>';

		echo '<h2>' . esc_html__( '1. Choose where to look', 'aspeedy-multilingual' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_scan' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_scan">';
		foreach ( $sources as $key => $s ) {
			echo '<label style="display:block"><input type="checkbox" name="sources[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $chosen, true ) || ( ! $chosen && 0 === strpos( $key, 'theme:' ) ), true, false ) . '> ' . esc_html( $s['label'] ) . ' <code>' . esc_html( $s['domain'] ) . '</code></label>';
		}
		submit_button( __( 'Scan for strings', 'aspeedy-multilingual' ), 'secondary' );
		echo '</form>';

		if ( ! $index ) {
			echo '<p>' . esc_html__( 'No strings yet. Scan first.', 'aspeedy-multilingual' ) . '</p>';
			return;
		}

		echo '<h2>' . esc_html__( '2. Translate', 'aspeedy-multilingual' ) . '</h2><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="aspeedy-ml"><input type="hidden" name="tab" value="strings"><label>' . esc_html__( 'Language', 'aspeedy-multilingual' ) . ' <select name="slang">';
		foreach ( $langs as $code => $l ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $lang, $code, false ) . '>' . esc_html( $l['name'] ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Search', 'aspeedy-multilingual' ) . ' <input type="search" name="q" value="' . esc_attr( $q ) . '"></label> ';
		submit_button( __( 'Filter', 'aspeedy-multilingual' ), 'secondary', '', false );
		echo '</form>';

		$rows = array_filter(
			$index,
			static function ( $s ) use ( $q ) {
				return '' === $q || false !== stripos( $s['text'], $q );
			}
		);
		$total = count( $rows );
		$done  = count( array_filter( array_intersect_key( $saved, $index ) ) );
		/* translators: 1: translated count, 2: total count. */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d strings translated in this language.', 'aspeedy-multilingual' ), $done, count( $index ) ) ) . '</p>';
		$per  = 40;
		$rows = array_slice( $rows, ( $page - 1 ) * $per, $per, true );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'aspeedy_ml_strings_save' );
		echo '<input type="hidden" name="action" value="aspeedy_ml_strings_save"><input type="hidden" name="slang" value="' . esc_attr( $lang ) . '"><input type="hidden" name="q" value="' . esc_attr( $q ) . '"><input type="hidden" name="spage" value="' . esc_attr( (string) $page ) . '">';
		echo '<table class="widefat striped"><thead><tr><th style="width:42%">' . esc_html__( 'Original text', 'aspeedy-multilingual' ) . '</th><th>' . esc_html__( 'Translation', 'aspeedy-multilingual' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $hash => $s ) {
			echo '<tr><td>' . esc_html( $s['text'] ) . '<br><small><code>' . esc_html( $s['domain'] ) . '</code>' . ( '' !== $s['ctx'] ? ' ' . esc_html( $s['ctx'] ) : '' ) . '</small><input type="hidden" name="h[]" value="' . esc_attr( $hash ) . '"></td><td><textarea class="large-text" rows="' . ( strlen( $s['text'] ) > 80 ? 3 : 1 ) . '" name="s[' . esc_attr( $hash ) . ']" aria-label="' . esc_attr__( 'Translation', 'aspeedy-multilingual' ) . '">' . esc_textarea( (string) ( $saved[ $hash ] ?? '' ) ) . '</textarea></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save translations', 'aspeedy-multilingual' ) );
		echo '</form>';

		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<p>';
			for ( $i = 1; $i <= $pages; $i++ ) {
				echo $i === $page ? '<strong>' . (int) $i . '</strong> ' : '<a href="' . esc_url( add_query_arg( array( 'page' => 'aspeedy-ml', 'tab' => 'strings', 'slang' => $lang, 'q' => $q, 'spage' => $i ), admin_url( 'admin.php' ) ) ) . '">' . (int) $i . '</a> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			}
			echo '</p>';
		}
	}

	public static function save_action(): void {
		check_admin_referer( 'aspeedy_ml_strings_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'aspeedy-multilingual' ), 403 );
		}
		$lang = isset( $_POST['slang'] ) ? sanitize_key( wp_unslash( $_POST['slang'] ) ) : '';
		if ( ! Languages::valid( $lang ) ) {
			wp_die( esc_html__( 'Unknown language.', 'aspeedy-multilingual' ) );
		}
		$index  = (array) get_option( self::INDEX, array() );
		$hashes = isset( $_POST['h'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['h'] ) ) : array();
		$in     = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$all    = (array) get_option( self::SAVED, array() );
		$mine   = (array) ( $all[ $lang ] ?? array() );
		foreach ( $hashes as $h ) {
			if ( ! isset( $index[ $h ] ) ) {
				continue;
			}
			$val = isset( $in[ $h ] ) ? trim( wp_kses( (string) $in[ $h ], array( 'a' => array( 'href' => true, 'title' => true ), 'strong' => array(), 'em' => array(), 'br' => array() ) ) ) : '';
			if ( '' === $val ) {
				unset( $mine[ $h ] );
			} else {
				$mine[ $h ] = $val;
			}
		}
		$all[ $lang ] = $mine;
		update_option( self::SAVED, $all, false );
		self::compile( $lang );
		$back = add_query_arg(
			array(
				'page'  => 'aspeedy-ml',
				'tab'   => 'strings',
				'slang' => $lang,
				'q'     => isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '',
				'spage' => isset( $_POST['spage'] ) ? absint( $_POST['spage'] ) : 1,
				'done'  => 1,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $back );
		exit;
	}
}
