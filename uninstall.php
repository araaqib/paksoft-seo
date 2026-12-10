<?php
/**
 * Uninstall: removes data only when "Delete all data on uninstall" is enabled.
 *
 * @package PaksoftSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove data for the current site.
 */
function pkseo_uninstall_site() {
	global $wpdb;
	$opts = get_option( 'paksoft_seo', array() );
	if ( empty( $opts['delete_on_uninstall'] ) ) {
		return;
	}
	foreach ( array( 'paksoft_seo', 'paksoft_seo_db', 'paksoft_seo_cache_v', 'paksoft_seo_indexnow_last', 'paksoft_seo_flush_rewrite', 'pkseo_gsc_v', 'pkseo_setup_report', 'pkseo_setup_done', 'pkseo_setup_ai_done', 'pkseo_ai_backfill_state', 'pkseo_setup_imported', 'pkseo_setup_notice_seen', 'pkseo_setup_home_desc', 'pkseo_setup_home_title' ) as $opt ) {
		delete_option( $opt );
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_pkseo\\_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_pkseo\\_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_pkseo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_pkseo\\_%'" );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pkseo_redirects, {$wpdb->prefix}pkseo_404" );
	// phpcs:enable
	foreach ( array( 'paksoft_seo_daily', 'pkseo_setup_scan', 'pkseo_ai_setup', 'pkseo_ai_backfill' ) as $pkseo_hook ) {
		wp_clear_scheduled_hook( $pkseo_hook );
	}
	return true;
}

$pkseo_any = false;
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $pkseo_site ) {
		switch_to_blog( $pkseo_site );
		$pkseo_any = pkseo_uninstall_site() || $pkseo_any;
		restore_current_blog();
	}
} else {
	$pkseo_any = (bool) pkseo_uninstall_site();
}

// User meta is shared across a network: remove only when data deletion was chosen.
if ( $pkseo_any ) {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('pkseo_twitter','pkseo_same_as','pkseo_job_title','pkseo_knows_about')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}
