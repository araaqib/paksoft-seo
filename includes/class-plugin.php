<?php
/**
 * Bootstrap: wires every module. Modules are only loaded when enabled.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * Boot the plugin.
	 */
	public static function boot() {
		load_plugin_textdomain( 'paksoft-seo', false, dirname( plugin_basename( PKSEO_FILE ) ) . '/languages' );

		Installer::maybe_upgrade();

		// Always-on, very small modules.
		Head::init();
		Schema::init();
		Breadcrumbs::init();
		Robots::init();
		Purger::init();
		Meta::init();
		AI_Search::init();
		AI::init();
		Video::init();
		WooCommerce::init();
		Local_SEO::init();
		GSC::init();
		Images::init();

		if ( Options::get( 'sitemap_enable' ) ) {
			Sitemaps::init();
		}
		if ( Options::get( 'news_feed_enable' ) ) {
			News_Feed::init();
		}
		if ( Options::get( 'indexnow_enable' ) ) {
			IndexNow::init();
		}
		if ( Options::get( 'redirects_enable' ) || Options::get( 'log_404' ) ) {
			Redirects::init();
		}
		if ( Options::get( 'llms_enable' ) ) {
			Llms_Txt::init();
		}

		// Deferred rewrite flush after settings that add/remove URLs change.
		add_action(
			'init',
			static function () {
				if ( get_option( 'paksoft_seo_flush_rewrite' ) ) {
					delete_option( 'paksoft_seo_flush_rewrite' );
					flush_rewrite_rules( false );
				}
			},
			999
		);

		if ( is_admin() ) {
			Admin\Admin::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'paksoft', CLI::class );
		}

		/**
		 * Fires after Paksoft SEO has loaded. Extensions hook here.
		 */
		do_action( 'paksoft_seo_loaded' );
	}
}
