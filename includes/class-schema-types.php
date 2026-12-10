<?php
/**
 * Extra schema.org types with per-post fields:
 * Product, Event, Recipe, VideoObject, JobPosting, Course, SoftwareApplication, Review, Service, Book.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Schema_Types {

	/**
	 * Type definitions: type => array( label, fields: key => array( label, input, options? ) ).
	 *
	 * @return array
	 */
	public static function types() {
		$avail    = array(
			'InStock'             => 'In stock',
			'OutOfStock'          => 'Out of stock',
			'PreOrder'            => 'Pre-order',
			'LimitedAvailability' => 'Limited',
		);
		$currency = array( 'currency', 'Currency (ISO, e.g. PKR, USD)', 'text' );
		$rating   = array(
			'rating_value' => array( 'Average rating (1–5)', 'number' ),
			'rating_count' => array( 'Number of ratings', 'number' ),
		);
		return apply_filters(
			'paksoft_seo_schema_types',
			array(
				'Product'             => array(
					'label'  => __( 'Product', 'paksoft-seo' ),
					'fields' => array(
						'brand'        => array( 'Brand', 'text' ),
						'sku'          => array( 'SKU', 'text' ),
						'gtin'         => array( 'GTIN / EAN / UPC', 'text' ),
						'price'        => array( 'Price', 'number' ),
						$currency[0]   => array( $currency[1], 'text' ),
						'availability' => array( 'Availability', 'select', $avail ),
						'condition'    => array( 'Condition', 'select', array( 'NewCondition' => 'New', 'UsedCondition' => 'Used', 'RefurbishedCondition' => 'Refurbished' ) ),
					) + $rating,
				),
				'Event'               => array(
					'label'  => __( 'Event', 'paksoft-seo' ),
					'fields' => array(
						'start'         => array( 'Start date & time', 'datetime-local' ),
						'end'           => array( 'End date & time', 'datetime-local' ),
						'mode'          => array( 'Attendance', 'select', array( 'OfflineEventAttendanceMode' => 'In person', 'OnlineEventAttendanceMode' => 'Online', 'MixedEventAttendanceMode' => 'Mixed' ) ),
						'status'        => array( 'Status', 'select', array( 'EventScheduled' => 'Scheduled', 'EventPostponed' => 'Postponed', 'EventRescheduled' => 'Rescheduled', 'EventCancelled' => 'Cancelled' ) ),
						'location_name' => array( 'Venue name', 'text' ),
						'address'       => array( 'Venue address', 'text' ),
						'online_url'    => array( 'Online event URL', 'url' ),
						'organizer'     => array( 'Organizer', 'text' ),
						'price'         => array( 'Ticket price (0 = free)', 'number' ),
						$currency[0]    => array( $currency[1], 'text' ),
						'ticket_url'    => array( 'Ticket URL', 'url' ),
					),
				),
				'Recipe'              => array(
					'label'  => __( 'Recipe', 'paksoft-seo' ),
					'fields' => array(
						'prep_minutes' => array( 'Prep time (minutes)', 'number' ),
						'cook_minutes' => array( 'Cook time (minutes)', 'number' ),
						'yield'        => array( 'Servings / yield', 'text' ),
						'calories'     => array( 'Calories per serving', 'number' ),
						'category'     => array( 'Category (e.g. Dinner)', 'text' ),
						'cuisine'      => array( 'Cuisine (e.g. Pakistani)', 'text' ),
						'keywords'     => array( 'Keywords', 'text' ),
						'ingredients'  => array( 'Ingredients (one per line)', 'lines' ),
						'steps'        => array( 'Instructions (one step per line)', 'lines' ),
					) + $rating,
				),
				'VideoObject'         => array(
					'label'  => __( 'Video', 'paksoft-seo' ),
					'fields' => array(
						'embed_url'   => array( 'Embed / watch URL (YouTube, Vimeo…)', 'url' ),
						'content_url' => array( 'Video file URL (optional)', 'url' ),
						'thumbnail'   => array( 'Thumbnail URL (default: featured image)', 'url' ),
						'duration'    => array( 'Duration (minutes)', 'number' ),
					),
				),
				'JobPosting'          => array(
					'label'  => __( 'Job posting', 'paksoft-seo' ),
					'fields' => array(
						'employment_type' => array( 'Employment type', 'select', array( 'FULL_TIME' => 'Full time', 'PART_TIME' => 'Part time', 'CONTRACTOR' => 'Contract', 'TEMPORARY' => 'Temporary', 'INTERN' => 'Internship' ) ),
						'valid_through'   => array( 'Apply before', 'date' ),
						'org'             => array( 'Hiring organization', 'text' ),
						'org_url'         => array( 'Organization website', 'url' ),
						'remote'          => array( 'Remote job', 'select', array( '' => 'No', 'TELECOMMUTE' => 'Yes, fully remote' ) ),
						'street'          => array( 'Street address', 'text' ),
						'city'            => array( 'City', 'text' ),
						'region'          => array( 'Province / state', 'text' ),
						'postal'          => array( 'Postal code', 'text' ),
						'country'         => array( 'Country code (e.g. PK)', 'text' ),
						'salary_min'      => array( 'Salary min', 'number' ),
						'salary_max'      => array( 'Salary max', 'number' ),
						$currency[0]      => array( $currency[1], 'text' ),
						'salary_unit'     => array( 'Salary per', 'select', array( 'MONTH' => 'Month', 'YEAR' => 'Year', 'HOUR' => 'Hour', 'WEEK' => 'Week', 'DAY' => 'Day' ) ),
					),
				),
				'Course'              => array(
					'label'  => __( 'Course', 'paksoft-seo' ),
					'fields' => array(
						'provider'     => array( 'Provider / school', 'text' ),
						'provider_url' => array( 'Provider website', 'url' ),
						'mode'         => array( 'Course mode', 'select', array( 'Online' => 'Online', 'Onsite' => 'On site', 'Blended' => 'Blended' ) ),
						'price'        => array( 'Price (0 = free)', 'number' ),
						$currency[0]   => array( $currency[1], 'text' ),
					) + $rating,
				),
				'SoftwareApplication' => array(
					'label'  => __( 'Software / app', 'paksoft-seo' ),
					'fields' => array(
						'os'          => array( 'Operating system (e.g. Android, Windows)', 'text' ),
						'category'    => array( 'Category', 'select', array( 'BusinessApplication' => 'Business', 'GameApplication' => 'Game', 'UtilitiesApplication' => 'Utilities', 'EducationalApplication' => 'Education', 'MultimediaApplication' => 'Multimedia', 'SecurityApplication' => 'Security', 'DeveloperApplication' => 'Developer', 'FinanceApplication' => 'Finance', 'HealthApplication' => 'Health', 'TravelApplication' => 'Travel' ) ),
						'price'       => array( 'Price (0 = free)', 'number' ),
						$currency[0]  => array( $currency[1], 'text' ),
						'download'    => array( 'Download URL', 'url' ),
					) + $rating,
				),
				'Review'              => array(
					'label'  => __( 'Review of a product/place/thing', 'paksoft-seo' ),
					'fields' => array(
						'item_type' => array( 'What is reviewed', 'select', array( 'Product' => 'Product', 'Book' => 'Book', 'Movie' => 'Movie', 'Game' => 'Game', 'SoftwareApplication' => 'Software', 'Restaurant' => 'Restaurant', 'LocalBusiness' => 'Local business', 'Course' => 'Course' ) ),
						'item_name' => array( 'Name of the item', 'text' ),
						'rating'    => array( 'Your rating (1–5)', 'number' ),
					),
				),
				'Service'             => array(
					'label'  => __( 'Service', 'paksoft-seo' ),
					'fields' => array(
						'service_type' => array( 'Service type', 'text' ),
						'area'         => array( 'Area served (e.g. Lahore, Pakistan)', 'text' ),
						'price'        => array( 'Starting price', 'number' ),
						$currency[0]   => array( $currency[1], 'text' ),
					),
				),
				'Book'                => array(
					'label'  => __( 'Book', 'paksoft-seo' ),
					'fields' => array(
						'author' => array( 'Author', 'text' ),
						'isbn'   => array( 'ISBN', 'text' ),
						'pages'  => array( 'Number of pages', 'number' ),
					) + $rating,
				),
			)
		);
	}

	/**
	 * Field names per type (for the AI prompt).
	 *
	 * @return array
	 */
	public static function field_names() {
		$out = array();
		foreach ( self::types() as $type => $def ) {
			$out[ $type ] = array_keys( $def['fields'] );
		}
		return $out;
	}

	/**
	 * Sanitize schema data for a type.
	 *
	 * @param string $type Type.
	 * @param array  $data Raw.
	 * @return array
	 */
	public static function sanitize( $type, $data ) {
		$types = self::types();
		if ( ! isset( $types[ $type ] ) || ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $types[ $type ]['fields'] as $key => $f ) {
			if ( ! isset( $data[ $key ] ) || '' === trim( (string) $data[ $key ] ) ) {
				continue;
			}
			$v = (string) $data[ $key ];
			switch ( $f[1] ) {
				case 'url':
					$v = esc_url_raw( $v );
					break;
				case 'number':
					$v = is_numeric( $v ) ? (string) ( 0 + $v ) : '';
					break;
				case 'lines':
					$v = sanitize_textarea_field( $v );
					break;
				case 'select':
					$v = array_key_exists( $v, $f[2] ) ? $v : '';
					break;
				default:
					$v = sanitize_text_field( $v );
			}
			if ( '' !== $v ) {
				$out[ $key ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Stored data for a post.
	 *
	 * @param int $post_id Post.
	 * @return array
	 */
	public static function data( $post_id ) {
		$d = json_decode( (string) Meta::post( $post_id, 'schema_data' ), true );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * Local datetime string -> ISO 8601 with site timezone.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	private static function iso( $v ) {
		try {
			$dt = new \DateTime( $v, wp_timezone() );
			return $dt->format( 'c' );
		} catch ( \Exception $e ) {
			return '';
		}
	}

	/**
	 * Offer node.
	 *
	 * @param array  $d   Data.
	 * @param string $url URL.
	 * @return array|null
	 */
	private static function offer( $d, $url ) {
		if ( ! isset( $d['price'] ) ) {
			return null;
		}
		return array_filter(
			array(
				'@type'         => 'Offer',
				'price'         => $d['price'],
				'priceCurrency' => strtoupper( $d['currency'] ?? '' ) ?: null,
				'availability'  => 'https://schema.org/' . ( $d['availability'] ?? 'InStock' ),
				'url'           => $d['ticket_url'] ?? $url,
			)
		);
	}

	/**
	 * Aggregate rating.
	 *
	 * @param array $d Data.
	 * @return array|null
	 */
	private static function rating( $d ) {
		if ( empty( $d['rating_value'] ) || empty( $d['rating_count'] ) ) {
			return null;
		}
		return array(
			'@type'       => 'AggregateRating',
			'ratingValue' => $d['rating_value'],
			'ratingCount' => (int) $d['rating_count'],
			'bestRating'  => 5,
		);
	}

	/**
	 * Build the node for a post.
	 *
	 * @param string   $type Type.
	 * @param \WP_Post $post Post.
	 * @param string   $url  Canonical URL.
	 * @param string   $home Home URL.
	 * @return array|null
	 */
	public static function build( $type, $post, $url, $home ) {
		$d     = self::data( $post->ID );
		$name  = wp_strip_all_tags( get_the_title( $post ), true );
		$desc  = Context::get( 'description' );
		$img   = Context::get( 'image' );
		$base  = array(
			'@type'            => $type,
			'@id'              => $url . '#' . strtolower( $type ),
			'name'             => $name,
			'description'      => $desc,
			'url'              => $url,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
		);
		if ( $img ) {
			$base['image'] = $img['url'];
		}
		$pub = $home . '#/schema/' . ( 'Person' === Options::get( 'kg_type' ) ? 'person' : 'organization' );

		switch ( $type ) {
			case 'Product':
				$node = $base + array(
					'brand'           => ! empty( $d['brand'] ) ? array( '@type' => 'Brand', 'name' => $d['brand'] ) : null,
					'sku'             => $d['sku'] ?? null,
					'gtin'            => $d['gtin'] ?? null,
					'itemCondition'   => ! empty( $d['condition'] ) ? 'https://schema.org/' . $d['condition'] : null,
					'offers'          => self::offer( $d, $url ),
					'aggregateRating' => self::rating( $d ),
				);
				break;

			case 'Event':
				$location = null;
				$mode     = $d['mode'] ?? 'OfflineEventAttendanceMode';
				if ( 'OnlineEventAttendanceMode' === $mode ) {
					$location = array( '@type' => 'VirtualLocation', 'url' => $d['online_url'] ?? $url );
				} elseif ( ! empty( $d['location_name'] ) || ! empty( $d['address'] ) ) {
					$location = array_filter(
						array(
							'@type'   => 'Place',
							'name'    => $d['location_name'] ?? null,
							'address' => $d['address'] ?? null,
						)
					);
				}
				$node = $base + array(
					'startDate'           => ! empty( $d['start'] ) ? self::iso( $d['start'] ) : null,
					'endDate'             => ! empty( $d['end'] ) ? self::iso( $d['end'] ) : null,
					'eventAttendanceMode' => 'https://schema.org/' . $mode,
					'eventStatus'         => 'https://schema.org/' . ( $d['status'] ?? 'EventScheduled' ),
					'location'            => $location,
					'organizer'           => ! empty( $d['organizer'] ) ? array( '@type' => 'Organization', 'name' => $d['organizer'] ) : array( '@id' => $pub ),
					'offers'              => self::offer( $d, $url ),
				);
				break;

			case 'Recipe':
				$prep  = (int) ( $d['prep_minutes'] ?? 0 );
				$cook  = (int) ( $d['cook_minutes'] ?? 0 );
				$lines = static function ( $s ) {
					return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s ) ) ) );
				};
				$steps = array();
				foreach ( $lines( $d['steps'] ?? '' ) as $step ) {
					$steps[] = array(
						'@type' => 'HowToStep',
						'text'  => $step,
					);
				}
				$node = $base + array(
					'author'             => array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ) ),
					'datePublished'      => get_post_time( 'c', true, $post ),
					'prepTime'           => $prep ? 'PT' . $prep . 'M' : null,
					'cookTime'           => $cook ? 'PT' . $cook . 'M' : null,
					'totalTime'          => ( $prep + $cook ) ? 'PT' . ( $prep + $cook ) . 'M' : null,
					'recipeYield'        => $d['yield'] ?? null,
					'recipeCategory'     => $d['category'] ?? null,
					'recipeCuisine'      => $d['cuisine'] ?? null,
					'keywords'           => $d['keywords'] ?? null,
					'nutrition'          => ! empty( $d['calories'] ) ? array( '@type' => 'NutritionInformation', 'calories' => $d['calories'] . ' calories' ) : null,
					'recipeIngredient'   => $lines( $d['ingredients'] ?? '' ) ?: null,
					'recipeInstructions' => $steps ?: null,
					'aggregateRating'    => self::rating( $d ),
				);
				break;

			case 'VideoObject':
				$thumb = $d['thumbnail'] ?? ( $img ? $img['url'] : '' );
				$embed = $d['embed_url'] ?? '';
				$yt    = Video::youtube_id( $embed );
				if ( ! $thumb && $yt ) {
					$thumb = 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg';
				}
				$node = $base + array(
					'thumbnailUrl' => $thumb ?: null,
					'uploadDate'   => get_post_time( 'c', true, $post ),
					'embedUrl'     => $yt ? 'https://www.youtube.com/embed/' . $yt : ( $embed ?: null ),
					'contentUrl'   => $d['content_url'] ?? null,
					'duration'     => ! empty( $d['duration'] ) ? 'PT' . (int) round( $d['duration'] * 60 ) . 'S' : null,
				);
				break;

			case 'JobPosting':
				$salary = null;
				if ( ! empty( $d['salary_min'] ) || ! empty( $d['salary_max'] ) ) {
					$salary = array(
						'@type'    => 'MonetaryAmount',
						'currency' => strtoupper( $d['currency'] ?? 'PKR' ),
						'value'    => array_filter(
							array(
								'@type'    => 'QuantitativeValue',
								'minValue' => $d['salary_min'] ?? null,
								'maxValue' => $d['salary_max'] ?? null,
								'unitText' => $d['salary_unit'] ?? 'MONTH',
							)
						),
					);
				}
				$node = array(
					'@type'              => 'JobPosting',
					'@id'                => $url . '#jobposting',
					'title'              => $name,
					'description'        => wpautop( wp_kses_post( $post->post_content ) ),
					'datePosted'         => get_post_time( 'c', true, $post ),
					'validThrough'       => ! empty( $d['valid_through'] ) ? self::iso( $d['valid_through'] . ' 23:59' ) : null,
					'employmentType'     => $d['employment_type'] ?? null,
					'hiringOrganization' => ! empty( $d['org'] ) ? array_filter( array( '@type' => 'Organization', 'name' => $d['org'], 'sameAs' => $d['org_url'] ?? null ) ) : array( '@id' => $pub ),
					'jobLocationType'    => $d['remote'] ?? null,
					'jobLocation'        => ! empty( $d['city'] ) ? array(
						'@type'   => 'Place',
						'address' => array_filter(
							array(
								'@type'           => 'PostalAddress',
								'streetAddress'   => $d['street'] ?? null,
								'addressLocality' => $d['city'],
								'addressRegion'   => $d['region'] ?? null,
								'postalCode'      => $d['postal'] ?? null,
								'addressCountry'  => $d['country'] ?? null,
							)
						),
					) : null,
					'applicantLocationRequirements' => ( ! empty( $d['remote'] ) && ! empty( $d['country'] ) ) ? array( '@type' => 'Country', 'name' => $d['country'] ) : null,
					'baseSalary'         => $salary,
					'mainEntityOfPage'   => array( '@id' => $url . '#webpage' ),
				);
				break;

			case 'Course':
				$node = $base + array(
					'provider'        => ! empty( $d['provider'] ) ? array_filter( array( '@type' => 'Organization', 'name' => $d['provider'], 'sameAs' => $d['provider_url'] ?? null ) ) : array( '@id' => $pub ),
					'offers'          => self::offer( $d, $url ),
					'hasCourseInstance' => ! empty( $d['mode'] ) ? array( '@type' => 'CourseInstance', 'courseMode' => $d['mode'] ) : null,
					'aggregateRating' => self::rating( $d ),
				);
				break;

			case 'SoftwareApplication':
				$node = $base + array(
					'operatingSystem'     => $d['os'] ?? null,
					'applicationCategory' => $d['category'] ?? null,
					'downloadUrl'         => $d['download'] ?? null,
					'offers'              => self::offer( $d + array( 'price' => $d['price'] ?? '0' ), $url ),
					'aggregateRating'     => self::rating( $d ),
				);
				break;

			case 'Review':
				$node = array(
					'@type'            => 'Review',
					'@id'              => $url . '#review',
					'name'             => $name,
					'reviewBody'       => $desc,
					'datePublished'    => get_post_time( 'c', true, $post ),
					'author'           => array( '@type' => 'Person', 'name' => get_the_author_meta( 'display_name', $post->post_author ) ),
					'publisher'        => array( '@id' => $pub ),
					'itemReviewed'     => array(
						'@type' => $d['item_type'] ?? 'Product',
						'name'  => $d['item_name'] ?? $name,
					),
					'reviewRating'     => ! empty( $d['rating'] ) ? array(
						'@type'       => 'Rating',
						'ratingValue' => $d['rating'],
						'bestRating'  => 5,
						'worstRating' => 1,
					) : null,
					'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				);
				break;

			case 'Service':
				$node = $base + array(
					'serviceType' => $d['service_type'] ?? null,
					'areaServed'  => $d['area'] ?? null,
					'provider'    => array( '@id' => $pub ),
					'offers'      => self::offer( $d, $url ),
				);
				break;

			case 'Book':
				$node = $base + array(
					'author'          => ! empty( $d['author'] ) ? array( '@type' => 'Person', 'name' => $d['author'] ) : null,
					'isbn'            => $d['isbn'] ?? null,
					'numberOfPages'   => ! empty( $d['pages'] ) ? (int) $d['pages'] : null,
					'aggregateRating' => self::rating( $d ),
				);
				break;

			default:
				$node = $base;
		}

		/**
		 * Filter a custom schema node.
		 */
		$node = apply_filters( 'paksoft_seo_schema_type_node', $node, $type, $post, $d );
		return is_array( $node ) ? array_filter(
			$node,
			static function ( $v ) {
				return null !== $v && '' !== $v && array() !== $v;
			}
		) : null;
	}
}
