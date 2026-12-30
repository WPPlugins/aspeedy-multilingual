<?php
/**
 * The SEO box in the editor. Every language version of a page has its own SEO fields.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class SeoPanel {

	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	public static function boxes(): void {
		if ( ! SeoOutput::active() ) {
			return;
		}
		foreach ( Settings::post_types() as $type ) {
			if ( 'wp_navigation' !== $type ) {
				add_meta_box( 'aspeedy-ml-seo', __( 'SEO for this language', 'aspeedy-multilingual' ), array( self::class, 'box' ), $type, 'normal', 'default' );
			}
		}
	}

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! SeoOutput::active() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'aspeedy-ml-picker', ASPEEDY_ML_URL . 'assets/media-picker.js', array( 'jquery' ), ASPEEDY_ML_VERSION, true );
	}

	public static function box( \WP_Post $post ): void {
		wp_nonce_field( 'aspeedy_ml_seo', 'aspeedy_ml_seo_nonce' );
		$f    = SeoOutput::fields( $post->ID );
		$lang = Translations::row( $post->ID ) ? Translations::lang_of( $post->ID ) : Languages::default();
		$name = Languages::all()[ $lang ]['name'] ?? $lang;
		/* translators: %s: language name. */
		echo '<p class="description">' . esc_html( sprintf( __( 'These fields are for the %s version of this page. Each translation has its own.', 'aspeedy-multilingual' ), $name ) ) . '</p><table class="form-table" role="presentation">';
		$row = static function ( string $key, string $label, string $hint, bool $area = false ) use ( $f ) {
			echo '<tr><th scope="row"><label for="aml-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( $area ) {
				echo '<textarea class="large-text" rows="3" id="aml-' . esc_attr( $key ) . '" name="aspeedy_ml_seo[' . esc_attr( $key ) . ']">' . esc_textarea( (string) $f[ $key ] ) . '</textarea>';
			} else {
				echo '<input type="' . ( 'canonical' === $key ? 'url' : 'text' ) . '" class="large-text" id="aml-' . esc_attr( $key ) . '" name="aspeedy_ml_seo[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $f[ $key ] ) . '">';
			}
			echo '<p class="description">' . esc_html( $hint ) . '</p></td></tr>';
		};
		$row( 'title', __( 'SEO title', 'aspeedy-multilingual' ), __( 'Shown in search results. Up to about 60 characters. Empty: the normal page title.', 'aspeedy-multilingual' ) );
		$row( 'description', __( 'Meta description', 'aspeedy-multilingual' ), __( 'Up to about 155 characters. Empty: taken from the excerpt or the start of the page.', 'aspeedy-multilingual' ), true );
		$row( 'canonical', __( 'Canonical address (optional)', 'aspeedy-multilingual' ), __( 'Leave empty. The page already points to itself in its own language.', 'aspeedy-multilingual' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Search engines', 'aspeedy-multilingual' ) . '</th><td><label><input type="checkbox" name="aspeedy_ml_seo[noindex]" value="1"' . checked( (bool) $f['noindex'], true, false ) . '> ' . esc_html__( 'Do not show this page in search results (noindex)', 'aspeedy-multilingual' ) . '</label><br><label><input type="checkbox" name="aspeedy_ml_seo[nofollow]" value="1"' . checked( (bool) $f['nofollow'], true, false ) . '> ' . esc_html__( 'Do not follow links on this page (nofollow)', 'aspeedy-multilingual' ) . '</label></td></tr>';
		$row( 'og_title', __( 'Social title (optional)', 'aspeedy-multilingual' ), __( 'Used when the page is shared. Empty: the SEO title.', 'aspeedy-multilingual' ) );
		$row( 'og_description', __( 'Social description (optional)', 'aspeedy-multilingual' ), __( 'Empty: the meta description.', 'aspeedy-multilingual' ), true );
		$img = (int) $f['og_image'];
		echo '<tr><th scope="row">' . esc_html__( 'Social image (optional)', 'aspeedy-multilingual' ) . '</th><td><input type="hidden" id="aml-og-image" name="aspeedy_ml_seo[og_image]" value="' . esc_attr( (string) $img ) . '"><div id="aml-og-image-preview">' . ( $img ? wp_get_attachment_image( $img, 'medium' ) : '' ) . '</div><button type="button" class="button aspeedy-pick" data-target="#aml-og-image" data-preview="#aml-og-image-preview">' . esc_html__( 'Choose image', 'aspeedy-multilingual' ) . '</button> <button type="button" class="button-link aspeedy-pick-clear" data-target="#aml-og-image" data-preview="#aml-og-image-preview">' . esc_html__( 'Remove', 'aspeedy-multilingual' ) . '</button><p class="description">' . esc_html__( 'Empty: the featured image.', 'aspeedy-multilingual' ) . '</p></td></tr></table>';
	}

	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST['aspeedy_ml_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aspeedy_ml_seo_nonce'] ) ), 'aspeedy_ml_seo' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$in  = isset( $_POST['aspeedy_ml_seo'] ) && is_array( $_POST['aspeedy_ml_seo'] ) ? wp_unslash( $_POST['aspeedy_ml_seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
		$out = array(
			'title'          => sanitize_text_field( $in['title'] ?? '' ),
			'description'    => sanitize_textarea_field( $in['description'] ?? '' ),
			'canonical'      => esc_url_raw( $in['canonical'] ?? '' ),
			'noindex'        => empty( $in['noindex'] ) ? 0 : 1,
			'nofollow'       => empty( $in['nofollow'] ) ? 0 : 1,
			'og_title'       => sanitize_text_field( $in['og_title'] ?? '' ),
			'og_description' => sanitize_textarea_field( $in['og_description'] ?? '' ),
			'og_image'       => absint( $in['og_image'] ?? 0 ),
		);
		update_post_meta( $post_id, SeoOutput::META, $out );
		// A separate flag so sitemap queries can skip noindex pages with a plain meta query.
		if ( $out['noindex'] ) {
			update_post_meta( $post_id, '_aspeedy_ml_noindex', 1 );
		} else {
			delete_post_meta( $post_id, '_aspeedy_ml_noindex' );
		}
	}
}
