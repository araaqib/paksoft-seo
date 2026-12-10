<?php
/**
 * Activation, DB tables and upgrades.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Installer {

	/**
	 * Activation hook (handles network activation on multisite).
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_site();
	}

	/**
	 * New site on a network where the plugin is network-active.
	 *
	 * @param \WP_Site $site Site.
	 */
	public static function new_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( PKSEO_FILE ) ) ) {
			switch_to_blog( $site->blog_id );
			self::activate_site();
			restore_current_blog();
		}
	}

	/**
	 * Drop a deleted site's tables.
	 *
	 * @param array $tables Tables.
	 * @param int   $site_id Site.
	 * @return array
	 */
	public static function drop_tables( $tables, $site_id ) {
		global $wpdb;
		$prefix   = $wpdb->get_blog_prefix( $site_id );
		$tables[] = $prefix . 'pkseo_redirects';
		$tables[] = $prefix . 'pkseo_404';
		return $tables;
	}

	/**
	 * Activate for the current site.
	 */
	private static function activate_site() {
		self::create_tables();
		$opts = get_option( Options::KEY );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		if ( empty( $opts['indexnow_key'] ) ) {
			$opts['indexnow_key'] = self::random_key();
		}
		update_option( Options::KEY, $opts );
		update_option( 'paksoft_seo_db', PKSEO_DB_VERSION );

		// Register rules before flushing so the sitemap URLs work immediately.
		Options::reset();
		if ( Options::get( 'sitemap_enable' ) ) {
			Sitemaps::add_rewrites();
		}
		if ( Options::get( 'indexnow_enable' ) ) {
			IndexNow::add_rewrites();
		}
		if ( Options::get( 'llms_enable' ) ) {
			Llms_Txt::add_rewrites();
		}
		flush_rewrite_rules( false );

		if ( ! wp_next_scheduled( 'paksoft_seo_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'paksoft_seo_daily' );
		}
	}

	/**
	 * Deactivation hook.
	 *
	 * @param bool $network_wide Network deactivation.
	 */
	public static function deactivate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				wp_clear_scheduled_hook( 'paksoft_seo_daily' );
				delete_option( 'rewrite_rules' );
				restore_current_blog();
			}
			return;
		}
		wp_clear_scheduled_hook( 'paksoft_seo_daily' );
		flush_rewrite_rules( false );
	}

	/**
	 * Run DB upgrades when the plugin is updated in place.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'paksoft_seo_db' ) !== PKSEO_DB_VERSION ) {
			self::create_tables();
			update_option( 'paksoft_seo_db', PKSEO_DB_VERSION );
		}
	}

	/**
	 * Create custom tables (redirects + 404 log).
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}pkseo_redirects (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(255) NOT NULL,
				target text NOT NULL,
				code smallint(3) unsigned NOT NULL DEFAULT 301,
				is_regex tinyint(1) unsigned NOT NULL DEFAULT 0,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime NULL DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY source (source(191)),
				KEY is_regex (is_regex)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$wpdb->prefix}pkseo_404 (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url_hash char(32) NOT NULL,
				url text NOT NULL,
				referrer text NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY url_hash (url_hash),
				KEY last_seen (last_seen)
			) $charset;"
		);
	}

	/**
	 * 32 char hex key (IndexNow format).
	 *
	 * @return string
	 */
	public static function random_key() {
		return bin2hex( random_bytes( 16 ) );
	}
}
