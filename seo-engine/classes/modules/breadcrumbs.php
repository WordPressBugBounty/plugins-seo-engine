<?php

class Meow_MWSEO_Modules_Breadcrumbs
{
	const PRIMARY_CATEGORY_META = '_mwseo_primary_category';

	private $core = null;
	private $yoast_settings = null;

	public function __construct( $core )
	{
		$this->core = $core;

		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_shortcode( 'seo_engine_breadcrumbs', array( $this, 'shortcode' ) );

		// After every plugin and the theme are loaded: Yoast declares the same function.
		add_action( 'init', array( $this, 'register_yoast_breadcrumb' ), 20 );
	}

	#region Yoast compatibility

	/**
	 * Yoast's breadcrumb settings, still in the database after it is deactivated. When they are
	 * there, the trail is built the way Yoast built it (home label, main taxonomy per post type,
	 * blog page, archive labels, breadcrumb titles), so switching keeps every breadcrumb as it was.
	 */
	private function yoast( $key, $default = null )
	{
		if ( $this->yoast_settings === null ) {
			$titles = get_option( 'wpseo_titles' );
			$this->yoast_settings = is_array( $titles ) && apply_filters( 'mwseo_breadcrumbs_use_yoast_settings', true ) ? $titles : array();
		}
		return array_key_exists( $key, $this->yoast_settings ) ? $this->yoast_settings[ $key ] : $default;
	}

	private function has_yoast_settings()
	{
		$this->yoast( 'breadcrumbs-enable' );
		return !empty( $this->yoast_settings );
	}

	/**
	 * Themes and page builders (PowerPack for Beaver Builder, many themes) call yoast_breadcrumb()
	 * when it exists. With Yoast gone, we answer in its place, with the same markup and filters, but
	 * only where Yoast would have shown breadcrumbs: its "breadcrumbs-enable" setting, or a theme
	 * declaring support for yoast-seo-breadcrumbs. Declaring the function everywhere could make
	 * other code believe Yoast is active.
	 */
	public function register_yoast_breadcrumb()
	{
		if ( function_exists( 'yoast_breadcrumb' ) ) {
			return;
		}
		$enabled = current_theme_supports( 'yoast-seo-breadcrumbs' ) || !empty( $this->yoast( 'breadcrumbs-enable' ) );
		if ( !apply_filters( 'mwseo_yoast_breadcrumb_compat', $enabled ) ) {
			return;
		}
		require_once MWSEO_PATH . '/classes/helpers/yoast-breadcrumb.php';
	}

	/**
	 * The same HTML as Yoast's presenter, with the same filters, so the theme's CSS, scripts and
	 * hooks written for Yoast keep working. Texts are HTML, like in Yoast: the home label and the
	 * separator can be images.
	 */
	public function render_yoast_markup( $before = '', $after = '' )
	{
		$crumbs = $this->get_yoast_crumbs( true );
		if ( empty( $crumbs ) ) {
			return '';
		}
		$element = esc_attr( apply_filters( 'wpseo_breadcrumb_single_link_wrapper', 'span' ) );
		$total = count( $crumbs );
		$links = array();
		foreach ( array_values( $crumbs ) as $index => $crumb ) {
			if ( !isset( $crumb['text'] ) || !is_string( $crumb['text'] ) || $crumb['text'] === '' ) {
				continue;
			}
			$text = wp_kses_post( trim( $crumb['text'] ) );
			if ( $index < $total - 1 && !empty( $crumb['url'] ) && is_string( $crumb['url'] ) ) {
				$title = isset( $crumb['title'] ) ? ' title="' . esc_attr( $crumb['title'] ) . '"' : '';
				$link = '<' . $element . '><a href="' . esc_url( $crumb['url'] ) . '"' . $title . '>' . $text . '</a></' . $element . '>';
			}
			else if ( $index === $total - 1 ) {
				if ( $this->yoast( 'breadcrumbs-boldlast' ) === true ) {
					$text = '<strong>' . $text . '</strong>';
				}
				$link = '<' . $element . ' class="breadcrumb_last" aria-current="page">' . $text . '</' . $element . '>';
			}
			else {
				$link = '<' . $element . '>' . $text . '</' . $element . '>';
			}
			$links[] = trim( (string) apply_filters( 'wpseo_breadcrumb_single_link', $link, $crumb ) );
		}
		$links = array_filter( $links );
		if ( empty( $links ) ) {
			return '';
		}
		$separator = (string) apply_filters( 'wpseo_breadcrumb_separator', (string) $this->yoast( 'breadcrumbs-sep', '&raquo;' ) );
		$wrapper = tag_escape( (string) apply_filters( 'wpseo_breadcrumb_output_wrapper', 'span' ) );
		$wrapper = $wrapper !== '' ? $wrapper : 'span';
		$id = (string) apply_filters( 'wpseo_breadcrumb_output_id', '' );
		$class = (string) apply_filters( 'wpseo_breadcrumb_output_class', '' );
		$output = '<' . $wrapper . ( $id !== '' ? ' id="' . esc_attr( $id ) . '"' : '' ) . ( $class !== '' ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>'
			. implode( ' ' . wp_kses_post( $separator ) . ' ', $links ) . '</' . $wrapper . '>';
		$output = apply_filters( 'wpseo_breadcrumb_output', $output, null );
		$prefix = (string) $this->yoast( 'breadcrumbs-prefix', '' );
		if ( $prefix !== '' ) {
			$output = "\t" . wp_kses_post( $prefix ) . "\n" . $output;
		}
		return $before . $output . $after;
	}

	#endregion

	#region Primary Category

	public function register_meta()
	{
		foreach ( $this->get_category_post_types() as $post_type ) {
			register_post_meta( $post_type, self::PRIMARY_CATEGORY_META, array(
				'type' => 'integer',
				'single' => true,
				'default' => 0,
				'show_in_rest' => true,
				'sanitize_callback' => 'absint',
				'auth_callback' => function( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			) );
		}
	}

	private function get_category_post_types()
	{
		return array_values( array_filter( get_post_types( array( 'show_in_rest' => true ) ), function( $post_type ) {
			return is_object_in_taxonomy( $post_type, 'category' );
		} ) );
	}

	public function enqueue_editor_assets()
	{
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( !$screen || !in_array( $screen->post_type, $this->get_category_post_types(), true ) ) {
			return;
		}
		$file = MWSEO_PATH . '/app/primary-category.js';
		wp_enqueue_script( 'mwseo-primary-category', MWSEO_URL . 'app/primary-category.js',
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n' ),
			file_exists( $file ) ? filemtime( $file ) : MWSEO_VERSION, true );
	}

	/**
	 * The category that represents the post in breadcrumbs. Our own choice first, then
	 * the one set in Yoast or Rank Math (so switching keeps it), then the first category.
	 * A stored choice only counts while the post is still in that category.
	 */
	public function get_primary_category( $post )
	{
		$post = get_post( $post );
		if ( !$post ) {
			return null;
		}
		$primary = $this->get_primary_term( $post, 'category', array( self::PRIMARY_CATEGORY_META ) );
		return $primary ? apply_filters( 'mwseo_primary_category', $primary, $post ) : null;
	}

	// Same for any taxonomy (product_cat for WooCommerce products), with the Yoast and Rank Math choices.
	private function get_primary_term( $post, $taxonomy, $meta_keys = array(), $deepest = false )
	{
		if ( !is_object_in_taxonomy( $post->post_type, $taxonomy ) ) {
			return null;
		}
		$terms = get_the_terms( $post->ID, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return null;
		}
		$assigned = wp_list_pluck( $terms, 'term_id' );
		$meta_keys = array_merge( $meta_keys, array( '_yoast_wpseo_primary_' . $taxonomy, 'rank_math_primary_' . $taxonomy ) );
		foreach ( $meta_keys as $meta_key ) {
			$term_id = (int) get_post_meta( $post->ID, $meta_key, true );
			if ( $term_id && in_array( $term_id, $assigned, true ) ) {
				$term = get_term( $term_id, $taxonomy );
				if ( $term && !is_wp_error( $term ) ) {
					return $term;
				}
			}
		}
		if ( $deepest ) {
			// Yoast's fallback: a term that isn't the parent of another assigned term.
			$parents = wp_list_pluck( $terms, 'parent' );
			foreach ( $terms as $term ) {
				if ( !in_array( $term->term_id, $parents, true ) ) {
					return $term;
				}
			}
		}
		return $terms[0];
	}

	private function is_product_taxonomy( $taxonomy )
	{
		$object = get_taxonomy( $taxonomy );
		return $object && in_array( 'product', (array) $object->object_type, true );
	}

	#endregion

	#region Trail

	/**
	 * The breadcrumb trail for the current request, as a list of [ 'name', 'url' ]. Names can hold
	 * HTML (Yoast's home label can be an image): strip the tags for plain text.
	 */
	public function get_trail()
	{
		$object = get_queried_object();
		if ( is_front_page() ) {
			return apply_filters( 'mwseo_breadcrumbs', array(), null );
		}
		$trail = array();
		foreach ( $this->get_yoast_crumbs( false ) as $crumb ) {
			if ( isset( $crumb['text'] ) && is_string( $crumb['text'] ) && trim( wp_strip_all_tags( $crumb['text'] ) ) !== '' ) {
				$trail[] = array( 'name' => $crumb['text'], 'url' => isset( $crumb['url'] ) && is_string( $crumb['url'] ) ? $crumb['url'] : '' );
			}
		}
		$trail = count( $trail ) > 1 ? $trail : array();
		return apply_filters( 'mwseo_breadcrumbs', $trail, $object );
	}

	/**
	 * The crumbs in Yoast's format ([ 'url', 'text', 'id' | 'term_id' + 'taxonomy' | 'ptarchive' ]),
	 * through Yoast's own filters, so a theme customizing them (wpseo_breadcrumb_links) keeps working.
	 * On the front page, Yoast's output is the home crumb alone: only the visible breadcrumb wants it.
	 */
	private function get_yoast_crumbs( $with_front_page )
	{
		$crumbs = $this->build_crumbs();
		if ( is_front_page() && !$with_front_page ) {
			return array();
		}
		$filtered = apply_filters( 'wpseo_breadcrumb_links', $crumbs );
		if ( is_array( $filtered ) ) {
			$crumbs = $filtered;
		}
		$result = array();
		foreach ( array_values( $crumbs ) as $index => $crumb ) {
			$result[] = apply_filters( 'wpseo_breadcrumb_single_link_info', $crumb, $index, $crumbs );
		}
		return $result;
	}

	private function build_crumbs()
	{
		$yoast = $this->has_yoast_settings();
		$home_label = (string) $this->yoast( 'breadcrumbs-home', '' );
		$crumbs = array( array( 'url' => home_url( '/' ), 'text' => $home_label !== '' ? $home_label : __( 'Home', 'seo-engine' ) ) );
		if ( is_front_page() ) {
			return $crumbs;
		}
		$object = get_queried_object();
		$page_for_posts = (int) get_option( 'page_for_posts' );
		$has_blog_page = $page_for_posts && get_option( 'show_on_front' ) === 'page';

		if ( is_singular() && $object instanceof WP_Post ) {
			if ( $yoast && $object->post_type === 'post' && $has_blog_page && $this->yoast( 'breadcrumbs-display-blog-page' ) === true ) {
				$crumbs[] = $this->post_crumb( $page_for_posts );
			}
			if ( !in_array( $object->post_type, array( 'post', 'page' ), true ) && ( $archive = $this->archive_crumb( $object->post_type ) ) ) {
				$crumbs[] = $archive;
			}
			if ( is_post_type_hierarchical( $object->post_type ) ) {
				foreach ( array_reverse( get_post_ancestors( $object ) ) as $ancestor_id ) {
					$crumbs[] = $this->post_crumb( $ancestor_id );
				}
			}
			else if ( $term = $this->get_main_term( $object ) ) {
				$crumbs = array_merge( $crumbs, $this->term_crumbs( $term ) );
			}
			$crumbs[] = $this->post_crumb( $object->ID );
		}
		else if ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			if ( $yoast ) {
				$parent = $this->yoast( 'taxonomy-' . $object->taxonomy . '-ptparent' );
				if ( $parent === 'post' && $has_blog_page ) {
					$crumbs[] = $this->post_crumb( $page_for_posts );
				}
				else if ( !empty( $parent ) && (string) $parent !== '0' && ( $archive = $this->archive_crumb( $parent ) ) ) {
					$crumbs[] = $archive;
				}
			}
			else if ( $this->is_product_taxonomy( $object->taxonomy ) && ( $archive = $this->archive_crumb( 'product' ) ) ) {
				$crumbs[] = $archive;
			}
			$crumbs = array_merge( $crumbs, $this->term_crumbs( $object ) );
		}
		else if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			$archive = $this->archive_crumb( is_array( $post_type ) ? reset( $post_type ) : $post_type );
			if ( $archive ) {
				$crumbs[] = $archive;
			}
		}
		else if ( is_home() ) {
			if ( $page_for_posts ) {
				$crumbs[] = $this->post_crumb( $page_for_posts );
			}
		}
		else if ( is_search() ) {
			$prefix = (string) $this->yoast( 'breadcrumbs-searchprefix', '' );
			$crumbs[] = array(
				'text' => $prefix !== '' ? $prefix . ' ' . esc_html( get_search_query() ) : sprintf( __( 'Search: %s', 'seo-engine' ), esc_html( get_search_query() ) ),
				'url' => get_search_link(),
			);
		}
		else if ( is_404() ) {
			$label = (string) $this->yoast( 'breadcrumbs-404crumb', '' );
			$crumbs[] = array( 'text' => $label !== '' ? $label : __( 'Page not found', 'seo-engine' ), 'url' => '' );
		}
		else if ( is_archive() ) {
			$crumbs[] = array( 'text' => wp_strip_all_tags( get_the_archive_title() ), 'url' => '' );
		}
		return $crumbs;
	}

	// The taxonomy shown for a post: Yoast's "Taxonomy to show in breadcrumbs" when it was set
	// (None hides it), otherwise categories for posts and product categories for products.
	private function get_main_term( $post )
	{
		$main = $this->yoast( 'post_types-' . $post->post_type . '-maintax' );
		if ( $main !== null ) {
			if ( empty( $main ) || (string) $main === '0' || !taxonomy_exists( $main ) ) {
				return null;
			}
			$meta_keys = $main === 'category' ? array( self::PRIMARY_CATEGORY_META ) : array();
			return $this->get_primary_term( $post, $main, $meta_keys, true );
		}
		if ( $post->post_type === 'product' ) {
			return $this->get_primary_term( $post, 'product_cat' );
		}
		return $this->get_primary_category( $post );
	}

	private function post_crumb( $post_id )
	{
		$title = $this->yoast_settings ? trim( (string) get_post_meta( $post_id, '_yoast_wpseo_bctitle', true ) ) : '';
		return array(
			'url' => get_permalink( $post_id ),
			'text' => $title !== '' ? $title : wp_strip_all_tags( get_the_title( $post_id ), true ),
			'id' => (int) $post_id,
		);
	}

	/**
	 * The archive of a custom post type, like Yoast: its "bctitle-ptarchive" label, then the post
	 * type name. The WooCommerce Shop is the Shop page itself (as in Yoast): its breadcrumb title,
	 * its title and its ID, so filters matching the page keep working.
	 */
	private function archive_crumb( $post_type )
	{
		$object = get_post_type_object( $post_type );
		if ( !$object || !$object->has_archive ) {
			return null;
		}
		$url = get_post_type_archive_link( $post_type );
		if ( !$url ) {
			return null;
		}
		if ( $post_type === 'product' && function_exists( 'wc_get_page_id' ) ) {
			$shop_id = (int) wc_get_page_id( 'shop' );
			// A Shop set as the front page is Home already.
			if ( $shop_id > 0 && $shop_id === (int) get_option( 'page_on_front' ) ) {
				return null;
			}
			if ( $shop_id > 0 && get_post_status( $shop_id ) === 'publish' ) {
				return $this->post_crumb( $shop_id );
			}
		}
		$text = (string) $this->yoast( 'bctitle-ptarchive-' . $post_type, '' );
		if ( $text === '' ) {
			$text = $object->label !== '' ? $object->label : $object->name;
		}
		return array( 'url' => $url, 'text' => $text, 'ptarchive' => $post_type );
	}

	private function term_crumbs( $term )
	{
		$crumbs = array();
		$yoast_meta = $this->has_yoast_settings() ? get_option( 'wpseo_taxonomy_meta' ) : null;
		$ancestors = array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		foreach ( array_merge( $ancestors, array( $term->term_id ) ) as $term_id ) {
			$item = get_term( $term_id, $term->taxonomy );
			if ( !$item || is_wp_error( $item ) ) {
				continue;
			}
			$link = get_term_link( $item );
			$title = trim( (string) ( $yoast_meta[ $item->taxonomy ][ $item->term_id ]['wpseo_bctitle'] ?? '' ) );
			$crumbs[] = array(
				'url' => is_wp_error( $link ) ? '' : $link,
				'text' => $title !== '' ? $title : $item->name,
				'term_id' => $item->term_id,
				'taxonomy' => $item->taxonomy,
			);
		}
		return $crumbs;
	}

	#endregion

	#region Output

	// BreadcrumbList node for the schema graph (see the Schema module).
	public function get_schema_node( $id )
	{
		$trail = $this->get_trail();
		if ( empty( $trail ) ) {
			return null;
		}
		$elements = array();
		foreach ( array_values( $trail ) as $index => $item ) {
			$element = array(
				'@type' => 'ListItem',
				'position' => $index + 1,
				// get_the_title() is texturized: JSON wants "–", not "&#8211;".
				'name' => html_entity_decode( trim( wp_strip_all_tags( $item['name'] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			);
			if ( !empty( $item['url'] ) ) {
				$element['item'] = $item['url'];
			}
			$elements[] = $element;
		}
		$schema = apply_filters( 'mwseo_schema_breadcrumbs', array(
			'@type' => 'BreadcrumbList',
			'@id' => $id,
			'itemListElement' => $elements,
		) );
		unset( $schema['@context'] );
		return $schema;
	}

	public function shortcode( $atts )
	{
		$atts = shortcode_atts( array( 'separator' => '›' ), $atts, 'seo_engine_breadcrumbs' );
		$trail = $this->get_trail();
		if ( empty( $trail ) ) {
			return '';
		}
		$last = count( $trail ) - 1;
		$parts = array();
		foreach ( array_values( $trail ) as $index => $item ) {
			$name = esc_html( html_entity_decode( trim( wp_strip_all_tags( $item['name'] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( $index === $last || empty( $item['url'] ) ) {
				$parts[] = '<span class="mwseo-breadcrumbs-current" aria-current="page">' . $name . '</span>';
			}
			else {
				$parts[] = '<a href="' . esc_url( $item['url'] ) . '">' . $name . '</a>';
			}
		}
		$separator = ' <span class="mwseo-breadcrumbs-separator" aria-hidden="true">' . esc_html( $atts['separator'] ) . '</span> ';
		return '<nav class="mwseo-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'seo-engine' ) . '">' . implode( $separator, $parts ) . '</nav>';
	}

	#endregion
}
