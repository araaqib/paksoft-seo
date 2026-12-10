<?php
/**
 * IndexNow: instant URL submission to Bing, Yandex, Seznam, Naver, Yep (shared via api.indexnow.org).
 * The key file is served virtually at /{key}.txt.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class IndexNow {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/**
	 * URLs queued during this request.
	 *
	 * @var string[]
	 */
	private static $queue = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve_key' ), 1 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 20, 3 );
		add_action( 'shutdown', array( __CLASS__, 'flush_queue' ) );
	}

	/**
	 * Rewrite for the key file.
	 */
	public static function add_rewrites() {
		add_rewrite_rule( '^([a-f0-9]{32})\.txt$', 'index.php?pkseo_indexnow=$matches[1]', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'pkseo_indexnow';
		return $vars;
	}

	/**
	 * API key.
	 *
	 * @return string
	 */
	public static function key() {
		return (string) Options::get( 'indexnow_key' );
	}

	/**
	 * Key file URL.
	 *
	 * @return string
	 */
	public static function key_url() {
		return home_url( '/' . self::key() . '.txt' );
	}

	/**
	 * Serve /{key}.txt.
	 *
	 * @param \WP $wp WP.
	 */
	public static function serve_key( $wp ) {
		if ( empty( $wp->query_vars['pkseo_indexnow'] ) ) {
			return;
		}
		$key = self::key();
		if ( $key && hash_equals( $key, (string) $wp->query_vars['pkseo_indexnow'] ) ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'Cache-Control: public, max-age=86400' );
			echo esc_html( $key );
			exit;
		}
	}

	/**
	 * Queue URL on publish / update / unpublish.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function on_status( $new, $old, $post ) {
		if ( ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( 'publish' !== $new && 'publish' !== $old ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) || Options::get( 'pt_noindex.' . $post->post_type ) ) {
			return;
		}
		if ( 'publish' === $new && Meta::post( $post->ID, 'noindex' ) ) {
			return;
		}
		// Throttle: one ping per post per 5 minutes (the block editor saves twice).
		$lock = 'pkseo_in_' . $post->ID;
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );
		self::queue( get_permalink( $post ) );
	}

	/**
	 * Add a URL to the queue.
	 *
	 * @param string $url URL.
	 */
	public static function queue( $url ) {
		if ( $url ) {
			self::$queue[] = $url;
		}
	}

	/**
	 * Send queued URLs (non-blocking).
	 */
	public static function flush_queue() {
		if ( ! self::$queue ) {
			return;
		}
		self::submit( array_values( array_unique( self::$queue ) ), false );
		self::$queue = array();
	}

	/**
	 * Submit URLs.
	 *
	 * @param string[] $urls     URLs (same host).
	 * @param bool     $blocking Wait for response.
	 * @return int|\WP_Error HTTP status.
	 */
	public static function submit( array $urls, $blocking = true ) {
		$key = self::key();
		if ( ! $key || ! $urls ) {
			return new \WP_Error( 'pkseo_indexnow', __( 'IndexNow key or URLs missing.', 'paksoft-seo' ) );
		}
		$res = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'  => $blocking ? 10 : 2,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'     => wp_json_encode(
					array(
						'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
						'key'         => $key,
						'keyLocation' => self::key_url(),
						'urlList'     => array_slice( $urls, 0, 10000 ),
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = $blocking ? (int) wp_remote_retrieve_response_code( $res ) : 202;
		update_option(
			'paksoft_seo_indexnow_last',
			array(
				'time'  => time(),
				'code'  => $code,
				'count' => count( $urls ),
				'url'   => $urls[0],
			),
			false
		);
		return $code;
	}
}
