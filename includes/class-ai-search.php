<?php
/**
 * AI search optimisation (Google AI Overviews, Bing Copilot, ChatGPT search, Perplexity …):
 * Key takeaways, FAQ, "last updated" line, FAQPage / Speakable / abstract schema.
 *
 * Visible output is plain semantic HTML with no CSS, so themes style it and every crawler can read it.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class AI_Search {

	/**
	 * Posts already processed by the_content (avoid duplicates).
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'ai_takeaways_auto' ) || Options::get( 'ai_faq_auto' ) || Options::get( 'ai_show_updated' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		}
	}

	/**
	 * Key takeaways (one per line).
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function takeaways( $post_id ) {
		$raw = (string) Meta::post( $post_id, 'takeaways' );
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );
	}

	/**
	 * FAQ rows.
	 *
	 * @param int $post_id Post ID.
	 * @return array list of array( q, a )
	 */
	public static function faq( $post_id ) {
		$rows = json_decode( (string) Meta::post( $post_id, 'faq' ), true );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Was the post meaningfully updated after publishing (> 1 day)?
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_updated( $post ) {
		return strtotime( $post->post_modified_gmt ) - strtotime( $post->post_date_gmt ) > DAY_IN_SECONDS;
	}

	/**
	 * Inject takeaways / FAQ / updated line into the main post content.
	 *
	 * @param string $html Content.
	 * @return string
	 */
	public static function content( $html ) {
		if ( is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $html;
		}
		$post = get_post();
		if ( ! $post || $post->ID !== get_queried_object_id() || isset( self::$done[ $post->ID ] ) ) {
			return $html;
		}
		self::$done[ $post->ID ] = true;
		$before = '';
		$after  = '';

		if ( Options::get( 'ai_show_updated' ) && 'page' !== $post->post_type && self::is_updated( $post ) ) {
			$before .= sprintf(
				'<p class="pkseo-updated"><time datetime="%s">%s %s</time></p>',
				esc_attr( get_post_modified_time( 'c', true, $post ) ),
				esc_html__( 'Last updated:', 'paksoft-seo' ),
				esc_html( get_the_modified_date( '', $post ) )
			);
		}

		$takeaways = self::takeaways( $post->ID );
		if ( $takeaways && Options::get( 'ai_takeaways_auto' ) ) {
			$before .= '<aside class="pkseo-takeaways" aria-label="' . esc_attr( Options::get( 'ai_takeaways_title' ) ) . '"><h2>' . esc_html( Options::get( 'ai_takeaways_title' ) ) . '</h2><ul>';
			foreach ( $takeaways as $t ) {
				$before .= '<li>' . esc_html( $t ) . '</li>';
			}
			$before .= '</ul></aside>';
		}

		$faq = self::faq( $post->ID );
		if ( $faq && Options::get( 'ai_faq_auto' ) ) {
			$after .= '<section class="pkseo-faq" id="faq"><h2>' . esc_html( Options::get( 'ai_faq_title' ) ) . '</h2>';
			foreach ( $faq as $row ) {
				$after .= '<div class="pkseo-faq-item"><h3>' . esc_html( $row['q'] ) . '</h3><div class="pkseo-faq-answer">' . wpautop( wp_kses_post( $row['a'] ) ) . '</div></div>';
			}
			$after .= '</section>';
		}

		return $before . $html . $after;
	}

	/**
	 * Add AI-related schema to the graph: FAQPage, Speakable, abstract.
	 *
	 * @param array $graph Graph.
	 * @param mixed $obj   Queried object.
	 * @param string $url  Canonical URL.
	 * @return array
	 */
	public static function schema( array $graph, $obj, $url ) {
		if ( ! $obj instanceof \WP_Post || ! is_singular() ) {
			return $graph;
		}
		$takeaways = self::takeaways( $obj->ID );
		$faq       = self::faq( $obj->ID );
		$visible_takeaways = $takeaways && Options::get( 'ai_takeaways_auto' );

		foreach ( $graph as &$node ) {
			if ( ! isset( $node['@id'] ) ) {
				continue;
			}
			if ( $url . '#article' === $node['@id'] && $takeaways ) {
				$node['abstract'] = implode( ' ', $takeaways );
			}
			if ( $url . '#webpage' === $node['@id'] && Options::get( 'ai_speakable' ) && 'page' !== $obj->post_type ) {
				$selectors = array( 'h1' );
				if ( $visible_takeaways ) {
					$selectors[] = '.pkseo-takeaways';
				}
				$node['speakable'] = array(
					'@type'       => 'SpeakableSpecification',
					'cssSelector' => $selectors,
				);
			}
		}
		unset( $node );

		// FAQPage only when the FAQ is visible on the page (Google requires schema to match visible content).
		if ( $faq && Options::get( 'ai_faq_auto' ) ) {
			$questions = array();
			foreach ( $faq as $row ) {
				$questions[] = array(
					'@type'          => 'Question',
					'name'           => $row['q'],
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => wp_strip_all_tags( $row['a'] ),
					),
				);
			}
			$graph[] = array(
				'@type'      => 'FAQPage',
				'@id'        => $url . '#faq',
				'url'        => $url,
				'isPartOf'   => array( '@id' => $url . '#webpage' ),
				'inLanguage' => str_replace( '_', '-', get_locale() ),
				'mainEntity' => $questions,
			);
		}
		return $graph;
	}
}
