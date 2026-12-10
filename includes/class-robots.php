<?php
/**
 * Virtual robots.txt: sitemap lines, custom rules and optional AI-crawler blocking.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Robots {

	/**
	 * AI *training* crawlers. Blocking them only stops your content being used to train models;
	 * it does NOT remove you from AI answers or search results.
	 *
	 * @return array user-agent => label
	 */
	public static function training_bots() {
		return array(
			'GPTBot'             => 'OpenAI GPTBot – model training',
			'ClaudeBot'          => 'Anthropic ClaudeBot – model training',
			'Google-Extended'    => 'Google-Extended – Gemini training (does not affect Google Search or AI Overviews)',
			'Applebot-Extended'  => 'Applebot-Extended – Apple AI training',
			'CCBot'              => 'Common Crawl CCBot – public dataset used for training',
			'Bytespider'         => 'ByteDance Bytespider',
			'meta-externalagent' => 'Meta AI crawler',
		);
	}

	/**
	 * AI *search / answer* crawlers. Blocking these REMOVES your site from those AI answers.
	 *
	 * @return array user-agent => label
	 */
	public static function search_bots() {
		return array(
			'OAI-SearchBot'    => 'ChatGPT Search (OAI-SearchBot)',
			'ChatGPT-User'     => 'ChatGPT – pages users ask about (ChatGPT-User)',
			'Claude-SearchBot' => 'Claude search (Claude-SearchBot)',
			'Claude-User'      => 'Claude – pages users ask about (Claude-User)',
			'PerplexityBot'    => 'Perplexity answers (PerplexityBot)',
			'Perplexity-User'  => 'Perplexity – user requests (Perplexity-User)',
			'DuckAssistBot'    => 'DuckDuckGo DuckAssist',
			'MistralAI-User'   => 'Mistral Le Chat (MistralAI-User)',
			'Amazonbot'        => 'Amazon Alexa / Rufus answers (Amazonbot)',
		);
	}

	/**
	 * All known AI bots.
	 *
	 * @return array
	 */
	public static function ai_bots() {
		return self::training_bots() + self::search_bots();
	}

	/**
	 * Currently blocked AI search bots.
	 *
	 * @return string[]
	 */
	public static function blocked_search_bots() {
		return array_values( array_intersect( (array) Options::get( 'block_ai_search', array() ), array_keys( self::search_bots() ) ) );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 20, 2 );
	}

	/**
	 * Filter robots.txt.
	 *
	 * @param string $output Output.
	 * @param bool   $public Site is public.
	 * @return string
	 */
	public static function filter( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$blocked = array_merge(
			array_intersect( (array) Options::get( 'block_ai', array() ), array_keys( self::training_bots() ) ),
			self::blocked_search_bots()
		);
		if ( $blocked ) {
			$output .= "\n# AI crawlers blocked by Paksoft SEO\n";
			foreach ( $blocked as $bot ) {
				$output .= 'User-agent: ' . $bot . "\nDisallow: /\n\n";
			}
		}
		$extra = trim( (string) Options::get( 'robots_extra' ) );
		if ( $extra ) {
			$output .= "\n" . $extra . "\n";
		}
		if ( Options::get( 'sitemap_enable' ) ) {
			$output .= "\nSitemap: " . Sitemaps::url( 'index' ) . "\n";
			if ( Options::get( 'news_sitemap_enable' ) ) {
				$output .= 'Sitemap: ' . Sitemaps::url( 'news' ) . "\n";
			}
		}
		// Remove the core wp-sitemap.xml line if present.
		return preg_replace( '#^Sitemap:\s*\S*/wp-sitemap\.xml\s*$#mi', '', $output );
	}

	/**
	 * Is a physical robots.txt shadowing the virtual one?
	 *
	 * @return bool
	 */
	public static function physical_file_exists() {
		return file_exists( ABSPATH . 'robots.txt' );
	}
}
