<?php
/**
 * Video SEO: detects YouTube / Vimeo / self-hosted videos in posts on save,
 * adds VideoObject schema automatically and serves /sitemap-video.xml.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO;

defined( 'ABSPATH' ) || exit;

final class Video {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'detect' ), 20, 2 );
	}

	/**
	 * YouTube ID from a URL or embed code.
	 *
	 * @param string $s String.
	 * @return string
	 */
	public static function youtube_id( $s ) {
		if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~', (string) $s, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Find videos in content.
	 *
	 * @param string $content Content.
	 * @return array
	 */
	public static function find( $content ) {
		$out = array();
		if ( preg_match_all( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^"\'\s<]*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $content, $m ) ) {
			foreach ( array_unique( $m[1] ) as $id ) {
				$out[] = array(
					'provider' => 'youtube',
					'id'       => $id,
					'embed'    => 'https://www.youtube.com/embed/' . $id,
					'thumb'    => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
				);
			}
		}
		if ( preg_match_all( '~vimeo\.com/(?:video/)?(\d{6,12})~', $content, $m ) ) {
			foreach ( array_unique( $m[1] ) as $id ) {
				$out[] = array(
					'provider' => 'vimeo',
					'id'       => $id,
					'embed'    => 'https://player.vimeo.com/video/' . $id,
					'thumb'    => '',
				);
			}
		}
		if ( preg_match_all( '~(?:src|mp4|webm)=["\']([^"\']+\.(?:mp4|webm|m4v|mov))["\']~i', $content, $m ) ) {
			foreach ( array_unique( $m[1] ) as $src ) {
				$out[] = array(
					'provider' => 'file',
					'id'       => md5( $src ),
					'content'  => esc_url_raw( $src ),
					'thumb'    => '',
				);
			}
		}
		return array_slice( $out, 0, 10 );
	}

	/**
	 * Store detected videos.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function detect( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$videos = self::find( (string) $post->post_content );
		delete_transient( 'pkseo_has_videos' );
		if ( $videos ) {
			update_post_meta( $post_id, '_pkseo_videos', wp_json_encode( $videos ) );
		} else {
			delete_post_meta( $post_id, '_pkseo_videos' );
		}
	}

	/**
	 * Whether any published post has detected videos (cheap, cached 12h).
	 *
	 * @return bool
	 */
	public static function has_videos() {
		$has = get_transient( 'pkseo_has_videos' );
		if ( false === $has ) {
			$ids = get_posts(
				array(
					'post_type'        => Sitemaps::post_types() ?: array( 'post' ),
					'post_status'      => 'publish',
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'meta_key'         => '_pkseo_videos', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'suppress_filters' => true,
				)
			);
			$has = $ids ? 'yes' : 'no';
			set_transient( 'pkseo_has_videos', $has, 12 * HOUR_IN_SECONDS );
		}
		return 'yes' === $has;
	}

	/**
	 * Videos for a post.
	 *
	 * @param int $post_id Post.
	 * @return array
	 */
	public static function get( $post_id ) {
		$v = json_decode( (string) get_post_meta( $post_id, '_pkseo_videos', true ), true );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Auto VideoObject nodes for a post (needs a thumbnail: YouTube thumb or featured image).
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $url  URL.
	 * @return array
	 */
	public static function schema_nodes( $post, $url ) {
		if ( ! Options::get( 'video_schema' ) ) {
			return array();
		}
		$nodes = array();
		$img   = Context::get( 'image' );
		$desc  = Context::get( 'description' ) ?: Replacer::excerpt( $post );
		foreach ( self::get( $post->ID ) as $i => $v ) {
			$thumb = $v['thumb'] ?: ( $img ? $img['url'] : '' );
			if ( ! $thumb ) {
				continue;
			}
			$nodes[] = array_filter(
				array(
					'@type'        => 'VideoObject',
					'@id'          => $url . '#video-' . ( $i + 1 ),
					'name'         => wp_strip_all_tags( get_the_title( $post ), true ) . ( $i ? ' (' . ( $i + 1 ) . ')' : '' ),
					'description'  => $desc ?: wp_strip_all_tags( get_the_title( $post ), true ),
					'thumbnailUrl' => $thumb,
					'uploadDate'   => get_post_time( 'c', true, $post ),
					'embedUrl'     => $v['embed'] ?? null,
					'contentUrl'   => $v['content'] ?? null,
					'isPartOf'     => array( '@id' => $url . '#webpage' ),
				)
			);
		}
		return $nodes;
	}

	/**
	 * Video sitemap XML body (urlset).
	 *
	 * @param callable $x Escaper.
	 * @return array array( xml-body, lastmod )
	 */
	public static function sitemap_body( $x ) {
		$q = new \WP_Query(
			array(
				'post_type'              => Sitemaps::post_types() ?: array( 'post' ),
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => 1000,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'meta_key'               => '_pkseo_videos', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'update_post_term_cache' => false,
				'lang'                   => '',
			)
		);
		update_post_thumbnail_cache( $q );
		$body   = '';
		$newest = 0;
		foreach ( $q->posts as $post ) {
			if ( Meta::post( $post->ID, 'noindex' ) ) {
				continue;
			}
			$videos = self::get( $post->ID );
			$thumbs = has_post_thumbnail( $post ) ? get_the_post_thumbnail_url( $post, 'full' ) : '';
			$entry  = '';
			$title  = wp_strip_all_tags( get_the_title( $post ), true );
			$desc   = Meta::post( $post->ID, 'desc' ) ?: Replacer::excerpt( $post, 2000 );
			foreach ( $videos as $v ) {
				$thumb = $v['thumb'] ?: $thumbs;
				if ( ! $thumb ) {
					continue;
				}
				$entry .= "\t\t<video:video>\n\t\t\t<video:thumbnail_loc>" . $x( $thumb ) . "</video:thumbnail_loc>\n\t\t\t<video:title>" . $x( $title ) . "</video:title>\n\t\t\t<video:description>" . $x( $desc ?: $title ) . "</video:description>\n";
				if ( ! empty( $v['content'] ) ) {
					$entry .= "\t\t\t<video:content_loc>" . $x( $v['content'] ) . "</video:content_loc>\n";
				}
				if ( ! empty( $v['embed'] ) ) {
					$entry .= "\t\t\t<video:player_loc>" . $x( $v['embed'] ) . "</video:player_loc>\n";
				}
				$entry .= "\t\t\t<video:publication_date>" . gmdate( 'c', strtotime( $post->post_date_gmt . ' UTC' ) ) . "</video:publication_date>\n\t\t</video:video>\n";
			}
			if ( $entry ) {
				$newest = max( $newest, strtotime( $post->post_modified_gmt . ' UTC' ) );
				$body  .= "\t<url>\n\t\t<loc>" . $x( get_permalink( $post ) ) . "</loc>\n" . $entry . "\t</url>\n";
			}
		}
		return array( $body, $newest );
	}
}
