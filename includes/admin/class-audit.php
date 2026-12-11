<?php
/**
 * SEO Audit: site-level checks + content issues found with a few indexed SQL queries
 * (no crawling, no external service). Results cached for 1 hour.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\Options;
use PaksoftSEO\Sitemaps;
use PaksoftSEO\AI;
use PaksoftSEO\GSC;

defined( 'ABSPATH' ) || exit;

final class Audit {

	/**
	 * Post types audited.
	 *
	 * @return array
	 */
	private static function types() {
		$types = array_values( array_diff( (array) Options::get( 'sitemap_post_types', array( 'post', 'page' ) ), array( 'attachment' ) ) );
		return $types ? $types : array( 'post', 'page' );
	}

	/**
	 * Site checks: [status ok|warn|bad, label, help, fix url].
	 *
	 * @return array
	 */
	public static function site_checks() {
		$set = admin_url( 'admin.php?page=' . Admin::SLUG . '&tab=' );
		$c   = array();

		$c[] = get_option( 'blog_public' )
			? array( 'ok', __( 'Search engines are allowed to index the site', 'paksoft-seo' ), '', '' )
			: array( 'bad', __( 'Search engines are blocked (Settings → Reading → "Discourage search engines")', 'paksoft-seo' ), __( 'Nothing will rank until this is unticked.', 'paksoft-seo' ), admin_url( 'options-reading.php' ) );

		$c[] = get_option( 'permalink_structure' )
			? array( 'ok', __( 'Pretty permalinks are on', 'paksoft-seo' ), '', '' )
			: array( 'bad', __( 'Plain permalinks (?p=123) are in use', 'paksoft-seo' ), __( 'Use "Post name" for readable URLs. Sitemaps also need pretty permalinks.', 'paksoft-seo' ), admin_url( 'options-permalink.php' ) );

		$c[] = 0 === strpos( home_url(), 'https://' )
			? array( 'ok', __( 'Site uses HTTPS', 'paksoft-seo' ), '', '' )
			: array( 'bad', __( 'Site URL is not HTTPS', 'paksoft-seo' ), __( 'HTTPS is a ranking signal and required by Google News and most browsers. Cloudflare provides free certificates.', 'paksoft-seo' ), admin_url( 'options-general.php' ) );

		$c[] = Options::get( 'sitemap_enable' )
			? array( 'ok', __( 'XML sitemap is enabled', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'XML sitemap is disabled', 'paksoft-seo' ), '', $set . 'sitemaps' );

		$c[] = ( Options::get( 'verify_google' ) || GSC::connected() )
			? array( 'ok', __( 'Google Search Console is set up', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'Google Search Console not verified/connected', 'paksoft-seo' ), __( 'Verify the site and submit your sitemap (or verify via DNS, which also works).', 'paksoft-seo' ), $set . 'indexing' );

		$c[] = ( Options::get( 'verify_bing' ) || Options::get( 'indexnow_enable' ) )
			? array( 'ok', __( 'Bing is set up (verification or IndexNow)', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'Bing Webmaster Tools / IndexNow not set up', 'paksoft-seo' ), __( 'Bing powers Copilot, DuckDuckGo and ChatGPT search results – worth the 2 minutes.', 'paksoft-seo' ), $set . 'indexing' );

		$c[] = Options::get( 'kg_logo' )
			? array( 'ok', __( 'Organization logo set for schema', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'No logo in schema', 'paksoft-seo' ), __( 'Google uses it in Knowledge Panels and News.', 'paksoft-seo' ), $set . 'social' );

		$c[] = Options::get( 'og_default_image' )
			? array( 'ok', __( 'Default social share image set', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'No default social share image', 'paksoft-seo' ), '', $set . 'social' );

		$c[] = Options::get( 'home_desc' )
			? array( 'ok', __( 'Homepage meta description set', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'Homepage meta description is empty', 'paksoft-seo' ), AI::enabled() ? __( 'Use "Generate homepage SEO with AI" in the AI Assistant tab.', 'paksoft-seo' ) : '', $set . 'general' );

		$robots_file = file_exists( ABSPATH . 'robots.txt' );
		$c[]         = $robots_file
			? array( 'warn', __( 'A physical robots.txt file exists', 'paksoft-seo' ), __( 'It overrides the plugin\'s robots.txt (sitemap line, AI bot rules). Delete it or copy the rules from it.', 'paksoft-seo' ), '' )
			: array( 'ok', __( 'robots.txt is managed by the plugin', 'paksoft-seo' ), '', '' );

		$blocked = array_merge( (array) Options::get( 'block_ai_search', array() ) );
		$c[]     = $blocked
			? array( 'warn', __( 'Some AI search bots are blocked', 'paksoft-seo' ), __( 'Your content can\'t appear in those AI answers.', 'paksoft-seo' ), $set . 'ai' )
			: array( 'ok', __( 'AI search bots can reach the site', 'paksoft-seo' ), '', '' );

		$c[] = wp_using_ext_object_cache()
			? array( 'ok', __( 'Persistent object cache (Redis/Memcached) active', 'paksoft-seo' ), '', '' )
			: array( 'warn', __( 'No persistent object cache', 'paksoft-seo' ), __( 'Redis makes sitemaps and redirects faster. Optional.', 'paksoft-seo' ), '' );

		$active = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		foreach ( array( 'wordpress-seo/wp-seo.php' => 'Yoast SEO', 'seo-by-rank-math/rank-math.php' => 'Rank Math', 'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'AIOSEO Pro', 'wp-seopress/seopress.php' => 'SEOPress' ) as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				/* translators: %s: plugin name */
				$c[] = array( 'bad', sprintf( __( '%s is also active', 'paksoft-seo' ), $name ), __( 'Two SEO plugins print duplicate titles, schema and sitemaps. Import its data (Tools tab), then deactivate it.', 'paksoft-seo' ), admin_url( 'plugins.php' ) );
			}
		}
		return $c;
	}

	/**
	 * Content issues.
	 *
	 * @return array key => [label, help, count, ids]
	 */
	public static function content_issues() {
		global $wpdb;
		$types = self::types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$base  = "FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ($in)";
		$noidx = "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = p.ID AND n.meta_key = '_pkseo_noindex' AND n.meta_value = '1')";

		$q = array(
			'no_desc'    => array(
				__( 'No meta description', 'paksoft-seo' ),
				__( 'Google writes its own snippet, often a poor one. Use Bulk Editor → "AI: fill empty" to fix many at once.', 'paksoft-seo' ),
				"SELECT p.ID $base AND $noidx AND p.post_excerpt = '' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_pkseo_desc' AND m.meta_value <> '')",
			),
			'no_kw'      => array(
				__( 'No focus keyword', 'paksoft-seo' ),
				__( 'The on-page analysis needs a keyword. AI can suggest one.', 'paksoft-seo' ),
				"SELECT p.ID $base AND $noidx AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_pkseo_focus_kw' AND m.meta_value <> '')",
			),
			'thin'       => array(
				__( 'Thin content (under ~300 words)', 'paksoft-seo' ),
				__( 'Expand, merge with a related post (and redirect), or noindex.', 'paksoft-seo' ),
				"SELECT p.ID $base AND $noidx AND p.post_type <> 'page' AND CHAR_LENGTH(p.post_content) < 1800",
			),
			'no_image'   => array(
				__( 'No featured image', 'paksoft-seo' ),
				__( 'Needed for Google Discover, News, social previews and image search.', 'paksoft-seo' ),
				"SELECT p.ID $base AND $noidx AND p.post_type <> 'page' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id')",
			),
			'noindex'    => array(
				__( 'Set to noindex', 'paksoft-seo' ),
				__( 'Check these are hidden on purpose.', 'paksoft-seo' ),
				"SELECT p.ID $base AND NOT ($noidx)",
			),
			'old'        => array(
				__( 'Not updated in 2+ years', 'paksoft-seo' ),
				__( 'Refresh facts and dates – AI answers and Google prefer current content.', 'paksoft-seo' ),
				"SELECT p.ID $base AND $noidx AND p.post_modified_gmt < '" . gmdate( 'Y-m-d H:i:s', time() - 2 * YEAR_IN_SECONDS ) . "'",
			),
		);
		$out = array();
		foreach ( $q as $key => $row ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$ids         = $wpdb->get_col( $wpdb->prepare( $row[2] . ' ORDER BY p.post_date DESC LIMIT 500', $types ) );
			$out[ $key ] = array( $row[0], $row[1], count( $ids ), array_slice( array_map( 'intval', $ids ), 0, 25 ) );
		}

		// Duplicate titles.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$dups = $wpdb->get_col( $wpdb->prepare( "SELECT GROUP_CONCAT(p.ID) $base GROUP BY p.post_title HAVING COUNT(*) > 1 LIMIT 50", $types ) );
		$ids  = array();
		foreach ( $dups as $g ) {
			$ids = array_merge( $ids, array_map( 'intval', explode( ',', $g ) ) );
		}
		$out['dup_title'] = array( __( 'Duplicate titles', 'paksoft-seo' ), __( 'Pages with identical titles compete with each other. Give each a unique SEO title.', 'paksoft-seo' ), count( $ids ), array_slice( $ids, 0, 25 ) );

		// Images without alt.
		$no_alt         = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt' AND m.meta_value <> '')" ); // phpcs:ignore WordPress.DB
		$out['no_alt']  = array( __( 'Images without alt text', 'paksoft-seo' ), Options::get( 'img_alt_fallback' ) ? __( 'A fallback alt is added on the front end automatically. Real descriptions are better – AI can write them (Media Library → image → "Write alt text with AI").', 'paksoft-seo' ) : __( 'Turn on the alt-text fallback under General, or add descriptions.', 'paksoft-seo' ), $no_alt, array() );

		// 404s with traffic.
		if ( Options::get( 'log_404' ) ) {
			$t            = $wpdb->prefix . 'pkseo_404';
			$n            = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE hits >= 3" ); // phpcs:ignore WordPress.DB
			$out['404s'] = array( __( '404 URLs hit 3+ times', 'paksoft-seo' ), __( 'Redirect them to the best matching page (Redirects & 404).', 'paksoft-seo' ), $n, array() );
		}
		return $out;
	}

	/**
	 * Score 0–100.
	 *
	 * @param array $site   Site checks.
	 * @param array $issues Content issues.
	 * @return int
	 */
	public static function score( $site, $issues ) {
		global $wpdb;
		$score = 100;
		foreach ( $site as $c ) {
			$score -= 'bad' === $c[0] ? 15 : ( 'warn' === $c[0] ? 3 : 0 );
		}
		$types = self::types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$total = max( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)", $types ) ) );
		foreach ( array( 'no_desc' => 15, 'thin' => 10, 'no_image' => 5, 'dup_title' => 10, 'no_kw' => 5 ) as $k => $weight ) {
			if ( isset( $issues[ $k ] ) ) {
				$score -= (int) round( $weight * min( 1, $issues[ $k ][2] / $total ) );
			}
		}
		return max( 0, min( 100, $score ) );
	}

	/**
	 * Cached run.
	 *
	 * @param bool $fresh Ignore cache.
	 * @return array
	 */
	public static function run( $fresh = false ) {
		$data = $fresh ? false : get_transient( 'pkseo_audit' );
		if ( false === $data ) {
			$site   = self::site_checks();
			$issues = self::content_issues();
			$data   = array(
				'time'   => time(),
				'site'   => $site,
				'issues' => $issues,
				'score'  => self::score( $site, $issues ),
			);
			set_transient( 'pkseo_audit', $data, HOUR_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Page.
	 */
	public static function page() {
		$fresh = isset( $_GET['refresh'] ) && check_admin_referer( 'pkseo_audit' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data  = self::run( (bool) $fresh );
		$score = (int) $data['score'];
		$color = $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' );
		echo '<div class="wrap pkseo-wrap"><h1>' . esc_html__( 'SEO Audit', 'paksoft-seo' ) . '</h1>';
		echo '<div class="pkseo-card pkseo-audit-head"><div class="pkseo-score pkseo-score-' . esc_attr( $color ) . '">' . (int) $score . '</div><div><p>';
		/* translators: %s: time ago */
		echo esc_html( sprintf( __( 'Checked %s ago. Runs on your database only – nothing is sent anywhere.', 'paksoft-seo' ), human_time_diff( $data['time'] ) ) );
		echo '</p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=' . Admin::SLUG . '-audit&refresh=1' ), 'pkseo_audit' ) ) . '">' . esc_html__( 'Run again', 'paksoft-seo' ) . '</a> ';
		echo '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG . '-bulk&missing=desc' ) ) . '">' . esc_html__( 'Fix in Bulk Editor', 'paksoft-seo' ) . '</a></div></div>';

		echo '<h2>' . esc_html__( 'Site settings', 'paksoft-seo' ) . '</h2><table class="widefat striped pkseo-status"><tbody>';
		usort(
			$data['site'],
			static function ( $a, $b ) {
				$o = array( 'bad' => 0, 'warn' => 1, 'ok' => 2 );
				return $o[ $a[0] ] <=> $o[ $b[0] ];
			}
		);
		foreach ( $data['site'] as $c ) {
			$icon = 'ok' === $c[0] ? '&#10003;' : ( 'warn' === $c[0] ? '!' : '&#10007;' );
			echo '<tr class="pkseo-' . esc_attr( $c[0] ) . '"><td style="width:28px"><span class="pkseo-icon">' . $icon . '</span></td><td><strong>' . esc_html( $c[1] ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $c[2] ) {
				echo '<br /><span class="description">' . esc_html( $c[2] ) . '</span>';
			}
			echo '</td><td style="width:90px">' . ( $c[3] ? '<a class="button button-small" href="' . esc_url( $c[3] ) . '">' . esc_html__( 'Fix', 'paksoft-seo' ) . '</a>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Content', 'paksoft-seo' ) . '</h2>';
		foreach ( $data['issues'] as $key => $row ) {
			list( $label, $help, $count, $ids ) = $row;
			$cls = $count ? 'warn' : 'ok';
			echo '<details class="pkseo-card pkseo-issue pkseo-' . esc_attr( $cls ) . '"' . ( $count && $ids ? '' : '' ) . '><summary><strong>' . esc_html( $label ) . '</strong> <span class="pkseo-badge">' . (int) $count . '</span></summary><p class="description">' . esc_html( $help ) . '</p>';
			if ( $ids ) {
				echo '<ul class="pkseo-issue-list">';
				foreach ( $ids as $id ) {
					printf( '<li><a href="%s">%s</a> <a href="%s" target="_blank" rel="noopener" class="description">%s</a></li>', esc_url( (string) get_edit_post_link( $id ) ), esc_html( get_the_title( $id ) ?: '#' . $id ), esc_url( (string) get_permalink( $id ) ), esc_html__( 'view', 'paksoft-seo' ) );
				}
				echo '</ul>';
				if ( $count > count( $ids ) ) {
					/* translators: %d: number */
					echo '<p class="description">' . esc_html( sprintf( __( '…and %d more.', 'paksoft-seo' ), $count - count( $ids ) ) ) . '</p>';
				}
			}
			echo '</details>';
		}
		echo '</div>';
	}
}
