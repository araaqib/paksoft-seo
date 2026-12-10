<?php
/**
 * Settings storage: one autoloaded option, memoised per request.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Options {

	const KEY = 'paksoft_seo';

	/**
	 * Memoised options.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General / titles.
			'separator'             => '-',
			'home_title'            => '%%sitename%% %%sep%% %%tagline%%',
			'home_desc'             => '',
			'pt_title'              => array(),
			'pt_desc'               => array(),
			'pt_noindex'            => array( 'attachment' => 1 ),
			'pt_schema'             => array( 'post' => 'BlogPosting' ),
			'tax_title'             => array(),
			'tax_desc'              => array(),
			'tax_noindex'           => array( 'post_format' => 1 ),
			'author_title'          => '%%author%% %%sep%% %%sitename%%',
			'search_title'          => '%%searchphrase%% %%sep%% %%sitename%%',
			'notfound_title'        => 'Page not found %%sep%% %%sitename%%',
			'archive_title'         => '%%archive_title%% %%page%% %%sep%% %%sitename%%',
			'noindex_author'        => 0,
			'noindex_date'          => 1,
			'noindex_search'        => 1,
			'noindex_paged'         => 0,
			'noindex_empty_terms'   => 1,
			'attachment_redirect'   => 1,
			'clean_head'            => 1,
			'max_snippet'           => 1,

			// Social.
			'og_enable'             => 1,
			'og_default_image'      => '',
			'fb_app_id'             => '',
			'twitter_enable'        => 1,
			'twitter_site'          => '',

			// Knowledge graph.
			'kg_type'               => 'Organization',
			'kg_name'               => '',
			'kg_logo'               => '',
			'kg_same_as'            => '',
			'schema_enable'         => 1,

			// Verification.
			'verify_google'         => '',
			'verify_bing'           => '',
			'verify_yandex'         => '',
			'verify_baidu'          => '',
			'verify_pinterest'      => '',
			'verify_facebook'       => '',

			// Sitemaps.
			'sitemap_enable'        => 1,
			'sitemap_post_types'    => array( 'post', 'page' ),
			'sitemap_taxonomies'    => array( 'category' ),
			'sitemap_authors'       => 0,
			'sitemap_images'        => 1,
			'sitemap_max'           => 1000,
			'sitemap_exclude'       => '',

			// News.
			'news_sitemap_enable'   => 0,
			'news_name'             => '',
			'news_language'         => '',
			'news_post_types'       => array( 'post' ),
			'news_exclude_terms'    => '',
			'news_feed_enable'      => 0,
			'news_feed_items'       => 50,
			'news_sources'          => array(),

			// Indexing APIs.
			'indexnow_enable'       => 0,
			'indexnow_key'          => '',

			// Performance / cache.
			'cache_ttl'             => 3600,
			'http_cache'            => 1,
			'cf_enable'             => 0,
			'cf_zone_id'            => '',
			'cf_api_token'          => '',
			'nginx_purge'           => 1,

			// Robots / AI.
			'robots_extra'          => '',
			'block_ai'              => array(),
			'block_ai_search'       => array(),
			'llms_enable'           => 0,

			// AI search.
			'ai_takeaways_auto'     => 1,
			'ai_takeaways_title'    => 'Key takeaways',
			'ai_faq_auto'           => 1,
			'ai_faq_title'          => 'Frequently asked questions',
			'ai_show_updated'       => 0,
			'ai_speakable'          => 1,

			// AI assistant (multi-provider).
			'ai_enable'             => 0,
			'ai_provider'           => 'gemini',
			'ai_key'                => '',
			'ai_model'              => '',
			'ai_base_url'           => '',
			'ai_instructions'       => '',
			'ai_autopilot'          => 0,
			'ai_alt_auto'           => 0,

			// Video, WooCommerce, images.
			'sitemap_video'         => 1,
			'video_schema'          => 1,
			'wc_schema'             => 1,
			'wc_noindex_utility'    => 1,
			'img_alt_fallback'      => 1,
			'img_alt_template'      => '%%image_title%%',

			// Local SEO.
			'local_enable'          => 0,
			'local_type'            => 'LocalBusiness',
			'local_street'          => '',
			'local_city'            => '',
			'local_region'          => '',
			'local_postal'          => '',
			'local_country'         => '',
			'local_lat'             => '',
			'local_lng'             => '',
			'local_phone'           => '',
			'local_email'           => '',
			'local_price'           => '',
			'local_hours'           => '',
			'local_home_only'       => 0,
			'local_contact_page'    => 0,

			// Google Search Console / Analytics.
			'gsc_credentials'       => '',
			'gsc_property'          => '',
			'ga4_id'                => '',
			'ga4_skip_logged_in'    => 1,

			// Access (role manager).
			'cap_settings'          => 'manage_options',
			'cap_metabox'           => 'edit_posts',
			'cap_redirects'         => 'manage_options',

			// Breadcrumbs.
			'bc_enable'             => 1,
			'bc_sep'                => '»',
			'bc_home'               => 'Home',

			// Redirects.
			'redirects_enable'      => 1,
			'log_404'               => 0,

			// Misc.
			'delete_on_uninstall'   => 0,
		);
	}

	/**
	 * All options merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::KEY, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * Get one option. Supports "group.key" for nested arrays (e.g. pt_title.post).
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( false !== strpos( $key, '.' ) ) {
			list( $group, $sub ) = explode( '.', $key, 2 );
			return isset( $all[ $group ][ $sub ] ) ? $all[ $group ][ $sub ] : $default;
		}
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Save options.
	 *
	 * @param array $values New full option array.
	 */
	public static function update( array $values ) {
		update_option( self::KEY, $values );
		self::$cache = null;
	}

	/**
	 * Reset the memo (after option updates).
	 */
	public static function reset() {
		self::$cache = null;
	}
}
