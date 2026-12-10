<?php
/**
 * Plugin Name:       Paksoft SEO
 * Plugin URI:        https://github.com/araaqib/paksoft-seo
 * Description:       Free, lightweight SEO with a bring-your-own-AI assistant (Claude, Gemini, OpenAI, free models): meta & schema, XML / News / Video sitemaps, IndexNow, redirects, SEO audit, bulk editor, Search Console, WooCommerce & Local SEO. Built for Nginx, Redis and Cloudflare.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Atiq ur Rehman
 * Author URI:        https://paksoft.org
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       paksoft-seo
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 Atiq ur Rehman (Paksoft, https://paksoft.org)
 *
 * This program is free software: you can redistribute it and/or modify it under the terms
 * of the GNU General Public License as published by the Free Software Foundation, either
 * version 2 of the License, or (at your option) any later version.
 *
 * Developed by Atiq ur Rehman with the assistance of Claude (Anthropic).
 *
 * @package PaksoftSEO
 */

defined( 'ABSPATH' ) || exit;

define( 'PKSEO_VERSION', '1.0.0' );
define( 'PKSEO_DB_VERSION', '1' );
define( 'PKSEO_FILE', __FILE__ );
define( 'PKSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'PKSEO_URL', plugin_dir_url( __FILE__ ) );

/*
 * PSR-4-ish autoloader following WordPress file naming:
 * PaksoftSEO\News_Sitemap        => includes/class-news-sitemap.php
 * PaksoftSEO\Admin\Settings_Page => includes/admin/class-settings-page.php
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'PaksoftSEO\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, strlen( $prefix ) ) );
		$name  = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = PKSEO_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'PaksoftSEO\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PaksoftSEO\\Installer', 'deactivate' ) );
add_action( 'wp_initialize_site', array( 'PaksoftSEO\\Installer', 'new_site' ), 200 );
add_filter( 'wpmu_drop_tables', array( 'PaksoftSEO\\Installer', 'drop_tables' ), 10, 2 );

add_action( 'plugins_loaded', array( 'PaksoftSEO\\Plugin', 'boot' ) );

/**
 * Template tag: print breadcrumbs.
 *
 * @param bool $echo Echo or return.
 * @return string
 */
function paksoft_breadcrumbs( $echo = true ) {
	$html = PaksoftSEO\Breadcrumbs::render();
	if ( $echo ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
	}
	return $html;
}
