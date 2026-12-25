<?php
class Meow_MWSEO_Admin extends MeowKit_MWSEO_Admin {

	public $core;

	public function __construct( $core ) {
		$this->core = $core;
		
		parent::__construct( MWSEO_PREFIX, MWSEO_ENTRY, MWSEO_DOMAIN, class_exists( 'MeowPro_MWSEO_Core' ) );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'app_menu' ) );
			// Move "Surgical SEO" to sit right under "All Posts" (the position arg is unreliable
			// once other plugins add their own items, so we reorder the submenu explicitly).
			add_action( 'admin_menu', array( $this, 'reorder_surgical_submenu' ), 999 );

			// Load the scripts only if they are needed by the current screen
			$page = isset( $_GET["page"] ) ? sanitize_text_field( $_GET["page"] ) : '';

			$is_seo_engine_screen = in_array( $page, [ MWSEO_PREFIX . '_settings', 'seo_engine_dashboard' ] );
			$is_meowapps_dashboard = $page === 'meowapps-main-menu';
			$is_surgical_screen = in_array( $page, [ 'mwseo_surgical_post', 'mwseo_surgical_page' ], true );
			$is_redirects_screen = $page === 'mwseo_redirects';

			if ( $is_meowapps_dashboard || $is_seo_engine_screen || $is_surgical_screen || $is_redirects_screen ) {
				add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
			}
		}

		add_action( 'wp_head', array( $this, 'seo_engine_headers' ) );
		add_filter( 'wp_robots', array( $this, 'post_robots' ) );
	}

	// Hidden-from-search posts (sitemap exclusion list or _mwseo_robots) get noindex,follow.
	// Same for terms hidden from the SEO box of their edit screen.
	function post_robots( $robots ) {
		$is_term = ( is_category() || is_tag() || is_tax() ) && get_queried_object() instanceof WP_Term;
		if ( !is_singular() && !$is_term ) return $robots;
		$id = get_queried_object_id();
		$value = (string) ( $is_term ? get_term_meta( $id, '_mwseo_robots', true ) : get_post_meta( $id, '_mwseo_robots', true ) );
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $directive ) {
			$robots[ $directive ] = true;
		}
		if ( $is_term ? $this->core->is_term_noindexed( $id ) : $this->core->is_post_noindexed( $id ) ) {
			$robots['noindex'] = true;
			// An imported nofollow stays: "nofollow, follow" would contradict itself.
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
			unset( $robots['index'], $robots['max-image-preview'] );
		}
		return $robots;
	}

	function seo_engine_headers() {
		if( !$this->core->get_option( 'social_networks', false ) ) { return; }
		// Step back when another SEO plugin is handling the frontend meta tags.
		if( !$this->core->should_render_frontend_meta() ) { return; }

		$tags = $this->build_social_tags();
		$tags = apply_filters( 'mwseo_social_tags', $tags );
		if ( empty( $tags ) ) { return; }

		echo "\n<!-- Open Graph Meta Tags Powered With Love By SEO Engine 😽 -->\n";
		foreach ( $tags as $tag ) {
			// Empty tags are worse than none: scrapers take them as "no value" and stop looking.
			if ( !isset( $tag[1] ) || $tag[1] === '' || $tag[1] === null ) { continue; }
			$attr = strpos( $tag[0], 'twitter:' ) === 0 ? 'name' : 'property';
			$is_url = in_array( $tag[0], array( 'og:url', 'og:image', 'twitter:image', 'article:publisher' ), true );
			$value = $is_url ? esc_url( $tag[1] ) : esc_attr( $tag[1] );
			echo '<meta ' . $attr . '="' . esc_attr( $tag[0] ) . '" content="' . $value . '">' . "\n";
		}
	}

	/**
	 * Open Graph + Twitter tags as [ property, value ] pairs, for the current page.
	 * Title and description are the same as the <title> and meta description (SEO values first),
	 * so a page shared on social networks reads like it does on Google.
	 */
	function build_social_tags() {
		$is_term = is_category() || is_tag() || is_tax();
		$is_singular = is_singular();
		if ( !$is_singular && !$is_term && !is_home() && !is_front_page() && !is_post_type_archive() ) {
			return array();
		}

		$post = $is_singular ? get_queried_object() : null;
		if ( $is_singular && !$post instanceof WP_Post ) { return array(); }

		$title = $this->core->build_title( $post );
		$description = trim( preg_replace( '/\s+/u', ' ', $this->core->build_excerpt( $post ) ) );
		$image = $this->core->get_social_image( $post, $is_term ? get_queried_object() : null );

		$url = '';
		if ( $is_singular ) {
			$canonical = get_post_meta( $post->ID, '_mwseo_canonical', true );
			$url = !empty( $canonical ) ? $canonical : get_permalink( $post );
		}
		else if ( $is_term ) {
			$link = get_term_link( get_queried_object() );
			$url = is_wp_error( $link ) ? '' : $link;
		}
		else if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			$url = get_post_type_archive_link( is_array( $post_type ) ? reset( $post_type ) : $post_type );
		}
		else if ( is_home() && ( $page_for_posts = (int) get_option( 'page_for_posts' ) ) ) {
			$url = get_permalink( $page_for_posts );
		}
		else {
			$url = home_url( '/' );
		}

		$type = 'website';
		if ( $is_singular && !is_front_page() ) {
			$type = $post->post_type === 'product' ? 'product' : 'article';
		}

		$site_twitter = trim( (string) $this->core->get_option( 'social_networks_twitter', '' ) );
		if ( $site_twitter !== '' && $site_twitter[0] !== '@' ) {
			$site_twitter = '@' . $site_twitter;
		}

		$tags = array(
			array( 'og:locale', get_locale() ),
			array( 'og:type', $type ),
			array( 'og:title', $title ),
			array( 'og:description', $description ),
			array( 'og:url', $url ),
			array( 'og:site_name', get_bloginfo( 'name' ) ),
		);

		if ( $type === 'article' || is_front_page() ) {
			$tags[] = array( 'article:publisher', $this->core->get_option( 'social_networks_facebook_page', '' ) );
		}
		if ( $type === 'article' ) {
			$tags[] = array( 'article:published_time', get_post_time( 'c', true, $post ) );
		}
		// Yoast printed it on products too: Facebook uses it to refresh a shared card.
		if ( $type === 'article' || $type === 'product' ) {
			$tags[] = array( 'article:modified_time', get_post_modified_time( 'c', true, $post ) );
		}
		if ( $type === 'product' && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				if ( $product->get_price() !== '' ) {
					$tags[] = array( 'product:price:amount', wc_format_decimal( $product->get_price(), wc_get_price_decimals() ) );
					$tags[] = array( 'product:price:currency', get_woocommerce_currency() );
				}
				// Facebook reads product:availability, Pinterest og:availability: each has its own words.
				$status = $product->get_stock_status();
				$availability = array(
					'instock' => array( 'in stock', 'instock' ),
					'outofstock' => array( 'out of stock', 'out of stock' ),
					'onbackorder' => array( 'available for order', 'backorder' ),
				);
				if ( isset( $availability[ $status ] ) ) {
					$tags[] = array( 'product:availability', $availability[ $status ][0] );
					$tags[] = array( 'og:availability', $availability[ $status ][1] );
				}
				$tags[] = array( 'product:condition', 'new' );
				$tags[] = array( 'product:retailer_item_id', $product->get_sku() );
			}
		}

		if ( $image ) {
			$tags[] = array( 'og:image', $image['url'] );
			$tags[] = array( 'og:image:width', $image['width'] );
			$tags[] = array( 'og:image:height', $image['height'] );
			$tags[] = array( 'og:image:alt', $image['alt'] );
			$filetype = wp_check_filetype( (string) wp_parse_url( $image['url'], PHP_URL_PATH ) );
			$tags[] = array( 'og:image:type', $filetype['type'] ? $filetype['type'] : '' );
		}

		$tags[] = array( 'twitter:card', $image ? 'summary_large_image' : 'summary' );
		$tags[] = array( 'twitter:title', $title );
		$tags[] = array( 'twitter:description', $description );
		if ( $image ) {
			$tags[] = array( 'twitter:image', $image['url'] );
			$tags[] = array( 'twitter:image:alt', $image['alt'] );
		}
		$tags[] = array( 'twitter:site', $site_twitter );

		$tags[] = array( 'fb:app_id', $this->core->get_option( 'social_networks_facebook_app_id', '' ) );

		return $tags;
	}

	function admin_enqueue_scripts() {

		// Load the scripts. Version both bundles by the newest of the two: a NekoUI-only change
		// rebuilds vendor.js alone, and versioning it by index.js kept the old one cached.
		$mtimes = array_map( function( $file ) {
			return file_exists( $file ) ? filemtime( $file ) : 0;
		}, [ MWSEO_PATH . '/app/index.js', MWSEO_PATH . '/app/vendor.js' ] );
		$cache_buster = max( $mtimes ) ?: MWSEO_VERSION;
		wp_register_script( 'seo_engine_seo-vendor', MWSEO_URL . 'app/vendor.js',
			['wp-element', 'wp-i18n'], $cache_buster
		);
		wp_register_script( 'seo_engine_seo', MWSEO_URL . 'app/index.js',
			['seo_engine_seo-vendor', 'wp-i18n'], $cache_buster
		);
		wp_set_script_translations( 'seo_engine_seo', 'seo-engine' );
		wp_enqueue_script('seo_engine_seo' );

		// The options hold API keys and tokens: whoever only manages redirects gets none of them.
		$full_access = current_user_can( 'manage_options' );
		$options = $full_access ? $this->core->sanitized_options()
			: array_filter( $this->core->get_all_options(), function( $key ) {
				return strpos( $key, 'redirects_' ) === 0;
			}, ARRAY_FILTER_USE_KEY );

		// Localize and options
		$js = [
			'api_url' => rest_url( 'seo-engine/v1' ),
			'rest_url' => rest_url(),
			'plugin_url' => MWSEO_URL,
			'prefix' => MWSEO_PREFIX,
			'domain' => MWSEO_DOMAIN,
			'is_pro' => class_exists( 'MeowPro_MWSEO_Core' ),
			'is_registered' => !!$this->is_registered(),
			// Installed vs latest version for the header line, from common/premium/renewal.php.
			'version_info' => apply_filters( 'mwseo_meowapps_version_info', null ),
			'rest_nonce' => wp_create_nonce( 'wp_rest' ),
			'fabicon_url' => get_site_icon_url(),
			'site_name' => get_bloginfo('name'),
			// What stands in for an empty logo setting, as in the schema module.
			'site_logo' => wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ) ?: get_site_icon_url( 512 ),
			'options' => $options,
			'google_analytics' => $full_access ? $this->core->get_google_analytics_state() : [],
			'google_search_console' => $full_access ? $this->core->get_google_search_console_state() : [],
			'blog_name' => trim( get_bloginfo( 'name' ) ),
			'active_seo_plugins' => [
				'yoast'      => defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Frontend' ),
				'all_in_one' => defined( 'AIOSEO_VERSION' ) || class_exists( 'All_in_One_SEO_Pack' ),
				'rank_math'  => class_exists( 'RankMath' ),
				'seopress'   => defined( 'SEOPRESS_VERSION' ),
			],
			'importable_seo_plugins' => $full_access ? $this->core->get_importable_seo_plugins() : [],
		];

		wp_localize_script( 'seo_engine_seo', 'mwseo', $js );
	}

	function is_registered() {
		return apply_filters( MWSEO_PREFIX . '_meowapps_is_registered', false, MWSEO_PREFIX );
	}

	function app_menu() {
		add_submenu_page( 'meowapps-main-menu', 'SEO Engine', 'SEO Engine', 'manage_options',
			MWSEO_PREFIX . '_settings', array( $this, 'admin_settings' ) );

		// Administrators have the Redirects tab. The others get a screen with only that.
		if ( !current_user_can( 'manage_options' ) && $this->core->get_option( 'redirects_enabled', false )
			&& $this->core->can_manage_redirects() ) {
			$label = __( 'Redirects', 'seo-engine' );
			add_menu_page( $label, $label, 'read', 'mwseo_redirects', array( $this, 'render_redirects' ), 'dashicons-randomize', 81 );
		}

		// Standalone "Surgical SEO" posts manager, shown alongside (never replacing) the
		// native post lists, only when the Content SEO module is enabled, per enabled post type.
		if ( $this->core->get_option( 'content_seo', false ) ) {
			$post_types = (array) $this->core->get_option( 'select_post_types', ['post', 'page'] );

			if ( in_array( 'post', $post_types, true ) ) {
				$label = __( 'All Posts (SEO)', 'seo-engine' );
				add_submenu_page( 'edit.php', $label, $label, 'manage_options',
					'mwseo_surgical_post', array( $this, 'render_surgical_posts' ) );
			}
			if ( in_array( 'page', $post_types, true ) ) {
				$label = __( 'All Pages (SEO)', 'seo-engine' );
				add_submenu_page( 'edit.php?post_type=page', $label, $label, 'manage_options',
					'mwseo_surgical_page', array( $this, 'render_surgical_page' ) );
			}
		}
	}

	// Reorders the Posts/Pages submenus so "Surgical SEO" appears right after "All Posts".
	function reorder_surgical_submenu() {
		global $submenu;
		$targets = [
			'edit.php'               => 'mwseo_surgical_post',
			'edit.php?post_type=page' => 'mwseo_surgical_page',
		];
		foreach ( $targets as $parent => $slug ) {
			if ( empty( $submenu[ $parent ] ) ) continue;
			$found = null;
			foreach ( $submenu[ $parent ] as $i => $item ) {
				if ( isset( $item[2] ) && $item[2] === $slug ) { $found = $i; break; }
			}
			if ( $found === null ) continue;
			$entry = $submenu[ $parent ][ $found ];
			unset( $submenu[ $parent ][ $found ] );
			$items = array_values( $submenu[ $parent ] );
			// Insert just after the first entry ("All Posts" / "All Pages").
			array_splice( $items, 1, 0, [ $entry ] );
			$submenu[ $parent ] = $items;
		}
	}

	function admin_settings() {
		wp_enqueue_media(); // To choose the logo and the default social image.
		echo '<div id="' . MWSEO_PREFIX . '-admin-settings"></div>';
	}

	function render_redirects() {
		echo '<div id="mwseo-redirects-app"></div>';
	}

	function render_surgical_posts() {
		echo '<div id="mwseo-surgical-app" data-post-type="post"></div>';
	}

	function render_surgical_page() {
		echo '<div id="mwseo-surgical-app" data-post-type="page"></div>';
	}

	
}

?>