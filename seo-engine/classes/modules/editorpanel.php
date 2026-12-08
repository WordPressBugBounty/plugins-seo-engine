<?php

/**
 * The "SEO Engine" panel in the block editor: SEO title and description, with the
 * defaults as placeholders (same rule as Quick Edit), plus the index status and canonical.
 * Values are saved with the post through registered meta, no custom endpoint.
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
	}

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
		$file = MWSEO_PATH . '/app/editor-panel.js';
		wp_enqueue_script( 'mwseo-editor-panel', MWSEO_URL . 'app/editor-panel.js',
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-block-editor' ),
			file_exists( $file ) ? filemtime( $file ) : MWSEO_VERSION, true );

		$more_url = '';
		$surgical = array( 'post' => 'edit.php?page=mwseo_surgical_post', 'page' => 'edit.php?post_type=page&page=mwseo_surgical_page' );
		if ( isset( $surgical[ $screen->post_type ] ) && current_user_can( 'manage_options' ) ) {
			$more_url = admin_url( $surgical[ $screen->post_type ] );
		}
		wp_add_inline_script( 'mwseo-editor-panel', 'window.mwseoEditorPanel = ' . wp_json_encode( array(
			'titleMax' => (int) $this->core->get_option( 'title_length_max', 75 ),
			'excerptMax' => (int) $this->core->get_option( 'excerpt_length_max', 160 ),
			'moreUrl' => $more_url,
			'social' => (bool) $this->core->get_option( 'social_networks', false ),
		) ) . ';', 'before' );
	}
}
