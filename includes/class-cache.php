<?php
/**
 * Cache layer: uses the persistent object cache (Redis / Memcached) when present,
 * falls back to transients. Namespaces are invalidated in O(1) via version keys.
 * Also emits CDN-friendly HTTP caching headers (Nginx fastcgi_cache, Cloudflare).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Cache {

	const GROUP = 'paksoft_seo';

	/**
	 * Per-request memo of namespace versions.
	 *
	 * @var array
	 */
	private static $versions = array();

	/**
	 * Current version for a namespace.
	 *
	 * @param string $ns Namespace.
	 * @return int
	 */
	private static function version( $ns ) {
		if ( ! isset( self::$versions[ $ns ] ) ) {
			$all                   = get_option( 'paksoft_seo_cache_v', array() );
			self::$versions[ $ns ] = isset( $all[ $ns ] ) ? (int) $all[ $ns ] : 1;
		}
		return self::$versions[ $ns ];
	}

	/**
	 * Build a versioned key.
	 *
	 * @param string $ns  Namespace.
	 * @param string $key Key.
	 * @return string
	 */
	private static function key( $ns, $key ) {
		return $ns . ':' . self::version( $ns ) . ':' . $key;
	}

	/**
	 * Read.
	 *
	 * @param string $ns  Namespace.
	 * @param string $key Key.
	 * @return mixed|false
	 */
	public static function get( $ns, $key ) {
		$k     = self::key( $ns, $key );
		$found = false;
		$value = wp_cache_get( $k, self::GROUP, false, $found );
		if ( $found ) {
			return $value;
		}
		if ( ! wp_using_ext_object_cache() ) {
			return get_transient( 'pkseo_' . md5( $k ) );
		}
		return false;
	}

	/**
	 * Write.
	 *
	 * @param string $ns    Namespace.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Seconds.
	 */
	public static function set( $ns, $key, $value, $ttl = 0 ) {
		$ttl = $ttl ? (int) $ttl : (int) Options::get( 'cache_ttl', 3600 );
		$k   = self::key( $ns, $key );
		wp_cache_set( $k, $value, self::GROUP, $ttl );
		if ( ! wp_using_ext_object_cache() ) {
			set_transient( 'pkseo_' . md5( $k ), $value, $ttl );
		}
	}

	/**
	 * Invalidate a whole namespace by bumping its version.
	 * Old entries simply expire (Redis TTL / transient expiry).
	 *
	 * @param string $ns Namespace.
	 */
	public static function flush( $ns ) {
		$all        = get_option( 'paksoft_seo_cache_v', array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $ns ] = ( isset( $all[ $ns ] ) ? (int) $all[ $ns ] : 1 ) + 1;
		update_option( 'paksoft_seo_cache_v', $all, true );
		self::$versions[ $ns ] = $all[ $ns ];
	}

	/**
	 * Flush every namespace.
	 */
	public static function flush_all() {
		foreach ( array( 'sitemap', 'redirect', 'feed', 'llms' ) as $ns ) {
			self::flush( $ns );
		}
	}

	/**
	 * Send HTTP caching headers and short-circuit with 304 when possible.
	 *
	 * @param int    $last_modified Unix timestamp of newest content.
	 * @param string $body          Response body (used for ETag).
	 * @param int    $max_age       Browser max-age.
	 * @param int    $s_maxage      Shared cache (Nginx / Cloudflare) max-age.
	 */
	public static function http_headers( $last_modified, $body, $max_age = 300, $s_maxage = 3600 ) {
		if ( headers_sent() || ! Options::get( 'http_cache' ) ) {
			return;
		}
		$etag = '"' . md5( $body ) . '"';
		header( sprintf( 'Cache-Control: public, max-age=%d, s-maxage=%d, stale-while-revalidate=60, stale-if-error=86400', $max_age, $s_maxage ) );
		header( 'ETag: ' . $etag );
		if ( $last_modified ) {
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) $last_modified ) . ' GMT' );
		}
		header( 'Vary: Accept-Encoding' );

		$inm = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( $inm && $inm === $etag ) {
			status_header( 304 );
			exit;
		}
	}
}
