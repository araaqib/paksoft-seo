<?php
/**
 * Cache invalidation after content changes:
 *  - bumps object-cache namespaces (Redis) for sitemaps / feeds / llms.txt
 *  - purges Cloudflare edge cache via API (optional)
 *  - purges Nginx fastcgi/proxy cache via Nginx Helper when present
 *  - fires `paksoft_seo_purge_urls` so any cache plugin can hook in
 * Work is collected during the request and executed once on shutdown.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Purger {

	/**
	 * URLs to purge.
	 *
	 * @var string[]
	 */
	private static $urls = array();

	/**
	 * Whether caches need flushing.
	 *
	 * @var bool
	 */
	private static $dirty = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_post' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'mark' ) );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'mark' ) );
		}
		add_action( 'profile_update', array( __CLASS__, 'mark' ) );
		add_action( 'update_option_' . Options::KEY, array( __CLASS__, 'mark' ) );
		add_action( 'shutdown', array( __CLASS__, 'run' ), 5 );
		add_action( 'paksoft_seo_daily', array( __CLASS__, 'daily' ) );
	}

	/**
	 * Post status changes.
	 *
	 * @param string   $new  New.
	 * @param string   $old  Old.
	 * @param \WP_Post $post Post.
	 */
	public static function on_post( $new, $old, $post ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ( 'publish' !== $new && 'publish' !== $old ) ) {
			return;
		}
		self::$dirty = true;
		if ( Options::get( 'sitemap_enable' ) ) {
			self::$urls = array_merge( self::$urls, Sitemaps::purge_urls( $post->post_type ) );
		}
		if ( Options::get( 'news_feed_enable' ) ) {
			self::$urls[] = News_Feed::url();
		}
		self::$urls[] = home_url( '/' );
		if ( 'publish' === $new ) {
			self::$urls[] = get_permalink( $post );
		}
	}

	/**
	 * Generic invalidation.
	 */
	public static function mark() {
		self::$dirty = true;
	}

	/**
	 * Execute on shutdown.
	 */
	public static function run() {
		if ( ! self::$dirty ) {
			return;
		}
		Cache::flush( 'sitemap' );
		Cache::flush( 'feed' );
		Cache::flush( 'llms' );

		$urls = array_values( array_unique( array_filter( self::$urls ) ) );
		if ( $urls ) {
			self::purge( $urls );
		}
		self::$dirty = false;
		self::$urls  = array();
	}

	/**
	 * Purge URLs from edge / server caches.
	 *
	 * @param string[] $urls URLs.
	 */
	public static function purge( array $urls ) {
		/**
		 * Let any page cache (WP Rocket, LiteSpeed, Varnish ...) purge these URLs.
		 */
		do_action( 'paksoft_seo_purge_urls', $urls );

		// Nginx Helper (fastcgi_cache_purge / Redis full-page cache).
		if ( Options::get( 'nginx_purge' ) && isset( $GLOBALS['nginx_purger'] ) && is_object( $GLOBALS['nginx_purger'] ) && method_exists( $GLOBALS['nginx_purger'], 'purge_url' ) ) {
			foreach ( $urls as $url ) {
				$GLOBALS['nginx_purger']->purge_url( $url );
			}
		}

		if ( Options::get( 'cf_enable' ) ) {
			self::cloudflare( $urls );
		}
	}

	/**
	 * Cloudflare purge by URL (chunks of 30).
	 *
	 * @param string[] $urls     URLs.
	 * @param bool     $blocking Wait for response.
	 * @return true|\WP_Error
	 */
	public static function cloudflare( array $urls, $blocking = false ) {
		$zone  = preg_replace( '/[^a-f0-9]/', '', (string) Options::get( 'cf_zone_id' ) );
		$token = (string) Options::get( 'cf_api_token' );
		if ( ! $zone || ! $token ) {
			return new \WP_Error( 'pkseo_cf', __( 'Cloudflare Zone ID or API token missing.', 'paksoft-seo' ) );
		}
		foreach ( array_chunk( $urls, 30 ) as $chunk ) {
			$res = wp_remote_post(
				'https://api.cloudflare.com/client/v4/zones/' . $zone . '/purge_cache',
				array(
					'timeout'  => $blocking ? 10 : 2,
					'blocking' => $blocking,
					'headers'  => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
					),
					'body'     => wp_json_encode( array( 'files' => array_values( $chunk ) ) ),
				)
			);
			if ( $blocking ) {
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$body = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( empty( $body['success'] ) ) {
					$msg = isset( $body['errors'][0]['message'] ) ? $body['errors'][0]['message'] : __( 'Unknown Cloudflare error.', 'paksoft-seo' );
					return new \WP_Error( 'pkseo_cf', $msg );
				}
			}
		}
		return true;
	}

	/**
	 * Daily: refresh the news sitemap at the edge (articles age out after 48h).
	 */
	public static function daily() {
		Cache::flush( 'sitemap' );
		if ( Options::get( 'news_sitemap_enable' ) && Options::get( 'sitemap_enable' ) ) {
			self::purge( array( Sitemaps::url( 'news' ) ) );
		}
		Redirects::prune_404();
	}
}
