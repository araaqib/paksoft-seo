<?php
/**
 * Local SEO: LocalBusiness schema (address, geo, phone, opening hours, price range)
 * merged into the site's Organization node, plus [paksoft_local] shortcode.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Local_SEO {

	/**
	 * Business types.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'LocalBusiness'        => 'Local business (general)',
			'Restaurant'           => 'Restaurant',
			'CafeOrCoffeeShop'     => 'Café',
			'Store'                => 'Store / shop',
			'ElectronicsStore'     => 'Electronics store',
			'ClothingStore'        => 'Clothing store',
			'GroceryStore'         => 'Grocery store',
			'MedicalClinic'        => 'Medical clinic',
			'Dentist'              => 'Dentist',
			'Hospital'             => 'Hospital',
			'Pharmacy'             => 'Pharmacy',
			'LegalService'         => 'Lawyer / legal service',
			'AccountingService'    => 'Accountant',
			'RealEstateAgent'      => 'Real estate agent',
			'TravelAgency'         => 'Travel agency',
			'Hotel'                => 'Hotel',
			'AutoRepair'           => 'Auto repair',
			'BeautySalon'          => 'Beauty salon',
			'HealthClub'           => 'Gym / health club',
			'EducationalOrganization' => 'School / academy',
			'ProfessionalService'  => 'Professional service / agency',
			'HomeAndConstructionBusiness' => 'Home & construction',
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'paksoft_local', array( __CLASS__, 'shortcode' ) );
		add_filter( 'paksoft_seo_schema_graph', array( __CLASS__, 'schema' ) );
	}

	/**
	 * Parse opening hours textarea: "Mo-Fr 09:00-18:00" lines.
	 *
	 * @return array
	 */
	private static function hours() {
		$map  = array(
			'mo' => 'Monday',
			'tu' => 'Tuesday',
			'we' => 'Wednesday',
			'th' => 'Thursday',
			'fr' => 'Friday',
			'sa' => 'Saturday',
			'su' => 'Sunday',
		);
		$keys = array_keys( $map );
		$out  = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) Options::get( 'local_hours' ) ) as $line ) {
			if ( ! preg_match( '/^\s*([a-z]{2})(?:\s*-\s*([a-z]{2}))?\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})\s*$/i', $line, $m ) ) {
				continue;
			}
			$from = array_search( strtolower( $m[1] ), $keys, true );
			$to   = '' !== $m[2] ? array_search( strtolower( $m[2] ), $keys, true ) : $from;
			if ( false === $from || false === $to ) {
				continue;
			}
			$days = array();
			for ( $i = $from; ; $i = ( $i + 1 ) % 7 ) {
				$days[] = $map[ $keys[ $i ] ];
				if ( $i === $to ) {
					break;
				}
			}
			$out[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $days,
				'opens'     => $m[3],
				'closes'    => $m[4],
			);
		}
		return $out;
	}

	/**
	 * Merge LocalBusiness into the organization node.
	 *
	 * @param array $graph Graph.
	 * @return array
	 */
	public static function schema( $graph ) {
		if ( ! Options::get( 'local_enable' ) || 'Person' === Options::get( 'kg_type' ) ) {
			return $graph;
		}
		if ( Options::get( 'local_home_only' ) && ! is_front_page() && ! is_page( (int) Options::get( 'local_contact_page' ) ) ) {
			return $graph;
		}
		foreach ( $graph as &$node ) {
			if ( isset( $node['@id'] ) && home_url( '/' ) . '#/schema/organization' === $node['@id'] ) {
				$type          = Options::get( 'local_type' ) ?: 'LocalBusiness';
				$node['@type'] = array( 'Organization', $type );
				$address       = array_filter(
					array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => Options::get( 'local_street' ),
						'addressLocality' => Options::get( 'local_city' ),
						'addressRegion'   => Options::get( 'local_region' ),
						'postalCode'      => Options::get( 'local_postal' ),
						'addressCountry'  => Options::get( 'local_country' ),
					)
				);
				if ( count( $address ) > 1 ) {
					$node['address'] = $address;
				}
				if ( Options::get( 'local_lat' ) && Options::get( 'local_lng' ) ) {
					$node['geo'] = array(
						'@type'     => 'GeoCoordinates',
						'latitude'  => (float) Options::get( 'local_lat' ),
						'longitude' => (float) Options::get( 'local_lng' ),
					);
					$node['hasMap'] = 'https://www.google.com/maps?q=' . rawurlencode( Options::get( 'local_lat' ) . ',' . Options::get( 'local_lng' ) );
				}
				foreach ( array(
					'telephone'  => 'local_phone',
					'email'      => 'local_email',
					'priceRange' => 'local_price',
				) as $prop => $opt ) {
					if ( Options::get( $opt ) ) {
						$node[ $prop ] = Options::get( $opt );
					}
				}
				$hours = self::hours();
				if ( $hours ) {
					$node['openingHoursSpecification'] = $hours;
				}
				if ( empty( $node['image'] ) && ! empty( $node['logo']['url'] ) ) {
					$node['image'] = $node['logo']['url'];
				}
			}
		}
		unset( $node );
		return $graph;
	}

	/**
	 * [paksoft_local] – visible NAP (name, address, phone) + hours + map link.
	 *
	 * @return string
	 */
	public static function shortcode() {
		if ( ! Options::get( 'local_enable' ) ) {
			return '';
		}
		$name  = Options::get( 'kg_name' ) ?: get_bloginfo( 'name' );
		$parts = array_filter( array( Options::get( 'local_street' ), Options::get( 'local_city' ), Options::get( 'local_region' ), Options::get( 'local_postal' ), Options::get( 'local_country' ) ) );
		$html  = '<div class="pkseo-local"><strong>' . esc_html( $name ) . '</strong>';
		if ( $parts ) {
			$html .= '<br />' . esc_html( implode( ', ', $parts ) );
		}
		if ( Options::get( 'local_phone' ) ) {
			$html .= '<br /><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', Options::get( 'local_phone' ) ) ) . '">' . esc_html( Options::get( 'local_phone' ) ) . '</a>';
		}
		if ( Options::get( 'local_email' ) ) {
			$html .= '<br /><a href="mailto:' . esc_attr( antispambot( Options::get( 'local_email' ) ) ) . '">' . esc_html( antispambot( Options::get( 'local_email' ) ) ) . '</a>';
		}
		$hours = trim( (string) Options::get( 'local_hours' ) );
		if ( $hours ) {
			$html .= '<br /><span class="pkseo-hours">' . nl2br( esc_html( $hours ) ) . '</span>';
		}
		$q = Options::get( 'local_lat' ) && Options::get( 'local_lng' ) ? Options::get( 'local_lat' ) . ',' . Options::get( 'local_lng' ) : implode( ', ', array_merge( array( $name ), $parts ) );
		$html .= '<br /><a href="' . esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'paksoft-seo' ) . '</a></div>';
		return $html;
	}
}
