<?php
/**
 * SEO box for posts (classic + block editor), term edit screens and user profiles.
 *
 * @package PaksoftSEO
 */

namespace PaksoftSEO\Admin;

use PaksoftSEO\Breadcrumbs;
use PaksoftSEO\Meta;
use PaksoftSEO\Options;
use PaksoftSEO\Schema;
use PaksoftSEO\Schema_Types;
use PaksoftSEO\AI;

defined( 'ABSPATH' ) || exit;

final class Metabox {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'term_hooks' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user' ) );
	}

	/**
	 * Register meta box on public post types.
	 */
	public static function add() {
		if ( ! current_user_can( Admin::cap( 'metabox' ) ) ) {
			return;
		}
		foreach ( get_post_types( array( 'public' => true ) ) as $pt ) {
			if ( 'attachment' === $pt ) {
				continue;
			}
			add_meta_box( 'paksoft-seo', 'Paksoft SEO', array( __CLASS__, 'render' ), $pt, 'normal', 'high' );
		}
	}

	/**
	 * Render meta box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'pkseo_save_post', 'pkseo_nonce' );
		$m = array();
		foreach ( array_keys( Meta::POST_KEYS ) as $k ) {
			$m[ $k ] = Meta::post( $post->ID, $k );
		}
		$tpl_title = Options::get( 'pt_title.' . $post->post_type ) ?: '%%title%% %%page%% %%sep%% %%sitename%%';
		$permalink = get_permalink( $post );
		?>
		<div class="pkseo-box" data-title-template="<?php echo esc_attr( $tpl_title ); ?>">
			<div class="pkseo-preview" aria-label="<?php esc_attr_e( 'Search result preview', 'paksoft-seo' ); ?>">
				<div class="pkseo-preview-url"><?php echo esc_html( $permalink ? $permalink : home_url( '/' ) ); ?></div>
				<div class="pkseo-preview-title"></div>
				<div class="pkseo-preview-desc"></div>
			</div>

			<?php self::render_ai_bar(); ?>

			<p>
				<label for="pkseo_title"><strong><?php esc_html_e( 'SEO title', 'paksoft-seo' ); ?></strong> <span class="pkseo-count" data-for="pkseo_title" data-max="60"></span></label>
				<input type="text" id="pkseo_title" name="pkseo[title]" value="<?php echo esc_attr( $m['title'] ); ?>" class="widefat" placeholder="<?php echo esc_attr( $tpl_title ); ?>" />
			</p>
			<p>
				<label for="pkseo_desc"><strong><?php esc_html_e( 'Meta description', 'paksoft-seo' ); ?></strong> <span class="pkseo-count" data-for="pkseo_desc" data-max="160"></span></label>
				<textarea id="pkseo_desc" name="pkseo[desc]" rows="3" class="widefat" placeholder="<?php esc_attr_e( 'Auto-generated from the excerpt when empty.', 'paksoft-seo' ); ?>"><?php echo esc_textarea( $m['desc'] ); ?></textarea>
			</p>
			<p>
				<label for="pkseo_focus_kw"><strong><?php esc_html_e( 'Focus keywords', 'paksoft-seo' ); ?></strong> <span class="description"><?php esc_html_e( 'Main keyword first; add secondary keywords separated by commas.', 'paksoft-seo' ); ?></span></label>
				<input type="text" id="pkseo_focus_kw" name="pkseo[focus_kw]" value="<?php echo esc_attr( $m['focus_kw'] ); ?>" class="widefat" />
			</p>
			<div class="pkseo-score-row"><span class="pkseo-score-pill" data-kind="seo">SEO <b>–</b></span> <span class="pkseo-score-pill" data-kind="read"><?php esc_html_e( 'Readability', 'paksoft-seo' ); ?> <b>–</b></span></div>
			<ul class="pkseo-analysis" aria-live="polite"></ul>
			<details class="pkseo-read-wrap">
				<summary><?php esc_html_e( 'Readability', 'paksoft-seo' ); ?></summary>
				<ul class="pkseo-readability" aria-live="polite"></ul>
			</details>
			<details class="pkseo-links-wrap">
				<summary><?php esc_html_e( 'Internal link suggestions', 'paksoft-seo' ); ?></summary>
				<p class="description"><?php esc_html_e( 'Related posts on your site worth linking to from this article. Click to copy the link.', 'paksoft-seo' ); ?></p>
				<p><button type="button" class="button pkseo-links-find"><?php esc_html_e( 'Find related posts', 'paksoft-seo' ); ?></button>
				<?php if ( AI::enabled() ) : ?>
					<button type="button" class="button pkseo-ai-btn" data-task="links"><?php esc_html_e( 'AI: pick links + anchor text', 'paksoft-seo' ); ?></button>
				<?php endif; ?></p>
				<ul class="pkseo-links-list"></ul>
			</details>

			<details class="pkseo-ai" open>
				<summary><?php esc_html_e( 'AI Search (Google AI Overviews, Copilot, ChatGPT, Perplexity)', 'paksoft-seo' ); ?></summary>
				<p>
					<label for="pkseo_takeaways"><strong><?php esc_html_e( 'Key takeaways', 'paksoft-seo' ); ?></strong> <span class="description"><?php esc_html_e( 'One per line, 3–5 short, factual sentences.', 'paksoft-seo' ); ?></span></label>
					<textarea id="pkseo_takeaways" name="pkseo[takeaways]" rows="4" class="widefat"><?php echo esc_textarea( $m['takeaways'] ); ?></textarea>
				</p>
				<div class="pkseo-faq-editor">
					<strong><?php esc_html_e( 'FAQ', 'paksoft-seo' ); ?></strong> <span class="description"><?php esc_html_e( 'Real questions readers ask, with direct 1–3 sentence answers.', 'paksoft-seo' ); ?></span>
					<div class="pkseo-faq-rows">
						<?php
						$faq_rows = json_decode( (string) $m['faq'], true );
						$faq_rows = is_array( $faq_rows ) && $faq_rows ? $faq_rows : array( array( 'q' => '', 'a' => '' ) );
						foreach ( $faq_rows as $row ) :
							?>
							<div class="pkseo-faq-row">
								<input type="text" name="pkseo[faq][q][]" value="<?php echo esc_attr( $row['q'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Question', 'paksoft-seo' ); ?>" />
								<textarea name="pkseo[faq][a][]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Answer', 'paksoft-seo' ); ?>"><?php echo esc_textarea( $row['a'] ); ?></textarea>
								<button type="button" class="button-link pkseo-faq-remove"><?php esc_html_e( 'Remove', 'paksoft-seo' ); ?></button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button pkseo-faq-add"><?php esc_html_e( '+ Add question', 'paksoft-seo' ); ?></button>
				</div>
				<p><strong><?php esc_html_e( 'AI readiness', 'paksoft-seo' ); ?></strong></p>
				<ul class="pkseo-ai-checks" aria-live="polite"></ul>
			</details>

			<details class="pkseo-advanced">
				<summary><?php esc_html_e( 'Advanced, social & schema', 'paksoft-seo' ); ?></summary>
				<p>
					<label><input type="checkbox" name="pkseo[noindex]" value="1" <?php checked( (bool) $m['noindex'] ); ?> /> <?php esc_html_e( 'Noindex (hide from search engines & sitemaps)', 'paksoft-seo' ); ?></label><br />
					<label><input type="checkbox" name="pkseo[nofollow]" value="1" <?php checked( (bool) $m['nofollow'] ); ?> /> <?php esc_html_e( 'Nofollow links on this page', 'paksoft-seo' ); ?></label><br />
					<label><input type="checkbox" name="pkseo[news_exclude]" value="1" <?php checked( (bool) $m['news_exclude'] ); ?> /> <?php esc_html_e( 'Exclude from News sitemap & News feed', 'paksoft-seo' ); ?></label>
				</p>
				<p>
					<label for="pkseo_canonical"><strong><?php esc_html_e( 'Canonical URL', 'paksoft-seo' ); ?></strong></label>
					<input type="url" id="pkseo_canonical" name="pkseo[canonical]" value="<?php echo esc_attr( $m['canonical'] ); ?>" class="widefat" placeholder="<?php echo esc_attr( $permalink ); ?>" />
				</p>
				<p class="pkseo-media">
					<label for="pkseo_og_image"><strong><?php esc_html_e( 'Social share image', 'paksoft-seo' ); ?></strong></label><br />
					<input type="url" id="pkseo_og_image" name="pkseo[og_image]" value="<?php echo esc_attr( $m['og_image'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Featured image is used by default', 'paksoft-seo' ); ?>" />
					<button type="button" class="button pkseo-media-btn" data-target="pkseo_og_image"><?php esc_html_e( 'Select image', 'paksoft-seo' ); ?></button>
				</p>
				<p>
					<label for="pkseo_schema"><strong><?php esc_html_e( 'Schema type', 'paksoft-seo' ); ?></strong></label><br />
					<select id="pkseo_schema" name="pkseo[schema]" class="pkseo-schema-select">
						<option value=""><?php esc_html_e( 'Default', 'paksoft-seo' ); ?> (<?php echo esc_html( Options::get( 'pt_schema.' . $post->post_type ) ?: 'WebPage' ); ?>)</option>
						<optgroup label="<?php esc_attr_e( 'Articles', 'paksoft-seo' ); ?>">
						<?php foreach ( Schema::ARTICLE_TYPES as $t ) : ?>
							<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $m['schema'], $t ); ?>><?php echo esc_html( $t ); ?></option>
						<?php endforeach; ?>
						</optgroup>
						<optgroup label="<?php esc_attr_e( 'Rich results', 'paksoft-seo' ); ?>">
						<?php foreach ( Schema_Types::types() as $t => $def ) : ?>
							<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $m['schema'], $t ); ?>><?php echo esc_html( $def['label'] ); ?></option>
						<?php endforeach; ?>
						</optgroup>
						<option value="none" <?php selected( $m['schema'], 'none' ); ?>><?php esc_html_e( 'None (WebPage only)', 'paksoft-seo' ); ?></option>
					</select>
				</p>
				<?php self::render_schema_fields( $post, (string) $m['schema'] ); ?>
				<?php
				$tax = Breadcrumbs::main_taxonomy( $post->post_type );
				if ( $tax ) :
					$terms = get_the_terms( $post, $tax );
					if ( $terms && ! is_wp_error( $terms ) && count( $terms ) > 1 ) :
						?>
						<p>
							<label for="pkseo_primary_term"><strong><?php esc_html_e( 'Primary category', 'paksoft-seo' ); ?></strong></label><br />
							<select id="pkseo_primary_term" name="pkseo[primary_term]">
								<option value="0"><?php esc_html_e( 'Automatic (first)', 'paksoft-seo' ); ?></option>
								<?php foreach ( $terms as $t ) : ?>
									<option value="<?php echo (int) $t->term_id; ?>" <?php selected( (int) $m['primary_term'], $t->term_id ); ?>><?php echo esc_html( $t->name ); ?></option>
								<?php endforeach; ?>
							</select>
							<span class="description"><?php esc_html_e( 'Used in breadcrumbs, %%category%% and articleSection.', 'paksoft-seo' ); ?></span>
						</p>
						<?php
					endif;
				endif;
				?>
			</details>
		</div>
		<?php
	}

	/**
	 * Save post meta.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['pkseo_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['pkseo_nonce'] ), 'pkseo_save_post' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( Admin::cap( 'metabox' ) ) ) {
			return;
		}
		$in = isset( $_POST['pkseo'] ) && is_array( $_POST['pkseo'] ) ? wp_unslash( $_POST['pkseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per type below.
		// FAQ arrives as parallel arrays: faq[q][], faq[a][].
		if ( isset( $in['faq']['q'] ) && is_array( $in['faq']['q'] ) ) {
			$pairs = array();
			foreach ( $in['faq']['q'] as $i => $q ) {
				$pairs[] = array(
					'q' => $q,
					'a' => isset( $in['faq']['a'][ $i ] ) ? $in['faq']['a'][ $i ] : '',
				);
			}
			$in['faq'] = $pairs;
		}
		// Rich-result fields: keep only the selected type's data.
		$sel   = isset( $in['schema'] ) ? sanitize_text_field( (string) $in['schema'] ) : '';
		$types = Schema_Types::types();
		if ( ! $sel ) {
			$sel = (string) Options::get( 'pt_schema.' . $post->post_type );
		}
		$in['schema_data'] = ( isset( $types[ $sel ] ) && isset( $in['schema_data'][ $sel ] ) && is_array( $in['schema_data'][ $sel ] ) )
			? Schema_Types::sanitize( $sel, $in['schema_data'][ $sel ] )
			: ( ( 'product' === $post->post_type && isset( $in['schema_data']['Product'] ) && is_array( $in['schema_data']['Product'] ) ) ? Schema_Types::sanitize( 'Product', $in['schema_data']['Product'] ) : '' );

		foreach ( Meta::POST_KEYS as $key => $type ) {
			$val = Meta::sanitize( isset( $in[ $key ] ) ? $in[ $key ] : '', $type );
			if ( 'schema' === $key && $val && 'none' !== $val && ! in_array( $val, Schema::ARTICLE_TYPES, true ) && ! isset( $types[ $val ] ) ) {
				$val = '';
			}
			if ( '' === $val || false === $val || 0 === $val ) {
				delete_post_meta( $post_id, '_pkseo_' . $key );
			} else {
				update_post_meta( $post_id, '_pkseo_' . $key, $val );
			}
		}
	}

	/**
	 * AI toolbar.
	 */
	private static function render_ai_bar() {
		if ( ! AI::enabled() ) {
			if ( current_user_can( Admin::cap( 'settings' ) ) ) {
				echo '<p class="pkseo-ai-setup description">&#10024; ' . wp_kses_post( sprintf( /* translators: %s: link */ __( 'Let AI write titles, descriptions, keywords, FAQ and more – connect Claude, Gemini (free tier), OpenRouter (free models), Ollama or others in %s.', 'paksoft-seo' ), '<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::SLUG . '&tab=assistant' ) ) . '">' . esc_html__( 'AI Assistant settings', 'paksoft-seo' ) . '</a>' ) ) . '</p>';
			}
			return;
		}
		$p = AI::provider();
		echo '<div class="pkseo-ai-bar"><button type="button" class="button button-primary pkseo-ai-btn" data-task="all">&#10024; ' . esc_html__( 'Generate all SEO with AI', 'paksoft-seo' ) . '</button> ';
		foreach ( array(
			'title'       => __( 'Titles', 'paksoft-seo' ),
			'description' => __( 'Descriptions', 'paksoft-seo' ),
			'keywords'    => __( 'Keywords', 'paksoft-seo' ),
			'takeaways'   => __( 'Takeaways', 'paksoft-seo' ),
			'faq'         => __( 'FAQ', 'paksoft-seo' ),
			'schema'      => __( 'Schema', 'paksoft-seo' ),
			'review'      => __( 'Review & suggestions', 'paksoft-seo' ),
		) as $task => $label ) {
			echo '<button type="button" class="button pkseo-ai-btn" data-task="' . esc_attr( $task ) . '">' . esc_html( $label ) . '</button> ';
		}
		/* translators: 1: provider, 2: model */
		echo '<span class="pkseo-ai-model description">' . esc_html( sprintf( __( '%1$s · %2$s', 'paksoft-seo' ), $p['label'], $p['model'] ) ) . '</span>';
		echo '<div class="pkseo-ai-out" aria-live="polite" hidden></div></div>';
	}

	/**
	 * Rich-result field groups (one per type, toggled by JS).
	 *
	 * @param \WP_Post $post     Post.
	 * @param string   $selected Selected type.
	 */
	private static function render_schema_fields( $post, $selected ) {
		$data    = Schema_Types::data( $post->ID );
		$default = (string) Options::get( 'pt_schema.' . $post->post_type );
		$active  = $selected ? $selected : $default;
		$wc      = 'product' === $post->post_type && \PaksoftSEO\WooCommerce::active();
		foreach ( Schema_Types::types() as $type => $def ) {
			$show = $type === $active || ( $wc && 'Product' === $type );
			echo '<fieldset class="pkseo-schema-fields" data-type="' . esc_attr( $type ) . '"' . ( $show ? '' : ' hidden' ) . '><legend>' . esc_html( $def['label'] ) . '</legend>';
			if ( $wc && 'Product' === $type ) {
				echo '<p class="description">' . esc_html__( 'Price, stock, SKU and reviews come from WooCommerce automatically. Fill only what WooCommerce lacks (brand, GTIN, condition).', 'paksoft-seo' ) . '</p>';
			}
			echo '<div class="pkseo-grid">';
			foreach ( $def['fields'] as $key => $f ) {
				$name = 'pkseo[schema_data][' . $type . '][' . $key . ']';
				$id   = 'pkseo-sd-' . strtolower( $type ) . '-' . $key;
				$val  = ( $type === $selected || ( $show && ! $selected ) ) && isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
				echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $f[0] ) . '</label><br />';
				switch ( $f[1] ) {
					case 'select':
						echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" data-key="' . esc_attr( $key ) . '"><option value="">—</option>';
						foreach ( (array) ( $f[2] ?? array() ) as $ok => $ol ) {
							echo '<option value="' . esc_attr( $ok ) . '" ' . selected( $val, (string) $ok, false ) . '>' . esc_html( $ol ) . '</option>';
						}
						echo '</select>';
						break;
					case 'lines':
						echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" data-key="' . esc_attr( $key ) . '" rows="4" class="widefat">' . esc_textarea( $val ) . '</textarea>';
						break;
					default:
						$t = in_array( $f[1], array( 'url', 'number', 'date', 'datetime-local' ), true ) ? $f[1] : 'text';
						echo '<input type="' . esc_attr( $t ) . '"' . ( 'number' === $t ? ' step="any"' : '' ) . ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" data-key="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" class="widefat" />';
				}
				echo '</p>';
			}
			echo '</div></fieldset>';
		}
	}

	/**
	 * Hook term forms for public taxonomies.
	 */
	public static function term_hooks() {
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			add_action( $tax . '_edit_form_fields', array( __CLASS__, 'term_fields' ), 20 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'save_term' ) );
		}
	}

	/**
	 * Term fields.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function term_fields( $term ) {
		wp_nonce_field( 'pkseo_save_term', 'pkseo_term_nonce' );
		$v = static function ( $k ) use ( $term ) {
			return Meta::term( $term->term_id, $k );
		};
		?>
		<tr class="form-field"><th colspan="2"><h2>Paksoft SEO</h2></th></tr>
		<tr class="form-field">
			<th scope="row"><label for="pkseo_term_title"><?php esc_html_e( 'SEO title', 'paksoft-seo' ); ?></label></th>
			<td><input type="text" id="pkseo_term_title" name="pkseo[title]" value="<?php echo esc_attr( $v( 'title' ) ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="pkseo_term_desc"><?php esc_html_e( 'Meta description', 'paksoft-seo' ); ?></label></th>
			<td><textarea id="pkseo_term_desc" name="pkseo[desc]" rows="3"><?php echo esc_textarea( $v( 'desc' ) ); ?></textarea></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="pkseo_term_canonical"><?php esc_html_e( 'Canonical URL', 'paksoft-seo' ); ?></label></th>
			<td><input type="url" id="pkseo_term_canonical" name="pkseo[canonical]" value="<?php echo esc_attr( $v( 'canonical' ) ); ?>" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="pkseo_term_og"><?php esc_html_e( 'Social share image', 'paksoft-seo' ); ?></label></th>
			<td class="pkseo-media"><input type="url" id="pkseo_term_og" name="pkseo[og_image]" value="<?php echo esc_attr( $v( 'og_image' ) ); ?>" style="width:70%" /> <button type="button" class="button pkseo-media-btn" data-target="pkseo_term_og"><?php esc_html_e( 'Select image', 'paksoft-seo' ); ?></button></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Robots', 'paksoft-seo' ); ?></th>
			<td><label><input type="checkbox" name="pkseo[noindex]" value="1" <?php checked( (bool) $v( 'noindex' ) ); ?> style="width:auto" /> <?php esc_html_e( 'Noindex this archive', 'paksoft-seo' ); ?></label></td>
		</tr>
		<?php
	}

	/**
	 * Save term.
	 *
	 * @param int $term_id Term.
	 */
	public static function save_term( $term_id ) {
		if ( ! isset( $_POST['pkseo_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['pkseo_term_nonce'] ), 'pkseo_save_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$in = isset( $_POST['pkseo'] ) && is_array( $_POST['pkseo'] ) ? wp_unslash( $_POST['pkseo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized per type by Meta::sanitize() below.
		foreach ( Meta::TERM_KEYS as $key => $type ) {
			$val = Meta::sanitize( isset( $in[ $key ] ) ? $in[ $key ] : '', $type );
			if ( '' === $val || false === $val ) {
				delete_term_meta( $term_id, '_pkseo_' . $key );
			} else {
				update_term_meta( $term_id, '_pkseo_' . $key, $val );
			}
		}
	}

	/**
	 * User profile fields.
	 *
	 * @param \WP_User $user User.
	 */
	public static function user_fields( $user ) {
		wp_nonce_field( 'pkseo_save_user', 'pkseo_user_nonce' );
		?>
		<h2>Paksoft SEO</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="pkseo_twitter"><?php esc_html_e( 'X (Twitter) username', 'paksoft-seo' ); ?></label></th>
				<td><input type="text" id="pkseo_twitter" name="pkseo_twitter" value="<?php echo esc_attr( get_the_author_meta( 'pkseo_twitter', $user->ID ) ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="pkseo_job_title"><?php esc_html_e( 'Job title', 'paksoft-seo' ); ?></label></th>
				<td><input type="text" id="pkseo_job_title" name="pkseo_job_title" value="<?php echo esc_attr( get_the_author_meta( 'pkseo_job_title', $user->ID ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Senior Business Reporter', 'paksoft-seo' ); ?>" /></td>
			</tr>
			<tr>
				<th><label for="pkseo_knows_about"><?php esc_html_e( 'Areas of expertise', 'paksoft-seo' ); ?></label></th>
				<td><input type="text" id="pkseo_knows_about" name="pkseo_knows_about" value="<?php echo esc_attr( get_the_author_meta( 'pkseo_knows_about', $user->ID ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Economy, Banking, Stock market', 'paksoft-seo' ); ?>" />
				<p class="description"><?php esc_html_e( 'Comma separated. Sent as knowsAbout in schema so AI answers and Google understand the author\'s expertise. Fill in Biographical Info above too.', 'paksoft-seo' ); ?></p></td>
			</tr>
			<tr>
				<th><label for="pkseo_same_as"><?php esc_html_e( 'Profile links (sameAs)', 'paksoft-seo' ); ?></label></th>
				<td><textarea id="pkseo_same_as" name="pkseo_same_as" rows="4" class="large-text"><?php echo esc_textarea( get_the_author_meta( 'pkseo_same_as', $user->ID ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One URL per line (LinkedIn, X, Muck Rack, Wikipedia…). Strengthens author E-E-A-T signals for news.', 'paksoft-seo' ); ?></p></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save user fields.
	 *
	 * @param int $user_id User.
	 */
	public static function save_user( $user_id ) {
		if ( ! isset( $_POST['pkseo_user_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['pkseo_user_nonce'] ), 'pkseo_save_user' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		update_user_meta( $user_id, 'pkseo_twitter', ltrim( sanitize_text_field( wp_unslash( $_POST['pkseo_twitter'] ?? '' ) ), '@' ) );
		$links = array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', sanitize_textarea_field( wp_unslash( $_POST['pkseo_same_as'] ?? '' ) ) ) ) );
		update_user_meta( $user_id, 'pkseo_same_as', implode( "\n", $links ) );
		update_user_meta( $user_id, 'pkseo_job_title', sanitize_text_field( wp_unslash( $_POST['pkseo_job_title'] ?? '' ) ) );
		update_user_meta( $user_id, 'pkseo_knows_about', sanitize_text_field( wp_unslash( $_POST['pkseo_knows_about'] ?? '' ) ) );
	}
}
