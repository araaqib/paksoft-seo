<?php
/**
 * JSON-LD @graph: Organization/Person, WebSite, WebPage, ImageObject,
 * BreadcrumbList, Article / BlogPosting / NewsArticle, author Person.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Schema {

	/**
	 * Article types users can choose.
	 */
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Report' );

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( Options::get( 'schema_enable' ) ) {
			add_action( 'wp_head', array( __CLASS__, 'output' ), 2 );
		}
	}

	/**
	 * Print JSON-LD.
	 */
	public static function output() {
		if ( is_feed() || is_404() ) {
			return;
		}
		$graph = apply_filters( 'paksoft_seo_schema_graph', self::graph() );
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => array_values( array_filter( $graph ) ),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		echo '<script type="application/ld+json" class="paksoft-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_TAG makes it safe.
	}

	/**
	 * Build the graph.
	 *
	 * @return array
	 */
	public static function graph() {
		$home  = home_url( '/' );
		$obj   = Context::get( 'object' );
		$url   = Context::get( 'canonical' ) ?: $home;
		$lang  = str_replace( '_', '-', get_locale() );
		$graph = array();

		// Publisher.
		$pub_id  = $home . '#/schema/' . ( 'Person' === Options::get( 'kg_type' ) ? 'person' : 'organization' );
		$pub     = array(
			'@type' => 'Person' === Options::get( 'kg_type' ) ? 'Person' : 'Organization',
			'@id'   => $pub_id,
			'name'  => Options::get( 'kg_name' ) ?: get_bloginfo( 'name' ),
			'url'   => $home,
		);
		$logo    = Options::get( 'kg_logo' ) ?: get_site_icon_url( 512 );
		if ( $logo ) {
			$pub[ 'Person' === $pub['@type'] ? 'image' : 'logo' ] = array(
				'@type' => 'ImageObject',
				'@id'   => $home . '#/schema/logo',
				'url'   => $logo,
			);
		}
		$same = array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', (string) Options::get( 'kg_same_as' ) ) ) );
		if ( $same ) {
			$pub['sameAs'] = array_values( $same );
		}
		$graph[] = $pub;

		// WebSite + sitelinks search box.
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => get_bloginfo( 'name' ),
			'description'     => get_bloginfo( 'description' ),
			'publisher'       => array( '@id' => $pub_id ),
			'inLanguage'      => $lang,
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);

		// Primary image.
		$img = Context::get( 'image' );
		if ( $img && $obj instanceof \WP_Post ) {
			$graph[] = array_filter(
				array(
					'@type'      => 'ImageObject',
					'@id'        => $url . '#primaryimage',
					'url'        => $img['url'],
					'contentUrl' => $img['url'],
					'width'      => $img['width'] ?: null,
					'height'     => $img['height'] ?: null,
					'caption'    => $img['alt'] ?: null,
				)
			);
		}

		// Breadcrumbs.
		$crumbs = Breadcrumbs::items();
		if ( count( $crumbs ) > 1 ) {
			$list = array();
			foreach ( $crumbs as $i => $c ) {
				$el = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => $c[0],
				);
				if ( ! empty( $c[1] ) ) {
					$el['item'] = $c[1];
				}
				$list[] = $el;
			}
			$graph[] = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $list,
			);
		}

		// WebPage.
		$page_type = 'WebPage';
		if ( is_search() ) {
			$page_type = 'SearchResultsPage';
		} elseif ( is_author() ) {
			$page_type = 'ProfilePage';
		} elseif ( is_archive() || ( is_home() && ! is_front_page() ) ) {
			$page_type = 'CollectionPage';
		}
		$webpage = array(
			'@type'      => $page_type,
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => Context::get( 'title' ),
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => $lang,
		);
		if ( Context::get( 'description' ) ) {
			$webpage['description'] = Context::get( 'description' );
		}
		if ( count( $crumbs ) > 1 ) {
			$webpage['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		if ( $obj instanceof \WP_Post ) {
			$webpage['datePublished'] = get_post_time( 'c', true, $obj );
			$webpage['dateModified']  = get_post_modified_time( 'c', true, $obj );
			if ( $img ) {
				$webpage['primaryImageOfPage'] = array( '@id' => $url . '#primaryimage' );
			}
		}
		if ( is_front_page() ) {
			$webpage['about'] = array( '@id' => $pub_id );
		}

		// Custom types (Product, Event, Recipe, JobPosting …) and WooCommerce products.
		if ( $obj instanceof \WP_Post && is_singular() && ! is_front_page() ) {
			$custom_type = self::custom_type( $obj );
			if ( $custom_type ) {
				$node    = ( 'Product' === $custom_type && WooCommerce::is_product( $obj ) ) ? WooCommerce::product_node( $obj, $url, $home ) : Schema_Types::build( $custom_type, $obj, $url, $home );
				$graph[] = $webpage;
				if ( $node ) {
					$graph[] = $node;
				}
				if ( 'VideoObject' !== $custom_type ) {
					$graph = array_merge( $graph, Video::schema_nodes( $obj, $url ) );
				}
				return AI_Search::schema( $graph, $obj, $url );
			}
		}

		// Article.
		if ( $obj instanceof \WP_Post && is_singular() && ! is_front_page() ) {
			$type = self::article_type( $obj );
			if ( $type ) {
				$author    = get_userdata( $obj->post_author );
				$author_id = $home . '#/schema/person/' . md5( (string) $obj->post_author );
				if ( $author ) {
					$person  = array(
						'@type' => 'Person',
						'@id'   => $author_id,
						'name'  => $author->display_name,
						'url'   => get_author_posts_url( $author->ID ),
					);
					$links   = array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', (string) get_the_author_meta( 'pkseo_same_as', $author->ID ) ) ) );
					if ( $links ) {
						$person['sameAs'] = array_values( $links );
					}
					// E-E-A-T signals used by AI answers and Google.
					$job = (string) get_the_author_meta( 'pkseo_job_title', $author->ID );
					if ( $job ) {
						$person['jobTitle'] = $job;
					}
					$knows = array_filter( array_map( 'trim', explode( ',', (string) get_the_author_meta( 'pkseo_knows_about', $author->ID ) ) ) );
					if ( $knows ) {
						$person['knowsAbout'] = array_values( $knows );
					}
					$bio = wp_strip_all_tags( (string) get_the_author_meta( 'description', $author->ID ), true );
					if ( $bio ) {
						$person['description'] = $bio;
					}
					$avatar = get_avatar_url( $author->ID, array( 'size' => 256 ) );
					if ( $avatar ) {
						$person['image'] = array(
							'@type' => 'ImageObject',
							'url'   => $avatar,
						);
					}
					if ( 'Organization' === $pub['@type'] ) {
						$person['worksFor'] = array( '@id' => $pub_id );
					}
					$graph[] = $person;
				}
				$term    = Breadcrumbs::primary_term( $obj );
				$article = array(
					'@type'            => $type,
					'@id'              => $url . '#article',
					'isPartOf'         => array( '@id' => $url . '#webpage' ),
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
					'headline'         => mb_substr( wp_strip_all_tags( get_the_title( $obj ), true ), 0, 110 ),
					'datePublished'    => get_post_time( 'c', true, $obj ),
					'dateModified'     => get_post_modified_time( 'c', true, $obj ),
					'publisher'        => array( '@id' => $pub_id ),
					'inLanguage'       => $lang,
					'wordCount'        => count( preg_split( '/\s+/u', trim( wp_strip_all_tags( $obj->post_content ) ), -1, PREG_SPLIT_NO_EMPTY ) ),
				);
				if ( $author ) {
					$article['author'] = array( '@id' => $author_id );
				}
				if ( $img ) {
					$article['image'] = array( '@id' => $url . '#primaryimage' );
				}
				if ( $term ) {
					$article['articleSection'] = $term->name;
				}
				if ( Context::get( 'description' ) ) {
					$article['description'] = Context::get( 'description' );
				}
				$graph[] = $webpage;
				$graph[] = $article;
				$graph   = array_merge( $graph, Video::schema_nodes( $obj, $url ) );
				return AI_Search::schema( $graph, $obj, $url );
			}
		}

		$graph[] = $webpage;
		if ( $obj instanceof \WP_Post && is_singular() ) {
			$graph = array_merge( $graph, Video::schema_nodes( $obj, $url ) );
		}
		return AI_Search::schema( $graph, $obj, $url );
	}

	/**
	 * Non-article schema type for a post ('' = none).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function custom_type( $post ) {
		$types  = Schema_Types::types();
		$custom = (string) Meta::post( $post->ID, 'schema' );
		if ( 'none' === $custom || in_array( $custom, self::ARTICLE_TYPES, true ) ) {
			return '';
		}
		if ( isset( $types[ $custom ] ) ) {
			return $custom;
		}
		$default = (string) Options::get( 'pt_schema.' . $post->post_type );
		if ( isset( $types[ $default ] ) ) {
			return $default;
		}
		return ( WooCommerce::is_product( $post ) && Options::get( 'wc_schema' ) ) ? 'Product' : '';
	}

	/**
	 * Article schema type for a post ('' = none).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function article_type( $post ) {
		$custom = Meta::post( $post->ID, 'schema' );
		if ( 'none' === $custom ) {
			return '';
		}
		if ( $custom && in_array( $custom, self::ARTICLE_TYPES, true ) ) {
			return $custom;
		}
		$default = Options::get( 'pt_schema.' . $post->post_type );
		return in_array( $default, self::ARTICLE_TYPES, true ) ? $default : '';
	}
}
