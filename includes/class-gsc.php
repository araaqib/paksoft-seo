<?php
/**
 * Google Search Console (via a service account – no OAuth app or middleman server needed)
 * and Google Analytics 4 tag.
 *
 * Setup: Google Cloud → create service account → JSON key → enable "Google Search Console API"
 * → in Search Console add the service-account e-mail as a user (Restricted is enough).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class GSC {

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'ga4_id' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'ga4_tag' ) );
		}
	}

	/**
	 * GA4 gtag.js (front end only, only when the site owner enters a Measurement ID).
	 */
	public static function ga4_tag() {
		$id = preg_replace( '/[^A-Z0-9-]/', '', strtoupper( (string) Options::get( 'ga4_id' ) ) );
		if ( ! $id || is_preview() || ( Options::get( 'ga4_skip_logged_in' ) && is_user_logged_in() ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves the current gtag.js; a version query would be ignored.
		wp_enqueue_script( 'pkseo-gtag', 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ), array(), null, array( 'strategy' => 'async' ) );
		wp_add_inline_script(
			'pkseo-gtag',
			'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',' . wp_json_encode( $id ) . ');'
		);
	}

	/**
	 * Decoded service-account credentials.
	 *
	 * @return array|null
	 */
	private static function credentials() {
		$json = AI::decrypt( (string) Options::get( 'gsc_credentials' ) );
		$data = json_decode( $json, true );
		return ( is_array( $data ) && ! empty( $data['client_email'] ) && ! empty( $data['private_key'] ) ) ? $data : null;
	}

	/**
	 * Connected?
	 *
	 * @return bool
	 */
	public static function connected() {
		return self::credentials() && Options::get( 'gsc_property' );
	}

	/**
	 * Base64url.
	 *
	 * @param string $s Data.
	 * @return string
	 */
	private static function b64( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * OAuth access token (JWT bearer grant), cached 50 minutes.
	 *
	 * @return string|\WP_Error
	 */
	private static function token() {
		$cached = get_transient( 'pkseo_gsc_token' );
		if ( $cached ) {
			return AI::decrypt( $cached );
		}
		$cred = self::credentials();
		if ( ! $cred ) {
			return new \WP_Error( 'pkseo_gsc', __( 'Search Console credentials are missing or invalid.', 'paksoft-seo' ) );
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new \WP_Error( 'pkseo_gsc', __( 'The PHP OpenSSL extension is required.', 'paksoft-seo' ) );
		}
		$now    = time();
		$header = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::b64(
			wp_json_encode(
				array(
					'iss'   => $cred['client_email'],
					'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
					'aud'   => 'https://oauth2.googleapis.com/token',
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$sig = '';
		if ( ! openssl_sign( $header . '.' . $claims, $sig, $cred['private_key'], 'sha256WithRSAEncryption' ) ) {
			return new \WP_Error( 'pkseo_gsc', __( 'Could not sign the request – is the private key complete?', 'paksoft-seo' ) );
		}
		$res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $header . '.' . $claims . '.' . self::b64( $sig ),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			return new \WP_Error( 'pkseo_gsc', $body['error_description'] ?? __( 'Google rejected the credentials.', 'paksoft-seo' ) );
		}
		set_transient( 'pkseo_gsc_token', AI::encrypt( $body['access_token'] ), 50 * MINUTE_IN_SECONDS );
		return $body['access_token'];
	}

	/**
	 * Search Analytics query (cached 6 hours).
	 *
	 * @param array $body Request body.
	 * @return array|\WP_Error Rows.
	 */
	public static function query( array $body ) {
		$ck   = 'pkseo_gsc_' . md5( wp_json_encode( $body ) . Options::get( 'gsc_property' ) . get_option( 'pkseo_gsc_v', 1 ) );
		$rows = get_transient( $ck );
		if ( false !== $rows ) {
			return $rows;
		}
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$site = rawurlencode( (string) Options::get( 'gsc_property' ) );
		$res  = wp_remote_post(
			'https://www.googleapis.com/webmasters/v3/sites/' . $site . '/searchAnalytics/query',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return new \WP_Error( 'pkseo_gsc', $data['error']['message'] ?? __( 'Search Console request failed.', 'paksoft-seo' ) );
		}
		$rows = $data['rows'] ?? array();
		set_transient( $ck, $rows, 6 * HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Date range ending 2 days ago (GSC data lag).
	 *
	 * @param int $days   Length.
	 * @param int $offset Extra days back.
	 * @return array
	 */
	private static function range( $days, $offset = 0 ) {
		$end = time() - ( 2 + $offset ) * DAY_IN_SECONDS;
		return array(
			'startDate' => gmdate( 'Y-m-d', $end - ( $days - 1 ) * DAY_IN_SECONDS ),
			'endDate'   => gmdate( 'Y-m-d', $end ),
		);
	}

	/**
	 * Dashboard report: totals (+ previous period), top queries, top pages, declining pages.
	 *
	 * @param int $days Period.
	 * @return array|\WP_Error
	 */
	public static function report( $days = 28 ) {
		$cur  = self::range( $days );
		$prev = self::range( $days, $days );

		$tot = self::query( $cur );
		if ( is_wp_error( $tot ) ) {
			return $tot;
		}
		$tot_prev = self::query( $prev );
		$queries  = self::query( $cur + array( 'dimensions' => array( 'query' ), 'rowLimit' => 50 ) );
		$pages    = self::query( $cur + array( 'dimensions' => array( 'page' ), 'rowLimit' => 200 ) );
		$pages_p  = self::query( $prev + array( 'dimensions' => array( 'page' ), 'rowLimit' => 200 ) );
		$opps     = self::query( $cur + array( 'dimensions' => array( 'query', 'page' ), 'rowLimit' => 500 ) );

		// Declining pages.
		$before = array();
		foreach ( is_array( $pages_p ) ? $pages_p : array() as $r ) {
			$before[ $r['keys'][0] ] = $r['clicks'];
		}
		$declining = array();
		foreach ( is_array( $pages ) ? $pages : array() as $r ) {
			$was = $before[ $r['keys'][0] ] ?? 0;
			if ( $was >= 10 && $r['clicks'] < $was * 0.7 ) {
				$declining[] = array(
					'page'   => $r['keys'][0],
					'before' => $was,
					'now'    => $r['clicks'],
				);
			}
		}
		usort(
			$declining,
			static function ( $a, $b ) {
				return ( $b['before'] - $b['now'] ) <=> ( $a['before'] - $a['now'] );
			}
		);

		// Quick wins: ranking 5–20 with impressions – a small push gets them to page 1 / top 3.
		$wins = array();
		foreach ( is_array( $opps ) ? $opps : array() as $r ) {
			if ( $r['position'] >= 5 && $r['position'] <= 20 && $r['impressions'] >= 50 ) {
				$wins[] = $r;
			}
		}
		usort(
			$wins,
			static function ( $a, $b ) {
				return $b['impressions'] <=> $a['impressions'];
			}
		);

		return array(
			'range'     => $cur,
			'totals'    => $tot[0] ?? array(),
			'previous'  => is_array( $tot_prev ) ? ( $tot_prev[0] ?? array() ) : array(),
			'queries'   => is_array( $queries ) ? $queries : array(),
			'pages'     => is_array( $pages ) ? array_slice( $pages, 0, 50 ) : array(),
			'declining' => array_slice( $declining, 0, 20 ),
			'wins'      => array_slice( $wins, 0, 30 ),
		);
	}

	/**
	 * Clear cached reports (version bump works with Redis and the options table alike).
	 */
	public static function flush() {
		update_option( 'pkseo_gsc_v', (int) get_option( 'pkseo_gsc_v', 1 ) + 1 );
		delete_transient( 'pkseo_gsc_token' );
	}
}
