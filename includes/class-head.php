<?php
/**
 * <head> output: title, description, robots, canonical, Open Graph, X/Twitter, verification.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Head {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'output' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'attachment_redirect' ), 1 );

		remove_action( 'wp_head', 'rel_canonical' );

		if ( Options::get( 'clean_head' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
	}

	/**
	 * Document title.
	 *
	 * @param string $title Existing.
	 * @return string
	 */
	public static function title( $title ) {
		if ( is_feed() || is_admin() ) {
			return $title;
		}
		$ours = Context::get( 'title' );
		return $ours ? esc_html( (string) apply_filters( 'paksoft_seo_title', $ours ) ) : $title;
	}

	/**
	 * Robots directives via core wp_robots API (no duplicate tags).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( ! get_option( 'blog_public' ) ) {
			return $robots;
		}
		if ( Context::get( 'noindex' ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		} else {
			unset( $robots['noindex'] ); // e.g. core's search noindex when the user allows indexing.
			$robots['index']  = true;
			$robots['follow'] = true;
			if ( Options::get( 'max_snippet' ) ) {
				$robots['max-snippet']       = '-1';
				$robots['max-video-preview'] = '-1';
			}
			$robots['max-image-preview'] = 'large';
		}
		if ( Context::get( 'nofollow' ) ) {
			unset( $robots['follow'] );
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Redirect attachment pages to the parent post (or file).
	 */
	public static function attachment_redirect() {
		if ( ! Options::get( 'attachment_redirect' ) || ! is_attachment() ) {
			return;
		}
		$post   = get_queried_object();
		$target = $post && $post->post_parent ? get_permalink( $post->post_parent ) : wp_get_attachment_url( $post ? $post->ID : 0 );
		if ( $target ) {
			wp_safe_redirect( $target, 301, 'Paksoft SEO' );
			exit;
		}
	}

	/**
	 * Print head tags.
	 */
	public static function output() {
		if ( is_feed() || is_robots() ) {
			return;
		}
		$tags = array();

		$desc = Context::get( 'description' );
		if ( $desc ) {
			$tags[] = sprintf( '<meta name="description" content="%s" />', esc_attr( $desc ) );
		}
		$canonical = Context::get( 'canonical' );
		if ( $canonical && ! Context::get( 'noindex' ) ) {
			$tags[] = sprintf( '<link rel="canonical" href="%s" />', esc_url( $canonical ) );
		}

		$tags = array_merge( $tags, self::social_tags(), self::verification_tags() );

		/**
		 * Filter the list of head tags (already-escaped HTML strings).
		 */
		$tags = apply_filters( 'paksoft_seo_head_tags', $tags );

		echo "\n<!-- Paksoft SEO " . esc_html( PKSEO_VERSION ) . " -->\n";
		echo implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo "<!-- /Paksoft SEO -->\n\n";
	}

	/**
	 * Open Graph + X (Twitter) cards.
	 *
	 * @return string[]
	 */
	private static function social_tags() {
		$out   = array();
		$og    = Options::get( 'og_enable' );
		$tw    = Options::get( 'twitter_enable' );
		$obj   = Context::get( 'object' );
		$title = Context::get( 'title' );
		$desc  = Context::get( 'description' );
		$url   = Context::get( 'canonical' );
		$img   = Context::get( 'image' );
		$is_article = $obj instanceof \WP_Post && is_singular() && ! is_front_page() && 'page' !== $obj->post_type;

		if ( $og ) {
			$prop = static function ( $p, $c ) use ( &$out ) {
				if ( '' !== (string) $c ) {
					$out[] = sprintf( '<meta property="%s" content="%s" />', esc_attr( $p ), esc_attr( $c ) );
				}
			};
			$prop( 'og:locale', get_locale() );
			$prop( 'og:type', $is_article ? 'article' : 'website' );
			$prop( 'og:title', $title );
			$prop( 'og:description', $desc );
			$prop( 'og:url', $url );
			$prop( 'og:site_name', get_bloginfo( 'name' ) );
			if ( $is_article ) {
				$prop( 'article:published_time', get_post_time( 'c', true, $obj ) );
				$prop( 'article:modified_time', get_post_modified_time( 'c', true, $obj ) );
				$term = Breadcrumbs::primary_term( $obj );
				if ( $term ) {
					$prop( 'article:section', $term->name );
				}
			}
			if ( $img ) {
				$prop( 'og:image', $img['url'] );
				if ( 0 === strpos( $img['url'], 'https://' ) ) {
					$prop( 'og:image:secure_url', $img['url'] );
				}
				if ( $img['width'] ) {
					$prop( 'og:image:width', $img['width'] );
					$prop( 'og:image:height', $img['height'] );
				}
				$prop( 'og:image:alt', $img['alt'] );
			}
			$prop( 'fb:app_id', Options::get( 'fb_app_id' ) );
		}

		if ( $tw ) {
			$name = static function ( $n, $c ) use ( &$out ) {
				if ( '' !== (string) $c ) {
					$out[] = sprintf( '<meta name="%s" content="%s" />', esc_attr( $n ), esc_attr( $c ) );
				}
			};
			$name( 'twitter:card', $img ? 'summary_large_image' : 'summary' );
			if ( ! $og ) { // X falls back to OG tags, so only duplicate when OG is off.
				$name( 'twitter:title', $title );
				$name( 'twitter:description', $desc );
				$name( 'twitter:image', $img ? $img['url'] : '' );
			}
			$site = ltrim( (string) Options::get( 'twitter_site' ), '@' );
			$name( 'twitter:site', $site ? '@' . $site : '' );
			if ( $is_article ) {
				$creator = ltrim( (string) get_the_author_meta( 'pkseo_twitter', $obj->post_author ), '@' );
				$name( 'twitter:creator', $creator ? '@' . $creator : '' );
			}
		}
		return $out;
	}

	/**
	 * Search engine verification tags.
	 *
	 * @return string[]
	 */
	private static function verification_tags() {
		if ( ! is_front_page() ) {
			return array();
		}
		$map = array(
			'verify_google'    => 'google-site-verification',
			'verify_bing'      => 'msvalidate.01',
			'verify_yandex'    => 'yandex-verification',
			'verify_baidu'     => 'baidu-site-verification',
			'verify_pinterest' => 'p:domain_verify',
			'verify_facebook'  => 'facebook-domain-verification',
		);
		$out = array();
		foreach ( $map as $opt => $name ) {
			$val = Options::get( $opt );
			if ( $val ) {
				$out[] = sprintf( '<meta name="%s" content="%s" />', esc_attr( $name ), esc_attr( $val ) );
			}
		}
		return $out;
	}
}
