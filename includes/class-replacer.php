<?php
/**
 * Title / description template variables (%%title%%, %%sitename%% ...).
 * Variables are resolved lazily so unused ones cost nothing.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Replacer {

	/**
	 * Supported variables (for the admin help text).
	 *
	 * @return array
	 */
	public static function help() {
		return array(
			'%%title%%'            => __( 'Post / page title', 'paksoft-seo' ),
			'%%sitename%%'         => __( 'Site title', 'paksoft-seo' ),
			'%%tagline%%'          => __( 'Site tagline', 'paksoft-seo' ),
			'%%sep%%'              => __( 'Separator', 'paksoft-seo' ),
			'%%excerpt%%'          => __( 'Excerpt (auto-generated if empty)', 'paksoft-seo' ),
			'%%category%%'         => __( 'Primary category', 'paksoft-seo' ),
			'%%term%%'             => __( 'Current term name', 'paksoft-seo' ),
			'%%term_description%%' => __( 'Term description', 'paksoft-seo' ),
			'%%author%%'           => __( 'Author display name', 'paksoft-seo' ),
			'%%date%%'             => __( 'Publish date', 'paksoft-seo' ),
			'%%modified%%'         => __( 'Last modified date', 'paksoft-seo' ),
			'%%archive_title%%'    => __( 'Archive title', 'paksoft-seo' ),
			'%%searchphrase%%'     => __( 'Search phrase', 'paksoft-seo' ),
			'%%page%%'             => __( '"Page X of Y" on paginated views', 'paksoft-seo' ),
			'%%currentyear%%'      => __( 'Current year', 'paksoft-seo' ),
			'%%currentmonth%%'     => __( 'Current month', 'paksoft-seo' ),
		);
	}

	/**
	 * Replace variables in a template.
	 *
	 * @param string $template Template string.
	 * @param mixed  $object   WP_Post|WP_Term|WP_User|null.
	 * @return string
	 */
	public static function replace( $template, $object = null ) {
		$template = (string) $template;
		if ( false === strpos( $template, '%%' ) ) {
			return trim( $template );
		}
		$resolvers = self::resolvers( $object );
		$memo      = array();
		$out       = preg_replace_callback(
			'/%%([a-z_]+)%%/',
			static function ( $m ) use ( $resolvers, &$memo ) {
				$name = $m[1];
				if ( ! isset( $memo[ $name ] ) ) {
					$memo[ $name ] = isset( $resolvers[ $name ] ) ? (string) call_user_func( $resolvers[ $name ] ) : '';
				}
				return $memo[ $name ];
			},
			$template
		);

		// Tidy: collapse whitespace, remove dangling / doubled separators.
		$sep = preg_quote( (string) Options::get( 'separator', '-' ), '/' );
		$out = preg_replace( '/\s+/u', ' ', $out );
		$out = preg_replace( '/(' . $sep . '\s*){2,}/u', Options::get( 'separator', '-' ) . ' ', $out );
		$out = preg_replace( '/^\s*' . $sep . '\s*|\s*' . $sep . '\s*$/u', '', $out );
		return trim( $out );
	}

	/**
	 * Lazy resolvers.
	 *
	 * @param mixed $object Context object.
	 * @return callable[]
	 */
	private static function resolvers( $object ) {
		$post = $object instanceof \WP_Post ? $object : null;
		$term = $object instanceof \WP_Term ? $object : null;
		$user = $object instanceof \WP_User ? $object : null;

		return array(
			'sitename'         => static function () {
				return wp_strip_all_tags( get_bloginfo( 'name' ), true );
			},
			'tagline'          => static function () {
				return wp_strip_all_tags( get_bloginfo( 'description' ), true );
			},
			'sep'              => static function () {
				return Options::get( 'separator', '-' );
			},
			'title'            => static function () use ( $post, $term ) {
				if ( $post ) {
					return wp_strip_all_tags( get_the_title( $post ), true );
				}
				return $term ? $term->name : '';
			},
			'excerpt'          => static function () use ( $post ) {
				return $post ? self::excerpt( $post ) : '';
			},
			'category'         => static function () use ( $post ) {
				if ( ! $post ) {
					return '';
				}
				$t = Breadcrumbs::primary_term( $post );
				return $t ? $t->name : '';
			},
			'term'             => static function () use ( $term ) {
				return $term ? $term->name : '';
			},
			'term_description' => static function () use ( $term ) {
				return $term ? wp_strip_all_tags( term_description( $term ), true ) : '';
			},
			'author'           => static function () use ( $post, $user ) {
				if ( $user ) {
					return $user->display_name;
				}
				return $post ? get_the_author_meta( 'display_name', $post->post_author ) : '';
			},
			'date'             => static function () use ( $post ) {
				return $post ? get_the_date( '', $post ) : '';
			},
			'modified'         => static function () use ( $post ) {
				return $post ? get_the_modified_date( '', $post ) : '';
			},
			'archive_title'    => static function () {
				return wp_strip_all_tags( get_the_archive_title(), true );
			},
			'searchphrase'     => static function () {
				return get_search_query( false );
			},
			'page'             => static function () {
				global $wp_query;
				$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
				$max   = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 0;
				if ( $paged < 2 ) {
					return '';
				}
				/* translators: 1: current page, 2: total pages */
				return $max ? sprintf( __( 'Page %1$d of %2$d', 'paksoft-seo' ), $paged, $max ) : sprintf( __( 'Page %d', 'paksoft-seo' ), $paged );
			},
			'currentyear'      => static function () {
				return wp_date( 'Y' );
			},
			'currentmonth'     => static function () {
				return wp_date( 'F' );
			},
		);
	}

	/**
	 * Cheap excerpt (no the_content filters).
	 *
	 * @param \WP_Post $post Post.
	 * @param int      $len  Characters.
	 * @return string
	 */
	public static function excerpt( $post, $len = 155 ) {
		$text = $post->post_excerpt ? $post->post_excerpt : $post->post_content;
		$text = excerpt_remove_blocks( $text );
		$text = strip_shortcodes( $text );
		$text = wp_strip_all_tags( $text, true );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text ) > $len ) {
			$text = mb_substr( $text, 0, $len );
			$text = preg_replace( '/\s+\S*$/u', '', $text ) . '…';
		}
		return $text;
	}
}
