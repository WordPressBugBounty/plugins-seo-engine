<?php

/**
 * The "SEO Engine" panel in the post editors: score, look in Google, title, description and what to
 * improve, checked while somebody writes (app/js/editor). In the block editor, the values are saved
 * with the post through registered meta; in the classic one, with its form.
 */
class Meow_MWSEO_Modules_EditorPanel
{
	private $core = null;

	public function __construct( $core )
	{
		$this->core = $core;
		if ( !$this->core->get_option( 'content_seo', false ) ) {
			return;
		}
		add_action( 'init', array( $this, 'register_fields' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		// Same fields for the classic editor (WooCommerce products, sites without the block editor).
		add_action( 'add_meta_boxes', array( $this, 'add_classic_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_classic_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic_assets' ) );
		// Here and not in rest.php, which is for administrators: authors write too.
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// And for terms (categories, tags, product categories...). At init 20: taxonomies exist by then.
		add_action( 'init', array( $this, 'register_term_box' ), 20 );
	}

	#region Check while writing

	public function register_routes()
	{
		$can_edit = function( $request ) {
			return current_user_can( 'edit_post', (int) $request->get_param( 'id' ) );
		};
		register_rest_route( 'seo-engine/v1', '/editor/check', array(
			'methods' => 'POST',
			'permission_callback' => $can_edit,
			'callback' => array( $this, 'rest_check' ),
			'args' => array( 'id' => array( 'type' => 'integer', 'required' => true ) ),
		) );
		register_rest_route( 'seo-engine/v1', '/editor/write', array(
			'methods' => 'POST',
			'permission_callback' => function( $request ) use ( $can_edit ) {
				return $can_edit( $request ) && $this->can_write();
			},
			'callback' => array( $this, 'rest_write' ),
			'args' => array(
				'id' => array( 'type' => 'integer', 'required' => true ),
				'field' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'seo_title', 'seo_excerpt' ) ),
			),
		) );
	}

	// It uses the AI key of the site: only for those who can use the AI in our screens.
	private function can_write()
	{
		global $mwai;
		return !empty( $mwai ) && $mwai->hasAI() && $this->core->get_option( 'ai_magic_wand', false ) && $this->core->can_access_features();
	}

	/**
	 * Runs $work on the post as it is in the editor, without saving anything: a copy of the post, and
	 * the fields kept in meta answered from the request.
	 */
	private function with_draft( $request, $work )
	{
		$saved = get_post( (int) $request->get_param( 'id' ) );
		if ( !$saved ) {
			return new WP_Error( 'not_found', __( 'This page does not exist.', 'seo-engine' ), array( 'status' => 404 ) );
		}
		$post = clone $saved;
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'slug' => 'post_name' ) as $param => $field ) {
			if ( is_string( $request->get_param( $param ) ) ) {
				$post->$field = $request->get_param( $param );
			}
		}
		$typed = array(
			$this->core->meta_key_seo_title => trim( wp_strip_all_tags( (string) $request->get_param( 'seo_title' ) ) ),
			$this->core->meta_key_seo_excerpt => trim( wp_strip_all_tags( (string) $request->get_param( 'seo_excerpt' ) ) ),
			'_thumbnail_id' => (string) absint( $request->get_param( 'image' ) ),
		);
		$answer = function( $value, $object_id, $meta_key ) use ( $post, $typed ) {
			return (int) $object_id === (int) $post->ID && isset( $typed[ $meta_key ] ) ? array( $typed[ $meta_key ] ) : $value;
		};
		// Reading the public page, for page builders, would check the version that was saved.
		$reads_live = $this->core->get_live_content_mode() !== 'disabled';
		if ( $reads_live ) {
			remove_filter( 'mwseo_post_content', array( $this->core, 'filter_live_content' ), 10 );
		}
		add_filter( 'get_post_metadata', $answer, 10, 3 );
		try {
			return $work( $post );
		}
		finally {
			remove_filter( 'get_post_metadata', $answer, 10 );
			if ( $reads_live ) {
				add_filter( 'mwseo_post_content', array( $this->core, 'filter_live_content' ), 10, 3 );
			}
		}
	}

	public function rest_check( $request )
	{
		return $this->with_draft( $request, function( $post ) {
			global $mwseo_score;
			$ignored = get_post_meta( $post->ID, '_mwseo_ignored_tests', true );
			$site = $this->core->get_site_name( $post->ID );
			$link = $post->post_status === 'auto-draft' ? home_url( '/' ) : get_permalink( $post->ID );
			return array(
				// 'quick': never the AI. Nothing is saved, the list of pages keeps its own check.
				'score' => $mwseo_score ? $mwseo_score->calculate( $post, 'quick' ) : null,
				'ignored' => is_array( $ignored ) ? array_values( $ignored ) : array(),
				// Same defaults as build_title() and build_excerpt(), which read the saved post again.
				'default_title' => trim( $post->post_title ) === '' ? '' : $this->core->to_plain_text( trim( $post->post_title ) . ( $site !== '' ? ' ' . $this->core->get_title_separator() . ' ' . $site : '' ) ),
				'default_excerpt' => trim( $this->core->to_plain_text( get_the_excerpt( $post ) ) ),
				'site_name' => $site,
				'is_published' => $post->post_status === 'publish',
				'address' => str_replace( '/', ' › ', untrailingslashit( preg_replace( '#^https?://#', '', urldecode( (string) $link ) ) ) ),
			);
		} );
	}

	public function rest_write( $request )
	{
		return $this->with_draft( $request, function( $post ) use ( $request ) {
			try {
				$text = Meow_MWSEO_Modules_Suggestions::prompt( $post, $request->get_param( 'field' ) );
			}
			catch ( Exception $e ) {
				return new WP_Error( 'ai_failed', $e->getMessage(), array( 'status' => 500 ) );
			}
			$text = trim( str_replace( '"', '', (string) $text ) );
			return $text === '' ? new WP_Error( 'ai_failed', __( 'The AI did not answer. Try again.', 'seo-engine' ), array( 'status' => 500 ) ) : array( 'text' => $text );
		} );
	}

	#endregion

	#region Classic editor

	private function needs_classic_box( $post_type )
	{
		if ( !in_array( $post_type, (array) $this->core->get_option( 'select_post_types', array( 'post', 'page' ) ), true ) ) {
			return false;
		}
		if ( function_exists( 'use_block_editor_for_post_type' ) && use_block_editor_for_post_type( $post_type ) ) {
			return false;
		}
		return $this->core->should_render_frontend_meta();
	}

	public function add_classic_box( $post_type, $post )
	{
		if ( !$post instanceof WP_Post || !$this->needs_classic_box( $post_type ) ) {
			return;
		}
		add_meta_box( 'mwseo-classic-box', 'SEO Engine', array( $this, 'render_classic_box' ), $post_type, 'normal', 'high' );
	}

	public function render_classic_box( $post )
	{
		wp_nonce_field( 'mwseo_classic_box', 'mwseo_classic_box_nonce' );
		$title = (string) get_post_meta( $post->ID, $this->core->meta_key_seo_title, true );
		$excerpt = (string) get_post_meta( $post->ID, $this->core->meta_key_seo_excerpt, true );
		$default_title = $post->post_status === 'auto-draft' ? '' : $this->core->build_title( $post, '', true );
		$default_excerpt = $post->post_status === 'auto-draft' ? '' : trim( wp_strip_all_tags( $this->core->build_excerpt( $post, '', true ) ) );
		$title_max = (int) $this->core->get_option( 'title_length_max', 75 );
		$excerpt_max = (int) $this->core->get_option( 'excerpt_length_max', 160 );
		?>
		<div id="mwseo-classic-panel" data-id="<?php echo esc_attr( $post->ID ); ?>"></div>
		<p>
			<label for="mwseo_seo_title"><strong><?php esc_html_e( 'SEO Title', 'seo-engine' ); ?></strong></label>
			<input type="text" id="mwseo_seo_title" name="mwseo_seo_title" class="widefat" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo esc_attr( $default_title ); ?>" />
			<span class="description"><?php echo esc_html( sprintf( __( 'Empty: the default shown in the field. Up to %d characters.', 'seo-engine' ), $title_max ) ); ?></span>
		</p>
		<p>
			<label for="mwseo_seo_excerpt"><strong><?php esc_html_e( 'SEO Description', 'seo-engine' ); ?></strong></label>
			<textarea id="mwseo_seo_excerpt" name="mwseo_seo_excerpt" class="widefat" rows="3" placeholder="<?php echo esc_attr( $default_excerpt ); ?>"><?php echo esc_textarea( $excerpt ); ?></textarea>
			<span class="description"><?php echo esc_html( sprintf( __( 'Empty: the default shown in the field. Up to %d characters.', 'seo-engine' ), $excerpt_max ) ); ?></span>
		</p>
		<?php if ( $this->core->get_option( 'social_networks', false ) ) : ?>
		<p>
			<label for="mwseo_social_image"><strong><?php esc_html_e( 'Social Image', 'seo-engine' ); ?></strong></label>
			<input type="url" id="mwseo_social_image" name="mwseo_social_image" class="widefat" placeholder="https://" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, '_mwseo_social_image', true ) ); ?>" />
			<span class="description"><?php esc_html_e( 'Empty: the featured image, then the first image of the content, then the default image.', 'seo-engine' ); ?></span>
		</p>
		<?php endif; ?>
		<?php
		$canonical = (string) get_post_meta( $post->ID, '_mwseo_canonical', true );
		if ( $this->core->is_post_noindexed( $post->ID ) || $canonical !== '' ) : ?>
		<p class="description">
			<?php if ( $this->core->is_post_noindexed( $post->ID ) ) { esc_html_e( 'Hidden from search engines (noindex).', 'seo-engine' ); echo ' '; } ?>
			<?php if ( $canonical !== '' ) { echo esc_html__( 'Canonical:', 'seo-engine' ) . ' ' . esc_html( $canonical ); } ?>
		</p>
		<?php endif;
	}

	public function save_classic_box( $post_id, $post )
	{
		if ( !isset( $_POST['mwseo_classic_box_nonce'] ) || !wp_verify_nonce( sanitize_key( $_POST['mwseo_classic_box_nonce'] ), 'mwseo_classic_box' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || !current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = array(
			'mwseo_seo_title' => $this->core->meta_key_seo_title,
			'mwseo_seo_excerpt' => $this->core->meta_key_seo_excerpt,
			'mwseo_social_image' => '_mwseo_social_image',
		);
		foreach ( $fields as $field => $meta_key ) {
			if ( !isset( $_POST[ $field ] ) ) {
				continue;
			}
			$value = wp_unslash( $_POST[ $field ] );
			$value = $field === 'mwseo_social_image' ? esc_url_raw( trim( $value ) ) : trim( wp_strip_all_tags( $value ) );
			if ( $value === '' ) {
				delete_post_meta( $post_id, $meta_key );
			}
			else {
				// update_post_meta() unslashes: slash first, or backslashes in titles get lost.
				update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
			}
		}
	}

	#endregion

	#region Term edit screens

	public function register_term_box()
	{
		if ( !is_admin() || !$this->core->should_render_frontend_meta() ) {
			return;
		}
		$taxonomies = (array) apply_filters( 'mwseo_category_taxonomies', array_keys( $this->core->get_taxonomies() ) );
		foreach ( $taxonomies as $taxonomy ) {
			// After the term's own table, in a box of ours: a fieldset whose legend sits in the border.
			add_action( $taxonomy . '_edit_form', array( $this, 'render_term_box' ), 20 );
		}
		add_action( 'edited_term', array( $this, 'save_term_box' ) );
	}

	public function render_term_box( $term )
	{
		wp_nonce_field( 'mwseo_term_box', 'mwseo_term_box_nonce' );
		$site = trim( get_bloginfo( 'name' ) );
		// Same default as Meow_MWSEO_Core::build_title(), which only knows the term on the frontend.
		$default_title = $this->core->to_plain_text( $term->name . ( $site !== '' ? ' ' . $this->core->get_title_separator() . ' ' . $site : '' ) );
		$default_description = $this->core->to_plain_text( $term->description );
		$title_max = (int) $this->core->get_option( 'title_length_max', 75 );
		$excerpt_max = (int) $this->core->get_option( 'excerpt_length_max', 160 );
		?>
		<fieldset id="mwseo-term-box" style="border: 1px dashed #c3c4c7; border-radius: 4px; padding: 0 16px 4px; margin: 20px 0; max-width: 960px;">
		<legend style="padding: 0 8px; font-weight: 600; color: #50575e;">SEO Engine</legend>
		<table class="form-table" role="presentation" style="margin-top: 0;">
		<tr class="form-field">
			<th scope="row"><label for="mwseo_seo_title"><?php esc_html_e( 'SEO Title', 'seo-engine' ); ?></label></th>
			<td>
				<input type="text" id="mwseo_seo_title" name="mwseo_seo_title" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, '_mwseo_title', true ) ); ?>" placeholder="<?php echo esc_attr( $default_title ); ?>" />
				<p class="description"><?php echo esc_html( sprintf( __( 'Empty: the default shown in the field. Up to %d characters.', 'seo-engine' ), $title_max ) ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="mwseo_seo_excerpt"><?php esc_html_e( 'SEO Description', 'seo-engine' ); ?></label></th>
			<td>
				<textarea id="mwseo_seo_excerpt" name="mwseo_seo_excerpt" rows="3" placeholder="<?php echo esc_attr( $default_description ); ?>"><?php echo esc_textarea( (string) get_term_meta( $term->term_id, '_mwseo_description', true ) ); ?></textarea>
				<p class="description"><?php echo esc_html( sprintf( __( 'Empty: the default shown in the field. Up to %d characters.', 'seo-engine' ), $excerpt_max ) ); ?></p>
			</td>
		</tr>
		<?php if ( $this->core->get_option( 'social_networks', false ) ) : ?>
		<tr class="form-field">
			<th scope="row"><label for="mwseo_social_image"><?php esc_html_e( 'Social Image', 'seo-engine' ); ?></label></th>
			<td>
				<input type="url" id="mwseo_social_image" name="mwseo_social_image" placeholder="https://" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, '_mwseo_social_image', true ) ); ?>" />
				<p class="description"><?php esc_html_e( 'Empty: the thumbnail of the term (product categories), then the default image.', 'seo-engine' ); ?></p>
			</td>
		</tr>
		<?php endif; ?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Search Engines', 'seo-engine' ); ?></th>
			<td>
				<label for="mwseo_noindex">
					<input type="checkbox" id="mwseo_noindex" name="mwseo_noindex" value="1" <?php checked( $this->core->is_term_noindexed( $term->term_id ) ); ?> />
					<?php esc_html_e( 'Hide from search engines (noindex), and leave out of the sitemap.', 'seo-engine' ); ?>
				</label>
			</td>
		</tr>
		</table>
		</fieldset>
		<?php
	}

	public function save_term_box( $term_id )
	{
		// The nonce also tells this form apart from Quick Edit, which has no checkbox and would clear noindex.
		if ( !isset( $_POST['mwseo_term_box_nonce'] ) || !wp_verify_nonce( sanitize_key( $_POST['mwseo_term_box_nonce'] ), 'mwseo_term_box' ) ) {
			return;
		}
		if ( !current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$was_noindexed = $this->core->is_term_noindexed( $term_id );
		$values = array(
			'_mwseo_title' => trim( wp_strip_all_tags( wp_unslash( $_POST['mwseo_seo_title'] ?? '' ) ) ),
			'_mwseo_description' => trim( wp_strip_all_tags( wp_unslash( $_POST['mwseo_seo_excerpt'] ?? '' ) ) ),
			'_mwseo_robots' => empty( $_POST['mwseo_noindex'] ) ? '' : 'noindex',
		);
		if ( isset( $_POST['mwseo_social_image'] ) ) {
			$values['_mwseo_social_image'] = esc_url_raw( trim( wp_unslash( $_POST['mwseo_social_image'] ) ) );
		}
		foreach ( $values as $meta_key => $value ) {
			if ( $value === '' ) {
				delete_term_meta( $term_id, $meta_key );
			}
			else {
				update_term_meta( $term_id, $meta_key, wp_slash( $value ) );
			}
		}
		// The custom sitemap is made of static files: rebuild them when the term enters or leaves it.
		if ( $was_noindexed !== $this->core->is_term_noindexed( $term_id ) ) {
			$this->core->generate_sitemap();
		}
	}

	#endregion

	private function get_post_types()
	{
		$post_types = (array) $this->core->get_option( 'select_post_types', array( 'post', 'page' ) );
		return array_values( array_filter( $post_types, function( $post_type ) {
			$object = get_post_type_object( $post_type );
			return $object && $object->show_in_rest;
		} ) );
	}

	public function register_fields()
	{
		$auth = function( $allowed, $meta_key, $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		};
		$sanitize = function( $value ) {
			return trim( wp_strip_all_tags( (string) $value ) );
		};
		foreach ( $this->get_post_types() as $post_type ) {
			// TODO: switch to _mwseo_title and _mwseo_excerpt along with the core migration.
			foreach ( array( $this->core->meta_key_seo_title, $this->core->meta_key_seo_excerpt ) as $meta_key ) {
				register_post_meta( $post_type, $meta_key, array(
					'type' => 'string',
					'single' => true,
					'default' => '',
					'show_in_rest' => true,
					'sanitize_callback' => $sanitize,
					'auth_callback' => $auth,
				) );
			}
			register_post_meta( $post_type, '_mwseo_social_image', array(
				'type' => 'string',
				'single' => true,
				'default' => '',
				'show_in_rest' => true,
				'sanitize_callback' => function( $value ) {
					return esc_url_raw( trim( (string) $value ) );
				},
				'auth_callback' => $auth,
			) );
			register_rest_field( $post_type, 'mwseo_panel', array(
				'get_callback' => array( $this, 'get_panel_data' ),
				'schema' => array( 'type' => 'object', 'context' => array( 'edit' ), 'readonly' => true ),
			) );
		}
	}

	public function get_panel_data( $data, $field_name, $request )
	{
		$post = get_post( $data['id'] ?? 0 );
		if ( !$post || $request->get_param( 'context' ) !== 'edit' || !current_user_can( 'edit_post', $post->ID ) ) {
			return null;
		}
		return array(
			'default_title' => $this->core->build_title( $post, '', true ),
			'default_excerpt' => trim( wp_strip_all_tags( $this->core->build_excerpt( $post, '', true ) ) ),
			'no_index' => $this->core->is_post_noindexed( $post->ID ),
			'canonical' => (string) get_post_meta( $post->ID, '_mwseo_canonical', true ),
		);
	}

	public function enqueue_editor_assets()
	{
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( !$screen || !in_array( $screen->post_type, $this->get_post_types(), true ) ) {
			return;
		}
		// Another SEO plugin handles the title and meta tags: don't show a second, competing box.
		if ( !$this->core->should_render_frontend_meta() ) {
			return;
		}
		$this->enqueue_panel( $screen->post_type, array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-data', 'wp-block-editor' ) );
	}

	public function enqueue_classic_assets( $hook )
	{
		$screen = get_current_screen();
		if ( !in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || !$screen || $screen->is_block_editor() || !$this->needs_classic_box( $screen->post_type ) ) {
			return;
		}
		wp_enqueue_style( 'wp-components' );
		$this->enqueue_panel( $screen->post_type, array(), true );
	}

	private function enqueue_panel( $post_type, $dependencies, $is_classic = false )
	{
		$file = MWSEO_PATH . '/app/editor-panel.js';
		wp_enqueue_script( 'mwseo-editor-panel', MWSEO_URL . 'app/editor-panel.js',
			array_merge( array( 'react', 'wp-element', 'wp-components', 'wp-i18n', 'wp-api-fetch' ), $dependencies ),
			file_exists( $file ) ? filemtime( $file ) : MWSEO_VERSION, true );
		wp_set_script_translations( 'mwseo-editor-panel', 'seo-engine' );

		$more_url = '';
		$surgical = array( 'post' => 'edit.php?page=mwseo_surgical_post', 'page' => 'edit.php?post_type=page&page=mwseo_surgical_page' );
		if ( isset( $surgical[ $post_type ] ) && current_user_can( 'manage_options' ) ) {
			$more_url = admin_url( $surgical[ $post_type ] );
		}
		$options = array();
		foreach ( array( 'title_length_min' => 30, 'title_length_max' => 75, 'excerpt_length_min' => 80, 'excerpt_length_max' => 160 ) as $option => $default ) {
			$options[ $option ] = (int) $this->core->get_option( $option, $default );
		}
		wp_add_inline_script( 'mwseo-editor-panel', 'window.mwseoEditorPanel = ' . wp_json_encode( array(
			'options' => $options,
			'moreUrl' => $more_url,
			'social' => (bool) $this->core->get_option( 'social_networks', false ),
			'siteName' => get_bloginfo( 'name' ),
			'canWrite' => $this->can_write(),
			'isClassic' => $is_classic,
		) ) . ';', 'before' );
	}
}
