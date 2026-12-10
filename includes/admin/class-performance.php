<?php
/**
 * Search Performance page (Google Search Console data inside WordPress).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\GSC;
use PaksoftSEO\Options;
use PaksoftSEO\AI;

defined( 'ABSPATH' ) || exit;

final class Performance {

	/**
	 * Connection form (Analytics tab).
	 */
	public static function render_connect() {
		$connected = GSC::connected();
		$email     = '';
		if ( Options::get( 'gsc_credentials' ) ) {
			$d     = json_decode( AI::decrypt( (string) Options::get( 'gsc_credentials' ) ), true );
			$email = is_array( $d ) ? (string) ( $d['client_email'] ?? '' ) : '';
		}
		echo '<div class="pkseo-card"><h2>Google Search Console</h2>';
		echo '<p>' . esc_html__( 'See clicks, impressions, top keywords and pages – and which posts are losing traffic – without leaving WordPress. Uses a Google service account, so no data passes through any third-party server.', 'paksoft-seo' ) . '</p>';
		echo '<ol class="pkseo-steps">'
			. '<li>' . wp_kses_post( __( 'Open <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a>, create (or pick) a project and enable the <strong>Google Search Console API</strong>.', 'paksoft-seo' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'IAM &amp; Admin → Service accounts → Create. Then Keys → Add key → JSON. A .json file downloads.', 'paksoft-seo' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'In <a href="https://search.google.com/search-console/users" target="_blank" rel="noopener">Search Console → Settings → Users</a>, add the service account e-mail (…@….iam.gserviceaccount.com) as a <strong>Restricted</strong> user.', 'paksoft-seo' ) ) . '</li>'
			. '<li>' . esc_html__( 'Paste the JSON file contents and your property below.', 'paksoft-seo' ) . '</li></ol>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pkseo_gsc_save' );
		echo '<input type="hidden" name="action" value="pkseo_gsc_save" /><table class="form-table" role="presentation">';
		echo '<tr><th><label for="pkseo-gsc-json">' . esc_html__( 'Service account JSON key', 'paksoft-seo' ) . '</label></th><td><textarea id="pkseo-gsc-json" name="gsc_json" rows="5" class="large-text code" autocomplete="off" placeholder="' . esc_attr( $email ? sprintf( /* translators: %s: email */ __( 'Saved (encrypted) for %s – paste a new key to replace it', 'paksoft-seo' ), $email ) : '{ "type": "service_account", … }' ) . '"></textarea></td></tr>';
		$prop = (string) Options::get( 'gsc_property' );
		echo '<tr><th><label for="pkseo-gsc-prop">' . esc_html__( 'Property', 'paksoft-seo' ) . '</label></th><td><input type="text" id="pkseo-gsc-prop" name="gsc_property" class="regular-text" value="' . esc_attr( $prop ) . '" placeholder="sc-domain:' . esc_attr( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '" /><p class="description">' . esc_html__( 'Domain property: sc-domain:example.com · URL-prefix property: https://example.com/', 'paksoft-seo' ) . '</p></td></tr></table>';
		submit_button( __( 'Save & connect', 'paksoft-seo' ), 'primary', 'submit', false );
		echo '</form>';
		if ( $email ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
			wp_nonce_field( 'pkseo_gsc_disconnect' );
			echo '<input type="hidden" name="action" value="pkseo_gsc_disconnect" /><button class="button-link button-link-delete">' . esc_html__( 'Disconnect', 'paksoft-seo' ) . '</button></form>';
		}
		if ( $connected ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG . '-performance' ) ) . '">' . esc_html__( 'Open Search Performance →', 'paksoft-seo' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Delta badge.
	 *
	 * @param float $now     Now.
	 * @param float $before  Before.
	 * @param bool  $inverse Lower is better (position).
	 * @return string
	 */
	private static function delta( $now, $before, $inverse = false ) {
		if ( ! $before ) {
			return '';
		}
		$pct  = ( $now - $before ) / $before * 100;
		$good = $inverse ? $pct < 0 : $pct > 0;
		return '<span class="pkseo-delta ' . ( abs( $pct ) < 1 ? '' : ( $good ? 'up' : 'down' ) ) . '">' . ( $pct > 0 ? '+' : '' ) . esc_html( number_format_i18n( $pct, 1 ) ) . '%</span>';
	}

	/**
	 * Strip home for display.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function short( $url ) {
		$p = (string) wp_parse_url( $url, PHP_URL_PATH );
		return $p ? $p : $url;
	}

	/**
	 * Page.
	 */
	public static function page() {
		echo '<div class="wrap pkseo-wrap"><h1>' . esc_html__( 'Search Performance', 'paksoft-seo' ) . '</h1>';
		if ( ! GSC::connected() ) {
			self::render_connect();
			echo '</div>';
			return;
		}
		$days = isset( $_GET['days'] ) && in_array( (int) $_GET['days'], array( 7, 28, 90 ), true ) ? (int) $_GET['days'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$r    = GSC::report( $days );
		echo '<p>';
		foreach ( array( 7, 28, 90 ) as $d ) {
			/* translators: %d: days */
			printf( '<a class="button %s" href="%s">%s</a> ', $d === $days ? 'button-primary' : '', esc_url( add_query_arg( 'days', $d ) ), esc_html( sprintf( __( 'Last %d days', 'paksoft-seo' ), $d ) ) );
		}
		echo '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="float:right;margin-top:-40px">';
		wp_nonce_field( 'pkseo_gsc_flush' );
		echo '<input type="hidden" name="action" value="pkseo_gsc_flush" /><button class="button">' . esc_html__( 'Refresh data', 'paksoft-seo' ) . '</button></form>';

		if ( is_wp_error( $r ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $r->get_error_message() ) . '</p><p>' . esc_html__( 'Check the service account e-mail is added as a user in Search Console and the property is written exactly as shown there.', 'paksoft-seo' ) . '</p></div>';
			self::render_connect();
			echo '</div>';
			return;
		}
		$t = $r['totals'];
		$p = $r['previous'];
		echo '<div class="pkseo-kpis">';
		foreach ( array(
			'clicks'      => array( __( 'Clicks', 'paksoft-seo' ), false, 0 ),
			'impressions' => array( __( 'Impressions', 'paksoft-seo' ), false, 0 ),
			'ctr'         => array( __( 'Avg. CTR', 'paksoft-seo' ), false, 2 ),
			'position'    => array( __( 'Avg. position', 'paksoft-seo' ), true, 1 ),
		) as $k => $def ) {
			$v   = (float) ( $t[ $k ] ?? 0 );
			$shown = 'ctr' === $k ? number_format_i18n( $v * 100, 2 ) . '%' : number_format_i18n( $v, $def[2] );
			echo '<div class="pkseo-kpi"><span>' . esc_html( $def[0] ) . '</span><strong>' . esc_html( $shown ) . '</strong>' . self::delta( $v, (float) ( $p[ $k ] ?? 0 ), $def[1] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
		/* translators: 1: start, 2: end */
		echo '<p class="description">' . esc_html( sprintf( __( '%1$s – %2$s, compared with the previous period. Google data is about 2 days behind.', 'paksoft-seo' ), $r['range']['startDate'], $r['range']['endDate'] ) ) . '</p>';

		echo '<div class="pkseo-grid">';
		self::table(
			__( 'Top keywords', 'paksoft-seo' ),
			array_slice( $r['queries'], 0, 25 ),
			static function ( $row ) {
				return esc_html( $row['keys'][0] );
			}
		);
		self::table(
			__( 'Top pages', 'paksoft-seo' ),
			array_slice( $r['pages'], 0, 25 ),
			static function ( $row ) {
				$pid  = url_to_postid( $row['keys'][0] );
				$edit = $pid ? get_edit_post_link( $pid ) : '';
				return '<a href="' . esc_url( $row['keys'][0] ) . '" target="_blank" rel="noopener">' . esc_html( self::short( $row['keys'][0] ) ) . '</a>' . ( $edit ? ' <a class="description" href="' . esc_url( $edit ) . '">' . esc_html__( 'edit', 'paksoft-seo' ) . '</a>' : '' );
			}
		);
		echo '</div>';

		echo '<div class="pkseo-card"><h2>' . esc_html__( 'Quick wins: keywords on positions 5–20', 'paksoft-seo' ) . '</h2><p class="description">' . esc_html__( 'These already get impressions. Improving the page (title with the keyword, better answer, internal links, FAQ) can move them to page 1 or the top 3.', 'paksoft-seo' ) . '</p>';
		if ( $r['wins'] ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Keyword', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Page', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Impr.', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Pos.', 'paksoft-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $r['wins'] as $w ) {
				$pid  = url_to_postid( $w['keys'][1] );
				$link = $pid ? get_edit_post_link( $pid ) : $w['keys'][1];
				printf( '<tr><td>%s</td><td><a href="%s">%s</a></td><td>%s</td><td>%s</td></tr>', esc_html( $w['keys'][0] ), esc_url( (string) $link ), esc_html( self::short( $w['keys'][1] ) ), esc_html( number_format_i18n( $w['impressions'] ) ), esc_html( number_format_i18n( $w['position'], 1 ) ) );
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'Nothing yet.', 'paksoft-seo' ) . '</p>';
		}
		echo '</div>';

		echo '<div class="pkseo-card"><h2>' . esc_html__( 'Losing traffic (30%+ fewer clicks)', 'paksoft-seo' ) . '</h2>';
		if ( $r['declining'] ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Before', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Now', 'paksoft-seo' ) . '</th></tr></thead><tbody>';
			foreach ( $r['declining'] as $d ) {
				$pid  = url_to_postid( $d['page'] );
				$link = $pid ? get_edit_post_link( $pid ) : $d['page'];
				printf( '<tr><td><a href="%s">%s</a></td><td>%d</td><td>%d</td></tr>', esc_url( (string) $link ), esc_html( self::short( $d['page'] ) ), (int) $d['before'], (int) $d['now'] );
			}
			echo '</tbody></table><p class="description">' . esc_html__( 'Update facts and dates, improve the intro answer, and use "Review & suggestions" with AI in the editor.', 'paksoft-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'No pages with a big drop. 👍', 'paksoft-seo' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Generic table.
	 *
	 * @param string   $title Title.
	 * @param array    $rows  Rows.
	 * @param callable $label Label renderer (returns escaped HTML).
	 */
	private static function table( $title, $rows, $label ) {
		echo '<div class="pkseo-card"><h2>' . esc_html( $title ) . '</h2><table class="widefat striped"><thead><tr><th></th><th>' . esc_html__( 'Clicks', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Impr.', 'paksoft-seo' ) . '</th><th>CTR</th><th>' . esc_html__( 'Pos.', 'paksoft-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No data yet.', 'paksoft-seo' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			echo '<tr><td>' . $label( $row ) . '</td><td>' . esc_html( number_format_i18n( $row['clicks'] ) ) . '</td><td>' . esc_html( number_format_i18n( $row['impressions'] ) ) . '</td><td>' . esc_html( number_format_i18n( $row['ctr'] * 100, 1 ) ) . '%</td><td>' . esc_html( number_format_i18n( $row['position'], 1 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table></div>';
	}
}
