<?php
/**
 * Post / term meta registration (REST-exposed for headless & block editor).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Meta {

	/**
	 * Post meta keys => sanitize type.
	 */
	const POST_KEYS = array(
		'title'        => 'text',
		'desc'         => 'textarea',
		'focus_kw'     => 'text',
		'canonical'    => 'url',
		'noindex'      => 'bool',
		'nofollow'     => 'bool',
		'og_image'     => 'url',
		'schema'       => 'text',
		'primary_term' => 'int',
		'news_exclude' => 'bool',
		'takeaways'    => 'textarea',
		'faq'          => 'faq',
		'schema_data'  => 'json',
	);

	/**
	 * Term meta keys.
	 */
	const TERM_KEYS = array(
		'title'     => 'text',
		'desc'      => 'textarea',
		'canonical' => 'url',
		'noindex'   => 'bool',
		'og_image'  => 'url',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	/**
	 * Register meta for every public post type / taxonomy.
	 */
	public static function register() {
		foreach ( self::POST_KEYS as $key => $type ) {
			register_meta(
				'post',
				'_pkseo_' . $key,
				array(
					'type'              => self::rest_type( $type ),
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $v ) use ( $type ) {
						return Meta::sanitize( $v, $type );
					},
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
		foreach ( self::TERM_KEYS as $key => $type ) {
			register_meta(
				'term',
				'_pkseo_' . $key,
				array(
					'type'              => self::rest_type( $type ),
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $v ) use ( $type ) {
						return Meta::sanitize( $v, $type );
					},
					'auth_callback'     => static function () {
						return current_user_can( 'manage_categories' );
					},
				)
			);
		}
	}

	/**
	 * Map to REST schema type.
	 *
	 * @param string $type Internal type.
	 * @return string
	 */
	private static function rest_type( $type ) {
		if ( 'bool' === $type ) {
			return 'boolean';
		}
		return 'int' === $type ? 'integer' : 'string';
	}

	/**
	 * Sanitize a single meta value.
	 *
	 * @param mixed  $value Raw.
	 * @param string $type  Type.
	 * @return mixed
	 */
	public static function sanitize( $value, $type ) {
		switch ( $type ) {
			case 'bool':
				return (bool) $value;
			case 'int':
				return absint( $value );
			case 'url':
				return esc_url_raw( (string) $value );
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'faq':
				return self::sanitize_faq( $value );
			case 'json':
				$d = is_string( $value ) ? json_decode( $value, true ) : $value;
				if ( ! is_array( $d ) ) {
					return '';
				}
				$out = array();
				foreach ( array_slice( $d, 0, 40, true ) as $k => $v ) {
					if ( is_scalar( $v ) && '' !== (string) $v ) {
						$out[ sanitize_key( $k ) ] = sanitize_textarea_field( (string) $v );
					}
				}
				return $out ? (string) wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * FAQ: accepts a JSON string or a list of array( 'q' => …, 'a' => … ); returns JSON ('' when empty).
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_faq( $value ) {
		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}
		$allowed = array(
			'a'      => array( 'href' => array() ),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'p'      => array(),
		);
		$out     = array();
		foreach ( (array) $value as $row ) {
			$q = isset( $row['q'] ) ? sanitize_text_field( (string) $row['q'] ) : '';
			$a = isset( $row['a'] ) ? trim( wp_kses( (string) $row['a'], $allowed ) ) : '';
			if ( '' !== $q && '' !== $a ) {
				$out[] = array(
					'q' => $q,
					'a' => $a,
				);
			}
		}
		return $out ? (string) wp_json_encode( array_slice( $out, 0, 50 ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
	}

	/**
	 * Read post meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Key without prefix.
	 * @return mixed
	 */
	public static function post( $post_id, $key ) {
		return get_post_meta( $post_id, '_pkseo_' . $key, true );
	}

	/**
	 * Read term meta.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Key without prefix.
	 * @return mixed
	 */
	public static function term( $term_id, $key ) {
		return get_term_meta( $term_id, '_pkseo_' . $key, true );
	}
}
