<?php
/**
 * WP-CLI commands.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Paksoft SEO from the command line.
 */
final class CLI {

	/**
	 * Flush Paksoft SEO caches (sitemaps, feeds, redirects) in Redis / transients.
	 *
	 * ## EXAMPLES
	 *     wp paksoft flush
	 */
	public function flush() {
		Cache::flush_all();
		\WP_CLI::success( 'Paksoft SEO caches flushed.' );
	}

	/**
	 * Pre-build sitemaps into the object cache.
	 *
	 * ## EXAMPLES
	 *     wp paksoft warm
	 */
	public function warm() {
		$n = 0;
		foreach ( array_merge( array( 'index', 'news' ), Sitemaps::post_types(), Sitemaps::taxonomies() ) as $name ) {
			for ( $page = 1; $page <= 500; $page++ ) {
				$entry = Sitemaps::build( $name, $page );
				if ( null === $entry['xml'] ) {
					break;
				}
				Cache::set( 'sitemap', $name . ':' . $page, $entry );
				++$n;
				if ( in_array( $name, array( 'index', 'news' ), true ) || false === strpos( $entry['xml'], '<url>' ) ) {
					break;
				}
			}
		}
		\WP_CLI::success( "Warmed {$n} sitemap files." );
	}

	/**
	 * Import SEO data from another plugin.
	 *
	 * ## OPTIONS
	 * <source>
	 * : yoast, rankmath or aioseo
	 *
	 * ## EXAMPLES
	 *     wp paksoft import rankmath
	 *
	 * @param array $args Args.
	 */
	public function import( $args ) {
		$counts = Importer::run( sanitize_key( $args[0] ) );
		\WP_CLI::success( sprintf( 'Imported %d post values and %d term values.', $counts['posts'], $counts['terms'] ) );
	}

	/**
	 * Submit URLs to IndexNow.
	 *
	 * ## OPTIONS
	 * <url>...
	 * : One or more URLs.
	 *
	 * @param array $args Args.
	 */
	public function indexnow( $args ) {
		$res = IndexNow::submit( $args );
		if ( is_wp_error( $res ) ) {
			\WP_CLI::error( $res->get_error_message() );
		}
		\WP_CLI::success( 'IndexNow responded HTTP ' . $res );
	}

	/**
	 * Fill missing SEO with the configured AI provider.
	 *
	 * ## OPTIONS
	 *
	 * [<post_id>...]
	 * : Post IDs. Omit to process published posts missing a description.
	 *
	 * [--limit=<n>]
	 * : Max posts when no IDs are given. Default 50.
	 *
	 * [--overwrite]
	 * : Replace existing values too.
	 *
	 * ## EXAMPLES
	 *
	 *     wp paksoft ai --limit=100
	 *     wp paksoft ai 12 34 --overwrite
	 *
	 * @param array $args  IDs.
	 * @param array $assoc Flags.
	 */
	public function ai( $args, $assoc ) {
		if ( ! AI::enabled() ) {
			\WP_CLI::error( 'Set up the AI assistant first (Paksoft SEO → Settings → AI Assistant).' );
		}
		$ids = array_map( 'absint', $args );
		if ( ! $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => Sitemaps::post_types() ?: array( 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => (int) ( $assoc['limit'] ?? 50 ),
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => '_pkseo_desc',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
		}
		$ok = 0;
		foreach ( $ids as $id ) {
			$res = AI::run( 'all', $id );
			if ( is_wp_error( $res ) ) {
				\WP_CLI::warning( "#$id: " . $res->get_error_message() );
				sleep( 5 );
				continue;
			}
			$saved = AI::apply( $id, $res, empty( $assoc['overwrite'] ) );
			\WP_CLI::log( "#$id " . get_the_title( $id ) . ' → ' . ( $saved ? implode( ', ', $saved ) : 'nothing new' ) );
			++$ok;
			usleep( 500000 );
		}
		Purger::mark();
		\WP_CLI::success( "$ok posts processed." );
	}
}
