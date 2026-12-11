<?php
/**
 * Settings schema, renderer and sanitizer (plain Settings API – no JS build step).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\Options;
use PaksoftSEO\Robots;
use PaksoftSEO\Replacer;
use PaksoftSEO\Schema;
use PaksoftSEO\Schema_Types;
use PaksoftSEO\AI;
use PaksoftSEO\Local_SEO;
use PaksoftSEO\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Settings {

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'status'      => __( 'Dashboard', 'paksoft-seo' ),
			'general'     => __( 'General', 'paksoft-seo' ),
			'titles'      => __( 'Titles & Meta', 'paksoft-seo' ),
			'social'      => __( 'Social & Schema', 'paksoft-seo' ),
			'sitemaps'    => __( 'Sitemaps', 'paksoft-seo' ),
			'news'        => __( 'News', 'paksoft-seo' ),
			'assistant'   => __( 'AI Assistant', 'paksoft-seo' ),
			'ai'          => __( 'AI Search', 'paksoft-seo' ),
			'local'       => __( 'Local SEO', 'paksoft-seo' ),
			'analytics'   => __( 'Analytics', 'paksoft-seo' ),
			'indexing'    => __( 'Indexing & Robots', 'paksoft-seo' ),
			'performance' => __( 'Performance & Cache', 'paksoft-seo' ),
			'tools'       => __( 'Tools', 'paksoft-seo' ),
		);
		if ( WooCommerce::active() ) {
			$tabs = array_slice( $tabs, 0, 6, true ) + array( 'woo' => 'WooCommerce' ) + array_slice( $tabs, 6, null, true );
		}
		return $tabs;
	}

	/**
	 * Public post types (label keyed).
	 *
	 * @return array
	 */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
			$out[ $pt->name ] = $pt->labels->name;
		}
		return $out;
	}

	/**
	 * Public taxonomies.
	 *
	 * @return array
	 */
	public static function taxonomies() {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$out[ $tax->name ] = $tax->labels->name;
		}
		return $out;
	}

	/**
	 * News sources directory.
	 *
	 * @return array
	 */
	public static function news_sources() {
		return array(
			'google'    => array(
				'name'  => 'Google News',
				'url'   => 'https://publishercenter.google.com/',
				'needs' => array( 'news_sitemap' ),
				'how'   => __( 'Verify your site in Google Search Console, submit the News sitemap there, then (optionally) create a publication in Google Publisher Center. Google News inclusion is automatic for eligible sites.', 'paksoft-seo' ),
			),
			'bing'      => array(
				'name'  => 'Bing News / Microsoft',
				'url'   => 'https://www.bing.com/webmasters',
				'needs' => array( 'news_sitemap', 'indexnow' ),
				'how'   => __( 'Verify in Bing Webmaster Tools and submit both sitemaps. Bing PubHub no longer accepts new applications; Bing now discovers news content automatically, and IndexNow gets new articles crawled within minutes.', 'paksoft-seo' ),
			),
			'yandex'    => array(
				'name'  => 'Yandex',
				'url'   => 'https://webmaster.yandex.com/',
				'needs' => array( 'indexnow' ),
				'how'   => __( 'Verify in Yandex Webmaster (verification code under Indexing & Robots) and submit your sitemap. IndexNow notifies Yandex instantly.', 'paksoft-seo' ),
			),
			'naver'     => array(
				'name'  => 'Naver (Korea)',
				'url'   => 'https://searchadvisor.naver.com/',
				'needs' => array( 'indexnow' ),
				'how'   => __( 'Register in Naver Search Advisor and submit your sitemap and RSS feed. Naver supports IndexNow.', 'paksoft-seo' ),
			),
			'flipboard' => array(
				'name'  => 'Flipboard',
				'url'   => 'https://about.flipboard.com/',
				'needs' => array( 'news_feed' ),
				'how'   => __( 'Create a publisher profile and add the News RSS feed URL as a source.', 'paksoft-seo' ),
			),
			'smartnews' => array(
				'name'  => 'SmartNews',
				'url'   => 'https://www.smartnews.com/',
				'needs' => array( 'news_feed' ),
				'how'   => __( 'Apply to the SmartNews publisher program and give them the News RSS feed (full content + images included).', 'paksoft-seo' ),
			),
			'newsbreak' => array(
				'name'  => 'NewsBreak',
				'url'   => 'https://www.newsbreak.com/',
				'needs' => array( 'news_feed' ),
				'how'   => __( 'Apply as a local/news publisher and provide the News RSS feed.', 'paksoft-seo' ),
			),
			'apple'     => array(
				'name'  => 'Apple News',
				'url'   => 'https://developer.apple.com/news-publisher/',
				'needs' => array(),
				'how'   => __( 'Apple News requires Apple News Format via the News API (RSS is not accepted for new channels). Use a dedicated Apple News plugin alongside Paksoft SEO.', 'paksoft-seo' ),
			),
			'readers'   => array(
				'name'  => 'Feedly, Inoreader & RSS readers',
				'url'   => 'https://feedly.com/',
				'needs' => array( 'news_feed' ),
				'how'   => __( 'No submission needed: readers auto-discover the feed through the <link rel="alternate"> tag Paksoft SEO adds to every page.', 'paksoft-seo' ),
			),
		);
	}

	/**
	 * Field schema per tab: key, type, label, desc, options.
	 *
	 * @param string $tab Tab.
	 * @return array
	 */
	public static function fields( $tab ) {
		$yesno = array();
		switch ( $tab ) {
			case 'general':
				return array(
					array( 'separator', 'select', __( 'Title separator', 'paksoft-seo' ), '', array_combine( array( '-', '–', '—', '|', '·', '•', '»', '/', ':' ), array( '-', '–', '—', '|', '·', '•', '»', '/', ':' ) ) ),
					array( 'home_title', 'text', __( 'Homepage title', 'paksoft-seo' ) ),
					array( 'home_desc', 'textarea', __( 'Homepage meta description', 'paksoft-seo' ) ),
					array( 'max_snippet', 'checkbox', __( 'Allow large snippets', 'paksoft-seo' ), __( 'Adds max-snippet:-1, max-video-preview:-1 so Google & Bing can show rich previews (recommended for news).', 'paksoft-seo' ) ),
					array( 'attachment_redirect', 'checkbox', __( 'Redirect attachment pages', 'paksoft-seo' ), __( 'Thin attachment pages 301 to their parent post (or to the file).', 'paksoft-seo' ) ),
					array( 'clean_head', 'checkbox', __( 'Clean up &lt;head&gt;', 'paksoft-seo' ), __( 'Remove generator, RSD, WLW manifest and shortlink tags.', 'paksoft-seo' ) ),
					array( 'bc_enable', 'checkbox', __( 'Breadcrumbs', 'paksoft-seo' ), __( 'Use the [paksoft_breadcrumbs] shortcode or paksoft_breadcrumbs() in your theme. BreadcrumbList schema is always output.', 'paksoft-seo' ) ),
					array( 'bc_home', 'text', __( 'Breadcrumb home label', 'paksoft-seo' ) ),
					array( 'bc_sep', 'text', __( 'Breadcrumb separator', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'Image SEO', 'paksoft-seo' ) ),
					array( 'img_alt_fallback', 'checkbox', __( 'Add missing alt text', 'paksoft-seo' ), __( 'Images without alt text get one on the front end (nothing is written to the database).', 'paksoft-seo' ) ),
					array( 'img_alt_template', 'text', __( 'Alt text pattern', 'paksoft-seo' ), __( 'Variables: %%image_title%%, %%title%% (post title), %%sitename%%. Camera file names like IMG_1234 are skipped.', 'paksoft-seo' ) ),
				);

			case 'titles':
				$f = array();
				foreach ( self::post_types() as $pt => $label ) {
					$f[] = array( '_heading', 'heading', $label );
					$f[] = array( 'pt_title.' . $pt, 'text', __( 'Title template', 'paksoft-seo' ), '', '', '%%title%% %%page%% %%sep%% %%sitename%%' );
					$f[] = array( 'pt_desc.' . $pt, 'text', __( 'Description template', 'paksoft-seo' ), '', '', '%%excerpt%%' );
					$f[] = array( 'pt_noindex.' . $pt, 'checkbox', __( 'Noindex', 'paksoft-seo' ), __( 'Hide this whole post type from search engines.', 'paksoft-seo' ) );
					$f[] = array( 'pt_schema.' . $pt, 'select', __( 'Default schema', 'paksoft-seo' ), '', self::schema_choices() );
					$pto = get_post_type_object( $pt );
					if ( $pto && $pto->has_archive ) {
						$f[] = array( 'pt_title.archive_' . $pt, 'text', __( 'Archive title', 'paksoft-seo' ), '', '', '%%archive_title%% %%page%% %%sep%% %%sitename%%' );
					}
				}
				foreach ( self::taxonomies() as $tax => $label ) {
					$f[] = array( '_heading', 'heading', $label );
					$f[] = array( 'tax_title.' . $tax, 'text', __( 'Title template', 'paksoft-seo' ), '', '', '%%term%% %%page%% %%sep%% %%sitename%%' );
					$f[] = array( 'tax_desc.' . $tax, 'text', __( 'Description template', 'paksoft-seo' ), '', '', '%%term_description%%' );
					$f[] = array( 'tax_noindex.' . $tax, 'checkbox', __( 'Noindex', 'paksoft-seo' ) );
				}
				$f[] = array( '_heading', 'heading', __( 'Archives & special pages', 'paksoft-seo' ) );
				$f[] = array( 'author_title', 'text', __( 'Author archive title', 'paksoft-seo' ) );
				$f[] = array( 'archive_title', 'text', __( 'Date / other archive title', 'paksoft-seo' ) );
				$f[] = array( 'search_title', 'text', __( 'Search results title', 'paksoft-seo' ) );
				$f[] = array( 'notfound_title', 'text', __( '404 title', 'paksoft-seo' ) );
				$f[] = array( 'noindex_author', 'checkbox', __( 'Noindex author archives', 'paksoft-seo' ), __( 'Recommended for single-author sites.', 'paksoft-seo' ) );
				$f[] = array( 'noindex_date', 'checkbox', __( 'Noindex date archives', 'paksoft-seo' ) );
				$f[] = array( 'noindex_search', 'checkbox', __( 'Noindex search results', 'paksoft-seo' ) );
				$f[] = array( 'noindex_paged', 'checkbox', __( 'Noindex paginated archives (page 2+)', 'paksoft-seo' ) );
				$f[] = array( 'noindex_empty_terms', 'checkbox', __( 'Noindex empty categories/tags', 'paksoft-seo' ) );
				return $f;

			case 'social':
				return array(
					array( 'og_enable', 'checkbox', __( 'Open Graph tags', 'paksoft-seo' ), __( 'Facebook, LinkedIn, WhatsApp, Telegram, Discord, Slack previews.', 'paksoft-seo' ) ),
					array( 'og_default_image', 'image', __( 'Default share image', 'paksoft-seo' ), __( '1200×630 px recommended. Used when a post has no featured image.', 'paksoft-seo' ) ),
					array( 'fb_app_id', 'text', __( 'Facebook App ID', 'paksoft-seo' ) ),
					array( 'twitter_enable', 'checkbox', __( 'X (Twitter) cards', 'paksoft-seo' ) ),
					array( 'twitter_site', 'text', __( 'X username', 'paksoft-seo' ), __( 'Without @', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'Schema.org / Knowledge Graph', 'paksoft-seo' ) ),
					array( 'schema_enable', 'checkbox', __( 'Output JSON-LD schema', 'paksoft-seo' ) ),
					array(
						'kg_type',
						'select',
						__( 'Site represents', 'paksoft-seo' ),
						'',
						array(
							'Organization' => __( 'Organization / News publisher', 'paksoft-seo' ),
							'Person'       => __( 'Person', 'paksoft-seo' ),
						),
					),
					array( 'kg_name', 'text', __( 'Organization / person name', 'paksoft-seo' ) ),
					array( 'kg_logo', 'image', __( 'Logo', 'paksoft-seo' ), __( 'Square, min 112×112 px. Required for Google News Top Stories.', 'paksoft-seo' ) ),
					array( 'kg_same_as', 'textarea', __( 'Social profiles (sameAs)', 'paksoft-seo' ), __( 'One URL per line: Facebook, X, LinkedIn, YouTube, Wikipedia, Instagram …', 'paksoft-seo' ) ),
				);

			case 'sitemaps':
				return array(
					array( 'sitemap_enable', 'checkbox', __( 'Enable XML sitemaps', 'paksoft-seo' ), __( 'Replaces the WordPress core wp-sitemap.xml (which is 301-redirected).', 'paksoft-seo' ) ),
					array( 'sitemap_post_types', 'multicheck', __( 'Post types', 'paksoft-seo' ), '', array_diff_key( self::post_types(), array( 'attachment' => 1 ) ) ),
					array( 'sitemap_taxonomies', 'multicheck', __( 'Taxonomies', 'paksoft-seo' ), '', self::taxonomies() ),
					array( 'sitemap_authors', 'checkbox', __( 'Author sitemap', 'paksoft-seo' ) ),
					array( 'sitemap_images', 'checkbox', __( 'Include images', 'paksoft-seo' ), __( 'Featured / share images in image:image tags.', 'paksoft-seo' ) ),
					array( 'sitemap_max', 'number', __( 'URLs per sitemap', 'paksoft-seo' ), __( '10–50,000. 1,000 keeps generation fast on shared hosting.', 'paksoft-seo' ) ),
					array( 'sitemap_exclude', 'text', __( 'Exclude post IDs', 'paksoft-seo' ), __( 'Comma separated.', 'paksoft-seo' ) ),
					array( 'sitemap_video', 'checkbox', __( 'Video sitemap', 'paksoft-seo' ), __( 'Lists YouTube, Vimeo and self-hosted videos found in your posts (detected when a post is saved).', 'paksoft-seo' ) ),
					array( 'video_schema', 'checkbox', __( 'VideoObject schema', 'paksoft-seo' ), __( 'Adds video rich-result markup for embedded videos automatically.', 'paksoft-seo' ) ),
				);

			case 'news':
				return array(
					array( 'news_sitemap_enable', 'checkbox', __( 'Google / Bing News sitemap', 'paksoft-seo' ), __( 'Articles from the last 48 hours (max 1,000), refreshed every 5 minutes.', 'paksoft-seo' ) ),
					array( 'news_name', 'text', __( 'Publication name', 'paksoft-seo' ), __( 'Must match the name used in Google Publisher Center. Defaults to the site title.', 'paksoft-seo' ) ),
					array( 'news_language', 'text', __( 'Publication language', 'paksoft-seo' ), __( 'ISO 639 code, e.g. en, ur, ar, zh-cn. Empty = site language.', 'paksoft-seo' ) ),
					array( 'news_post_types', 'multicheck', __( 'News post types', 'paksoft-seo' ), '', array_diff_key( self::post_types(), array( 'attachment' => 1, 'page' => 1 ) ) ),
					array( 'news_exclude_terms', 'text', __( 'Exclude category IDs', 'paksoft-seo' ), __( 'Comma separated, e.g. opinion or sponsored categories.', 'paksoft-seo' ) ),
					array( 'news_feed_enable', 'checkbox', __( 'News RSS feed', 'paksoft-seo' ), __( 'Full-content RSS with media:content images at /feed/news/ for aggregators.', 'paksoft-seo' ) ),
					array( 'news_feed_items', 'number', __( 'Feed items', 'paksoft-seo' ) ),
					array( 'news_sources', 'sources', __( 'Where to publish', 'paksoft-seo' ) ),
				);

			case 'indexing':
				return array(
					array( '_heading', 'heading', __( 'Site verification', 'paksoft-seo' ) ),
					array( 'verify_google', 'text', 'Google Search Console', __( 'Content value of the meta tag only.', 'paksoft-seo' ) ),
					array( 'verify_bing', 'text', 'Bing Webmaster Tools' ),
					array( 'verify_yandex', 'text', 'Yandex Webmaster' ),
					array( 'verify_baidu', 'text', 'Baidu' ),
					array( 'verify_pinterest', 'text', 'Pinterest' ),
					array( 'verify_facebook', 'text', 'Facebook domain' ),
					array( '_heading', 'heading', 'IndexNow' ),
					array( 'indexnow_enable', 'checkbox', __( 'Enable IndexNow', 'paksoft-seo' ), __( 'Instantly notify Bing, Yandex, Seznam, Naver and Yep when you publish, update or delete content. When on, the URL of the changed content is sent to api.indexnow.org (see External services in the readme).', 'paksoft-seo' ) ),
					array( 'indexnow_key', 'indexnow', __( 'API key', 'paksoft-seo' ) ),
					array( '_heading', 'heading', 'robots.txt' ),
					array( 'robots_extra', 'code', __( 'Extra robots.txt rules', 'paksoft-seo' ), __( 'AI crawler rules are under the AI Search tab.', 'paksoft-seo' ) ),
				);

			case 'ai':
				return array(
					array( '_heading', 'heading', __( 'Content that AI answers can quote', 'paksoft-seo' ) ),
					array( 'ai_takeaways_auto', 'checkbox', __( 'Show Key takeaways', 'paksoft-seo' ), __( 'Adds the post\'s Key takeaways (from the editor box) as a short list at the top of the article. AI Overviews, Copilot and ChatGPT often quote short summaries like this. Also added to schema as "abstract".', 'paksoft-seo' ) ),
					array( 'ai_takeaways_title', 'text', __( 'Takeaways heading', 'paksoft-seo' ) ),
					array( 'ai_faq_auto', 'checkbox', __( 'Show FAQ + FAQPage schema', 'paksoft-seo' ), __( 'Adds the post\'s questions & answers at the end of the article with FAQPage schema. Question-and-answer content is easy for AI answers to pick up. (Google now shows FAQ rich results only for some sites, but the schema still helps machines understand the page.)', 'paksoft-seo' ) ),
					array( 'ai_faq_title', 'text', __( 'FAQ heading', 'paksoft-seo' ) ),
					array( 'ai_show_updated', 'checkbox', __( 'Show "Last updated" date', 'paksoft-seo' ), __( 'Shows the updated date on posts edited more than a day after publishing. Fresh, clearly dated content is preferred by AI answers and news surfaces. Leave off if your theme already shows it.', 'paksoft-seo' ) ),
					array( 'ai_speakable', 'checkbox', __( 'Speakable schema', 'paksoft-seo' ), __( 'Marks the headline and takeaways as the parts voice and AI assistants should read aloud.', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'AI crawler access', 'paksoft-seo' ) ),
					array( 'block_ai_search', 'multicheck', __( 'Block AI search bots', 'paksoft-seo' ), '<strong style="color:#b32d2e">' . __( 'Warning: blocking these removes your site from those AI answers (ChatGPT search, Claude, Perplexity …). Leave all unchecked if you want AI traffic.', 'paksoft-seo' ) . '</strong>', Robots::search_bots() ),
					array( 'block_ai', 'multicheck', __( 'Block AI training bots', 'paksoft-seo' ), __( 'Only stops your content being used to train AI models. Does not affect Google Search, Google AI Overviews, Bing or AI search answers.', 'paksoft-seo' ), Robots::training_bots() ),
					array( 'llms_enable', 'checkbox', __( 'Serve /llms.txt', 'paksoft-seo' ), __( 'A Markdown summary of your site for AI assistants (llmstxt.org proposal).', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'How AI search picks sources', 'paksoft-seo' ) ),
					array( '_ai_help', 'help', '' ),
				);

			case 'performance':
				return array(
					array( 'cache_ttl', 'number', __( 'Sitemap cache lifetime (seconds)', 'paksoft-seo' ), __( 'Stored in Redis/Memcached when a persistent object cache is active, otherwise in transients. Auto-invalidated on publish.', 'paksoft-seo' ) ),
					array( 'http_cache', 'checkbox', __( 'CDN cache headers', 'paksoft-seo' ), __( 'Send Cache-Control (s-maxage, stale-while-revalidate), ETag and Last-Modified on sitemaps & feeds so Nginx fastcgi_cache and Cloudflare can serve them from the edge.', 'paksoft-seo' ) ),
					array( 'nginx_purge', 'checkbox', __( 'Nginx Helper purge', 'paksoft-seo' ), __( 'If the Nginx Helper plugin is active, purge changed sitemap/feed URLs from fastcgi_cache / Redis page cache.', 'paksoft-seo' ) ),
					array( '_heading', 'heading', 'Cloudflare' ),
					array( 'cf_enable', 'checkbox', __( 'Purge Cloudflare on publish', 'paksoft-seo' ) ),
					array( 'cf_zone_id', 'text', __( 'Zone ID', 'paksoft-seo' ) ),
					array( 'cf_api_token', 'password', __( 'API token', 'paksoft-seo' ), __( 'Create a token with only the "Zone → Cache Purge" permission.', 'paksoft-seo' ) ),
				);

			case 'tools':
				return array(
					array( 'redirects_enable', 'checkbox', __( 'Redirect manager', 'paksoft-seo' ) ),
					array( 'log_404', 'checkbox', __( '404 monitor', 'paksoft-seo' ), __( 'Logs missing URLs (auto-pruned after 30 days, max 5,000 rows).', 'paksoft-seo' ) ),
					array( 'delete_on_uninstall', 'checkbox', __( 'Delete all data on uninstall', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'Role manager', 'paksoft-seo' ) ),
					array( 'cap_settings', 'select', __( 'Who can change settings', 'paksoft-seo' ), __( 'Also controls Audit and Search Performance.', 'paksoft-seo' ), Admin::cap_choices() ),
					array( 'cap_metabox', 'select', __( 'Who can edit SEO of posts', 'paksoft-seo' ), __( 'Editor box and Bulk Editor (users still need permission to edit the post).', 'paksoft-seo' ), Admin::cap_choices() ),
					array( 'cap_redirects', 'select', __( 'Who can manage redirects', 'paksoft-seo' ), '', Admin::cap_choices() ),
				);

			case 'assistant':
				$providers = array();
				foreach ( AI::providers() as $k => $p ) {
					$providers[ $k ] = $p['label'];
				}
				return array(
					array( '_ai_intro', 'ai_intro', '' ),
					array( 'ai_enable', 'checkbox', __( 'Enable AI assistant', 'paksoft-seo' ), __( 'Nothing is sent to any AI service until this is on and you click an AI button (or turn on Autopilot).', 'paksoft-seo' ) ),
					array( 'ai_provider', 'ai_provider', __( 'AI provider', 'paksoft-seo' ), '', $providers ),
					array( 'ai_key', 'secret', __( 'API key', 'paksoft-seo' ), __( 'Stored encrypted. Not needed for Ollama.', 'paksoft-seo' ) ),
					array( 'ai_model', 'text', __( 'Model', 'paksoft-seo' ), __( 'Leave empty for the recommended default. Use "Fetch available models" below to see what your key can use.', 'paksoft-seo' ) ),
					array( 'ai_base_url', 'text', __( 'Server URL', 'paksoft-seo' ), __( 'Only for Ollama / Custom, e.g. http://localhost:11434/v1', 'paksoft-seo' ), '', 'http://localhost:11434/v1' ),
					array( 'ai_instructions', 'textarea', __( 'Your instructions', 'paksoft-seo' ), __( 'Added to every request, e.g. "We are a Pakistani tech news site. Write in simple English. Never use the word \'ultimate\'."', 'paksoft-seo' ) ),
					array( '_heading', 'heading', __( 'Automation', 'paksoft-seo' ) ),
					array( 'ai_autopilot', 'checkbox', __( 'Autopilot for new posts', 'paksoft-seo' ), __( 'When a post is published without an SEO title/description, AI fills the empty fields in the background (title, description, keywords, takeaways, FAQ). Your own values are never overwritten.', 'paksoft-seo' ) ),
					array( 'ai_alt_auto', 'checkbox', __( 'Alt text for new images', 'paksoft-seo' ), __( 'Uploaded images without alt text get an AI description (needs a vision model: Claude, Gemini, GPT-4o-class, or a vision model on OpenRouter/Ollama).', 'paksoft-seo' ) ),
				);

			case 'local':
				return array(
					array( 'local_enable', 'checkbox', __( 'Enable Local SEO', 'paksoft-seo' ), __( 'Adds LocalBusiness schema (address, map location, phone, opening hours) for Google Maps and the local pack. Requires "Site represents: Organization".', 'paksoft-seo' ) ),
					array( 'local_type', 'select', __( 'Business type', 'paksoft-seo' ), '', Local_SEO::types() ),
					array( 'local_street', 'text', __( 'Street address', 'paksoft-seo' ) ),
					array( 'local_city', 'text', __( 'City', 'paksoft-seo' ) ),
					array( 'local_region', 'text', __( 'State / province', 'paksoft-seo' ) ),
					array( 'local_postal', 'text', __( 'Postal code', 'paksoft-seo' ) ),
					array( 'local_country', 'text', __( 'Country code', 'paksoft-seo' ), __( 'Two letters, e.g. PK, US, GB.', 'paksoft-seo' ) ),
					array( 'local_lat', 'text', __( 'Latitude', 'paksoft-seo' ), __( 'Right-click your location in Google Maps to copy the coordinates.', 'paksoft-seo' ) ),
					array( 'local_lng', 'text', __( 'Longitude', 'paksoft-seo' ) ),
					array( 'local_phone', 'text', __( 'Phone', 'paksoft-seo' ), __( 'International format, e.g. +92 21 1234567', 'paksoft-seo' ) ),
					array( 'local_email', 'text', __( 'E-mail', 'paksoft-seo' ) ),
					array( 'local_price', 'text', __( 'Price range', 'paksoft-seo' ), __( 'e.g. $$ or PKR 500–2000', 'paksoft-seo' ) ),
					array( 'local_hours', 'textarea', __( 'Opening hours', 'paksoft-seo' ), __( 'One line per rule: "Mo-Fr 09:00-18:00", "Sa 10:00-14:00". Days: Mo Tu We Th Fr Sa Su.', 'paksoft-seo' ) ),
					array( 'local_home_only', 'checkbox', __( 'Only on homepage & contact page', 'paksoft-seo' ) ),
					array( 'local_contact_page', 'page', __( 'Contact page', 'paksoft-seo' ), __( 'Tip: put the [paksoft_local] shortcode here to show your address, phone, hours and a directions link.', 'paksoft-seo' ) ),
				);

			case 'woo':
				return array(
					array( 'wc_schema', 'checkbox', __( 'Rich Product schema', 'paksoft-seo' ), __( 'Price, stock, SKU, GTIN, brand, variations, ratings and reviews from WooCommerce – connected to your site graph. WooCommerce\'s own (simpler) markup is switched off to avoid duplicates.', 'paksoft-seo' ) ),
					array( 'wc_noindex_utility', 'checkbox', __( 'Noindex cart, checkout, account & filter URLs', 'paksoft-seo' ), __( 'Stops Google wasting crawl budget on endless ?orderby / ?filter_ combinations.', 'paksoft-seo' ) ),
				);

			case 'analytics':
				return array(
					array( 'ga4_id', 'text', __( 'Google Analytics 4 measurement ID', 'paksoft-seo' ), __( 'G-XXXXXXXXXX. Leave empty if your theme or another plugin already adds Analytics.', 'paksoft-seo' ) ),
					array( 'ga4_skip_logged_in', 'checkbox', __( 'Don\'t track logged-in users', 'paksoft-seo' ) ),
				);
		}
		return $yesno;
	}

	/**
	 * Default schema choices per post type.
	 *
	 * @return array
	 */
	public static function schema_choices() {
		$out = array( '' => __( 'WebPage only', 'paksoft-seo' ) ) + array_combine( Schema::ARTICLE_TYPES, Schema::ARTICLE_TYPES );
		foreach ( Schema_Types::types() as $t => $def ) {
			$out[ $t ] = $def['label'];
		}
		return $out;
	}

	/**
	 * Read a (possibly nested) value.
	 *
	 * @param array  $arr Array.
	 * @param string $key Key (a.b).
	 * @return mixed
	 */
	private static function read( $arr, $key ) {
		if ( false !== strpos( $key, '.' ) ) {
			list( $g, $s ) = explode( '.', $key, 2 );
			return isset( $arr[ $g ][ $s ] ) ? $arr[ $g ][ $s ] : null;
		}
		return isset( $arr[ $key ] ) ? $arr[ $key ] : null;
	}

	/**
	 * Write a (possibly nested) value.
	 *
	 * @param array  $arr   Array (by ref).
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	private static function write( &$arr, $key, $value ) {
		if ( false !== strpos( $key, '.' ) ) {
			list( $g, $s ) = explode( '.', $key, 2 );
			if ( ! isset( $arr[ $g ] ) || ! is_array( $arr[ $g ] ) ) {
				$arr[ $g ] = array();
			}
			$arr[ $g ][ $s ] = $value;
			return;
		}
		$arr[ $key ] = $value;
	}

	/**
	 * Field input name.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		$parts = explode( '.', $key );
		return Options::KEY . '[' . implode( '][', $parts ) . ']';
	}

	/**
	 * Sanitize a whole options array written by the plugin itself (setup, import, AI, connectors).
	 * Each value is cleaned according to the type of its default; unknown keys are kept as plain text.
	 *
	 * @param array $input Options array.
	 * @return array
	 */
	public static function sanitize_internal( array $input ) {
		$defaults = Options::defaults();
		$out      = array();
		foreach ( $input as $key => $val ) {
			$key = sanitize_key( $key );
			if ( '' === $key ) {
				continue;
			}
			$def = array_key_exists( $key, $defaults ) ? $defaults[ $key ] : null;
			if ( is_bool( $def ) || is_int( $def ) ) {
				$out[ $key ] = is_bool( $def ) ? ( empty( $val ) ? 0 : 1 ) : (int) $val;
			} elseif ( is_array( $val ) ) {
				$out[ $key ] = self::sanitize_deep( $val );
			} elseif ( is_bool( $val ) || is_int( $val ) || is_float( $val ) ) {
				$out[ $key ] = $val;
			} else {
				$out[ $key ] = sanitize_textarea_field( (string) $val );
			}
		}
		return $out;
	}

	/**
	 * Recursively sanitize a nested array of scalars.
	 *
	 * @param array $arr Array.
	 * @return array
	 */
	private static function sanitize_deep( array $arr ) {
		$out = array();
		foreach ( $arr as $k => $v ) {
			$k = is_int( $k ) ? $k : sanitize_text_field( (string) $k );
			if ( is_array( $v ) ) {
				$out[ $k ] = self::sanitize_deep( $v );
			} elseif ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
				$out[ $k ] = $v;
			} else {
				$out[ $k ] = sanitize_textarea_field( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Sanitize callback (register_setting). Only fields of the submitted tab are touched.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = get_option( Options::KEY, array() );
		$current = is_array( $current ) ? $current : array();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		if ( empty( $input['_tab'] ) ) {
			// A settings-form submission must name its tab; anything else is rejected.
			if ( isset( $GLOBALS['pagenow'] ) && 'options.php' === $GLOBALS['pagenow'] ) {
				return $current;
			}
			// Programmatic update_option() from the plugin itself: sanitize every value by type.
			return self::sanitize_internal( $input );
		}
		$tab   = sanitize_key( $input['_tab'] );
		$out   = $current;
		$before = $current;

		foreach ( self::fields( $tab ) as $f ) {
			list( $key, $type ) = $f;
			if ( '_heading' === $key || 'indexnow' === $type || 'help' === $type || 'ai_intro' === $type ) {
				continue;
			}
			$raw = self::read( $input, $key );
			switch ( $type ) {
				case 'checkbox':
					$val = empty( $raw ) ? 0 : 1;
					break;
				case 'multicheck':
				case 'sources':
					$val = array_values( array_map( 'sanitize_key', array_filter( (array) $raw ) ) );
					break;
				case 'number':
					$val = absint( $raw );
					break;
				case 'image':
					$val = esc_url_raw( (string) $raw );
					break;
				case 'textarea':
				case 'code':
					$val = sanitize_textarea_field( (string) $raw );
					break;
				case 'select':
					$opts = isset( $f[4] ) ? (array) $f[4] : array();
					$val  = array_key_exists( (string) $raw, $opts ) ? (string) $raw : (string) key( $opts );
					break;
				case 'password':
					$val = '' === (string) $raw ? (string) self::read( $current, $key ) : sanitize_text_field( (string) $raw );
					break;
				case 'secret':
					if ( ! empty( $input['_clear_' . $key] ) ) {
						$val = '';
					} else {
						$val = '' === trim( (string) $raw ) ? (string) self::read( $current, $key ) : AI::encrypt( trim( sanitize_text_field( (string) $raw ) ) );
					}
					break;
				case 'ai_provider':
					$val = array_key_exists( (string) $raw, AI::providers() ) ? (string) $raw : 'gemini';
					break;
				case 'page':
					$val = absint( $raw );
					break;
				default:
					$val = sanitize_text_field( (string) $raw );
			}
			self::write( $out, $key, $val );
		}

		// Enabling a news source switches on the features it needs.
		if ( 'news' === $tab ) {
			$sources = self::news_sources();
			foreach ( (array) ( $out['news_sources'] ?? array() ) as $s ) {
				foreach ( isset( $sources[ $s ] ) ? $sources[ $s ]['needs'] : array() as $need ) {
					if ( 'news_sitemap' === $need ) {
						$out['news_sitemap_enable'] = 1;
						$out['sitemap_enable']      = 1;
					} elseif ( 'news_feed' === $need ) {
						$out['news_feed_enable'] = 1;
					} elseif ( 'indexnow' === $need ) {
						$out['indexnow_enable'] = 1;
					}
				}
			}
		}

		// Normalise.
		if ( isset( $out['sitemap_max'] ) ) {
			$out['sitemap_max'] = max( 10, min( 50000, (int) $out['sitemap_max'] ) ) ?: 1000;
		}
		if ( isset( $out['cache_ttl'] ) ) {
			$out['cache_ttl'] = max( 60, (int) $out['cache_ttl'] );
		}
		if ( isset( $out['cf_zone_id'] ) ) {
			$out['cf_zone_id'] = preg_replace( '/[^a-f0-9]/', '', strtolower( $out['cf_zone_id'] ) );
		}
		if ( isset( $out['twitter_site'] ) ) {
			$out['twitter_site'] = ltrim( $out['twitter_site'], '@' );
		}
		if ( isset( $out['ga4_id'] ) ) {
			$out['ga4_id'] = preg_replace( '/[^A-Z0-9-]/', '', strtoupper( (string) $out['ga4_id'] ) );
		}
		if ( isset( $out['ai_base_url'] ) ) {
			$out['ai_base_url'] = esc_url_raw( untrailingslashit( (string) $out['ai_base_url'] ), array( 'http', 'https' ) );
		}
		foreach ( array( 'local_lat', 'local_lng' ) as $k ) {
			if ( isset( $out[ $k ] ) && '' !== $out[ $k ] ) {
				$out[ $k ] = is_numeric( $out[ $k ] ) ? (string) round( (float) $out[ $k ], 7 ) : '';
			}
		}
		if ( isset( $out['local_country'] ) ) {
			$out['local_country'] = strtoupper( substr( preg_replace( '/[^a-z]/i', '', (string) $out['local_country'] ), 0, 2 ) );
		}
		if ( isset( $out['local_email'] ) ) {
			$out['local_email'] = sanitize_email( (string) $out['local_email'] );
		}
		if ( empty( $out['indexnow_key'] ) ) {
			$out['indexnow_key'] = \PaksoftSEO\Installer::random_key();
		}

		// Flush rewrite rules when URL-producing features change.
		foreach ( array( 'sitemap_enable', 'news_sitemap_enable', 'news_feed_enable', 'indexnow_enable', 'llms_enable', 'sitemap_video' ) as $k ) {
			if ( ( $before[ $k ] ?? null ) !== ( $out[ $k ] ?? null ) ) {
				update_option( 'paksoft_seo_flush_rewrite', 1 );
				break;
			}
		}
		Options::reset();
		return $out;
	}

	/**
	 * Render one tab's fields.
	 *
	 * @param string $tab Tab.
	 */
	public static function render_fields( $tab ) {
		$opts = Options::all();
		echo '<table class="form-table" role="presentation">';
		foreach ( self::fields( $tab ) as $f ) {
			$key   = $f[0];
			$type  = $f[1];
			$label = $f[2];
			$desc  = isset( $f[3] ) ? $f[3] : '';
			$args  = isset( $f[4] ) ? $f[4] : array();
			$ph    = isset( $f[5] ) ? $f[5] : '';
			if ( 'help' === $type ) {
				echo '</table><div class="pkseo-card"><ul class="pkseo-help">'
					. '<li>' . esc_html__( 'Google AI Overviews and AI Mode use the normal Googlebot index. Rank well in Google and keep snippets allowed (General → Allow large snippets).', 'paksoft-seo' ) . '</li>'
					. '<li>' . esc_html__( 'Bing Copilot and ChatGPT search lean on the Bing index. Verify in Bing Webmaster Tools and enable IndexNow.', 'paksoft-seo' ) . '</li>'
					. '<li>' . esc_html__( 'Answer the main question in the first paragraph, use question-style headings, lists and tables, and cite sources.', 'paksoft-seo' ) . '</li>'
					. '<li>' . esc_html__( 'Show who wrote it: fill in the author bio, job title, expertise and profile links (Users → Profile).', 'paksoft-seo' ) . '</li>'
					. '<li>' . esc_html__( 'Keep important articles up to date. The modified date is sent in schema and sitemaps.', 'paksoft-seo' ) . '</li>'
					. '</ul></div><table class="form-table" role="presentation">';
				continue;
			}
			if ( 'ai_intro' === $type ) {
				echo '</table><div class="pkseo-card pkseo-ai-intro"><p><strong>' . esc_html__( 'One assistant for every SEO task: titles, descriptions, keywords, takeaways, FAQ, schema, internal links, image alt text and content review – per post, in bulk, or automatically.', 'paksoft-seo' ) . '</strong></p><ul class="pkseo-help">'
					. '<li><strong>' . esc_html__( 'Free:', 'paksoft-seo' ) . '</strong> ' . esc_html__( 'Google Gemini (free tier from Google AI Studio), OpenRouter (model "openrouter/free"), Groq (free tier), Ollama (runs on your own server).', 'paksoft-seo' ) . '</li>'
					. '<li><strong>' . esc_html__( 'Paid:', 'paksoft-seo' ) . '</strong> ' . esc_html__( 'Anthropic Claude, OpenAI, Mistral, DeepSeek – you pay the provider directly for what you use. Paksoft SEO adds no fee.', 'paksoft-seo' ) . '</li>'
					. '<li>' . esc_html__( 'Free tiers have rate limits and some providers may use free-tier prompts to improve their models – check their terms. Always review AI text before publishing.', 'paksoft-seo' ) . '</li>'
					. '</ul></div><table class="form-table" role="presentation">';
				continue;
			}
			if ( 'heading' === $type ) {
				echo '</table><h2 class="pkseo-h2">' . esc_html( $label ) . '</h2><table class="form-table" role="presentation">';
				continue;
			}
			$val  = self::read( $opts, $key );
			$id   = 'pkseo-' . str_replace( '.', '-', $key );
			$name = self::name( $key );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . wp_kses_post( $label ) . '</label></th><td>';

			switch ( $type ) {
				case 'checkbox':
					printf( '<label class="pkseo-switch"><input type="checkbox" id="%s" name="%s" value="1" %s /><span></span></label>', esc_attr( $id ), esc_attr( $name ), checked( ! empty( $val ), true, false ) );
					break;
				case 'textarea':
				case 'code':
					printf( '<textarea id="%s" name="%s" rows="%d" class="large-text %s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), 'code' === $type ? 8 : 3, 'code' === $type ? 'code' : '', esc_textarea( (string) $val ) );
					break;
				case 'number':
					printf( '<input type="number" min="0" id="%s" name="%s" value="%s" class="small-text" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $val ) );
					break;
				case 'password':
					printf( '<input type="password" autocomplete="new-password" id="%s" name="%s" value="" placeholder="%s" class="regular-text" />', esc_attr( $id ), esc_attr( $name ), $val ? esc_attr__( '•••••••• (saved – leave empty to keep)', 'paksoft-seo' ) : '' );
					break;
				case 'select':
					printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
					foreach ( $args as $k => $l ) {
						printf( '<option value="%s" %s>%s</option>', esc_attr( $k ), selected( (string) $val, (string) $k, false ), esc_html( $l ) );
					}
					echo '</select>';
					break;
				case 'multicheck':
					echo '<fieldset class="pkseo-multi">';
					foreach ( $args as $k => $l ) {
						printf( '<label><input type="checkbox" name="%s[]" value="%s" %s /> %s <code>%s</code></label>', esc_attr( $name ), esc_attr( $k ), checked( in_array( $k, (array) $val, true ), true, false ), esc_html( $l ), esc_html( $k ) );
					}
					echo '</fieldset>';
					break;
				case 'image':
					printf( '<div class="pkseo-media"><input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text" /> <button type="button" class="button pkseo-media-btn" data-target="%1$s">%4$s</button></div>', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $val ), esc_html__( 'Select image', 'paksoft-seo' ) );
					break;
				case 'indexnow':
					$key_url = \PaksoftSEO\IndexNow::key_url();
					printf( '<code>%s</code> <a href="%s" target="_blank" rel="noopener">%s</a>', esc_html( (string) $val ), esc_url( $key_url ), esc_html__( 'View key file', 'paksoft-seo' ) );
					$last = get_option( 'paksoft_seo_indexnow_last' );
					if ( $last ) {
						/* translators: 1: time ago, 2: HTTP code */
						echo '<p class="description">' . esc_html( sprintf( __( 'Last submission: %1$s ago (HTTP %2$s).', 'paksoft-seo' ), human_time_diff( $last['time'] ), $last['code'] ) ) . '</p>';
					}
					break;
				case 'sources':
					self::render_sources( (array) $val, $name );
					break;
				case 'secret':
					printf( '<input type="password" autocomplete="new-password" id="%s" name="%s" value="" placeholder="%s" class="regular-text" />', esc_attr( $id ), esc_attr( $name ), $val ? esc_attr__( '•••••••• saved (encrypted) – leave empty to keep', 'paksoft-seo' ) : '' );
					if ( $val ) {
						printf( ' <label><input type="checkbox" name="%s" value="1" /> %s</label>', esc_attr( Options::KEY . '[_clear_' . $key . ']' ), esc_html__( 'Remove', 'paksoft-seo' ) );
					}
					break;
				case 'ai_provider':
					printf( '<select id="%s" name="%s" class="pkseo-ai-provider">', esc_attr( $id ), esc_attr( $name ) );
					foreach ( AI::providers() as $k => $p ) {
						printf( '<option value="%s" data-note="%s" data-model="%s" %s>%s</option>', esc_attr( $k ), esc_attr( $p['note'] ), esc_attr( $p['model'] ), selected( (string) $val, $k, false ), esc_html( $p['label'] ) );
					}
					echo '</select><p class="description pkseo-ai-note"></p>';
					break;
				case 'page':
					wp_dropdown_pages(
						array(
							'name'              => $name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'id'                => $id, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'selected'          => (int) $val, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'show_option_none'  => esc_html__( '— None —', 'paksoft-seo' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'option_none_value' => '0',
						)
					);
					break;
				default:
					printf( '<input type="text" id="%s" name="%s" value="%s" placeholder="%s" class="regular-text pkseo-wide" />', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $val ), esc_attr( $ph ) );
			}
			if ( $desc ) {
				echo '<p class="description">' . wp_kses_post( $desc ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';

		if ( 'titles' === $tab || 'general' === $tab ) {
			echo '<details class="pkseo-vars"><summary>' . esc_html__( 'Available variables', 'paksoft-seo' ) . '</summary><table class="widefat striped">';
			foreach ( Replacer::help() as $var => $help ) {
				echo '<tr><td><code>' . esc_html( $var ) . '</code></td><td>' . esc_html( $help ) . '</td></tr>';
			}
			echo '</table></details>';
		}
	}

	/**
	 * News sources cards.
	 *
	 * @param array  $enabled Enabled keys.
	 * @param string $name    Input name.
	 */
	private static function render_sources( array $enabled, $name ) {
		$status = array(
			'news_sitemap' => Options::get( 'news_sitemap_enable' ) && Options::get( 'sitemap_enable' ),
			'news_feed'    => (bool) Options::get( 'news_feed_enable' ),
			'indexnow'     => (bool) Options::get( 'indexnow_enable' ),
		);
		$labels = array(
			'news_sitemap' => __( 'News sitemap', 'paksoft-seo' ),
			'news_feed'    => __( 'News RSS feed', 'paksoft-seo' ),
			'indexnow'     => 'IndexNow',
		);
		echo '<p class="description">' . esc_html__( 'Turn on the places where you want your news to appear. Paksoft SEO switches on what each one needs (listed under each source – IndexNow sends the URLs of changed posts to api.indexnow.org) and shows you the URL to submit.', 'paksoft-seo' ) . '</p><div class="pkseo-sources">';
		foreach ( self::news_sources() as $key => $src ) {
			$on = in_array( $key, $enabled, true );
			echo '<div class="pkseo-source' . ( $on ? ' is-on' : '' ) . '">';
			printf( '<label class="pkseo-source-head"><input type="checkbox" name="%s[]" value="%s" %s /> <strong>%s</strong></label>', esc_attr( $name ), esc_attr( $key ), checked( $on, true, false ), esc_html( $src['name'] ) );
			echo '<p>' . esc_html( $src['how'] ) . '</p><ul class="pkseo-needs">';
			foreach ( $src['needs'] as $need ) {
				printf( '<li class="%s">%s %s</li>', esc_attr( $status[ $need ] ? 'ok' : 'off' ), esc_html( $status[ $need ] ? '✓' : '○' ), esc_html( $labels[ $need ] ) );
			}
			echo '</ul>';
			printf( '<a class="button button-small" href="%s" target="_blank" rel="noopener noreferrer">%s &rarr;</a>', esc_url( $src['url'] ), esc_html__( 'Open publisher portal', 'paksoft-seo' ) );
			echo '</div>';
		}
		echo '</div>';
	}
}
