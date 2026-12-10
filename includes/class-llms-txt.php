<?php
/**
 * /llms.txt – a Markdown summary of the site for AI assistants (llmstxt.org proposal).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Llms_Txt {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
	}

	/**
	 * Rewrite.
	 */
	public static function add_rewrites() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?pkseo_llms=1', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'pkseo_llms';
		return $vars;
	}

	/**
	 * Serve.
	 *
	 * @param \WP $wp WP.
	 */
	public static function serve( $wp ) {
		if ( empty( $wp->query_vars['pkseo_llms'] ) ) {
			return;
		}
		$body = Cache::get( 'llms', 'body' );
		if ( false === $body ) {
			$body = self::build();
			Cache::set( 'llms', 'body', $body );
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		Cache::http_headers( 0, $body, 3600, 3600 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text.
		exit;
	}

	/**
	 * Build Markdown.
	 *
	 * @return string
	 */
	private static function build() {
		$clean = static function ( $s ) {
			return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $s, true ) ) );
		};
		$out  = '# ' . $clean( get_bloginfo( 'name' ) ) . "\n\n";
		$desc = $clean( Options::get( 'home_desc' ) ? Replacer::replace( Options::get( 'home_desc' ) ) : get_bloginfo( 'description' ) );
		if ( $desc ) {
			$out .= '> ' . $desc . "\n\n";
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => 30,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'has_password'   => false,
			)
		);
		if ( $pages ) {
			$out .= "## Pages\n\n";
			foreach ( $pages as $p ) {
				if ( ! Meta::post( $p->ID, 'noindex' ) ) {
					$out .= '- [' . $clean( get_the_title( $p ) ) . '](' . get_permalink( $p ) . ')' . "\n";
				}
			}
			$out .= "\n";
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'posts_per_page' => 50,
				'has_password'   => false,
			)
		);
		if ( $posts ) {
			$out .= "## Latest articles\n\n";
			foreach ( $posts as $p ) {
				if ( ! Meta::post( $p->ID, 'noindex' ) ) {
					$out .= '- [' . $clean( get_the_title( $p ) ) . '](' . get_permalink( $p ) . '): ' . Replacer::excerpt( $p, 140 ) . "\n";
				}
			}
			$out .= "\n";
		}

		if ( Options::get( 'sitemap_enable' ) ) {
			$out .= "## Optional\n\n- [XML sitemap](" . Sitemaps::url( 'index' ) . ")\n";
		}
		return apply_filters( 'paksoft_seo_llms_txt', $out );
	}
}
