<?php
/**
 * Full-content News RSS feed for aggregators (Microsoft Start/MSN, Flipboard, SmartNews,
 * NewsBreak, Feedly, Inoreader, Google News Publisher Center sections ...).
 *
 * URL: /feed/news/  (or ?feed=news)
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class News_Feed {

	const SLUG = 'news';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_head', array( __CLASS__, 'discovery_link' ), 3 );
	}

	/**
	 * Register feed.
	 */
	public static function register() {
		add_feed( self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Feed URL.
	 *
	 * @return string
	 */
	public static function url() {
		return get_feed_link( self::SLUG );
	}

	/**
	 * <link rel="alternate"> for feed discovery.
	 */
	public static function discovery_link() {
		printf(
			'<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
			esc_attr( get_bloginfo( 'name' ) . ' – News' ),
			esc_url( self::url() )
		);
	}

	/**
	 * Output RSS 2.0 with media + full content.
	 */
	public static function render() {
		$body = Cache::get( 'feed', 'news' );
		if ( false === $body ) {
			$body = self::build();
			Cache::set( 'feed', 'news', $body, 300 );
		}
		header( 'Content-Type: application/rss+xml; charset=UTF-8' );
		Cache::http_headers( 0, $body, 300, 300 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * CDATA-safe wrapper.
	 *
	 * @param string $s Content.
	 * @return string
	 */
	private static function cdata( $s ) {
		return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', (string) $s ) . ']]>';
	}

	/**
	 * Build the feed.
	 *
	 * @return string
	 */
	private static function build() {
		$limit = max( 10, min( 200, (int) Options::get( 'news_feed_items', 50 ) ) );
		$q     = new \WP_Query( Sitemaps::news_query_args( $limit, false ) );
		update_post_thumbnail_cache( $q );

		$x   = static function ( $s ) {
			return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		};
		$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$out .= '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:media="http://search.yahoo.com/mrss/" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n<channel>\n";
		$out .= '<title>' . $x( get_bloginfo( 'name' ) ) . "</title>\n";
		$out .= '<link>' . $x( home_url( '/' ) ) . "</link>\n";
		$out .= '<atom:link href="' . $x( self::url() ) . '" rel="self" type="application/rss+xml" />' . "\n";
		$out .= '<description>' . $x( get_bloginfo( 'description' ) ) . "</description>\n";
		$out .= '<language>' . $x( get_bloginfo( 'language' ) ) . "</language>\n";
		$out .= '<lastBuildDate>' . gmdate( DATE_RSS ) . "</lastBuildDate>\n";
		$out .= "<ttl>5</ttl>\n";
		$logo = Options::get( 'kg_logo' ) ?: get_site_icon_url( 512 );
		if ( $logo ) {
			$out .= '<image><url>' . $x( $logo ) . '</url><title>' . $x( get_bloginfo( 'name' ) ) . '</title><link>' . $x( home_url( '/' ) ) . "</link></image>\n";
		}

		global $post;
		$saved = $post;
		foreach ( $q->posts as $item ) {
			if ( Meta::post( $item->ID, 'noindex' ) || Meta::post( $item->ID, 'news_exclude' ) ) {
				continue;
			}
			$post = $item; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $item );
			$content = apply_filters( 'the_content', get_the_content( null, false, $item ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$link    = get_permalink( $item );
			$out    .= "<item>\n";
			$out    .= '<title>' . $x( wp_strip_all_tags( get_the_title( $item ), true ) ) . "</title>\n";
			$out    .= '<link>' . $x( $link ) . "</link>\n";
			$out    .= '<guid isPermaLink="false">' . $x( get_the_guid( $item ) ) . "</guid>\n";
			$out    .= '<pubDate>' . $x( get_post_time( DATE_RSS, true, $item ) ) . "</pubDate>\n";
			$out    .= '<dc:creator>' . self::cdata( get_the_author_meta( 'display_name', $item->post_author ) ) . "</dc:creator>\n";
			foreach ( (array) get_the_category( $item->ID ) as $cat ) {
				$out .= '<category>' . self::cdata( $cat->name ) . "</category>\n";
			}
			$out .= '<description>' . self::cdata( Replacer::excerpt( $item, 300 ) ) . "</description>\n";
			$out .= '<content:encoded>' . self::cdata( $content ) . "</content:encoded>\n";
			if ( has_post_thumbnail( $item ) ) {
				$tid = get_post_thumbnail_id( $item );
				$src = wp_get_attachment_image_src( $tid, 'full' );
				if ( $src ) {
					$mime = get_post_mime_type( $tid ) ?: 'image/jpeg';
					$out .= '<media:content url="' . $x( $src[0] ) . '" medium="image" type="' . $x( $mime ) . '" width="' . (int) $src[1] . '" height="' . (int) $src[2] . '">';
					$cap  = wp_get_attachment_caption( $tid );
					if ( $cap ) {
						$out .= '<media:description>' . self::cdata( $cap ) . '</media:description>';
					}
					$out .= "</media:content>\n";
					$out .= '<enclosure url="' . $x( $src[0] ) . '" type="' . $x( $mime ) . '" length="0" />' . "\n";
				}
			}
			$out .= "</item>\n";
		}
		$post = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_reset_postdata();

		return $out . "</channel>\n</rss>";
	}
}
