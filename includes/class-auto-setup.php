<?php
/**
 * Zero-configuration setup.
 *
 * Runs once after activation (and once after updating from a version without it):
 * it studies the site (shop / news / blog / business, brand, logo, social profiles,
 * language, store address, other SEO plugins …) and picks the recommended settings
 * so a beginner never has to open the settings screen.
 *
 * Only settings that are still empty or at their factory default are changed, so
 * anything the site owner chose by hand is never overwritten.
 *
 * When an AI provider is connected (now or later) a second, AI phase runs in the
 * background: homepage title/description in the site's language, and missing
 * titles/descriptions/keywords for existing content, a few posts at a time so free
 * plans and rate limits are respected.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Auto_Setup {

	const REPORT   = 'pkseo_setup_report';
	const DONE     = 'pkseo_setup_done';
	const AI_DONE  = 'pkseo_setup_ai_done';
	const BACKFILL = 'pkseo_ai_backfill_state';

	/** Posts the AI fills per background run (free tiers allow ~15 requests/minute). */
	const BATCH = 8;

	/** Upper limit of existing posts the AI fills automatically. */
	const BACKFILL_MAX = 300;

	/**
	 * Report lines collected during a run.
	 *
	 * @var array
	 */
	private static $lines = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ), 5 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'pkseo_setup_scan', array( __CLASS__, 'scan_videos' ) );
		add_action( 'pkseo_ai_setup', array( __CLASS__, 'ai_phase' ) );
		add_action( 'pkseo_ai_backfill', array( __CLASS__, 'ai_backfill' ) );
		add_action( 'update_option_' . Options::KEY, array( __CLASS__, 'options_changed' ), 10, 2 );
	}

	/**
	 * Run once, on the first admin page an administrator opens after activation (or after
	 * updating from a version without this feature). Themes, post types and other plugins
	 * are all loaded at that point, unlike during the activation request.
	 */
	public static function maybe_run() {
		if ( get_option( self::DONE ) || wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		update_option( self::DONE, time() ); // Set first so a slow run can never repeat.
		self::run();
	}

	/* ------------------------------------------------------------------ */
	/* Main run                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Detect and apply recommended settings.
	 *
	 * @return array Report.
	 */
	public static function run() {
		self::$lines = array();
		$saved       = get_option( Options::KEY, array() );
		$saved       = is_array( $saved ) ? $saved : array();
		$opts        = $saved;
		$type        = self::site_type();
		$name        = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$labels      = array(
			'shop'     => __( 'online shop', 'paksoft-seo' ),
			'news'     => __( 'news website', 'paksoft-seo' ),
			'blog'     => __( 'blog', 'paksoft-seo' ),
			'business' => __( 'business website', 'paksoft-seo' ),
		);
		/* translators: %s: site type, e.g. "online shop" */
		self::line( sprintf( __( 'Detected site type: %s.', 'paksoft-seo' ), $labels[ $type ] ) );

		// Brand / knowledge graph.
		self::set( $opts, 'kg_name', $name, __( 'Organization name', 'paksoft-seo' ) );
		$logo = self::logo_url();
		self::set( $opts, 'kg_logo', $logo, __( 'Logo for Google (from your theme)', 'paksoft-seo' ) );
		$share = self::share_image( $logo );
		self::set( $opts, 'og_default_image', $share, __( 'Default image for Facebook / WhatsApp / X shares', 'paksoft-seo' ) );

		$social = self::social_profiles();
		if ( $social ) {
			self::set( $opts, 'kg_same_as', implode( "\n", $social ), __( 'Social profiles linked to your brand', 'paksoft-seo' ) );
			foreach ( $social as $url ) {
				if ( preg_match( '~^https?://(?:www\.)?(?:x|twitter)\.com/([A-Za-z0-9_]{1,15})/?$~i', $url, $m ) ) {
					self::set( $opts, 'twitter_site', $m[1], __( 'X (Twitter) username', 'paksoft-seo' ) );
					break;
				}
			}
		}

		// Homepage.
		$desc = self::home_description( $type, $name );
		self::set( $opts, 'home_desc', $desc, __( 'Homepage meta description', 'paksoft-seo' ) . ': "' . $desc . '"' );
		if ( isset( $opts['home_desc'] ) && $desc === $opts['home_desc'] ) {
			update_option( 'pkseo_setup_home_desc', $desc, false );
		}
		if ( '' === trim( (string) get_bloginfo( 'description' ) ) ) {
			$topics = self::top_terms( 'shop' === $type ? 'product_cat' : 'category', 2 );
			if ( $topics ) {
				$title = '%%sitename%% %%sep%% ' . implode( ' & ', $topics );
				self::set( $opts, 'home_title', $title, __( 'Homepage title', 'paksoft-seo' ) );
				if ( isset( $opts['home_title'] ) && $title === $opts['home_title'] ) {
					update_option( 'pkseo_setup_home_title', $title, false );
				}
			}
		}

		// Sitemaps: every public content type that has content.
		$types = self::content_types();
		if ( $types ) {
			self::set( $opts, 'sitemap_post_types', $types, __( 'Sitemap content types', 'paksoft-seo' ) . ': ' . implode( ', ', $types ) );
		}
		$taxes = self::useful_taxonomies();
		if ( $taxes ) {
			self::set( $opts, 'sitemap_taxonomies', $taxes, __( 'Sitemap categories', 'paksoft-seo' ) . ': ' . implode( ', ', $taxes ) );
		}

		// Thin archives out of Google.
		if ( self::author_count() <= 1 ) {
			self::set( $opts, 'noindex_author', 1, __( 'Author archive hidden from Google (single-author site, avoids duplicate pages)', 'paksoft-seo' ) );
		}

		// Article schema / Google News.
		$pt_schema = isset( $opts['pt_schema'] ) && is_array( $opts['pt_schema'] ) ? $opts['pt_schema'] : Options::defaults()['pt_schema'];
		if ( 'news' === $type ) {
			if ( empty( $saved['pt_schema']['post'] ) || 'BlogPosting' === $saved['pt_schema']['post'] ) {
				$pt_schema['post'] = 'NewsArticle';
				$opts['pt_schema'] = $pt_schema;
				self::line( __( 'Posts marked as NewsArticle for Google News / Top Stories.', 'paksoft-seo' ) );
			}
			self::set( $opts, 'news_sitemap_enable', 1, __( 'Google News & Bing News sitemap', 'paksoft-seo' ) );
			self::set( $opts, 'news_name', $name, __( 'News publication name', 'paksoft-seo' ) );
			self::set( $opts, 'news_language', self::language(), __( 'News language', 'paksoft-seo' ) );
		}

		// WooCommerce store address => Local business.
		if ( 'shop' === $type ) {
			self::store_address( $opts );
		}

		// The llms.txt guide is a local file served by this site; nothing is sent anywhere.
		self::set( $opts, 'llms_enable', 1, __( 'llms.txt guide for ChatGPT, Claude and Perplexity', 'paksoft-seo' ) );

		// Features that contact outside services or change existing data are never switched on here;
		// they are offered as opt-in buttons in the setup box (Status tab).
		foreach ( Importer::available() as $label ) {
			/* translators: %s: plugin name */
			self::line( sprintf( __( '%s data found. You can import it in one click from the Tools tab (nothing is imported automatically).', 'paksoft-seo' ), $label ) );
		}

		// Environment notes.
		if ( isset( $_SERVER['HTTP_CF_RAY'] ) ) {
			self::line( __( 'Cloudflare detected: sitemaps and robots.txt send edge-cache headers. Optional: add a Cloudflare API token (Performance tab) for instant cache purge.', 'paksoft-seo' ) );
		}
		if ( wp_using_ext_object_cache() ) {
			self::line( __( 'Redis / Memcached object cache detected: sitemaps are cached in memory.', 'paksoft-seo' ) );
		}
		if ( ! get_option( 'blog_public' ) ) {
			self::line( __( 'Warning: "Discourage search engines" is on in Settings → Reading, so Google will not index the site.', 'paksoft-seo' ) );
		}

		update_option( Options::KEY, $opts );
		Options::reset();
		update_option( 'paksoft_seo_flush_rewrite', 1 );
		Cache::flush_all();

		$report = array(
			'time'  => time(),
			'type'  => $type,
			'lines' => self::$lines,
			'ai'    => array(),
		);
		update_option( self::REPORT, $report, false );
		update_option( self::DONE, time() );

		if ( ! wp_next_scheduled( 'pkseo_setup_scan' ) ) {
			wp_schedule_single_event( time() + 20, 'pkseo_setup_scan' );
		}
		if ( self::ai_allowed() ) {
			self::queue_ai();
		}
		return $report;
	}

	/**
	 * Set an option only if the owner has not changed it.
	 *
	 * @param array  $opts  Options (by reference).
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @param string $label What it is, for the report.
	 */
	private static function set( array &$opts, $key, $value, $label ) {
		if ( '' === $value || array() === $value || null === $value ) {
			return;
		}
		$defaults = Options::defaults();
		$current  = array_key_exists( $key, $opts ) ? $opts[ $key ] : ( $defaults[ $key ] ?? null );
		$untouched = ! array_key_exists( $key, $opts ) || '' === $current || array() === $current || ( array_key_exists( $key, $defaults ) && $current == $defaults[ $key ] ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- arrays/ints from the form.
		if ( ! $untouched || $current === $value ) {
			return;
		}
		$opts[ $key ] = $value;
		self::line( $label );
	}

	/**
	 * Add a report line.
	 *
	 * @param string $text Text.
	 */
	private static function line( $text ) {
		self::$lines[] = $text;
	}

	/* ------------------------------------------------------------------ */
	/* Detection                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Shop, news, blog or business.
	 *
	 * @return string
	 */
	public static function site_type() {
		if ( class_exists( 'WooCommerce' ) || post_type_exists( 'product' ) && (int) wp_count_posts( 'product' )->publish > 0 ) {
			return 'shop';
		}
		$posts = (int) wp_count_posts( 'post' )->publish;
		$month = get_posts(
			array(
				'post_type'        => 'post',
				'numberposts'      => 60,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'date_query'       => array( array( 'after' => '30 days ago' ) ),
			)
		);
		$news_cat = false;
		foreach ( array( 'news', 'latest-news', 'breaking-news', 'khabrain' ) as $slug ) {
			if ( term_exists( $slug, 'category' ) ) {
				$news_cat = true;
				break;
			}
		}
		if ( $posts >= 20 && ( count( $month ) >= 30 || ( $news_cat && count( $month ) >= 8 ) ) ) {
			return 'news';
		}
		return $posts >= 5 ? 'blog' : 'business';
	}

	/**
	 * Logo URL from the theme / site icon.
	 *
	 * @return string
	 */
	private static function logo_url() {
		$id = (int) get_theme_mod( 'custom_logo' );
		if ( $id ) {
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( $url ) {
				return $url;
			}
		}
		return (string) get_site_icon_url( 512 );
	}

	/**
	 * Best default share image.
	 *
	 * @param string $logo Logo fallback.
	 * @return string
	 */
	private static function share_image( $logo ) {
		$front = (int) get_option( 'page_on_front' );
		if ( $front && has_post_thumbnail( $front ) ) {
			return (string) get_the_post_thumbnail_url( $front, 'full' );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			$shop = (int) wc_get_page_id( 'shop' );
			if ( $shop > 0 && has_post_thumbnail( $shop ) ) {
				return (string) get_the_post_thumbnail_url( $shop, 'full' );
			}
		}
		$header = get_header_image();
		if ( $header ) {
			return (string) $header;
		}
		return $logo;
	}

	/**
	 * Social profile URLs found in menus, widgets, theme settings and footer templates.
	 *
	 * @return string[]
	 */
	public static function social_profiles() {
		$haystack = '';
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				$haystack .= ' ' . $item->url;
			}
		}
		$haystack .= ' ' . wp_json_encode( get_theme_mods() );
		foreach ( array( 'widget_text', 'widget_block', 'widget_custom_html', 'widget_social_icons', 'woocommerce_email_footer_text' ) as $o ) {
			$haystack .= ' ' . wp_json_encode( get_option( $o ) );
		}
		$parts = get_posts(
			array(
				'post_type'        => array( 'wp_template_part', 'wp_navigation', 'wp_block' ),
				'numberposts'      => 30,
				'suppress_filters' => true,
			)
		);
		foreach ( $parts as $p ) {
			$haystack .= ' ' . $p->post_content;
		}
		$front = (int) get_option( 'page_on_front' );
		if ( $front ) {
			$haystack .= ' ' . get_post_field( 'post_content', $front );
		}
		foreach ( get_posts( array( 'post_type' => 'elementor_library', 'numberposts' => 20, 'fields' => 'ids', 'suppress_filters' => true ) ) as $id ) {
			$haystack .= ' ' . (string) get_post_meta( $id, '_elementor_data', true );
		}
		$haystack = str_replace( '\\/', '/', $haystack );

		$found = array();
		if ( preg_match_all( '~https?://(?:www\.|m\.)?(facebook\.com|fb\.com|instagram\.com|x\.com|twitter\.com|youtube\.com|linkedin\.com|tiktok\.com|pinterest\.com|threads\.net|t\.me|wa\.me)/[^\s"\'<>\\\\)\]]+~i', $haystack, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$url    = rtrim( $hit[0], '/.,;' );
				$domain = strtolower( str_replace( array( 'fb.com', 'twitter.com' ), array( 'facebook.com', 'x.com' ), $hit[1] ) );
				$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
				if ( isset( $found[ $domain ] ) || in_array( $domain, array( 'wa.me' ), true ) ) {
					continue;
				}
				if ( preg_match( '~/(sharer|share|intent|dialog|plugins|tr|embed|watch|hashtag|p|reel|status|search|login|home\.php)(/|$|\.php)~i', $path ) || strlen( trim( $path, '/' ) ) < 2 || false !== strpos( $url, '?u=' ) ) {
					continue;
				}
				$found[ $domain ] = esc_url_raw( $url );
			}
		}
		return array_slice( array_values( array_filter( $found ) ), 0, 8 );
	}

	/**
	 * Homepage description from tagline and main categories.
	 *
	 * @param string $type Site type.
	 * @param string $name Site name.
	 * @return string
	 */
	private static function home_description( $type, $name ) {
		$tagline = trim( wp_strip_all_tags( (string) get_bloginfo( 'description' ) ) );
		$terms   = self::top_terms( 'shop' === $type ? 'product_cat' : 'category', 4 );
		$list    = self::human_list( $terms );
		switch ( $type ) {
			case 'shop':
				/* translators: 1: product categories, 2: site name */
				$desc = $list ? sprintf( __( 'Shop %1$s online at %2$s.', 'paksoft-seo' ), $list, $name ) : '';
				break;
			case 'news':
				/* translators: 1: topics, 2: site name */
				$desc = $list ? sprintf( __( 'Latest news and updates on %1$s from %2$s.', 'paksoft-seo' ), $list, $name ) : '';
				break;
			case 'blog':
				/* translators: 1: site name, 2: topics */
				$desc = $list ? sprintf( __( '%1$s: articles and guides about %2$s.', 'paksoft-seo' ), $name, $list ) : '';
				break;
			default:
				$desc = '';
		}
		if ( $tagline ) {
			$desc = trim( $desc . ' ' . rtrim( $tagline, '.' ) . '.' );
		}
		if ( ! $desc ) {
			$front = (int) get_option( 'page_on_front' );
			$desc  = $front ? Replacer::excerpt( get_post( $front ), 155 ) : '';
		}
		return self::trim_words( $desc, 155 );
	}

	/**
	 * Biggest terms of a taxonomy (names), skipping "Uncategorized".
	 *
	 * @param string $tax   Taxonomy.
	 * @param int    $count How many.
	 * @return string[]
	 */
	private static function top_terms( $tax, $count ) {
		if ( ! taxonomy_exists( $tax ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => $count + 2,
				'hide_empty' => true,
			)
		);
		$out = array();
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			if ( in_array( $t->slug, array( 'uncategorized', 'uncategorised', 'general' ), true ) || (int) get_option( 'default_category' ) === (int) $t->term_id && 'category' === $tax ) {
				continue;
			}
			$out[] = wp_specialchars_decode( $t->name, ENT_QUOTES );
		}
		return array_slice( $out, 0, $count );
	}

	/**
	 * "a, b and c".
	 *
	 * @param string[] $items Items.
	 * @return string
	 */
	private static function human_list( array $items ) {
		if ( count( $items ) < 2 ) {
			return (string) reset( $items );
		}
		$last = array_pop( $items );
		/* translators: 1: comma separated items, 2: last item */
		return sprintf( __( '%1$s and %2$s', 'paksoft-seo' ), implode( ', ', $items ), $last );
	}

	/**
	 * Trim at a word boundary.
	 *
	 * @param string $s   Text.
	 * @param int    $max Max chars.
	 * @return string
	 */
	private static function trim_words( $s, $max ) {
		$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		$cut = mb_substr( $s, 0, $max - 1 );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $sp ? mb_substr( $cut, 0, $sp ) : $cut, ' ,;:-' ) . '…';
	}

	/**
	 * Public post types with published content.
	 *
	 * @return string[]
	 */
	private static function content_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
			if ( in_array( $pt, array( 'attachment', 'elementor_library', 'e-landing-page', 'wp_block' ), true ) ) {
				continue;
			}
			$count = wp_count_posts( $pt );
			if ( isset( $count->publish ) && (int) $count->publish > 0 ) {
				$out[] = $pt;
			}
		}
		return $out;
	}

	/**
	 * Category-like taxonomies with used terms.
	 *
	 * @return string[]
	 */
	private static function useful_taxonomies() {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( in_array( $tax->name, array( 'post_format', 'product_shipping_class', 'product_visibility', 'product_type' ), true ) ) {
				continue;
			}
			if ( ! $tax->hierarchical && 'product_brand' !== $tax->name ) {
				continue;
			}
			$used = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => true,
					'number'     => 1,
					'fields'     => 'ids',
				)
			);
			if ( is_array( $used ) && $used ) {
				$out[] = $tax->name;
			}
		}
		return $out;
	}

	/**
	 * Number of people who published posts.
	 *
	 * @return int
	 */
	private static function author_count() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_author) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * ISO 639 language for Google News.
	 *
	 * @return string
	 */
	private static function language() {
		$locale = strtolower( str_replace( '_', '-', get_locale() ) );
		if ( 0 === strpos( $locale, 'zh-' ) ) {
			return in_array( $locale, array( 'zh-tw', 'zh-hk' ), true ) ? 'zh-tw' : 'zh-cn';
		}
		return substr( $locale, 0, 2 );
	}

	/**
	 * Use the WooCommerce store address for Local SEO.
	 *
	 * @param array $opts Options (by reference).
	 */
	private static function store_address( array &$opts ) {
		$city = trim( (string) get_option( 'woocommerce_store_city' ) );
		if ( '' === $city ) {
			return;
		}
		$country = (string) get_option( 'woocommerce_default_country' );
		$region  = '';
		if ( false !== strpos( $country, ':' ) ) {
			list( $country, $region ) = explode( ':', $country, 2 );
		}
		$street = trim( get_option( 'woocommerce_store_address' ) . ' ' . get_option( 'woocommerce_store_address_2' ) );
		if ( empty( $opts['local_enable'] ) && empty( $opts['local_city'] ) ) {
			$opts['local_enable']  = 1;
			$opts['local_type']    = 'Store';
			$opts['local_street']  = sanitize_text_field( $street );
			$opts['local_city']    = sanitize_text_field( $city );
			$opts['local_region']  = sanitize_text_field( $region );
			$opts['local_postal']  = sanitize_text_field( (string) get_option( 'woocommerce_store_postcode' ) );
			$opts['local_country'] = sanitize_text_field( $country );
			self::line( __( 'Local business schema from your WooCommerce store address (add phone and opening hours in the Local SEO tab).', 'paksoft-seo' ) );
		}
	}

	/**
	 * Background: detect videos in existing content (new posts are detected on save).
	 */
	public static function scan_videos() {
		$ids = get_posts(
			array(
				'post_type'        => Sitemaps::post_types() ?: array( 'post', 'page' ),
				'post_status'      => 'publish',
				'numberposts'      => 500,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && preg_match( '~youtu|vimeo|\.(?:mp4|webm|m4v|mov)~i', $post->post_content ) ) {
				Video::detect( $id, $post );
			}
		}
		delete_transient( 'pkseo_has_videos' );
		Cache::flush( 'sitemap' );
	}

	/* ------------------------------------------------------------------ */
	/* AI phase                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Background AI work only runs after the owner opted in: AI connected AND
	 * "Autopilot" (write SEO texts automatically) switched on by the owner.
	 *
	 * @return bool
	 */
	public static function ai_allowed() {
		Options::reset();
		return AI::enabled() && (bool) Options::get( 'ai_autopilot' );
	}

	/**
	 * Start the AI phase in the background.
	 */
	public static function queue_ai() {
		if ( ! wp_next_scheduled( 'pkseo_ai_setup' ) ) {
			wp_schedule_single_event( time() + 15, 'pkseo_ai_setup' );
		}
	}

	/**
	 * When the owner turns on AI Autopilot (with a working AI connection), run the AI phase.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public static function options_changed( $old, $new ) {
		$was = is_array( $old ) && ! empty( $old['ai_enable'] ) && ! empty( $old['ai_autopilot'] ) && ( ! empty( $old['ai_key'] ) || in_array( $old['ai_provider'] ?? '', array( 'ollama', 'custom' ), true ) );
		$now = is_array( $new ) && ! empty( $new['ai_enable'] ) && ! empty( $new['ai_autopilot'] ) && ( ! empty( $new['ai_key'] ) || in_array( $new['ai_provider'] ?? '', array( 'ollama', 'custom' ), true ) );
		if ( $now && ! $was && ! get_option( self::AI_DONE ) ) {
			self::queue_ai();
		}
	}

	/**
	 * AI: homepage meta in the site's language, then start filling existing content.
	 */
	public static function ai_phase() {
		if ( ! self::ai_allowed() ) {
			return;
		}
		$report = get_option( self::REPORT, array() );
		$report = is_array( $report ) ? $report : array();
		$ai     = array();

		$res = AI::run( 'site' );
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error */
			$ai[] = sprintf( __( 'AI could not finish the homepage step: %s', 'paksoft-seo' ), $res->get_error_message() );
		} else {
			$opts     = get_option( Options::KEY, array() );
			$opts     = is_array( $opts ) ? $opts : array();
			$defaults = Options::defaults();
			// Replace only values that were empty, default, or written by the automatic setup.
			$desc_auto  = empty( $opts['home_desc'] ) || get_option( 'pkseo_setup_home_desc' ) === $opts['home_desc'];
			$title_auto = empty( $opts['home_title'] ) || $defaults['home_title'] === $opts['home_title'] || get_option( 'pkseo_setup_home_title' ) === $opts['home_title'];
			if ( ! empty( $res['home_desc'] ) && $desc_auto ) {
				$opts['home_desc'] = sanitize_textarea_field( $res['home_desc'] );
				update_option( 'pkseo_setup_home_desc', $opts['home_desc'], false );
				$ai[] = __( 'AI wrote the homepage meta description.', 'paksoft-seo' );
			}
			if ( ! empty( $res['home_title'] ) && $title_auto ) {
				$opts['home_title'] = sanitize_text_field( $res['home_title'] );
				update_option( 'pkseo_setup_home_title', $opts['home_title'], false );
				$ai[] = __( 'AI wrote the homepage title.', 'paksoft-seo' );
			}
			update_option( Options::KEY, $opts );
			Options::reset();
		}

		update_option( self::AI_DONE, time(), false );
		update_option(
			self::BACKFILL,
			array(
				'done'   => 0,
				'failed' => 0,
				'start'  => time(),
			),
			false
		);
		$ai[]         = __( 'AI is filling missing SEO titles, descriptions and keywords for your existing content in the background (a few at a time).', 'paksoft-seo' );
		$report['ai'] = $ai;
		update_option( self::REPORT, $report, false );
		if ( ! wp_next_scheduled( 'pkseo_ai_backfill' ) ) {
			wp_schedule_single_event( time() + 60, 'pkseo_ai_backfill' );
		}
	}

	/**
	 * AI: fill missing SEO fields of existing posts in small batches.
	 */
	public static function ai_backfill() {
		Options::reset();
		$state = get_option( self::BACKFILL );
		if ( ! is_array( $state ) || ! self::ai_allowed() ) {
			return;
		}
		if ( (int) $state['done'] + (int) $state['failed'] >= self::BACKFILL_MAX ) {
			self::finish_backfill( $state );
			return;
		}
		$ids = get_posts(
			array(
				'post_type'        => Sitemaps::post_types() ?: array( 'post', 'page' ),
				'post_status'      => 'publish',
				'numberposts'      => self::BATCH,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'suppress_filters' => true,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_pkseo_desc',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_pkseo_ai_tried',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_pkseo_noindex',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		if ( ! $ids ) {
			self::finish_backfill( $state );
			return;
		}
		$limited = false;
		foreach ( $ids as $id ) {
			$data = AI::run( 'all', (int) $id );
			if ( is_wp_error( $data ) ) {
				$msg = $data->get_error_message();
				if ( false !== strpos( $msg, '429' ) || false !== stripos( $msg, 'rate' ) || false !== stripos( $msg, 'quota' ) ) {
					$limited = true; // Try this post again later.
					break;
				}
				update_post_meta( $id, '_pkseo_ai_tried', 1 );
				++$state['failed'];
				continue;
			}
			AI::apply( (int) $id, $data, true );
			update_post_meta( $id, '_pkseo_ai_tried', 1 );
			++$state['done'];
		}
		update_option( self::BACKFILL, $state, false );
		Purger::mark();
		wp_schedule_single_event( time() + ( $limited ? 15 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS ), 'pkseo_ai_backfill' );
	}

	/**
	 * Mark the backfill finished.
	 *
	 * @param array $state State.
	 */
	private static function finish_backfill( array $state ) {
		$state['finished'] = time();
		update_option( self::BACKFILL, $state, false );
	}

	/* ------------------------------------------------------------------ */
	/* Admin UI                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * One-time notice after the automatic setup.
	 */
	public static function notice() {
		$report = get_option( self::REPORT );
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_array( $report ) || get_option( 'pkseo_setup_notice_seen' ) || ! current_user_can( 'manage_options' ) || ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		update_option( 'pkseo_setup_notice_seen', 1, false ); // Shown once only.
		$url = admin_url( 'admin.php?page=paksoft-seo&tab=status#pkseo-setup' );
		echo '<div class="notice notice-success is-dismissible"><p><strong>Paksoft SEO</strong> – ';
		echo esc_html__( 'Your site has been set up for SEO automatically. Nothing else is required.', 'paksoft-seo' );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'See what was done', 'paksoft-seo' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Setup box on the Status tab: report, AI quick-connect, re-run.
	 *
	 * @param callable $button Button renderer (action, label, fields, class).
	 */
	public static function render( $button ) {
		update_option( 'pkseo_setup_notice_seen', 1, false );
		$report = get_option( self::REPORT );
		echo '<div class="pkseo-card" id="pkseo-setup"><h2>' . esc_html__( 'Automatic setup', 'paksoft-seo' ) . '</h2>';
		if ( is_array( $report ) ) {
			/* translators: %s: date */
			echo '<p>' . esc_html( sprintf( __( 'Paksoft SEO configured this site on %s. These settings were chosen for you:', 'paksoft-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $report['time'] ) ) ) . '</p><ul class="pkseo-setup-list">';
			foreach ( (array) $report['lines'] as $l ) {
				echo '<li>✓ ' . esc_html( $l ) . '</li>';
			}
			foreach ( (array) ( $report['ai'] ?? array() ) as $l ) {
				echo '<li>✦ ' . esc_html( $l ) . '</li>';
			}
			echo '</ul>';
			$state = get_option( self::BACKFILL );
			if ( is_array( $state ) ) {
				/* translators: 1: number done, 2: failed */
				$txt = sprintf( __( 'AI progress: %1$d pages/posts filled, %2$d skipped.', 'paksoft-seo' ), (int) $state['done'], (int) $state['failed'] );
				$txt .= ' ' . ( empty( $state['finished'] ) ? __( 'Still working in the background…', 'paksoft-seo' ) : __( 'Finished.', 'paksoft-seo' ) );
				echo '<p class="description">' . esc_html( $txt ) . '</p>';
			}
			echo '<p class="description">' . esc_html__( 'Settings you change yourself are never overwritten. Everything can be fine-tuned in the other tabs, but it is not required.', 'paksoft-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'The automatic setup has not run yet.', 'paksoft-seo' ) . '</p>';
		}
		call_user_func( $button, 'setup_rerun', __( 'Check the site again and update recommended settings', 'paksoft-seo' ) );

		if ( ! Options::get( 'indexnow_enable' ) ) {
			echo '<hr /><h3>' . esc_html__( 'Optional: instant indexing with IndexNow', 'paksoft-seo' ) . '</h3>';
			echo '<p>' . esc_html__( 'Off by default. When you turn it on, the address (URL) of each post or page you publish, update or delete is sent to the IndexNow service (api.indexnow.org), which shares it with Bing, Yandex, Seznam, Naver and other search engines so they re-crawl it quickly. No other data is sent. You can turn it off any time in the Indexing tab.', 'paksoft-seo' ) . '</p>';
			call_user_func( $button, 'indexnow_on', __( 'Turn on IndexNow', 'paksoft-seo' ) );
		}

		if ( ! AI::enabled() ) {
			echo '<hr /><h3>' . esc_html__( 'Optional: let a free AI write your SEO texts', 'paksoft-seo' ) . '</h3>';
			echo '<p>' . esc_html__( 'Without AI everything above still works. With a free Google Gemini key you get AI buttons in the editor, and – if you tick Autopilot – the AI writes the homepage title and description in your language and fills missing titles, descriptions and keywords for existing pages and products.', 'paksoft-seo' ) . '</p>';
			echo '<ol><li>' . wp_kses(
				sprintf(
					/* translators: %s: link */
					__( 'Open %s and sign in with any Google account.', 'paksoft-seo' ),
					'<a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio</a>'
				),
				array(
					'a' => array(
						'href'   => true,
						'target' => true,
						'rel'    => true,
					),
				)
			) . '</li><li>' . esc_html__( 'Click "Create API key" and copy it (free, no card needed).', 'paksoft-seo' ) . '</li><li>' . esc_html__( 'Paste it below and click Connect.', 'paksoft-seo' ) . '</li></ol>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'pkseo_quick_ai' );
			echo '<input type="hidden" name="action" value="pkseo_quick_ai" />';
			echo '<p><input type="password" name="key" class="regular-text" autocomplete="off" placeholder="AIza…" required /></p>';
			echo '<p><label><input type="checkbox" name="autopilot" value="1" /> ' . esc_html__( 'Also let the AI write missing SEO titles, descriptions and keywords automatically – for my existing content now and for new posts later (Autopilot).', 'paksoft-seo' ) . '</label></p>';
			echo '<p class="description">' . esc_html__( 'Privacy: when the AI writes a text, the title, excerpt and the beginning of that page’s content are sent to Google (Gemini API) under Google’s terms. Nothing is sent until you click Connect, and nothing is written automatically unless you tick the box above.', 'paksoft-seo' ) . '</p>';
			submit_button( __( 'Connect free AI', 'paksoft-seo' ), 'primary', 'submit', false );
			echo '<p class="description">' . esc_html__( 'Prefer Claude, OpenAI, OpenRouter (free models) or a self-hosted Ollama? Use the AI Assistant tab.', 'paksoft-seo' ) . '</p>';
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Save a Gemini key from the quick-connect box, test it and start the AI phase.
	 *
	 * @param string $key       Key.
	 * @param bool   $autopilot Owner opted in to automatic AI writing.
	 * @return true|\WP_Error
	 */
	public static function quick_connect( $key, $autopilot = false ) {
		$key = trim( (string) $key );
		if ( strlen( $key ) < 20 ) {
			return new \WP_Error( 'pkseo_ai', __( 'That does not look like an API key.', 'paksoft-seo' ) );
		}
		$opts                = get_option( Options::KEY, array() );
		$opts                = is_array( $opts ) ? $opts : array();
		$old                 = $opts;
		$opts['ai_provider'] = 'gemini';
		$opts['ai_model']    = '';
		$opts['ai_key']      = AI::encrypt( $key );
		$opts['ai_enable']   = 1;
		update_option( Options::KEY, $opts );
		Options::reset();
		$test = AI::chat( 'Reply with the single word OK.', 'Test', array( 'max_tokens' => 10 ) );
		if ( is_wp_error( $test ) ) {
			update_option( Options::KEY, $old );
			Options::reset();
			return $test;
		}
		if ( $autopilot ) {
			$opts['ai_autopilot'] = 1; // Owner ticked the Autopilot box.
			update_option( Options::KEY, $opts );
			Options::reset();
			delete_option( self::AI_DONE );
			self::queue_ai();
		}
		return true;
	}
}
