<?php
/**
 * Image SEO: missing alt fallback (front end, no DB writes), optional AI alt text for
 * new uploads (background), and an "AI alt text" button in the media modal.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Images {

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'img_alt_fallback' ) ) {
			add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'attr' ), 20, 2 );
			add_filter( 'wp_content_img_tag', array( __CLASS__, 'content_img' ), 20, 3 );
		}
		if ( Options::get( 'ai_alt_auto' ) && AI::enabled() ) {
			add_action( 'add_attachment', array( __CLASS__, 'schedule' ) );
		}
		add_action( 'pkseo_ai_alt', array( __CLASS__, 'generate' ) );
		if ( is_admin() ) {
			add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'media_field' ), 10, 2 );
		}
	}

	/**
	 * Fallback alt text.
	 *
	 * @param int    $id    Attachment.
	 * @param string $title Optional parent title.
	 * @return string
	 */
	public static function fallback( $id, $title = '' ) {
		$img_title = $id ? get_the_title( $id ) : '';
		if ( ! $img_title && $id ) {
			$img_title = pathinfo( (string) get_attached_file( $id ), PATHINFO_FILENAME );
		}
		// Camera-style file names (IMG_1234, DSC0001, 2026-01-01…) are meaningless as alt text.
		if ( preg_match( '/^(img|dsc|dcim|pxl|screenshot|whatsapp|image)?[\s_\-]*[\d_\-\s]+$/i', (string) $img_title ) ) {
			$img_title = '';
		}
		$img_title = trim( preg_replace( '/[\-_]+/', ' ', (string) $img_title ) );
		$tpl       = (string) Options::get( 'img_alt_template', '%%image_title%%' );
		$alt       = strtr(
			$tpl,
			array(
				'%%image_title%%' => $img_title,
				'%%title%%'       => $title ? $title : (string) get_the_title(),
				'%%sitename%%'    => get_bloginfo( 'name' ),
			)
		);
		$alt = trim( preg_replace( '/\s+/', ' ', $alt ), " -|–" );
		return $alt ? $alt : ( $title ? $title : '' );
	}

	/**
	 * wp_get_attachment_image() attributes.
	 *
	 * @param array    $attr Attributes.
	 * @param \WP_Post $att  Attachment.
	 * @return array
	 */
	public static function attr( $attr, $att ) {
		if ( ! isset( $attr['alt'] ) || '' === trim( (string) $attr['alt'] ) ) {
			$attr['alt'] = self::fallback( $att->ID );
		}
		return $attr;
	}

	/**
	 * Images inside post content.
	 *
	 * @param string $tag     <img>.
	 * @param string $context Context.
	 * @param int    $id      Attachment ID (0 if unknown).
	 * @return string
	 */
	public static function content_img( $tag, $context, $id ) {
		if ( preg_match( '/\salt=("|\')\s*\1/i', $tag ) || ! preg_match( '/\salt=/i', $tag ) ) {
			$stored = $id ? trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) : '';
			$alt    = $stored ? $stored : self::fallback( $id, (string) get_the_title() );
			if ( '' === $alt ) {
				return $tag;
			}
			$tag = preg_replace( '/\salt=("|\')\s*\1/i', '', $tag );
			$tag = preg_replace( '/^<img\b/i', '<img alt="' . esc_attr( $alt ) . '"', $tag );
		}
		return $tag;
	}

	/**
	 * Queue AI alt for a new image.
	 *
	 * @param int $id Attachment.
	 */
	public static function schedule( $id ) {
		if ( wp_attachment_is_image( $id ) ) {
			wp_schedule_single_event( time() + 20, 'pkseo_ai_alt', array( (int) $id ) );
		}
	}

	/**
	 * Generate + save AI alt (only if still empty).
	 *
	 * @param int $id Attachment.
	 * @return string|\WP_Error
	 */
	public static function generate( $id ) {
		$id = (int) $id;
		if ( '' !== trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) {
			return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		$res = AI::run( 'alt', 0, array( 'attachment_id' => $id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$alt = sanitize_text_field( (string) ( $res['alt'] ?? '' ) );
		if ( $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', mb_substr( $alt, 0, 200 ) );
		}
		return $alt;
	}

	/**
	 * Button in the media modal / attachment edit screen.
	 *
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Attachment.
	 * @return array
	 */
	public static function media_field( $fields, $post ) {
		if ( ! wp_attachment_is_image( $post->ID ) || ! AI::enabled() || ! current_user_can( 'upload_files' ) ) {
			return $fields;
		}
		$fields['pkseo_ai_alt'] = array(
			'label' => 'Paksoft SEO',
			'input' => 'html',
			'html'  => '<button type="button" class="button button-small pkseo-ai-alt" data-id="' . (int) $post->ID . '">' . esc_html__( 'Write alt text with AI', 'paksoft-seo' ) . '</button><span class="pkseo-ai-alt-msg"></span>',
		);
		return $fields;
	}
}
