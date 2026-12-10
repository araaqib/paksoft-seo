<?php
/**
 * Resolves SEO data for the current request once and memoises it.
 * Used by Head, Schema and Breadcrumbs.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Context {

	/**
	 * Memo.
	 *
	 * @var array
	 */
	private static $data = array();

	/**
	 * Get a resolved value: title, description, canonical, noindex, nofollow, image, type, object.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		if ( ! array_key_exists( $key, self::$data ) ) {
			$method             = 'resolve_' . $key;
			self::$data[ $key ] = method_exists( __CLASS__, $method ) ? self::$method() : null;
		}
		return self::$data[ $key ];
	}

	/**
	 * Clear memo (tests).
	 */
	public static function reset() {
		self::$data = array();
	}

	/**
	 * Current queried object, with the static front/blog page resolved.
	 *
	 * @return mixed
	 */
	private static function resolve_object() {
		if ( is_home() && ! is_front_page() ) {
			$id = (int) get_option( 'page_for_posts' );
			return $id ? get_post( $id ) : null;
		}
		return get_queried_object();
	}

	/**
	 * Document title.
	 *
	 * @return string
	 */
	private static function resolve_title() {
		$obj = self::get( 'object' );

		if ( is_front_page() && ( is_home() || ! $obj instanceof \WP_Post ) ) {
			return Replacer::replace( Options::get( 'home_title' ) );
		}
		if ( $obj instanceof \WP_Post ) {
			$custom = Meta::post( $obj->ID, 'title' );
			if ( $custom ) {
				return Replacer::replace( $custom, $obj );
			}
			if ( is_front_page() ) {
				return Replacer::replace( Options::get( 'home_title' ) );
			}
			$tpl = Options::get( 'pt_title.' . $obj->post_type ) ?: '%%title%% %%page%% %%sep%% %%sitename%%';
			return Replacer::replace( $tpl, $obj );
		}
		if ( $obj instanceof \WP_Term ) {
			$custom = Meta::term( $obj->term_id, 'title' );
			$tpl    = $custom ?: ( Options::get( 'tax_title.' . $obj->taxonomy ) ?: '%%term%% %%page%% %%sep%% %%sitename%%' );
			return Replacer::replace( $tpl, $obj );
		}
		if ( is_author() && $obj instanceof \WP_User ) {
			return Replacer::replace( Options::get( 'author_title' ), $obj );
		}
		if ( is_search() ) {
			return Replacer::replace( Options::get( 'search_title' ) );
		}
		if ( is_404() ) {
			return Replacer::replace( Options::get( 'notfound_title' ) );
		}
		if ( is_post_type_archive() ) {
			$pt  = get_query_var( 'post_type' );
			$pt  = is_array( $pt ) ? reset( $pt ) : $pt;
			$tpl = Options::get( 'pt_title.archive_' . $pt ) ?: Options::get( 'archive_title' );
			return Replacer::replace( $tpl );
		}
		return Replacer::replace( Options::get( 'archive_title' ) );
	}

	/**
	 * Meta description.
	 *
	 * @return string
	 */
	private static function resolve_description() {
		$obj  = self::get( 'object' );
		$desc = '';

		if ( is_front_page() && ( is_home() || ! $obj instanceof \WP_Post ) ) {
			$desc = Replacer::replace( Options::get( 'home_desc' ) ?: '%%tagline%%' );
		} elseif ( $obj instanceof \WP_Post ) {
			$custom = Meta::post( $obj->ID, 'desc' );
			if ( ! $custom && is_front_page() ) {
				$custom = Options::get( 'home_desc' );
			}
			$tpl  = $custom ?: ( Options::get( 'pt_desc.' . $obj->post_type ) ?: '%%excerpt%%' );
			$desc = Replacer::replace( $tpl, $obj );
		} elseif ( $obj instanceof \WP_Term ) {
			$tpl  = Meta::term( $obj->term_id, 'desc' ) ?: ( Options::get( 'tax_desc.' . $obj->taxonomy ) ?: '%%term_description%%' );
			$desc = Replacer::replace( $tpl, $obj );
		} elseif ( is_author() && $obj instanceof \WP_User ) {
			$desc = wp_strip_all_tags( get_the_author_meta( 'description', $obj->ID ), true );
		}

		/**
		 * Filter the meta description.
		 */
		return (string) apply_filters( 'paksoft_seo_description', $desc, $obj );
	}

	/**
	 * Canonical URL.
	 *
	 * @return string
	 */
	private static function resolve_canonical() {
		if ( is_search() || is_404() ) {
			return '';
		}
		$obj   = self::get( 'object' );
		$paged = (int) get_query_var( 'paged' );
		$url   = '';

		if ( is_front_page() && is_home() ) {
			$url = home_url( '/' );
		} elseif ( $obj instanceof \WP_Post ) {
			$custom = Meta::post( $obj->ID, 'canonical' );
			if ( $custom ) {
				return $custom;
			}
			$url  = is_front_page() ? home_url( '/' ) : get_permalink( $obj );
			$page = (int) get_query_var( 'page' );
			if ( $page > 1 && is_singular() ) {
				$url = trailingslashit( $url ) . user_trailingslashit( (string) $page, 'single_paged' );
			}
		} elseif ( $obj instanceof \WP_Term ) {
			$custom = Meta::term( $obj->term_id, 'canonical' );
			if ( $custom ) {
				return $custom;
			}
			$link = get_term_link( $obj );
			$url  = is_wp_error( $link ) ? '' : $link;
		} elseif ( is_author() && $obj instanceof \WP_User ) {
			$url = get_author_posts_url( $obj->ID );
		} elseif ( is_post_type_archive() ) {
			$pt  = get_query_var( 'post_type' );
			$url = get_post_type_archive_link( is_array( $pt ) ? reset( $pt ) : $pt );
		} elseif ( is_date() ) {
			if ( is_day() ) {
				$url = get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) );
			} elseif ( is_month() ) {
				$url = get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) );
			} else {
				$url = get_year_link( get_query_var( 'year' ) );
			}
		}

		if ( $url && $paged > 1 && ! is_singular() ) {
			$url = get_pagenum_link( $paged, false );
		}

		return (string) apply_filters( 'paksoft_seo_canonical', $url, $obj );
	}

	/**
	 * Robots noindex flag.
	 *
	 * @return bool
	 */
	private static function resolve_noindex() {
		$obj     = self::get( 'object' );
		$noindex = false;

		if ( is_search() ) {
			$noindex = (bool) Options::get( 'noindex_search' );
		} elseif ( is_404() ) {
			$noindex = true;
		} elseif ( $obj instanceof \WP_Post && ! is_front_page() ) {
			$noindex = Meta::post( $obj->ID, 'noindex' ) || Options::get( 'pt_noindex.' . $obj->post_type ) || post_password_required( $obj );
		} elseif ( $obj instanceof \WP_Term ) {
			$noindex = Meta::term( $obj->term_id, 'noindex' )
				|| Options::get( 'tax_noindex.' . $obj->taxonomy )
				|| ( Options::get( 'noindex_empty_terms' ) && 0 === (int) $obj->count );
		} elseif ( is_author() ) {
			$noindex = (bool) Options::get( 'noindex_author' );
		} elseif ( is_date() ) {
			$noindex = (bool) Options::get( 'noindex_date' );
		}

		if ( ! $noindex && Options::get( 'noindex_paged' ) && (int) get_query_var( 'paged' ) > 1 ) {
			$noindex = true;
		}
		return (bool) apply_filters( 'paksoft_seo_noindex', $noindex, $obj );
	}

	/**
	 * Nofollow flag.
	 *
	 * @return bool
	 */
	private static function resolve_nofollow() {
		$obj = self::get( 'object' );
		return $obj instanceof \WP_Post && (bool) Meta::post( $obj->ID, 'nofollow' );
	}

	/**
	 * Social image: array(url, width, height, alt) or null.
	 *
	 * @return array|null
	 */
	private static function resolve_image() {
		$obj = self::get( 'object' );
		$url = '';
		$id  = 0;

		if ( $obj instanceof \WP_Post ) {
			$url = Meta::post( $obj->ID, 'og_image' );
			if ( ! $url && has_post_thumbnail( $obj ) ) {
				$id = (int) get_post_thumbnail_id( $obj );
			}
		} elseif ( $obj instanceof \WP_Term ) {
			$url = Meta::term( $obj->term_id, 'og_image' );
		}
		if ( ! $url && ! $id ) {
			$url = Options::get( 'og_default_image' );
		}
		if ( $url && ! $id ) {
			// attachment_url_to_postid() is an uncached query: memoise it in the object cache.
			$ck = 'img_' . md5( $url );
			$id = wp_cache_get( $ck, Cache::GROUP );
			if ( false === $id ) {
				$id = (int) attachment_url_to_postid( $url );
				wp_cache_set( $ck, $id, Cache::GROUP, DAY_IN_SECONDS );
			}
			$id = (int) $id;
		}
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				return array(
					'id'     => $id,
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
				);
			}
		}
		return $url ? array(
			'id'     => 0,
			'url'    => $url,
			'width'  => 0,
			'height' => 0,
			'alt'    => '',
		) : null;
	}
}
