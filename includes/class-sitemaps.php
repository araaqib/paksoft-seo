<?php
/**
 * XML sitemaps: index, post types, taxonomies, authors, images and Google News.
 * Served directly from parse_request (no main WP_Query), cached in Redis/object cache,
 * with ETag/Last-Modified/s-maxage headers for Nginx & Cloudflare edge caching.
 *
 * URLs:
 *   /sitemap_index.xml
 *   /{post-type}-sitemap.xml, /{post-type}-sitemap2.xml ...
 *   /{taxonomy}-sitemap.xml
 *   /author-sitemap.xml
 *   /sitemap-news.xml          (Google News / Bing News)
 *   /sitemap.xml & /wp-sitemap.xml  => 301 to /sitemap_index.xml
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Sitemaps {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'handle' ), 1 );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_trailing_slash' ), 10, 2 );
	}

	/**
	 * Rewrite rules.
	 */
	public static function add_rewrites() {
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?pkseo_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemap-news\.xml$', 'index.php?pkseo_sitemap=news', 'top' );
		add_rewrite_rule( '^sitemap-video\.xml$', 'index.php?pkseo_sitemap=video', 'top' );
		add_rewrite_rule( '^(?:wp-)?sitemap\.xml$', 'index.php?pkseo_sitemap=redirect', 'top' );
		add_rewrite_rule( '^pkseo-sitemap\.xsl$', 'index.php?pkseo_sitemap=xsl', 'top' );
		add_rewrite_rule( '^([a-z0-9_-]+?)-sitemap([0-9]+)?\.xml$', 'index.php?pkseo_sitemap=$matches[1]&pkseo_page=$matches[2]', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'pkseo_sitemap';
		$vars[] = 'pkseo_page';
		return $vars;
	}

	/**
	 * Prevent WordPress adding a trailing slash to .xml URLs.
	 *
	 * @param string $redirect  Redirect URL.
	 * @param string $requested Requested URL.
	 * @return string|false
	 */
	public static function no_trailing_slash( $redirect, $requested ) {
		return preg_match( '/\.(xml|xsl)$/', (string) wp_parse_url( $requested, PHP_URL_PATH ) ) ? false : $redirect;
	}

	/**
	 * Public URL of a sitemap file.
	 *
	 * @param string $name Sitemap name (post type, taxonomy, author, index, news).
	 * @param int    $page Page.
	 * @return string
	 */
	public static function url( $name, $page = 1 ) {
		$pretty = (bool) get_option( 'permalink_structure' );
		if ( 'index' === $name ) {
			return $pretty ? home_url( '/sitemap_index.xml' ) : add_query_arg( 'pkseo_sitemap', 'index', home_url( '/' ) );
		}
		if ( 'news' === $name || 'video' === $name ) {
			return $pretty ? home_url( '/sitemap-' . $name . '.xml' ) : add_query_arg( 'pkseo_sitemap', $name, home_url( '/' ) );
		}
		if ( $pretty ) {
			return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? $page : '' ) . '.xml' );
		}
		return add_query_arg(
			array(
				'pkseo_sitemap' => $name,
				'pkseo_page'    => $page > 1 ? $page : null,
			),
			home_url( '/' )
		);
	}

	/**
	 * Enabled, indexable post types.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$out = array();
		foreach ( (array) Options::get( 'sitemap_post_types', array() ) as $pt ) {
			if ( post_type_exists( $pt ) && is_post_type_viewable( $pt ) && 'attachment' !== $pt && ! Options::get( 'pt_noindex.' . $pt ) ) {
				$out[] = $pt;
			}
		}
		return $out;
	}

	/**
	 * Enabled, indexable taxonomies.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		$out = array();
		foreach ( (array) Options::get( 'sitemap_taxonomies', array() ) as $tax ) {
			if ( taxonomy_exists( $tax ) && is_taxonomy_viewable( $tax ) && ! Options::get( 'tax_noindex.' . $tax ) ) {
				$out[] = $tax;
			}
		}
		return $out;
	}

	/**
	 * Request router.
	 *
	 * @param \WP $wp WP instance.
	 */
	public static function handle( $wp ) {
		if ( empty( $wp->query_vars['pkseo_sitemap'] ) ) {
			return;
		}
		$name = sanitize_key( $wp->query_vars['pkseo_sitemap'] );
		$page = max( 1, (int) ( isset( $wp->query_vars['pkseo_page'] ) ? $wp->query_vars['pkseo_page'] : 1 ) );

		if ( 'redirect' === $name ) {
			wp_safe_redirect( self::url( 'index' ), 301, 'Paksoft SEO' );
			exit;
		}
		if ( 'xsl' === $name ) {
			self::send_xsl();
		}

		$ttl   = 'news' === $name ? 300 : (int) Options::get( 'cache_ttl', 3600 );
		$key   = $name . ':' . $page;
		$entry = Cache::get( 'sitemap', $key );

		if ( false === $entry ) {
			$entry = self::build( $name, $page );
			Cache::set( 'sitemap', $key, $entry, $ttl );
		}

		if ( null === $entry['xml'] ) {
			status_header( 404 );
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex', true );
			echo 'Sitemap not found.';
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		Cache::http_headers( $entry['lastmod'], $entry['xml'], min( 300, $ttl ), $ttl );
		echo $entry['xml']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with self::x().
		exit;
	}

	/**
	 * Build a sitemap. Returns array( 'xml' => string|null, 'lastmod' => int ).
	 *
	 * @param string $name Name.
	 * @param int    $page Page.
	 * @return array
	 */
	public static function build( $name, $page ) {
		if ( 'index' === $name ) {
			return self::build_index();
		}
		if ( 'news' === $name ) {
			return Options::get( 'news_sitemap_enable' ) ? self::build_news() : array( 'xml' => null, 'lastmod' => 0 );
		}
		if ( 'video' === $name ) {
			if ( ! Options::get( 'sitemap_video' ) ) {
				return array(
					'xml'     => null,
					'lastmod' => 0,
				);
			}
			list( $body, $newest ) = Video::sitemap_body( array( __CLASS__, 'x' ) );
			return array(
				'xml'     => self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n" . $body . '</urlset>',
				'lastmod' => $newest,
			);
		}
		if ( in_array( $name, self::post_types(), true ) ) {
			return self::build_posts( $name, $page );
		}
		if ( in_array( $name, self::taxonomies(), true ) ) {
			return self::build_terms( $name, $page );
		}
		if ( 'author' === $name && self::authors_enabled() ) {
			return self::build_authors( $page );
		}
		return array(
			'xml'     => null,
			'lastmod' => 0,
		);
	}

	/**
	 * Author sitemap on?
	 *
	 * @return bool
	 */
	private static function authors_enabled() {
		return Options::get( 'sitemap_authors' ) && ! Options::get( 'noindex_author' );
	}

	/**
	 * XML-escape.
	 *
	 * @param string $s String.
	 * @return string
	 */
	public static function x( $s ) {
		return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * ISO 8601 date from a GMT mysql date.
	 *
	 * @param string $gmt GMT date.
	 * @return string
	 */
	private static function w3c( $gmt ) {
		return gmdate( 'c', strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * XML header with stylesheet.
	 *
	 * @return string
	 */
	private static function head() {
		$xsl = get_option( 'permalink_structure' ) ? home_url( '/pkseo-sitemap.xsl' ) : add_query_arg( 'pkseo_sitemap', 'xsl', home_url( '/' ) );
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . self::x( $xsl ) . '"?>' . "\n";
	}

	/**
	 * Sitemap index.
	 *
	 * @return array
	 */
	private static function build_index() {
		global $wpdb;
		$max     = self::max_urls();
		$items   = array();
		$newest  = 0;

		foreach ( self::post_types() as $pt ) {
			$count = (int) wp_count_posts( $pt )->publish;
			if ( 'page' === $pt && 'posts' === get_option( 'show_on_front' ) ) {
				++$count;
			}
			if ( ! $count ) {
				continue;
			}
			$last   = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $pt ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ts     = $last ? strtotime( $last . ' UTC' ) : 0;
			$newest = max( $newest, $ts );
			$pages  = (int) ceil( $count / $max );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array( self::url( $pt, $i ), $ts );
			}
		}

		foreach ( self::taxonomies() as $tax ) {
			$count = (int) wp_count_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
				)
			);
			$pages = (int) ceil( $count / $max );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array( self::url( $tax, $i ), 0 );
			}
		}

		if ( self::authors_enabled() ) {
			$count = count( self::author_ids( 0, 0 ) );
			$pages = (int) ceil( $count / $max );
			for ( $i = 1; $i <= $pages; $i++ ) {
				$items[] = array( self::url( 'author', $i ), 0 );
			}
		}

		if ( Options::get( 'news_sitemap_enable' ) ) {
			$items[] = array( self::url( 'news' ), $newest );
		}
		if ( Options::get( 'sitemap_video' ) && Video::has_videos() ) {
			$items[] = array( self::url( 'video' ), 0 );
		}

		/**
		 * Add external sitemaps: array( array( url, unix_lastmod ) ).
		 */
		$items = apply_filters( 'paksoft_seo_sitemap_index', $items );

		$xml = self::head() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $items as $item ) {
			$xml .= "\t<sitemap>\n\t\t<loc>" . self::x( $item[0] ) . "</loc>\n";
			if ( ! empty( $item[1] ) ) {
				$xml .= "\t\t<lastmod>" . gmdate( 'c', (int) $item[1] ) . "</lastmod>\n";
			}
			$xml .= "\t</sitemap>\n";
		}
		$xml .= '</sitemapindex>';

		return array(
			'xml'     => $xml,
			'lastmod' => $newest,
		);
	}

	/**
	 * URLs per sitemap page.
	 *
	 * @return int
	 */
	private static function max_urls() {
		return max( 10, min( 50000, (int) Options::get( 'sitemap_max', 1000 ) ) );
	}

	/**
	 * Excluded post IDs.
	 *
	 * @return int[]
	 */
	private static function excluded_ids() {
		return array_filter( array_map( 'absint', explode( ',', (string) Options::get( 'sitemap_exclude' ) ) ) );
	}

	/**
	 * Post type sitemap page.
	 *
	 * @param string $pt   Post type.
	 * @param int    $page Page.
	 * @return array
	 */
	private static function build_posts( $pt, $page ) {
		$max = self::max_urls();
		$q   = new \WP_Query(
			array(
				'post_type'              => $pt,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => $max,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'post__not_in'           => self::excluded_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => true,
				'update_post_meta_cache' => true,
				'lang'                   => '', // Polylang: all languages.
				'suppress_filters'       => true, // WPML: all languages.
				'lazy_load_term_meta'    => false,
			)
		);
		if ( ! $q->posts && $page > 1 ) {
			return array(
				'xml'     => null,
				'lastmod' => 0,
			);
		}
		$images = (bool) Options::get( 'sitemap_images' );
		if ( $images ) {
			update_post_thumbnail_cache( $q );
		}

		$front  = (int) get_option( 'page_on_front' );
		$newest = 0;
		$xml    = self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		if ( 'page' === $pt && 1 === $page && 'posts' === get_option( 'show_on_front' ) ) {
			$xml .= "\t<url>\n\t\t<loc>" . self::x( home_url( '/' ) ) . "</loc>\n\t</url>\n";
		}

		foreach ( $q->posts as $post ) {
			if ( Meta::post( $post->ID, 'noindex' ) || Meta::post( $post->ID, 'canonical' ) ) {
				continue; // noindexed or canonicalised elsewhere.
			}
			$loc    = $post->ID === $front ? home_url( '/' ) : get_permalink( $post );
			$ts     = strtotime( $post->post_modified_gmt . ' UTC' );
			$newest = max( $newest, $ts );
			$xml   .= "\t<url>\n\t\t<loc>" . self::x( $loc ) . "</loc>\n\t\t<lastmod>" . self::w3c( $post->post_modified_gmt ) . "</lastmod>\n";
			if ( $images ) {
				$img = Meta::post( $post->ID, 'og_image' );
				if ( ! $img && has_post_thumbnail( $post ) ) {
					$img = get_the_post_thumbnail_url( $post, 'full' );
				}
				if ( $img ) {
					$xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::x( $img ) . "</image:loc>\n\t\t</image:image>\n";
				}
			}
			$xml .= "\t</url>\n";
		}
		$xml .= '</urlset>';

		return array(
			'xml'     => $xml,
			'lastmod' => $newest,
		);
	}

	/**
	 * Taxonomy sitemap page.
	 *
	 * @param string $tax  Taxonomy.
	 * @param int    $page Page.
	 * @return array
	 */
	private static function build_terms( $tax, $page ) {
		$max   = self::max_urls();
		$terms = get_terms(
			array(
				'taxonomy'               => $tax,
				'hide_empty'             => true,
				'number'                 => $max,
				'offset'                 => ( $page - 1 ) * $max,
				'orderby'                => 'term_id',
				'update_term_meta_cache' => true,
				'lang'                   => '',
			)
		);
		if ( is_wp_error( $terms ) || ( ! $terms && $page > 1 ) ) {
			return array(
				'xml'     => null,
				'lastmod' => 0,
			);
		}
		$xml = self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $terms as $term ) {
			if ( Meta::term( $term->term_id, 'noindex' ) || Meta::term( $term->term_id, 'canonical' ) ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$xml .= "\t<url>\n\t\t<loc>" . self::x( $link ) . "</loc>\n\t</url>\n";
			}
		}
		$xml .= '</urlset>';
		return array(
			'xml'     => $xml,
			'lastmod' => 0,
		);
	}

	/**
	 * Author IDs with published posts.
	 *
	 * @param int $number Limit (0 = all).
	 * @param int $offset Offset.
	 * @return int[]
	 */
	private static function author_ids( $number, $offset ) {
		$args = array(
			'has_published_posts' => self::post_types() ?: array( 'post' ),
			'fields'              => 'ID',
			'orderby'             => 'ID',
		);
		if ( $number ) {
			$args['number'] = $number;
			$args['offset'] = $offset;
		}
		return array_map( 'intval', get_users( $args ) );
	}

	/**
	 * Author sitemap.
	 *
	 * @param int $page Page.
	 * @return array
	 */
	private static function build_authors( $page ) {
		$max = self::max_urls();
		$ids = self::author_ids( $max, ( $page - 1 ) * $max );
		if ( ! $ids && $page > 1 ) {
			return array(
				'xml'     => null,
				'lastmod' => 0,
			);
		}
		$xml = self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $ids as $id ) {
			$xml .= "\t<url>\n\t\t<loc>" . self::x( get_author_posts_url( $id ) ) . "</loc>\n\t</url>\n";
		}
		$xml .= '</urlset>';
		return array(
			'xml'     => $xml,
			'lastmod' => 0,
		);
	}

	/**
	 * Google News language code (ISO 639, zh-cn / zh-tw exceptions).
	 *
	 * @return string
	 */
	public static function news_language() {
		$lang = trim( (string) Options::get( 'news_language' ) );
		if ( $lang ) {
			return strtolower( $lang );
		}
		$locale = get_locale();
		if ( 'zh_CN' === $locale ) {
			return 'zh-cn';
		}
		if ( in_array( $locale, array( 'zh_TW', 'zh_HK' ), true ) ) {
			return 'zh-tw';
		}
		return strtolower( substr( $locale, 0, strpos( $locale . '_', '_' ) ) );
	}

	/**
	 * News query args (articles from the last 48 hours) – shared with the news feed.
	 *
	 * @param int  $limit     Limit.
	 * @param bool $last_48h  Restrict to 48 hours.
	 * @return array
	 */
	public static function news_query_args( $limit, $last_48h = true ) {
		$args = array(
			'post_type'              => (array) Options::get( 'news_post_types', array( 'post' ) ),
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => $limit,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => true,
			'lang'                   => '',
		);
		if ( $last_48h ) {
			$args['date_query'] = array(
				array(
					'column'    => 'post_date_gmt',
					'after'     => gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ),
					'inclusive' => true,
				),
			);
		}
		$exclude = array_filter( array_map( 'absint', explode( ',', (string) Options::get( 'news_exclude_terms' ) ) ) );
		if ( $exclude ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'category',
					'field'    => 'term_id',
					'terms'    => $exclude,
					'operator' => 'NOT IN',
				),
			);
		}
		return apply_filters( 'paksoft_seo_news_query_args', $args );
	}

	/**
	 * Google News sitemap (max 1000 articles, last 48 hours).
	 *
	 * @return array
	 */
	private static function build_news() {
		$q      = new \WP_Query( self::news_query_args( 1000 ) );
		$name   = Options::get( 'news_name' ) ?: wp_strip_all_tags( get_bloginfo( 'name' ), true );
		$lang   = self::news_language();
		$images = (bool) Options::get( 'sitemap_images' );
		if ( $images ) {
			update_post_thumbnail_cache( $q );
		}
		$newest = 0;
		$xml    = self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";

		foreach ( $q->posts as $post ) {
			if ( Meta::post( $post->ID, 'noindex' ) || Meta::post( $post->ID, 'news_exclude' ) ) {
				continue;
			}
			$newest = max( $newest, strtotime( $post->post_modified_gmt . ' UTC' ) );
			$xml   .= "\t<url>\n\t\t<loc>" . self::x( get_permalink( $post ) ) . "</loc>\n";
			$xml   .= "\t\t<news:news>\n\t\t\t<news:publication>\n\t\t\t\t<news:name>" . self::x( $name ) . "</news:name>\n\t\t\t\t<news:language>" . self::x( $lang ) . "</news:language>\n\t\t\t</news:publication>\n";
			$xml   .= "\t\t\t<news:publication_date>" . self::w3c( $post->post_date_gmt ) . "</news:publication_date>\n";
			$xml   .= "\t\t\t<news:title>" . self::x( wp_strip_all_tags( get_the_title( $post ), true ) ) . "</news:title>\n\t\t</news:news>\n";
			if ( $images && has_post_thumbnail( $post ) ) {
				$xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::x( get_the_post_thumbnail_url( $post, 'full' ) ) . "</image:loc>\n\t\t</image:image>\n";
			}
			$xml .= "\t</url>\n";
		}
		$xml .= '</urlset>';

		return array(
			'xml'     => $xml,
			'lastmod' => $newest,
		);
	}

	/**
	 * Serve the XSL stylesheet.
	 */
	private static function send_xsl() {
		$file = PKSEO_DIR . 'assets/xsl/sitemap.xsl';
		$body = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		status_header( 200 );
		header( 'Content-Type: text/xsl; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex', true );
		Cache::http_headers( filemtime( $file ), $body, DAY_IN_SECONDS, WEEK_IN_SECONDS );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Sitemap URLs that should be purged from CDN after content changes.
	 *
	 * @param string $post_type Optional post type that changed.
	 * @return string[]
	 */
	public static function purge_urls( $post_type = '' ) {
		$urls = array( self::url( 'index' ) );
		if ( Options::get( 'news_sitemap_enable' ) ) {
			$urls[] = self::url( 'news' );
		}
		if ( Options::get( 'sitemap_video' ) ) {
			$urls[] = self::url( 'video' );
		}
		if ( $post_type && in_array( $post_type, self::post_types(), true ) ) {
			$pages = (int) ceil( max( 1, (int) wp_count_posts( $post_type )->publish ) / self::max_urls() );
			for ( $i = 1; $i <= min( $pages, 20 ); $i++ ) {
				$urls[] = self::url( $post_type, $i );
			}
		}
		return $urls;
	}
}
