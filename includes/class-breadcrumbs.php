<?php
/**
 * Breadcrumb trail: shortcode [paksoft_breadcrumbs], template tag paksoft_breadcrumbs(),
 * and data source for BreadcrumbList schema.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Breadcrumbs {

	/**
	 * Memo.
	 *
	 * @var array|null
	 */
	private static $items = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'paksoft_breadcrumbs', array( __CLASS__, 'render' ) );
	}

	/**
	 * Primary term for a post (user-chosen, else first hierarchical term).
	 *
	 * @param \WP_Post $post Post.
	 * @return \WP_Term|null
	 */
	public static function primary_term( $post ) {
		$tax = self::main_taxonomy( $post->post_type );
		if ( ! $tax ) {
			return null;
		}
		$primary = (int) Meta::post( $post->ID, 'primary_term' );
		if ( $primary ) {
			$t = get_term( $primary, $tax );
			if ( $t instanceof \WP_Term ) {
				return $t;
			}
		}
		$terms = get_the_terms( $post, $tax );
		return ( $terms && ! is_wp_error( $terms ) ) ? reset( $terms ) : null;
	}

	/**
	 * First public hierarchical taxonomy of a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function main_taxonomy( $post_type ) {
		if ( 'post' === $post_type ) {
			return 'category';
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( $tax->hierarchical && $tax->public ) {
				return $tax->name;
			}
		}
		return '';
	}

	/**
	 * Build trail items: list of array( name, url ).
	 *
	 * @return array
	 */
	public static function items() {
		if ( null !== self::$items ) {
			return self::$items;
		}
		$items   = array();
		$items[] = array( Options::get( 'bc_home', 'Home' ), home_url( '/' ) );
		$obj     = Context::get( 'object' );

		if ( is_front_page() ) {
			self::$items = $items;
			return $items;
		}

		if ( $obj instanceof \WP_Post ) {
			if ( 'page' === $obj->post_type || is_post_type_hierarchical( $obj->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $obj ) ) as $ancestor ) {
					$items[] = array( get_the_title( $ancestor ), get_permalink( $ancestor ) );
				}
			} else {
				$pto = get_post_type_object( $obj->post_type );
				if ( 'post' !== $obj->post_type && $pto && $pto->has_archive ) {
					$items[] = array( $pto->labels->name, get_post_type_archive_link( $obj->post_type ) );
				} elseif ( 'post' === $obj->post_type && 'page' === get_option( 'show_on_front' ) && get_option( 'page_for_posts' ) ) {
					$blog    = (int) get_option( 'page_for_posts' );
					$items[] = array( get_the_title( $blog ), get_permalink( $blog ) );
				}
				$term = self::primary_term( $obj );
				if ( $term ) {
					$items = array_merge( $items, self::term_chain( $term ) );
				}
			}
			$items[] = array( wp_strip_all_tags( get_the_title( $obj ), true ), get_permalink( $obj ) );
		} elseif ( $obj instanceof \WP_Term ) {
			$items = array_merge( $items, self::term_chain( $obj ) );
		} elseif ( is_post_type_archive() ) {
			$items[] = array( post_type_archive_title( '', false ), '' );
		} elseif ( is_author() && $obj instanceof \WP_User ) {
			$items[] = array( $obj->display_name, get_author_posts_url( $obj->ID ) );
		} elseif ( is_search() ) {
			/* translators: %s: search term */
			$items[] = array( sprintf( __( 'Search results for "%s"', 'paksoft-seo' ), get_search_query( false ) ), '' );
		} elseif ( is_404() ) {
			$items[] = array( __( 'Page not found', 'paksoft-seo' ), '' );
		} elseif ( is_date() ) {
			$items[] = array( wp_strip_all_tags( get_the_archive_title(), true ), '' );
		}

		self::$items = apply_filters( 'paksoft_seo_breadcrumbs', $items, $obj );
		return self::$items;
	}

	/**
	 * Term + ancestors.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	private static function term_chain( $term ) {
		$chain = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc_id ) {
			$anc = get_term( $anc_id, $term->taxonomy );
			if ( $anc instanceof \WP_Term ) {
				$link    = get_term_link( $anc );
				$chain[] = array( $anc->name, is_wp_error( $link ) ? '' : $link );
			}
		}
		$link    = get_term_link( $term );
		$chain[] = array( $term->name, is_wp_error( $link ) ? '' : $link );
		return $chain;
	}

	/**
	 * Render HTML.
	 *
	 * @return string
	 */
	public static function render() {
		if ( ! Options::get( 'bc_enable' ) ) {
			return '';
		}
		$items = self::items();
		$last  = count( $items ) - 1;
		$sep   = '<span class="pkseo-bc-sep" aria-hidden="true"> ' . esc_html( Options::get( 'bc_sep', '»' ) ) . ' </span>';
		$parts = array();
		foreach ( $items as $i => $item ) {
			if ( $i === $last || empty( $item[1] ) ) {
				$parts[] = '<li aria-current="page">' . esc_html( $item[0] ) . '</li>';
			} else {
				$parts[] = '<li><a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a>' . $sep . '</li>';
			}
		}
		return '<nav class="pkseo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'paksoft-seo' ) . '"><ol style="list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap">' . implode( '', $parts ) . '</ol></nav>';
	}
}
