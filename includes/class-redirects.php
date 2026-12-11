<?php
/**
 * Redirect manager (301/302/307/308/410/451, exact + regex) and 404 monitor.
 * Exact matches are O(1) lookups cached in the object cache; regex rules only run on 404s.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Redirects {

	const CODES = array( 301, 302, 307, 308, 410, 451 );

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'redirects_enable' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		}
		if ( Options::get( 'log_404' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'log_404' ), 99 );
		}
	}

	/**
	 * Table names.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'pkseo_redirects';
	}

	/**
	 * 404 table.
	 *
	 * @return string
	 */
	public static function table_404() {
		global $wpdb;
		return $wpdb->prefix . 'pkseo_404';
	}

	/**
	 * Normalise a path: leading slash, no trailing slash, decoded, lowercase, no query.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function normalize( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		// Strip a WordPress sub-directory install prefix.
		$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( $home && '/' !== $home && 0 === stripos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = '/' . trim( rawurldecode( $path ), '/' );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path );
	}

	/**
	 * Current request path.
	 *
	 * @return string
	 */
	private static function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return self::normalize( $uri );
	}

	/**
	 * Redirect if a rule matches.
	 */
	public static function maybe_redirect() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		global $wpdb;
		$path  = self::request_path();
		$table = self::table();
		// Per-URL caching only with a persistent object cache (Redis/Memcached);
		// without one, the indexed lookup is cheaper than a transient per URL.
		$ext  = wp_using_ext_object_cache();
		$rule = $ext ? Cache::get( 'redirect', md5( $path ) ) : false;

		if ( false === $rule ) {
			$row  = $wpdb->get_row( $wpdb->prepare( "SELECT id, target, code FROM {$table} WHERE source = %s AND is_regex = 0 LIMIT 1", $path ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$rule = $row ? $row : 0;
			if ( $ext ) {
				Cache::set( 'redirect', md5( $path ), $rule, DAY_IN_SECONDS );
			}
		}

		if ( ! $rule && is_404() ) {
			$rule = self::match_regex( $path );
		}
		if ( ! $rule ) {
			return;
		}
		self::execute( $rule );
	}

	/**
	 * Test regex rules.
	 *
	 * @param string $path Path.
	 * @return array|null
	 */
	private static function match_regex( $path ) {
		global $wpdb;
		$rules = Cache::get( 'redirect', 'regex' );
		if ( false === $rules ) {
			$table = self::table();
			$rules = $wpdb->get_results( "SELECT id, source, target, code FROM {$table} WHERE is_regex = 1 ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB
			Cache::set( 'redirect', 'regex', $rules ?: array(), DAY_IN_SECONDS );
		}
		foreach ( (array) $rules as $r ) {
			$pattern = '@' . str_replace( '@', '\@', $r['source'] ) . '@iu';
			if ( @preg_match( $pattern, $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$r['target'] = preg_replace_callback(
					'/\$(\d+)/',
					static function ( $x ) use ( $m ) {
						return isset( $m[ $x[1] ] ) ? $m[ $x[1] ] : '';
					},
					$r['target']
				);
				return $r;
			}
		}
		return null;
	}

	/**
	 * Perform a redirect / gone response.
	 *
	 * @param array $rule Rule.
	 */
	private static function execute( array $rule ) {
		global $wpdb, $wp_query;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1, last_hit = %s WHERE id = %d", current_time( 'mysql', true ), (int) $rule['id'] ) ); // phpcs:ignore WordPress.DB

		$code = (int) $rule['code'];
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$wp_query->set_404();
			status_header( $code );
			nocache_headers();
			return; // Theme renders its 404 template with a 410/451 status.
		}
		$target = (string) $rule['target'];
		if ( 0 === strpos( $target, '/' ) && 0 !== strpos( $target, '//' ) ) {
			$target = home_url( $target );
		}
		$qs = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
		$qs = (string) preg_replace( '/[^A-Za-z0-9\-._~!$&\'()*+,;=:@\/?%\[\]]/', '', $qs );
		if ( $qs && false === strpos( $target, '?' ) ) {
			$target .= '?' . $qs;
		}
		// Admin-defined rules may point to other hosts, so wp_redirect (not wp_safe_redirect) is intended.
		wp_redirect( esc_url_raw( $target ), $code, 'Paksoft SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Record a 404 hit.
	 */
	public static function log_404() {
		if ( ! is_404() || is_admin() ) {
			return;
		}
		global $wpdb;
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $uri || strlen( $uri ) > 2000 ) {
			return;
		}
		$ref   = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$table = self::table_404();
		$wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"INSERT INTO {$table} (url_hash, url, referrer, hits, last_seen) VALUES (%s, %s, %s, 1, %s)
				 ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), referrer = IF(VALUES(referrer) = '', referrer, VALUES(referrer))",
				md5( $uri ),
				$uri,
				$ref,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Keep the 404 log small (30 days, max 5000 rows).
	 */
	public static function prune_404() {
		global $wpdb;
		$table = self::table_404();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB
		if ( $count > 5000 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} ORDER BY hits ASC, last_seen ASC LIMIT %d", $count - 5000 ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Create a rule.
	 *
	 * @param string $source Source path or regex.
	 * @param string $target Target URL.
	 * @param int    $code   HTTP code.
	 * @param bool   $regex  Is regex.
	 * @return int|\WP_Error
	 */
	public static function add( $source, $target, $code = 301, $regex = false ) {
		global $wpdb;
		$code = in_array( (int) $code, self::CODES, true ) ? (int) $code : 301;
		$source = trim( (string) $source );
		if ( '' === $source ) {
			return new \WP_Error( 'pkseo_redirect', __( 'Source is required.', 'paksoft-seo' ) );
		}
		if ( $regex ) {
			if ( false === @preg_match( '@' . str_replace( '@', '\@', $source ) . '@iu', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new \WP_Error( 'pkseo_redirect', __( 'Invalid regular expression.', 'paksoft-seo' ) );
			}
		} else {
			$source = self::normalize( $source );
		}
		$target = trim( (string) $target );
		if ( ! in_array( $code, array( 410, 451 ), true ) ) {
			if ( '' === $target ) {
				return new \WP_Error( 'pkseo_redirect', __( 'Target is required.', 'paksoft-seo' ) );
			}
			$target = 0 === strpos( $target, '/' ) ? '/' . ltrim( $target, '/' ) : esc_url_raw( $target );
			if ( ! $regex && self::normalize( $target ) === $source && ( 0 === strpos( $target, '/' ) || wp_parse_url( $target, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return new \WP_Error( 'pkseo_redirect', __( 'Source and target are the same (redirect loop).', 'paksoft-seo' ) );
			}
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'source'   => mb_substr( $source, 0, 255 ),
				'target'   => $target,
				'code'     => $code,
				'is_regex' => $regex ? 1 : 0,
				'created'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%d', '%s' )
		);
		Cache::flush( 'redirect' );
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'pkseo_redirect', $wpdb->last_error );
	}

	/**
	 * Delete rules.
	 *
	 * @param int[] $ids IDs.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		$wpdb->query( "DELETE FROM {$table} WHERE id IN (" . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB
		Cache::flush( 'redirect' );
	}

	/**
	 * List rules.
	 *
	 * @param int    $page   Page.
	 * @param int    $per    Per page.
	 * @param string $search Search.
	 * @return array array( rows, total )
	 */
	public static function query( $page = 1, $per = 50, $search = '' ) {
		global $wpdb;
		$table = self::table();
		$where = '1=1';
		$args  = array();
		if ( $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where  = '(source LIKE %s OR target LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}
		$total_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $total_sql, $args ) ) : $wpdb->get_var( $total_sql ) ); // phpcs:ignore WordPress.DB
		$args[]    = $per;
		$args[]    = ( max( 1, $page ) - 1 ) * $per;
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array( $rows, $total );
	}

	/**
	 * Top 404s.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function top_404( $limit = 100 ) {
		global $wpdb;
		$table = self::table_404();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY hits DESC, last_seen DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}
}
