<?php
/**
 * WooCommerce SEO: rich Product schema (price, stock, SKU, GTIN, brand, reviews, variations),
 * replaces WooCommerce's own JSON-LD, noindexes cart/checkout/account and filter URLs.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class WooCommerce {

	/**
	 * WooCommerce active?
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		if ( Options::get( 'wc_schema' ) ) {
			// Avoid duplicate Product markup: ours is richer and connected to the @graph.
			add_filter( 'woocommerce_structured_data_product', '__return_empty_array', 99 );
			add_filter( 'woocommerce_structured_data_review', '__return_empty_array', 99 );
		}
		add_filter( 'paksoft_seo_noindex', array( __CLASS__, 'noindex' ), 10, 2 );
	}

	/**
	 * Is the post a WooCommerce product?
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function is_product( $post ) {
		return self::active() && $post instanceof \WP_Post && 'product' === $post->post_type;
	}

	/**
	 * Noindex utility pages and filtered/sorted archives.
	 *
	 * @param bool  $noindex Current.
	 * @param mixed $obj     Object.
	 * @return bool
	 */
	public static function noindex( $noindex, $obj ) {
		if ( ! Options::get( 'wc_noindex_utility' ) ) {
			return $noindex;
		}
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			return true;
		}
		// Layered-nav / sorting / price filter URLs create endless duplicates.
		foreach ( array_map( 'sanitize_key', array_keys( $_GET ) ) as $param ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of parameter names.
			if ( in_array( $param, array( 'orderby', 'min_price', 'max_price', 'rating_filter' ), true ) || 0 === strpos( (string) $param, 'filter_' ) || 0 === strpos( (string) $param, 'query_type_' ) ) {
				return true;
			}
		}
		return $noindex;
	}

	/**
	 * Product node from WooCommerce data.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $url  URL.
	 * @param string   $home Home.
	 * @return array|null
	 */
	public static function product_node( $post, $url, $home ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return null;
		}
		$extra    = Schema_Types::data( $post->ID ); // Manual brand/GTIN/condition overrides.
		$currency = get_woocommerce_currency();
		$img      = Context::get( 'image' );
		$images   = array();
		if ( $img ) {
			$images[] = $img['url'];
		}
		foreach ( array_slice( $product->get_gallery_image_ids(), 0, 5 ) as $gid ) {
			$src = wp_get_attachment_image_url( $gid, 'full' );
			if ( $src ) {
				$images[] = $src;
			}
		}

		$stock  = $product->get_stock_status();
		$avail  = 'instock' === $stock ? 'InStock' : ( 'onbackorder' === $stock ? 'BackOrder' : 'OutOfStock' );
		$valid  = gmdate( 'Y-12-31', strtotime( '+1 year' ) );
		$seller = array( '@id' => $home . '#/schema/' . ( 'Person' === Options::get( 'kg_type' ) ? 'person' : 'organization' ) );

		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$min    = $prices['price'] ? min( $prices['price'] ) : '';
			$max    = $prices['price'] ? max( $prices['price'] ) : '';
			$offers = array(
				'@type'         => 'AggregateOffer',
				'lowPrice'      => wc_format_decimal( $min, wc_get_price_decimals() ),
				'highPrice'     => wc_format_decimal( $max, wc_get_price_decimals() ),
				'offerCount'    => count( $prices['price'] ),
				'priceCurrency' => $currency,
				'availability'  => 'https://schema.org/' . $avail,
				'url'           => $url,
				'seller'        => $seller,
			);
		} else {
			$offers = array(
				'@type'              => 'Offer',
				'price'              => wc_format_decimal( wc_get_price_to_display( $product ), wc_get_price_decimals() ),
				'priceCurrency'      => $currency,
				'priceValidUntil'    => $product->is_on_sale() && $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->date( 'Y-m-d' ) : $valid,
				'availability'       => 'https://schema.org/' . $avail,
				'itemCondition'      => 'https://schema.org/' . ( $extra['condition'] ?? 'NewCondition' ),
				'url'                => $url,
				'seller'             => $seller,
			);
		}

		$brand = $extra['brand'] ?? '';
		if ( ! $brand ) {
			foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'pa_brand' ) as $tax ) {
				$terms = taxonomy_exists( $tax ) ? get_the_terms( $post, $tax ) : false;
				if ( is_array( $terms ) && $terms ) {
					$brand = $terms[0]->name;
					break;
				}
			}
		}
		$gtin = $extra['gtin'] ?? ( method_exists( $product, 'get_global_unique_id' ) ? $product->get_global_unique_id() : '' );

		$node = array(
			'@type'            => 'Product',
			'@id'              => $url . '#product',
			'name'             => $product->get_name(),
			'url'              => $url,
			'description'      => Context::get( 'description' ) ?: wp_strip_all_tags( $product->get_short_description() ?: $product->get_description(), true ),
			'image'            => $images ?: null,
			'sku'              => $product->get_sku() ?: ( $extra['sku'] ?? null ),
			'gtin'             => $gtin ?: null,
			'brand'            => $brand ? array( '@type' => 'Brand', 'name' => $brand ) : null,
			'offers'           => $offers,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);

		if ( $product->get_review_count() && wc_review_ratings_enabled() ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $product->get_average_rating(),
				'reviewCount' => $product->get_review_count(),
				'bestRating'  => 5,
			);
			$reviews = get_comments(
				array(
					'post_id' => $post->ID,
					'status'  => 'approve',
					'type'    => 'review',
					'number'  => 5,
				)
			);
			foreach ( $reviews as $r ) {
				$rating = (int) get_comment_meta( $r->comment_ID, 'rating', true );
				if ( ! $rating ) {
					continue;
				}
				$node['review'][] = array(
					'@type'         => 'Review',
					'reviewRating'  => array(
						'@type'       => 'Rating',
						'ratingValue' => $rating,
						'bestRating'  => 5,
					),
					'author'        => array(
						'@type' => 'Person',
						'name'  => $r->comment_author,
					),
					'reviewBody'    => wp_strip_all_tags( $r->comment_content ),
					'datePublished' => mysql2date( 'c', $r->comment_date_gmt ),
				);
			}
		}
		return apply_filters( 'paksoft_seo_wc_product_node', array_filter( $node ), $product );
	}
}
