<?php
/**
 * Admin: menu, pages, actions, notices, assets.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\AI;
use PaksoftSEO\Auto_Setup;
use PaksoftSEO\Cache;
use PaksoftSEO\GSC;
use PaksoftSEO\Importer;
use PaksoftSEO\IndexNow;
use PaksoftSEO\Installer;
use PaksoftSEO\News_Feed;
use PaksoftSEO\Options;
use PaksoftSEO\Purger;
use PaksoftSEO\Redirects;
use PaksoftSEO\Robots;
use PaksoftSEO\Sitemaps;
use PaksoftSEO\Video;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const SLUG = 'paksoft-seo';
	const CAP  = 'manage_options';

	/**
	 * Capability for an area (role manager).
	 *
	 * @param string $area settings|metabox|redirects.
	 * @return string
	 */
	public static function cap( $area = 'settings' ) {
		$allowed = array( 'manage_options', 'edit_others_posts', 'publish_posts', 'edit_posts' );
		$cap     = (string) Options::get( 'cap_' . $area, 'metabox' === $area ? 'edit_posts' : 'manage_options' );
		return in_array( $cap, $allowed, true ) ? $cap : 'manage_options';
	}

	/**
	 * Role choices for the role manager.
	 *
	 * @return array
	 */
	public static function cap_choices() {
		return array(
			'manage_options'    => __( 'Administrators only', 'paksoft-seo' ),
			'edit_others_posts' => __( 'Editors and above', 'paksoft-seo' ),
			'publish_posts'     => __( 'Authors and above', 'paksoft-seo' ),
			'edit_posts'        => __( 'Contributors and above', 'paksoft-seo' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PKSEO_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ) );

		foreach ( array( 'flush_cache', 'cf_test', 'indexnow_regen', 'indexnow_test', 'import', 'export_settings', 'import_settings', 'redirect_add', 'redirect_delete', 'redirect_export', 'redirect_import', 'redirect_import_plugin', 'clear_404', 'gsc_flush', 'gsc_save', 'gsc_disconnect', 'setup_rerun', 'quick_ai', 'indexnow_on' ) as $action ) {
			add_action( 'admin_post_pkseo_' . $action, array( __CLASS__, 'action_' . $action ) );
		}
		// Let the chosen role save the settings form (options.php checks manage_options by default).
		add_filter(
			'option_page_capability_paksoft_seo_group',
			static function () {
				return Admin::cap( 'settings' );
			}
		);
		Metabox::init();
		Bulk::init();
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$cap = self::cap( 'settings' );
		add_menu_page( 'Paksoft SEO', 'Paksoft SEO', $cap, self::SLUG, array( __CLASS__, 'page_settings' ), 'dashicons-chart-line', 80 );
		add_submenu_page( self::SLUG, __( 'Settings', 'paksoft-seo' ), __( 'Settings', 'paksoft-seo' ), $cap, self::SLUG, array( __CLASS__, 'page_settings' ) );
		add_submenu_page( self::SLUG, __( 'SEO Audit', 'paksoft-seo' ), __( 'SEO Audit', 'paksoft-seo' ), $cap, self::SLUG . '-audit', array( Audit::class, 'page' ) );
		add_submenu_page( self::SLUG, __( 'Search Performance', 'paksoft-seo' ), __( 'Search Performance', 'paksoft-seo' ), $cap, self::SLUG . '-performance', array( Performance::class, 'page' ) );
		add_submenu_page( self::SLUG, __( 'Bulk Editor', 'paksoft-seo' ), __( 'Bulk Editor', 'paksoft-seo' ), self::cap( 'metabox' ), self::SLUG . '-bulk', array( Bulk::class, 'page' ) );
		add_submenu_page( self::SLUG, __( 'Redirects', 'paksoft-seo' ), __( 'Redirects & 404', 'paksoft-seo' ), self::cap( 'redirects' ), self::SLUG . '-redirects', array( __CLASS__, 'page_redirects' ) );
	}

	/**
	 * Register setting.
	 */
	public static function register() {
		register_setting(
			'paksoft_seo_group',
			Options::KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Settings link on Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'paksoft-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Credits in the admin footer on Paksoft SEO screens only.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function footer_text( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, self::SLUG ) ) {
			return $text;
		}
		return wp_kses_post(
			sprintf(
				/* translators: 1: author link, 2: Claude */
				__( 'Paksoft SEO is free and open source, developed by %1$s with the assistance of %2$s.', 'paksoft-seo' ),
				'<a href="https://paksoft.org" target="_blank" rel="noopener">Atiq ur Rehman (Paksoft)</a>',
				'<a href="https://www.anthropic.com/claude" target="_blank" rel="noopener">Claude</a>'
			)
		);
	}

	/**
	 * Assets (only on our screens + post editors).
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$ours  = false !== strpos( (string) $hook, self::SLUG );
		$edit  = in_array( $hook, array( 'post.php', 'post-new.php', 'term.php', 'edit-tags.php' ), true );
		$media = in_array( $hook, array( 'upload.php', 'post.php' ), true ) && AI::enabled();
		if ( ! $ours && ! $edit && ! $media ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'paksoft-seo-admin', PKSEO_URL . 'assets/css/admin.css', array(), PKSEO_VERSION );
		wp_enqueue_script( 'paksoft-seo-admin', PKSEO_URL . 'assets/js/admin.js', array(), PKSEO_VERSION, true );
		wp_localize_script(
			'paksoft-seo-admin',
			'PaksoftSEO',
			array(
				'sep'      => Options::get( 'separator', '-' ),
				'sitename' => wp_strip_all_tags( get_bloginfo( 'name' ), true ),
				'home'     => home_url( '/' ),
				'author'   => self::author_info(),
				'locale'   => get_locale(),
				'rest'     => esc_url_raw( rest_url( 'pkseo/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'ai'       => AI::enabled(),
				'postId'   => (int) ( get_post() ? get_post()->ID : 0 ),
				'i18n'     => array(
					'select'    => __( 'Select image', 'paksoft-seo' ),
					'use'       => __( 'Use this image', 'paksoft-seo' ),
					'working'   => __( 'AI is working…', 'paksoft-seo' ),
					'apply'     => __( 'Use', 'paksoft-seo' ),
					'applyAll'  => __( 'Fill all fields', 'paksoft-seo' ),
					'applied'   => __( 'Filled in – review, then save/update the post.', 'paksoft-seo' ),
					'error'     => __( 'AI error:', 'paksoft-seo' ),
					'copy'      => __( 'Copied!', 'paksoft-seo' ),
					'none'      => __( 'Nothing found.', 'paksoft-seo' ),
					'done'      => __( 'Done.', 'paksoft-seo' ),
					'unsaved'   => __( 'AI results filled in. Click "Save changes".', 'paksoft-seo' ),
					'score'     => __( 'Score', 'paksoft-seo' ),
					'saved'     => __( 'Saved.', 'paksoft-seo' ),
				),
			)
		);
		wp_enqueue_script( 'paksoft-seo-ai', PKSEO_URL . 'assets/js/ai.js', array( 'paksoft-seo-admin' ), PKSEO_VERSION, true );
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && function_exists( 'use_block_editor_for_post' ) && get_post() && use_block_editor_for_post( get_post() ) ) {
			wp_enqueue_script( 'paksoft-seo-sidebar', PKSEO_URL . 'assets/js/sidebar.js', array( 'paksoft-seo-admin', 'wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-data' ), PKSEO_VERSION, true );
		}
	}

	/**
	 * Author E-E-A-T info for the AI readiness check in the editor.
	 *
	 * @return array
	 */
	private static function author_info() {
		$post = get_post();
		$uid  = $post ? (int) $post->post_author : get_current_user_id();
		return array(
			'bio'   => '' !== trim( (string) get_the_author_meta( 'description', $uid ) ),
			'job'   => '' !== trim( (string) get_the_author_meta( 'pkseo_job_title', $uid ) ),
			'links' => '' !== trim( (string) get_the_author_meta( 'pkseo_same_as', $uid ) ),
		);
	}

	/**
	 * Admin notices.
	 */
	public static function notices() {
		if ( ! current_user_can( self::cap( 'settings' ) ) ) {
			return;
		}
		// Result messages from our actions.
		if ( isset( $_GET['pkseo_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type = isset( $_GET['pkseo_type'] ) && 'error' === $_GET['pkseo_type'] ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( sanitize_text_field( wp_unslash( $_GET['pkseo_msg'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$screen = get_current_screen();
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( $screen->id, self::SLUG ) ) ) {
			return;
		}
		$conflicts = array(
			'wordpress-seo/wp-seo.php'                      => 'Yoast SEO',
			'wordpress-seo-premium/wp-seo-premium.php'      => 'Yoast SEO Premium',
			'seo-by-rank-math/rank-math.php'                => 'Rank Math',
			'all-in-one-seo-pack/all_in_one_seo_pack.php'   => 'All in One SEO',
			'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' => 'All in One SEO Pro',
			'autodescription/autodescription.php'           => 'The SEO Framework',
			'wp-seopress/seopress.php'                      => 'SEOPress',
		);
		$active    = array();
		foreach ( $conflicts as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		if ( $active ) {
			/* translators: %s: plugin names */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Paksoft SEO: %s is also active. Import its data under Paksoft SEO → Tools, then deactivate it to avoid duplicate meta tags and sitemaps.', 'paksoft-seo' ), implode( ', ', $active ) ) ) . '</p></div>';
		}
		if ( ! get_option( 'blog_public' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Paksoft SEO: "Discourage search engines" is enabled in Settings → Reading. Your site is hidden from search engines.', 'paksoft-seo' ) . '</p></div>';
		}
		if ( Robots::physical_file_exists() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Paksoft SEO: a physical robots.txt file exists in your site root, so the virtual robots.txt (sitemap lines, AI rules) is not used. Delete it to let Paksoft SEO manage robots.txt.', 'paksoft-seo' ) . '</p></div>';
		}
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		$tabs = Settings::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'status'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'status';
		echo '<div class="wrap pkseo-wrap"><h1 class="pkseo-title"><span class="dashicons dashicons-chart-line"></span> Paksoft SEO <small>v' . esc_html( PKSEO_VERSION ) . '</small></h1>';
		echo '<nav class="nav-tab-wrapper pkseo-tabs">';
		foreach ( $tabs as $k => $label ) {
			printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $k ) ), $k === $tab ? 'nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		settings_errors();

		if ( 'status' === $tab ) {
			self::render_status();
		} else {
			echo '<form method="post" action="options.php" class="pkseo-form">';
			settings_fields( 'paksoft_seo_group' );
			echo '<input type="hidden" name="' . esc_attr( Options::KEY ) . '[_tab]" value="' . esc_attr( $tab ) . '" />';
			Settings::render_fields( $tab );
			submit_button();
			echo '</form>';
			if ( 'performance' === $tab ) {
				self::render_performance_tools();
			} elseif ( 'tools' === $tab ) {
				self::render_tools();
			} elseif ( 'indexing' === $tab && Options::get( 'indexnow_enable' ) ) {
				self::render_indexnow_tools();
			} elseif ( 'assistant' === $tab ) {
				self::render_ai_tools();
			} elseif ( 'analytics' === $tab ) {
				Performance::render_connect();
			}
		}
		echo '</div>';
	}

	/**
	 * Button form helper.
	 *
	 * @param string $action Action.
	 * @param string $label  Label.
	 * @param array  $fields Hidden fields.
	 * @param string $class  Button class.
	 */
	private static function button( $action, $label, $fields = array(), $class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0">';
		wp_nonce_field( 'pkseo_' . $action );
		echo '<input type="hidden" name="action" value="pkseo_' . esc_attr( $action ) . '" />';
		foreach ( $fields as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" />';
		}
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Dashboard / status.
	 */
	private static function render_status() {
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$cf     = isset( $_SERVER['HTTP_CF_RAY'] );
		$rows   = array(
			array( __( 'Search engine visibility', 'paksoft-seo' ), get_option( 'blog_public' ), get_option( 'blog_public' ) ? __( 'Public', 'paksoft-seo' ) : __( 'Discouraged (Settings → Reading)', 'paksoft-seo' ) ),
			array( __( 'Pretty permalinks', 'paksoft-seo' ), (bool) get_option( 'permalink_structure' ), get_option( 'permalink_structure' ) ?: __( 'Plain – sitemaps use query URLs', 'paksoft-seo' ) ),
			array( __( 'Persistent object cache', 'paksoft-seo' ), wp_using_ext_object_cache(), wp_using_ext_object_cache() ? __( 'Active (Redis / Memcached) – sitemaps cached in memory', 'paksoft-seo' ) : __( 'Not active – using transients. Install Redis Object Cache for best performance.', 'paksoft-seo' ) ),
			array( __( 'Web server', 'paksoft-seo' ), true, $server ?: __( 'Unknown', 'paksoft-seo' ) ),
			array( 'Cloudflare', $cf, $cf ? __( 'Detected (CF-Ray header)', 'paksoft-seo' ) . ( Options::get( 'cf_enable' ) ? ' · ' . __( 'API purge on', 'paksoft-seo' ) : ' · ' . __( 'API purge off', 'paksoft-seo' ) ) : __( 'Not detected', 'paksoft-seo' ) ),
			array( 'IndexNow', Options::get( 'indexnow_enable' ), Options::get( 'indexnow_enable' ) ? __( 'Enabled', 'paksoft-seo' ) : __( 'Disabled', 'paksoft-seo' ) ),
			array(
				__( 'AI search bots', 'paksoft-seo' ),
				! Robots::blocked_search_bots(),
				Robots::blocked_search_bots()
					/* translators: %s: bot names */
					? sprintf( __( 'Blocked: %s – you will not appear in those AI answers', 'paksoft-seo' ), implode( ', ', Robots::blocked_search_bots() ) )
					: __( 'Allowed (ChatGPT search, Claude, Perplexity can cite you)', 'paksoft-seo' ),
			),
			array( __( 'AI assistant', 'paksoft-seo' ), AI::enabled(), AI::enabled() ? AI::provider()['label'] . ' · ' . AI::provider()['model'] : __( 'Not connected (AI Assistant tab)', 'paksoft-seo' ) ),
			array( 'Google Search Console', GSC::connected(), GSC::connected() ? __( 'Connected', 'paksoft-seo' ) : __( 'Not connected (Analytics tab)', 'paksoft-seo' ) ),
			array( __( 'Large snippets for AI Overviews', 'paksoft-seo' ), (bool) Options::get( 'max_snippet' ), Options::get( 'max_snippet' ) ? __( 'Allowed', 'paksoft-seo' ) : __( 'Restricted – Google can quote less of your pages', 'paksoft-seo' ) ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			Auto_Setup::render(
				static function ( $action, $label ) {
					self::button( $action, $label );
				}
			);
		}
		echo '<div class="pkseo-grid"><div class="pkseo-card"><h2>' . esc_html__( 'Health', 'paksoft-seo' ) . '</h2><table class="widefat striped"><tbody>';
		foreach ( $rows as $r ) {
			printf( '<tr><td>%s</td><td><span class="pkseo-dot %s"></span> %s</td></tr>', esc_html( $r[0] ), $r[1] ? 'ok' : 'warn', esc_html( $r[2] ) );
		}
		echo '</tbody></table></div>';

		echo '<div class="pkseo-card"><h2>' . esc_html__( 'Your URLs', 'paksoft-seo' ) . '</h2><table class="widefat striped"><tbody>';
		$links = array();
		if ( Options::get( 'sitemap_enable' ) ) {
			$links[ __( 'Sitemap index', 'paksoft-seo' ) ] = Sitemaps::url( 'index' );
			if ( Options::get( 'news_sitemap_enable' ) ) {
				$links[ __( 'News sitemap', 'paksoft-seo' ) ] = Sitemaps::url( 'news' );
			}
			if ( Options::get( 'sitemap_video' ) && Video::has_videos() ) {
				$links[ __( 'Video sitemap', 'paksoft-seo' ) ] = Sitemaps::url( 'video' );
			}
		}
		if ( Options::get( 'news_feed_enable' ) ) {
			$links[ __( 'News RSS feed', 'paksoft-seo' ) ] = News_Feed::url();
		}
		$links['robots.txt'] = home_url( '/robots.txt' );
		if ( Options::get( 'llms_enable' ) ) {
			$links['llms.txt'] = home_url( '/llms.txt' );
		}
		if ( Options::get( 'indexnow_enable' ) ) {
			$links[ __( 'IndexNow key', 'paksoft-seo' ) ] = IndexNow::key_url();
		}
		foreach ( $links as $label => $url ) {
			printf( '<tr><td>%s</td><td><a href="%s" target="_blank" rel="noopener">%s</a></td></tr>', esc_html( $label ), esc_url( $url ), esc_html( $url ) );
		}
		echo '</tbody></table>';
		echo '<p><a class="button" href="' . esc_url( 'https://search.google.com/search-console' ) . '" target="_blank" rel="noopener">Google Search Console</a> <a class="button" href="' . esc_url( 'https://www.bing.com/webmasters' ) . '" target="_blank" rel="noopener">Bing Webmaster Tools</a> <a class="button" href="' . esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( home_url( '/' ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Rich Results Test', 'paksoft-seo' ) . '</a></p>';
		echo '</div></div>';
	}

	/**
	 * Performance tools.
	 */
	private static function render_performance_tools() {
		echo '<div class="pkseo-card"><h2>' . esc_html__( 'Cache tools', 'paksoft-seo' ) . '</h2>';
		self::button( 'flush_cache', __( 'Flush Paksoft SEO cache', 'paksoft-seo' ) );
		if ( Options::get( 'cf_enable' ) ) {
			self::button( 'cf_test', __( 'Test Cloudflare purge', 'paksoft-seo' ) );
		}
		echo '<h3>' . esc_html__( 'Nginx configuration', 'paksoft-seo' ) . '</h3><p>' . esc_html__( 'If your Nginx config serves .xml/.txt files as static assets, make sure these virtual files fall through to WordPress:', 'paksoft-seo' ) . '</p>';
		echo '<textarea readonly class="large-text code" rows="9">' . esc_textarea( self::nginx_snippet() ) . '</textarea>';
		echo '<h3>Cloudflare</h3><p>' . esc_html__( 'Create a Cache Rule: (http.request.uri.path wildcard "*sitemap*.xml") or (http.request.uri.path eq "/feed/news/") → Eligible for cache, Edge TTL: "Use cache-control header if present". Paksoft SEO sends s-maxage and purges these URLs when you publish.', 'paksoft-seo' ) . '</p></div>';
	}

	/**
	 * Nginx snippet.
	 *
	 * @return string
	 */
	public static function nginx_snippet() {
		return "# Paksoft SEO – let WordPress serve virtual SEO files\n"
			. "location ~* ^/(sitemap_index|sitemap-news|sitemap-video|[a-z0-9_-]+-sitemap[0-9]*)\\.xml$ { try_files \$uri /index.php?\$args; }\n"
			. "location ~* ^/(wp-)?sitemap\\.xml$ { try_files \$uri /index.php?\$args; }\n"
			. "location = /pkseo-sitemap.xsl { try_files \$uri /index.php?\$args; }\n"
			. "location = /robots.txt { try_files \$uri /index.php?\$args; access_log off; log_not_found off; }\n"
			. "location = /llms.txt { try_files \$uri /index.php?\$args; }\n"
			. "location ~* ^/[a-f0-9]{32}\\.txt$ { try_files \$uri /index.php?\$args; }\n";
	}

	/**
	 * IndexNow tools.
	 */
	private static function render_indexnow_tools() {
		echo '<div class="pkseo-card"><h2>IndexNow</h2>';
		self::button( 'indexnow_test', __( 'Submit homepage now (test)', 'paksoft-seo' ) );
		self::button( 'indexnow_regen', __( 'Generate new key', 'paksoft-seo' ) );
		echo '</div>';
	}

	/**
	 * Tools tab extras.
	 */
	private static function render_tools() {
		echo '<div class="pkseo-grid"><div class="pkseo-card"><h2>' . esc_html__( 'Import from another SEO plugin', 'paksoft-seo' ) . '</h2>';
		$available = Importer::available();
		if ( ! $available ) {
			echo '<p>' . esc_html__( 'No Yoast SEO, Rank Math or All in One SEO data found.', 'paksoft-seo' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Copies titles, descriptions, focus keywords, canonicals, robots, social images and primary categories. Existing Paksoft SEO values are never overwritten, and the original data is left untouched.', 'paksoft-seo' ) . '</p>';
			foreach ( $available as $key => $label ) {
				/* translators: %s: plugin name */
				self::button( 'import', sprintf( __( 'Import from %s', 'paksoft-seo' ), $label ), array( 'source' => $key ), 'button button-primary' );
			}
		}
		$redir = Importer::redirect_sources();
		if ( $redir ) {
			echo '<h3>' . esc_html__( 'Redirects', 'paksoft-seo' ) . '</h3>';
			foreach ( $redir as $key => $label ) {
				/* translators: %s: plugin name */
				self::button( 'redirect_import_plugin', sprintf( __( 'Import redirects from %s', 'paksoft-seo' ), $label ), array( 'source' => $key ) );
			}
		}
		echo '</div><div class="pkseo-card"><h2>' . esc_html__( 'Settings backup', 'paksoft-seo' ) . '</h2>';
		self::button( 'export_settings', __( 'Export settings (JSON)', 'paksoft-seo' ) );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pkseo_import_settings' );
		echo '<input type="hidden" name="action" value="pkseo_import_settings" /><input type="file" name="file" accept=".json,application/json" required /> <button class="button">' . esc_html__( 'Import settings', 'paksoft-seo' ) . '</button></form>';
		echo '</div></div>';
	}

	/**
	 * Redirects page.
	 */
	public static function page_redirects() {
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill = isset( $_GET['source'] ) ? esc_url_raw( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		list( $rows, $total ) = Redirects::query( $page, 50, $search );

		echo '<div class="wrap pkseo-wrap"><h1>' . esc_html__( 'Redirects & 404 monitor', 'paksoft-seo' ) . '</h1>';
		if ( ! Options::get( 'redirects_enable' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The redirect manager is disabled (Settings → Tools).', 'paksoft-seo' ) . '</p></div>';
		}

		echo '<div class="pkseo-card"><h2>' . esc_html__( 'Add redirect', 'paksoft-seo' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="pkseo-redirect-form">';
		wp_nonce_field( 'pkseo_redirect_add' );
		echo '<input type="hidden" name="action" value="pkseo_redirect_add" />';
		echo '<input type="text" name="source" required placeholder="/old-url" value="' . esc_attr( $prefill ) . '" class="regular-text" /> → ';
		echo '<input type="text" name="target" placeholder="/new-url or https://…" class="regular-text" /> ';
		echo '<select name="code">';
		foreach ( Redirects::CODES as $c ) {
			echo '<option value="' . (int) $c . '">' . (int) $c . '</option>';
		}
		echo '</select> <label><input type="checkbox" name="regex" value="1" /> Regex</label> ';
		submit_button( __( 'Add', 'paksoft-seo' ), 'primary', 'submit', false );
		echo '<p class="description">' . esc_html__( 'Regex example: ^/blog/(.*)$ → /news/$1 . Regex rules are only checked on 404 pages, so they never slow down normal requests. 410 = Gone (tells Google to de-index faster).', 'paksoft-seo' ) . '</p></form>';
		echo '<p>';
		self::button( 'redirect_export', __( 'Export CSV', 'paksoft-seo' ) );
		echo '</p><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pkseo_redirect_import' );
		echo '<input type="hidden" name="action" value="pkseo_redirect_import" /><input type="file" name="file" accept=".csv,text/csv" required /> <button class="button">' . esc_html__( 'Import CSV (source,target,code,regex)', 'paksoft-seo' ) . '</button></form></div>';

		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '-redirects" /><p class="search-box"><input type="search" name="s" value="' . esc_attr( $search ) . '" /> <button class="button">' . esc_html__( 'Search', 'paksoft-seo' ) . '</button></p></form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pkseo_redirect_delete' );
		echo '<input type="hidden" name="action" value="pkseo_redirect_delete" />';
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" class="pkseo-check-all" /></td><th>' . esc_html__( 'Source', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Target', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Type', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Hits', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Last hit', 'paksoft-seo' ) . '</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No redirects yet.', 'paksoft-seo' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			printf(
				'<tr><th class="check-column"><input type="checkbox" name="ids[]" value="%d" /></th><td><code>%s</code>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%s</td></tr>',
				(int) $r['id'],
				esc_html( $r['source'] ),
				$r['is_regex'] ? ' <span class="pkseo-badge">regex</span>' : '',
				esc_html( $r['target'] ),
				(int) $r['code'],
				(int) $r['hits'],
				esc_html( $r['last_hit'] ? human_time_diff( strtotime( $r['last_hit'] . ' UTC' ) ) . ' ' . __( 'ago', 'paksoft-seo' ) : '—' )
			);
		}
		echo '</tbody></table><p><button class="button">' . esc_html__( 'Delete selected', 'paksoft-seo' ) . '</button></p></form>';

		$pages = (int) ceil( $total / 50 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'current' => $page,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}

		// 404 log.
		echo '<h2 style="margin-top:32px">' . esc_html__( '404 monitor', 'paksoft-seo' ) . '</h2>';
		if ( ! Options::get( 'log_404' ) ) {
			echo '<p>' . esc_html__( 'Enable the 404 monitor under Settings → Tools.', 'paksoft-seo' ) . '</p>';
		} else {
			$log = Redirects::top_404( 100 );
			echo '<table class="widefat striped"><thead><tr><th>URL</th><th>' . esc_html__( 'Hits', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Referrer', 'paksoft-seo' ) . '</th><th>' . esc_html__( 'Last seen', 'paksoft-seo' ) . '</th><th></th></tr></thead><tbody>';
			if ( ! $log ) {
				echo '<tr><td colspan="5">' . esc_html__( 'No 404s logged. 🎉', 'paksoft-seo' ) . '</td></tr>';
			}
			foreach ( $log as $l ) {
				printf(
					'<tr><td><code>%s</code></td><td>%d</td><td>%s</td><td>%s</td><td><a class="button button-small" href="%s">%s</a></td></tr>',
					esc_html( $l['url'] ),
					(int) $l['hits'],
					esc_html( $l['referrer'] ? $l['referrer'] : '—' ),
					esc_html( human_time_diff( strtotime( $l['last_seen'] . ' UTC' ) ) ),
					esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-redirects&source=' . rawurlencode( $l['url'] ) ) ),
					esc_html__( 'Redirect', 'paksoft-seo' )
				);
			}
			echo '</tbody></table><p>';
			self::button( 'clear_404', __( 'Clear 404 log', 'paksoft-seo' ) );
			echo '</p>';
		}
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Verify nonce + capability.
	 *
	 * @param string $action Action.
	 */
	private static function guard( $action ) {
		$area = ( 0 === strpos( $action, 'redirect' ) || 'clear_404' === $action ) ? 'redirects' : 'settings';
		if ( ! current_user_can( self::cap( $area ) ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'paksoft-seo' ), 403 );
		}
		check_admin_referer( 'pkseo_' . $action );
	}

	/**
	 * Redirect back with a message.
	 *
	 * @param string $msg   Message.
	 * @param bool   $error Error.
	 */
	private static function back( $msg, $error = false ) {
		$url = wp_get_referer() ?: admin_url( 'admin.php?page=' . self::SLUG );
		$url = remove_query_arg( array( 'pkseo_msg', 'pkseo_type', 'source' ), $url );
		wp_safe_redirect(
			add_query_arg(
				array(
					'pkseo_msg'  => rawurlencode( $msg ),
					'pkseo_type' => $error ? 'error' : 'success',
				),
				$url
			)
		);
		exit;
	}

	/** Re-run the automatic setup (fills only untouched settings). */
	public static function action_setup_rerun() {
		self::guard( 'setup_rerun' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'paksoft-seo' ), 403 );
		}
		$report = Auto_Setup::run();
		/* translators: %d: number of settings */
		self::back( sprintf( __( 'Site checked again. %d recommendations applied or confirmed.', 'paksoft-seo' ), count( $report['lines'] ) ) );
	}

	/** Connect a free Gemini key from the setup box. */
	public static function action_quick_ai() {
		self::guard( 'quick_ai' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'paksoft-seo' ), 403 );
		}
		$key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$auto = ! empty( $_POST['autopilot'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$res  = Auto_Setup::quick_connect( $key, $auto );
		if ( is_wp_error( $res ) ) {
			/* translators: %s: error message */
			self::back( sprintf( __( 'AI not connected: %s', 'paksoft-seo' ), $res->get_error_message() ), true );
		}
		self::back(
			$auto
				? __( 'Free AI connected. Autopilot is writing your homepage texts and filling missing SEO texts for existing content in the background – you can close this page.', 'paksoft-seo' )
				: __( 'Free AI connected. Use the AI buttons in the editor, or turn on Autopilot in the AI Assistant tab.', 'paksoft-seo' )
		);
	}

	/** Owner opts in to IndexNow from the setup box. */
	public static function action_indexnow_on() {
		self::guard( 'indexnow_on' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'paksoft-seo' ), 403 );
		}
		$opts                    = get_option( Options::KEY, array() );
		$opts                    = is_array( $opts ) ? $opts : array();
		$opts['indexnow_enable'] = 1;
		if ( empty( $opts['indexnow_key'] ) ) {
			$opts['indexnow_key'] = \PaksoftSEO\Installer::random_key();
		}
		update_option( Options::KEY, $opts );
		Options::reset();
		update_option( 'paksoft_seo_flush_rewrite', 1 );
		self::back( __( 'IndexNow is on. New and updated URLs will be sent to IndexNow.', 'paksoft-seo' ) );
	}

	/** Flush caches. */
	public static function action_flush_cache() {
		self::guard( 'flush_cache' );
		Cache::flush_all();
		if ( Options::get( 'cf_enable' ) && Options::get( 'sitemap_enable' ) ) {
			Purger::purge( Sitemaps::purge_urls() );
		}
		self::back( __( 'Paksoft SEO cache flushed.', 'paksoft-seo' ) );
	}

	/** Cloudflare test. */
	public static function action_cf_test() {
		self::guard( 'cf_test' );
		$res = Purger::cloudflare( array( Sitemaps::url( 'index' ) ), true );
		if ( is_wp_error( $res ) ) {
			self::back( 'Cloudflare: ' . $res->get_error_message(), true );
		}
		self::back( __( 'Cloudflare purge succeeded – credentials are valid.', 'paksoft-seo' ) );
	}

	/** New IndexNow key. */
	public static function action_indexnow_regen() {
		self::guard( 'indexnow_regen' );
		$opts                 = get_option( Options::KEY, array() );
		$opts['indexnow_key'] = Installer::random_key();
		update_option( Options::KEY, $opts );
		Options::reset();
		self::back( __( 'New IndexNow key generated.', 'paksoft-seo' ) );
	}

	/** IndexNow test. */
	public static function action_indexnow_test() {
		self::guard( 'indexnow_test' );
		$res = IndexNow::submit( array( home_url( '/' ) ), true );
		if ( is_wp_error( $res ) ) {
			self::back( 'IndexNow: ' . $res->get_error_message(), true );
		}
		/* translators: %d: HTTP status */
		self::back( sprintf( __( 'IndexNow responded with HTTP %d (200/202 = accepted).', 'paksoft-seo' ), $res ), ! in_array( (int) $res, array( 200, 202 ), true ) );
	}

	/** Import from other plugin. */
	public static function action_import() {
		self::guard( 'import' );
		$source = isset( $_POST['source'] ) ? sanitize_key( $_POST['source'] ) : '';
		$c      = Importer::run( $source );
		/* translators: 1: posts, 2: terms */
		self::back( sprintf( __( 'Import finished: %1$d post values and %2$d term values copied.', 'paksoft-seo' ), $c['posts'], $c['terms'] ) );
	}

	/** Export settings. */
	public static function action_export_settings() {
		self::guard( 'export_settings' );
		$opts = get_option( Options::KEY, array() );
		foreach ( array( 'cf_api_token', 'ai_key', 'gsc_credentials' ) as $secret ) {
			unset( $opts[ $secret ] ); // Never export secrets (and encrypted ones only work on this site anyway).
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=paksoft-seo-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $opts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Uploaded file contents (small files only).
	 *
	 * @return string
	 */
	private static function uploaded() {
		if ( empty( $_FILES['file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['file']['tmp_name'] ) || $_FILES['file']['size'] > 5 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			self::back( __( 'Upload failed or file too large.', 'paksoft-seo' ), true );
		}
		return (string) file_get_contents( $_FILES['file']['tmp_name'] ); // phpcs:ignore
	}

	/** Import settings. */
	public static function action_import_settings() {
		self::guard( 'import_settings' );
		$data = json_decode( self::uploaded(), true );
		if ( ! is_array( $data ) ) {
			self::back( __( 'Invalid settings file.', 'paksoft-seo' ), true );
		}
		$defaults = Options::defaults();
		$current  = get_option( Options::KEY, array() );
		$clean    = array();
		foreach ( $data as $k => $v ) {
			if ( ! array_key_exists( $k, $defaults ) || in_array( $k, array( 'cf_api_token', 'ai_key', 'gsc_credentials' ), true ) ) {
				continue;
			}
			$clean[ $k ] = is_array( $v ) ? map_deep( $v, 'sanitize_text_field' ) : ( is_string( $v ) ? sanitize_textarea_field( $v ) : (int) $v );
		}
		update_option( Options::KEY, array_merge( (array) $current, $clean ) );
		update_option( 'paksoft_seo_flush_rewrite', 1 );
		self::back( __( 'Settings imported.', 'paksoft-seo' ) );
	}

	/** Add redirect. */
	public static function action_redirect_add() {
		self::guard( 'redirect_add' );
		$res = Redirects::add(
			isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '',
			isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '',
			isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 301,
			! empty( $_POST['regex'] )
		);
		if ( is_wp_error( $res ) ) {
			self::back( $res->get_error_message(), true );
		}
		self::back( __( 'Redirect added.', 'paksoft-seo' ) );
	}

	/** Delete redirects. */
	public static function action_redirect_delete() {
		self::guard( 'redirect_delete' );
		Redirects::delete( isset( $_POST['ids'] ) ? array_map( 'absint', (array) $_POST['ids'] ) : array() );
		self::back( __( 'Redirects deleted.', 'paksoft-seo' ) );
	}

	/** Export redirects CSV. */
	public static function action_redirect_export() {
		self::guard( 'redirect_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=paksoft-redirects-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'source', 'target', 'code', 'regex' ) );
		$page = 1;
		do {
			list( $rows ) = Redirects::query( $page, 1000 );
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['source'], $r['target'], $r['code'], $r['is_regex'] ) );
			}
			++$page;
		} while ( count( $rows ) === 1000 );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Import redirects CSV. */
	public static function action_redirect_import() {
		self::guard( 'redirect_import' );
		$lines = preg_split( '/\r\n|\r|\n/', self::uploaded() );
		$n     = 0;
		foreach ( $lines as $i => $line ) {
			$row = str_getcsv( $line );
			if ( ! $line || ( 0 === $i && 'source' === strtolower( trim( $row[0] ) ) ) ) {
				continue;
			}
			$res = Redirects::add( sanitize_text_field( $row[0] ), isset( $row[1] ) ? sanitize_text_field( $row[1] ) : '', isset( $row[2] ) ? absint( $row[2] ) : 301, ! empty( $row[3] ) );
			if ( ! is_wp_error( $res ) ) {
				++$n;
			}
		}
		/* translators: %d: count */
		self::back( sprintf( __( '%d redirects imported.', 'paksoft-seo' ), $n ) );
	}

	/** Clear 404 log. */
	public static function action_clear_404() {
		self::guard( 'clear_404' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Redirects::table_404() ); // phpcs:ignore WordPress.DB
		self::back( __( '404 log cleared.', 'paksoft-seo' ) );
	}

	/**
	 * AI Assistant tab extras: test, models, homepage generation.
	 */
	private static function render_ai_tools() {
		echo '<div class="pkseo-card pkseo-ai-tools"><h2>' . esc_html__( 'Check the connection', 'paksoft-seo' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Save your settings first, then:', 'paksoft-seo' ) . '</p>';
		echo '<button type="button" class="button pkseo-ai-test">' . esc_html__( 'Test connection', 'paksoft-seo' ) . '</button> ';
		echo '<button type="button" class="button pkseo-ai-models">' . esc_html__( 'Fetch available models', 'paksoft-seo' ) . '</button> ';
		echo '<span class="pkseo-ai-tools-msg" aria-live="polite"></span><div class="pkseo-ai-models-list"></div>';
		echo '<h2>' . esc_html__( 'Site-wide AI tasks', 'paksoft-seo' ) . '</h2>';
		echo '<p><button type="button" class="button button-primary pkseo-ai-site">' . esc_html__( 'Generate homepage title & description', 'paksoft-seo' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-bulk&missing=desc' ) ) . '">' . esc_html__( 'Fill missing post SEO in bulk', 'paksoft-seo' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'upload.php?mode=list' ) ) . '">' . esc_html__( 'Image alt text (Media Library)', 'paksoft-seo' ) . '</a></p>';
		echo '<div class="pkseo-ai-site-out" aria-live="polite"></div></div>';
	}

	/** Import redirects from another plugin. */
	public static function action_redirect_import_plugin() {
		self::guard( 'redirect_import_plugin' );
		$src = isset( $_POST['source'] ) ? sanitize_key( $_POST['source'] ) : '';
		$n   = Importer::import_redirects( $src );
		/* translators: %d: count */
		self::back( sprintf( __( '%d redirects imported (existing sources were skipped).', 'paksoft-seo' ), $n ) );
	}

	/** Clear Search Console report cache. */
	public static function action_gsc_flush() {
		self::guard( 'gsc_flush' );
		GSC::flush();
		self::back( __( 'Search Console data refreshed.', 'paksoft-seo' ) );
	}

	/** Save Search Console credentials (encrypted). */
	public static function action_gsc_save() {
		self::guard( 'gsc_save' );
		$json  = isset( $_POST['gsc_json'] ) ? trim( (string) wp_unslash( $_POST['gsc_json'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw JSON; each field is validated/sanitized below and the PEM key must stay byte-exact.
		$prop  = isset( $_POST['gsc_property'] ) ? sanitize_text_field( wp_unslash( $_POST['gsc_property'] ) ) : '';
		$opts  = get_option( Options::KEY, array() );
		$opts  = is_array( $opts ) ? $opts : array();
		if ( '' !== $json ) {
			$d = json_decode( $json, true );
			if ( ! is_array( $d ) || empty( $d['client_email'] ) || empty( $d['private_key'] ) || 'service_account' !== ( $d['type'] ?? '' ) ) {
				self::back( __( 'That is not a valid service-account JSON key.', 'paksoft-seo' ), true );
			}
			$email = sanitize_email( (string) $d['client_email'] );
			$pem   = (string) $d['private_key'];
			// The private key must stay byte-exact; only accept a well-formed PEM block.
			if ( ! is_email( $email ) || ! preg_match( '/^-----BEGIN PRIVATE KEY-----[A-Za-z0-9+\/=\s\\n]+-----END PRIVATE KEY-----\s*$/', $pem ) ) {
				self::back( __( 'That is not a valid service-account JSON key.', 'paksoft-seo' ), true );
			}
			$keep                    = array(
				'type'         => 'service_account',
				'client_email' => $email,
				'private_key'  => $pem,
				'project_id'   => sanitize_text_field( (string) ( $d['project_id'] ?? '' ) ),
			);
			$opts['gsc_credentials'] = AI::encrypt( (string) wp_json_encode( $keep ) );
		}
		if ( $prop ) {
			$opts['gsc_property'] = 0 === strpos( $prop, 'sc-domain:' ) ? $prop : trailingslashit( esc_url_raw( $prop ) );
		}
		update_option( Options::KEY, $opts );
		Options::reset();
		GSC::flush();
		self::back( __( 'Search Console settings saved.', 'paksoft-seo' ) );
	}

	/** Remove Search Console credentials. */
	public static function action_gsc_disconnect() {
		self::guard( 'gsc_disconnect' );
		$opts = get_option( Options::KEY, array() );
		$opts = is_array( $opts ) ? $opts : array();
		unset( $opts['gsc_credentials'] );
		update_option( Options::KEY, $opts );
		Options::reset();
		GSC::flush();
		self::back( __( 'Search Console disconnected.', 'paksoft-seo' ) );
	}
}
