<?php
/**
 * Bulk SEO editor: edit titles, descriptions, keywords and noindex for many posts at once,
 * and let AI fill them (row by row in the browser, so no PHP timeouts).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\AI;
use PaksoftSEO\Meta;
use PaksoftSEO\Options;
use PaksoftSEO\Purger;

defined( 'ABSPATH' ) || exit;

final class Bulk {

	const PER_PAGE = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_pkseo_bulk_save', array( __CLASS__, 'save' ) );
	}

	/**
	 * Page.
	 */
	public static function page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$types   = Settings::post_types();
		unset( $types['attachment'] );
		$pt      = isset( $_GET['pt'] ) && isset( $types[ sanitize_key( $_GET['pt'] ) ] ) ? sanitize_key( $_GET['pt'] ) : 'post';
		$missing = isset( $_GET['missing'] ) ? sanitize_key( $_GET['missing'] ) : '';
		$paged   = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		$args = array(
			'post_type'      => $pt,
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $paged,
			's'              => $search,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		$map = array(
			'desc'  => '_pkseo_desc',
			'title' => '_pkseo_title',
			'kw'    => '_pkseo_focus_kw',
		);
		if ( isset( $map[ $missing ] ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => $map[ $missing ],
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => $map[ $missing ],
					'value' => '',
				),
			);
		}
		$q    = new \WP_Query( $args );
		$base = admin_url( 'admin.php?page=' . Admin::SLUG . '-bulk' );
		$ai   = AI::enabled();

		echo '<div class="wrap pkseo-wrap"><h1>' . esc_html__( 'Bulk SEO Editor', 'paksoft-seo' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %d: count */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '%d posts updated.', 'paksoft-seo' ), absint( $_GET['saved'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		echo '<form method="get" class="pkseo-bulk-filter"><input type="hidden" name="page" value="' . esc_attr( Admin::SLUG ) . '-bulk" /><select name="pt">';
		foreach ( $types as $k => $l ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $pt, $k, false ), esc_html( $l ) );
		}
		echo '</select> <select name="missing"><option value="">' . esc_html__( 'All', 'paksoft-seo' ) . '</option>';
		foreach ( array(
			'desc'  => __( 'Missing description', 'paksoft-seo' ),
			'title' => __( 'Missing SEO title', 'paksoft-seo' ),
			'kw'    => __( 'Missing keyword', 'paksoft-seo' ),
		) as $k => $l ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( $missing, $k, false ), esc_html( $l ) );
		}
		echo '</select> <input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search…', 'paksoft-seo' ) . '" /> <button class="button">' . esc_html__( 'Filter', 'paksoft-seo' ) . '</button></form>';

		$back = remove_query_arg( 'saved', esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="pkseo-bulk">';
		wp_nonce_field( 'pkseo_bulk_save' );
		echo '<input type="hidden" name="action" value="pkseo_bulk_save" /><input type="hidden" name="back" value="' . esc_attr( $back ) . '" />';

		echo '<div class="pkseo-bulk-bar">';
		if ( $ai ) {
			echo '<button type="button" class="button pkseo-bulk-ai" data-mode="empty">' . esc_html__( 'AI: fill empty fields on this page', 'paksoft-seo' ) . '</button> ';
			echo '<button type="button" class="button pkseo-bulk-ai" data-mode="all">' . esc_html__( 'AI: rewrite all on this page', 'paksoft-seo' ) . '</button> ';
			echo '<button type="button" class="button pkseo-bulk-stop" hidden>' . esc_html__( 'Stop', 'paksoft-seo' ) . '</button> ';
			echo '<span class="pkseo-bulk-progress" aria-live="polite"></span>';
		} else {
			echo '<span class="description">' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Tip: connect an AI provider (free options available) in %s to fill these automatically.', 'paksoft-seo' ), '<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG . '&tab=assistant' ) ) . '">' . esc_html__( 'AI Assistant', 'paksoft-seo' ) . '</a>' ) ) . '</span>';
		}
		echo ' <button class="button button-primary" style="float:right">' . esc_html__( 'Save changes', 'paksoft-seo' ) . '</button></div>';

		echo '<table class="widefat striped pkseo-bulk"><thead><tr><th>' . esc_html__( 'Post', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'SEO title', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Meta description', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Focus keyword', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Noindex', 'paksoft-seo' ) . '</th>' . ( $ai ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		if ( ! $q->posts ) {
			echo '<tr><td colspan="6">' . esc_html__( 'Nothing found.', 'paksoft-seo' ) . '</td></tr>';
		}
		foreach ( $q->posts as $p ) {
			if ( ! current_user_can( 'edit_post', $p->ID ) ) {
				continue;
			}
			$id = (int) $p->ID;
			printf( '<tr data-id="%d"><td><a href="%s"><strong>%s</strong></a><br /><span class="description">%s</span><input type="hidden" name="ids[]" value="%d" /></td>', absint( $id ), esc_url( (string) get_edit_post_link( $id ) ), esc_html( get_the_title( $p ) ?: __( '(no title)', 'paksoft-seo' ) ), esc_html( get_post_status_object( $p->post_status )->label ?? $p->post_status ), absint( $id ) );
			printf( '<td><input type="text" class="widefat pkseo-b-title" name="m[%1$d][title]" value="%2$s" placeholder="%3$s" maxlength="200" /><span class="pkseo-count-mini"></span></td>', absint( $id ), esc_attr( (string) Meta::post( $id, 'title' ) ), esc_attr( get_the_title( $p ) ) );
			printf( '<td><textarea class="widefat pkseo-b-desc" rows="2" name="m[%1$d][desc]">%2$s</textarea><span class="pkseo-count-mini"></span></td>', absint( $id ), esc_textarea( (string) Meta::post( $id, 'desc' ) ) );
			printf( '<td><input type="text" class="widefat pkseo-b-kw" name="m[%1$d][focus_kw]" value="%2$s" /></td>', absint( $id ), esc_attr( (string) Meta::post( $id, 'focus_kw' ) ) );
			printf( '<td><input type="checkbox" name="m[%1$d][noindex]" value="1" %2$s /></td>', absint( $id ), checked( (bool) Meta::post( $id, 'noindex' ), true, false ) );
			if ( $ai ) {
				echo '<td><button type="button" class="button button-small pkseo-bulk-row-ai" title="' . esc_attr__( 'Generate with AI', 'paksoft-seo' ) . '">AI</button></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></form>';

		$pages = (int) $q->max_num_pages;
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * Save.
	 */
	public static function save() {
		check_admin_referer( 'pkseo_bulk_save' );
		$rows  = isset( $_POST['m'] ) && is_array( $_POST['m'] ) ? wp_unslash( $_POST['m'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized by Meta::sanitize() below.
		$ids   = array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) );
		$count = 0;
		foreach ( $ids as $id ) {
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$row     = isset( $rows[ $id ] ) && is_array( $rows[ $id ] ) ? $rows[ $id ] : array();
			$row['noindex'] = empty( $row['noindex'] ) ? '' : '1';
			$changed = false;
			foreach ( array( 'title', 'desc', 'focus_kw', 'noindex' ) as $k ) {
				$new = Meta::sanitize( $row[ $k ] ?? '', Meta::POST_KEYS[ $k ] );
				$old = (string) Meta::post( $id, $k );
				if ( (string) $new === $old ) {
					continue;
				}
				$changed = true;
				if ( '' === (string) $new ) {
					delete_post_meta( $id, '_pkseo_' . $k );
				} else {
					update_post_meta( $id, '_pkseo_' . $k, $new );
				}
			}
			if ( $changed ) {
				++$count;
				clean_post_cache( $id );
			}
		}
		if ( $count ) {
			Purger::mark();
		}
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : admin_url( 'admin.php?page=' . Admin::SLUG . '-bulk' );
		wp_safe_redirect( add_query_arg( 'saved', $count, $back ) );
		exit;
	}
}
