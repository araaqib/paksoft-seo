<?php
/**
 * One-click migration from Yoast SEO, Rank Math and All in One SEO.
 * Copies post & term meta into Paksoft SEO keys (never overwrites existing Paksoft SEO data).
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Importer {

	/**
	 * Simple post-meta key maps: source key => Paksoft SEO key (without _pkseo_ prefix).
	 *
	 * @return array
	 */
	private static function post_maps() {
		return array(
			'yoast'    => array(
				'_yoast_wpseo_title'                 => 'title',
				'_yoast_wpseo_metadesc'              => 'desc',
				'_yoast_wpseo_focuskw'               => 'focus_kw',
				'_yoast_wpseo_canonical'             => 'canonical',
				'_yoast_wpseo_opengraph-image'       => 'og_image',
				'_yoast_wpseo_primary_category'      => 'primary_term',
				'_yoast_wpseo_meta-robots-nofollow'  => 'nofollow',
			),
			'rankmath' => array(
				'rank_math_title'            => 'title',
				'rank_math_description'      => 'desc',
				'rank_math_focus_keyword'    => 'focus_kw',
				'rank_math_canonical_url'    => 'canonical',
				'rank_math_facebook_image'   => 'og_image',
				'rank_math_primary_category' => 'primary_term',
			),
		);
	}

	/**
	 * Which sources have data?
	 *
	 * @return array source => label
	 */
	public static function available() {
		global $wpdb;
		$out = array();
		if ( $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_yoast\\_wpseo\\_%' LIMIT 1" ) || get_option( 'wpseo_titles' ) ) { // phpcs:ignore WordPress.DB
			$out['yoast'] = 'Yoast SEO';
		}
		if ( $wpdb->get_var( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE 'rank\\_math\\_%' LIMIT 1" ) || get_option( 'rank-math-options-titles' ) ) { // phpcs:ignore WordPress.DB
			$out['rankmath'] = 'Rank Math';
		}
		if ( self::aioseo_table() ) {
			$out['aioseo'] = 'All in One SEO';
		}
		return $out;
	}

	/**
	 * AIOSEO posts table if present.
	 *
	 * @return string
	 */
	private static function aioseo_table() {
		global $wpdb;
		$t = $wpdb->prefix . 'aioseo_posts';
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ? $t : ''; // phpcs:ignore WordPress.DB
	}

	/**
	 * Convert third-party template variables into Paksoft SEO's %%var%% syntax.
	 *
	 * @param string $s      Value.
	 * @param string $source Source plugin.
	 * @return string
	 */
	public static function convert_vars( $s, $source ) {
		$s = (string) $s;
		if ( 'rankmath' === $source ) {
			$map = array(
				'%title%'           => '%%title%%',
				'%sitename%'        => '%%sitename%%',
				'%sitedesc%'        => '%%tagline%%',
				'%sep%'             => '%%sep%%',
				'%excerpt%'         => '%%excerpt%%',
				'%category%'        => '%%category%%',
				'%primary_category%' => '%%category%%',
				'%term%'            => '%%term%%',
				'%term_description%' => '%%term_description%%',
				'%name%'            => '%%author%%',
				'%date%'            => '%%date%%',
				'%modified%'        => '%%modified%%',
				'%page%'            => '%%page%%',
				'%search_query%'    => '%%searchphrase%%',
				'%currentyear%'     => '%%currentyear%%',
				'%currentmonth%'    => '%%currentmonth%%',
			);
			$s   = strtr( $s, $map );
			return preg_replace( '/(?<!%)%[a-z_]+(?:\([^)]*\))?%(?!%)/', '', $s ); // drop unknown vars.
		}
		if ( 'aioseo' === $source ) {
			$map = array(
				'#post_title'       => '%%title%%',
				'#site_title'       => '%%sitename%%',
				'#tagline'          => '%%tagline%%',
				'#separator_sa'     => '%%sep%%',
				'#post_excerpt'     => '%%excerpt%%',
				'#post_content'     => '%%excerpt%%',
				'#categories'       => '%%category%%',
				'#taxonomy_title'   => '%%term%%',
				'#author_name'      => '%%author%%',
				'#post_date'        => '%%date%%',
				'#current_year'     => '%%currentyear%%',
				'#current_month'    => '%%currentmonth%%',
				'#search_term'      => '%%searchphrase%%',
				'#page_number'      => '%%page%%',
			);
			return preg_replace( '/#[a-z_]+/', '', strtr( $s, $map ) );
		}
		// Yoast uses %%var%% already; map the few differing names.
		return strtr(
			$s,
			array(
				'%%sitedesc%%'         => '%%tagline%%',
				'%%primary_category%%' => '%%category%%',
				'%%name%%'             => '%%author%%',
				'%%pagenumber%%'       => '%%page%%',
			)
		);
	}

	/**
	 * Run an import.
	 *
	 * @param string $source yoast|rankmath|aioseo.
	 * @return array Counts.
	 */
	public static function run( $source ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$counts = array(
			'posts' => 0,
			'terms' => 0,
		);
		if ( 'aioseo' === $source ) {
			$counts['posts'] = self::import_aioseo();
		} else {
			$maps = self::post_maps();
			if ( empty( $maps[ $source ] ) ) {
				return $counts;
			}
			foreach ( $maps[ $source ] as $from => $to ) {
				$counts['posts'] += self::copy_post_meta( $from, '_pkseo_' . $to );
			}
			$counts['posts'] += self::import_robots( $source );
			self::convert_imported_vars( $source, $maps[ $source ] );
			$counts['terms'] = 'yoast' === $source ? self::import_yoast_terms() : self::import_rankmath_terms();
		}
		Cache::flush_all();
		return $counts;
	}

	/**
	 * INSERT…SELECT copy of a meta key, skipping posts that already have the target key.
	 *
	 * @param string $from Source key.
	 * @param string $to   Target key.
	 * @return int Rows.
	 */
	private static function copy_post_meta( $from, $to ) {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				 SELECT pm.post_id, %s, pm.meta_value FROM {$wpdb->postmeta} pm
				 LEFT JOIN {$wpdb->postmeta} ex ON ex.post_id = pm.post_id AND ex.meta_key = %s
				 WHERE pm.meta_key = %s AND pm.meta_value <> '' AND ex.meta_id IS NULL",
				$to,
				$to,
				$from
			)
		);
	}

	/**
	 * Robots flags.
	 *
	 * @param string $source Source.
	 * @return int
	 */
	private static function import_robots( $source ) {
		global $wpdb;
		$n = 0;
		if ( 'yoast' === $source ) {
			$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_yoast_wpseo_meta-robots-noindex' AND meta_value = '1'" ); // phpcs:ignore WordPress.DB
		} else {
			$ids  = array();
			$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'rank_math_robots' AND meta_value LIKE '%noindex%'" ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $r ) {
				$v = maybe_unserialize( $r->meta_value );
				if ( is_array( $v ) && in_array( 'noindex', $v, true ) ) {
					$ids[] = $r->post_id;
				}
				if ( is_array( $v ) && in_array( 'nofollow', $v, true ) ) {
					add_post_meta( (int) $r->post_id, '_pkseo_nofollow', 1, true );
				}
			}
		}
		foreach ( $ids as $id ) {
			if ( add_post_meta( (int) $id, '_pkseo_noindex', 1, true ) ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Convert variables inside imported titles/descriptions.
	 *
	 * @param string $source Source.
	 * @param array  $map    Source meta key => Paksoft field.
	 */
	private static function convert_imported_vars( $source, array $map ) {
		global $wpdb;
		foreach ( $map as $from => $to ) {
			if ( ! in_array( $to, array( 'title', 'desc' ), true ) ) {
				continue;
			}
			// Only rows whose value is identical to the source plugin's value (i.e. imported, not written in Paksoft SEO).
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT p.meta_id, p.meta_value FROM {$wpdb->postmeta} p
					 INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.post_id AND s.meta_key = %s AND s.meta_value = p.meta_value
					 WHERE p.meta_key = %s AND p.meta_value LIKE %s",
					$from,
					'_pkseo_' . $to,
					'%' . $wpdb->esc_like( '%' ) . '%'
				)
			);
			foreach ( $rows as $r ) {
				$new = self::convert_vars( $r->meta_value, $source );
				if ( $new !== $r->meta_value ) {
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'meta_id' => $r->meta_id ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'post_meta' );
		} else {
			wp_cache_flush();
		}
	}

	/**
	 * Yoast stores term SEO in the wpseo_taxonomy_meta option.
	 *
	 * @return int
	 */
	private static function import_yoast_terms() {
		$data = get_option( 'wpseo_taxonomy_meta', array() );
		$n    = 0;
		foreach ( (array) $data as $terms ) {
			foreach ( (array) $terms as $term_id => $m ) {
				$map = array(
					'wpseo_title'     => 'title',
					'wpseo_desc'      => 'desc',
					'wpseo_canonical' => 'canonical',
				);
				foreach ( $map as $from => $to ) {
					if ( ! empty( $m[ $from ] ) && add_term_meta( (int) $term_id, '_pkseo_' . $to, self::convert_vars( $m[ $from ], 'yoast' ), true ) ) {
						++$n;
					}
				}
				if ( isset( $m['wpseo_noindex'] ) && 'noindex' === $m['wpseo_noindex'] ) {
					add_term_meta( (int) $term_id, '_pkseo_noindex', 1, true );
				}
			}
		}
		return $n;
	}

	/**
	 * Rank Math term meta.
	 *
	 * @return int
	 */
	private static function import_rankmath_terms() {
		global $wpdb;
		$n   = 0;
		$map = array(
			'rank_math_title'         => 'title',
			'rank_math_description'   => 'desc',
			'rank_math_canonical_url' => 'canonical',
		);
		foreach ( $map as $from => $to ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = %s AND meta_value <> ''", $from ) ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $r ) {
				if ( add_term_meta( (int) $r->term_id, '_pkseo_' . $to, self::convert_vars( $r->meta_value, 'rankmath' ), true ) ) {
					++$n;
				}
			}
		}
		return $n;
	}

	/**
	 * AIOSEO v4 custom table.
	 *
	 * @return int
	 */
	private static function import_aioseo() {
		global $wpdb;
		$table = self::aioseo_table();
		if ( ! $table ) {
			return 0;
		}
		$n    = 0;
		$rows = $wpdb->get_results( "SELECT post_id, title, description, canonical_url, robots_noindex, robots_nofollow, og_image_custom_url, keyphrases FROM {$table}" ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$pid = (int) $r->post_id;
			if ( $r->title && add_post_meta( $pid, '_pkseo_title', self::convert_vars( $r->title, 'aioseo' ), true ) ) {
				++$n;
			}
			if ( $r->description ) {
				add_post_meta( $pid, '_pkseo_desc', self::convert_vars( $r->description, 'aioseo' ), true );
			}
			if ( $r->canonical_url ) {
				add_post_meta( $pid, '_pkseo_canonical', esc_url_raw( $r->canonical_url ), true );
			}
			if ( $r->robots_noindex ) {
				add_post_meta( $pid, '_pkseo_noindex', 1, true );
			}
			if ( $r->robots_nofollow ) {
				add_post_meta( $pid, '_pkseo_nofollow', 1, true );
			}
			if ( $r->og_image_custom_url ) {
				add_post_meta( $pid, '_pkseo_og_image', esc_url_raw( $r->og_image_custom_url ), true );
			}
			$kp = json_decode( (string) $r->keyphrases, true );
			if ( ! empty( $kp['focus']['keyphrase'] ) ) {
				add_post_meta( $pid, '_pkseo_focus_kw', sanitize_text_field( $kp['focus']['keyphrase'] ), true );
			}
		}
		return $n;
	}
	/* ------------------------------------------------------------------ */
	/* Redirects                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Table exists?
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Redirect sources with data.
	 *
	 * @return array key => label
	 */
	public static function redirect_sources() {
		global $wpdb;
		$out = array();
		if ( self::table_exists( $wpdb->prefix . 'rank_math_redirections' ) ) {
			$out['rankmath'] = 'Rank Math';
		}
		if ( self::table_exists( $wpdb->prefix . 'redirection_items' ) ) {
			$out['redirection'] = 'Redirection';
		}
		if ( self::table_exists( $wpdb->prefix . 'aioseo_redirects' ) ) {
			$out['aioseo'] = 'All in One SEO Pro';
		}
		if ( get_option( 'wpseo-premium-redirects-base' ) ) {
			$out['yoast'] = 'Yoast SEO Premium';
		}
		return $out;
	}

	/**
	 * Import redirects; skips sources that already exist.
	 *
	 * @param string $src Source key.
	 * @return int Imported.
	 */
	public static function import_redirects( $src ) {
		global $wpdb;
		$rules = array(); // [source, target, code, regex].
		switch ( $src ) {
			case 'rankmath':
				$rows = $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$wpdb->prefix}rank_math_redirections WHERE status = 'active'", ARRAY_A ); // phpcs:ignore WordPress.DB
				foreach ( (array) $rows as $r ) {
					$sources = maybe_unserialize( $r['sources'] );
					foreach ( is_array( $sources ) ? $sources : array() as $one ) {
						if ( empty( $one['pattern'] ) ) {
							continue;
						}
						$cmp = $one['comparison'] ?? 'exact';
						$pat = (string) $one['pattern'];
						if ( 'regex' === $cmp ) {
							$rules[] = array( $pat, $r['url_to'], (int) $r['header_code'], true );
						} elseif ( 'exact' === $cmp ) {
							$rules[] = array( '/' . ltrim( $pat, '/' ), $r['url_to'], (int) $r['header_code'], false );
						} else {
							$q = preg_quote( ltrim( $pat, '/' ) );
							$re = 'contains' === $cmp ? '.*' . $q . '.*' : ( 'start' === $cmp ? '^/?' . $q . '.*' : '.*' . $q . '$' );
							$rules[] = array( $re, $r['url_to'], (int) $r['header_code'], true );
						}
					}
				}
				break;
			case 'redirection':
				$rows = $wpdb->get_results( "SELECT url, regex, action_data, action_code FROM {$wpdb->prefix}redirection_items WHERE status = 'enabled' AND action_type IN ('url','error') AND match_type = 'url'", ARRAY_A ); // phpcs:ignore WordPress.DB
				foreach ( (array) $rows as $r ) {
					$target = (string) $r['action_data'];
					if ( is_serialized( $target ) ) {
						$d      = maybe_unserialize( $target );
						$target = is_array( $d ) && isset( $d['url'] ) ? (string) $d['url'] : '';
					}
					$rules[] = array( $r['url'], $target, (int) $r['action_code'], (bool) $r['regex'] );
				}
				break;
			case 'aioseo':
				$rows = $wpdb->get_results( "SELECT source_url, target_url, type, regex FROM {$wpdb->prefix}aioseo_redirects WHERE enabled = 1", ARRAY_A ); // phpcs:ignore WordPress.DB
				foreach ( (array) $rows as $r ) {
					$rules[] = array( $r['source_url'], $r['target_url'], (int) $r['type'], (bool) $r['regex'] );
				}
				break;
			case 'yoast':
				foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
					if ( is_array( $r ) && isset( $r['origin'] ) ) {
						$rules[] = array( 'regex' === ( $r['format'] ?? 'plain' ) ? $r['origin'] : '/' . ltrim( $r['origin'], '/' ), $r['url'] ?? '', (int) ( $r['type'] ?? 301 ), 'regex' === ( $r['format'] ?? 'plain' ) );
					}
				}
				break;
		}
		$existing = array_flip( (array) $wpdb->get_col( 'SELECT source FROM ' . Redirects::table() ) ); // phpcs:ignore WordPress.DB
		$n        = 0;
		foreach ( $rules as $r ) {
			$key = $r[3] ? (string) $r[0] : Redirects::normalize( (string) $r[0] );
			if ( isset( $existing[ $key ] ) ) {
				continue;
			}
			$id = Redirects::add( $r[0], $r[1], $r[2] ?: 301, $r[3] );
			if ( ! is_wp_error( $id ) ) {
				$existing[ $key ] = 1;
				++$n;
			}
		}
		return $n;
	}
}
