<?php
/**
 * Alt text, title and caption of media in each language. One file, one media library item;
 * only the words change, so nothing is uploaded twice.
 *
 * @package ASpeedy_Multilingual
 */

namespace ASpeedy\Multilingual;

defined( 'ABSPATH' ) || exit;

final class Media {

	public const META = '_aspeedy_ml_media';

	public static function init(): void {
		if ( ! Settings::get( 'media', 1 ) ) {
			return;
		}
		add_filter( 'attachment_fields_to_edit', array( self::class, 'fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( self::class, 'save' ), 10, 2 );
		add_filter( 'wp_content_img_tag', array( self::class, 'content_image' ), 10, 3 );
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'image_attributes' ), 10, 2 );
		add_filter( 'wp_get_attachment_caption', array( self::class, 'caption' ), 10, 2 );
		add_filter( 'the_title', array( self::class, 'title' ), 10, 2 );
	}

	/* ---------- Admin ---------- */

	public static function fields( array $fields, \WP_Post $post ): array {
		$saved = (array) get_post_meta( $post->ID, self::META, true );
		$image = wp_attachment_is_image( $post );
		foreach ( Languages::all() as $code => $l ) {
			if ( Languages::default() === $code ) {
				continue;
			}
			$mine = (array) ( $saved[ $code ] ?? array() );
			$rows = array(
				/* translators: %s: language name. */
				'alt'     => __( 'Alt text (%s)', 'aspeedy-multilingual' ),
				/* translators: %s: language name. */
				'title'   => __( 'Title (%s)', 'aspeedy-multilingual' ),
				/* translators: %s: language name. */
				'caption' => __( 'Caption (%s)', 'aspeedy-multilingual' ),
			);
			if ( ! $image ) {
				unset( $rows['alt'] );
			}
			foreach ( $rows as $key => $label ) {
				$fields[ 'aml_' . $key . '_' . $code ] = array(
					'label' => sprintf( $label, $l['name'] ),
					'input' => 'text',
					'value' => (string) ( $mine[ $key ] ?? '' ),
				);
			}
		}
		return $fields;
	}

	/**
	 * Core has already checked the nonce and that the user may edit this item.
	 *
	 * @param array $post       Post data.
	 * @param array $attachment Submitted fields.
	 * @return array
	 */
	public static function save( array $post, array $attachment ): array {
		$id      = (int) ( $post['ID'] ?? 0 );
		$saved   = (array) get_post_meta( $id, self::META, true );
		$saved   = array_filter( $saved );
		$changed = false;
		foreach ( Languages::all() as $code => $l ) {
			foreach ( array( 'alt', 'title', 'caption' ) as $key ) {
				$field = 'aml_' . $key . '_' . $code;
				if ( ! isset( $attachment[ $field ] ) ) {
					continue;
				}
				$value   = sanitize_text_field( $attachment[ $field ] );
				$changed = true;
				if ( '' === $value ) {
					unset( $saved[ $code ][ $key ] );
				} else {
					$saved[ $code ][ $key ] = $value;
				}
			}
		}
		if ( $id && $changed ) {
			$saved = array_filter( $saved );
			if ( $saved ) {
				update_post_meta( $id, self::META, $saved );
			} else {
				delete_post_meta( $id, self::META );
			}
		}
		return $post;
	}

	/* ---------- Front end ---------- */

	/** The translated words of an attachment for this request, or an empty array. */
	private static function words( int $id ): array {
		if ( ! $id || is_admin() || wp_doing_ajax() || wp_is_serving_rest_request() || Languages::current() === Languages::default() ) {
			return array();
		}
		$saved = get_post_meta( $id, self::META, true );
		return is_array( $saved ) ? (array) ( $saved[ Languages::current() ] ?? array() ) : array();
	}

	/**
	 * Replace the alt text only where the page still carries the media library's own text.
	 * An alt text typed for one particular page stays as it is.
	 */
	private static function alt( int $id, string $current ): ?string {
		$words = self::words( $id );
		if ( empty( $words['alt'] ) ) {
			return null;
		}
		return trim( $current ) === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ? $words['alt'] : null;
	}

	public static function content_image( $html, $context, $attachment_id ) {
		if ( ! $attachment_id || ! self::words( (int) $attachment_id ) ) {
			return $html;
		}
		$tag = new \WP_HTML_Tag_Processor( (string) $html );
		if ( ! $tag->next_tag( 'img' ) ) {
			return $html;
		}
		$alt = self::alt( (int) $attachment_id, (string) $tag->get_attribute( 'alt' ) );
		if ( null === $alt ) {
			return $html;
		}
		$tag->set_attribute( 'alt', $alt );
		return $tag->get_updated_html();
	}

	public static function image_attributes( $attr, $attachment ) {
		$alt = self::alt( (int) $attachment->ID, (string) ( $attr['alt'] ?? '' ) );
		if ( null !== $alt ) {
			$attr['alt'] = $alt;
		}
		return $attr;
	}

	public static function caption( $caption, $id ) {
		$words = self::words( (int) $id );
		return empty( $words['caption'] ) ? $caption : $words['caption'];
	}

	public static function title( $title, $id = 0 ) {
		if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
			return $title;
		}
		$words = self::words( (int) $id );
		return empty( $words['title'] ) ? $title : esc_html( $words['title'] );
	}
}
