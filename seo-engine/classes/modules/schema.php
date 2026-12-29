<?php

/**
 * JSON-LD as one @graph per page, like Yoast: Organization and WebSite on every page, the page
 * itself (WebPage, CollectionPage), its main entity (Article, Product), BreadcrumbList and FAQ,
 * all linked by @id so search engines and AI tools see one business behind the whole site.
 */
class Meow_MWSEO_Modules_Schema
{
	const FAQ_ATTRIBUTE = 'mwseoFaq';

	private $core = null;
	private $schema_enabled = false;
	public $types = null;

	public function __construct( $core )
	{
		$this->core = $core;
		$this->types = new Meow_MWSEO_Modules_SchemaTypes( $core );
		$this->init();
	}

	public function init()
	{
		// Always: without the attribute registered, editing a post would drop its FAQ marks.
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		$this->schema_enabled = $this->core->get_option( 'auto_schema_enabled', true );

		if ( $this->schema_enabled ) {
			if ( !is_admin() ) {
				add_action( 'wp_head', array( $this, 'inject_schema_markup' ), 5 );
			}
			// Let the scoring system know we're generating schema
			add_filter( 'seo_engine_has_schema', array( $this, 'confirm_schema_present' ), 10, 2 );
		}
	}

	public function enqueue_editor_assets()
	{
		$file = MWSEO_PATH . '/app/faq-blocks.js';
		wp_enqueue_script( 'mwseo-faq-blocks', MWSEO_URL . 'app/faq-blocks.js',
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-blocks' ),
			// In the head: the attribute filter must exist before the editor registers the core blocks.
			file_exists( $file ) ? filemtime( $file ) : MWSEO_VERSION, false );
	}

	public function confirm_schema_present( $has_schema, $post )
	{
		if ( $post && is_object( $post ) && isset( $post->ID ) ) {
			return true;
		}
		return $has_schema;
	}

	public function inject_schema_markup()
	{
		// Step back when another SEO plugin is handling the frontend output, so we don't
		// emit a second JSON-LD block alongside theirs.
		if ( !$this->core->should_render_frontend_meta() ) {
			return;
		}
		$graph = $this->build_graph();
		if ( !$this->core->get_option( 'schema_organization', true ) ) {
			$graph = $this->without_organization( $graph );
		}
		$graph = apply_filters( 'mwseo_schema_graph', $graph );
		$graph = array_values( array_filter( (array) $graph ) );
		if ( empty( $graph ) ) {
			return;
		}
		// WooCommerce prints its own Product and BreadcrumbList in the footer: it skips the ones
		// this graph already has, so each entity is on the page once.
		$ours = array();
		foreach ( $graph as $node ) {
			$ours = array_merge( $ours, array_map( 'strtolower', is_array( $node ) ? (array) ( $node['@type'] ?? array() ) : array() ) );
		}
		// A ProductGroup (variable product) stands for WooCommerce's Product too.
		$ours = array_intersect( str_replace( 'productgroup', 'product', $ours ), array( 'product', 'breadcrumblist' ) );
		add_filter( 'woocommerce_structured_data_type_for_page', function ( $types ) use ( $ours ) {
			return array_diff( (array) $types, $ours );
		} );
		$schema = array( '@context' => 'https://schema.org', '@graph' => $graph );
		echo '<script type="application/ld+json" class="mwseo-schema">' . "\n";
		echo wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_PRETTY_PRINT );
		echo "\n" . '</script>' . "\n";
	}

	#region Graph

	private function id( $fragment )
	{
		return $this->core->get_site_home() . '#' . $fragment;
	}

	// Filters receive a node, and older callbacks may add an @context: it has no place inside @graph.
	private function filtered( $filter, $node, ...$args )
	{
		$node = apply_filters( $filter, $node, ...$args );
		if ( is_array( $node ) ) {
			unset( $node['@context'] );
		}
		return $node;
	}

	// Leaves out the Organization and what points to it (publisher, seller, about).
	private function without_organization( $value )
	{
		foreach ( $value as $key => $item ) {
			if ( !is_array( $item ) ) {
				continue;
			}
			if ( ( $item['@id'] ?? '' ) === $this->id( 'organization' ) ) {
				unset( $value[ $key ] );
				continue;
			}
			$value[ $key ] = $this->without_organization( $item );
		}
		return $value;
	}

	private function build_graph()
	{
		$graph = array();
		$graph[] = $this->filtered( 'mwseo_schema_organization', $this->organization_node() );
		$graph[] = $this->filtered( 'mwseo_schema_website', $this->website_node() );

		$page = $this->current_page();
		if ( !$page ) {
			return $graph;
		}
		$page_id = $page['url'];
		$breadcrumb = null;
		if ( $this->core->get_option( 'breadcrumb_schema', true ) && $this->core->breadcrumbs_module ) {
			$breadcrumb = $this->core->breadcrumbs_module->get_schema_node( $page['url'] . '#breadcrumb' );
		}

		$webpage = array(
			'@type' => $page['type'],
			'@id' => $page_id,
			'url' => $page['url'],
			'name' => $this->core->build_title( $page['post'] ),
			'isPartOf' => array( '@id' => $this->id( 'website' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$description = $this->core->build_excerpt( $page['post'] );
		if ( $description !== '' ) {
			$webpage['description'] = $description;
		}
		$image = $this->core->get_social_image( $page['post'], $page['term'] );
		if ( $image ) {
			$graph[] = $this->image_node( $page['url'] . '#primaryimage', $image['url'], $image['width'], $image['height'], $image['alt'] );
			$webpage['primaryImageOfPage'] = array( '@id' => $page['url'] . '#primaryimage' );
			$webpage['image'] = array( '@id' => $page['url'] . '#primaryimage' );
		}
		if ( $page['post'] ) {
			$webpage['datePublished'] = get_post_time( 'c', true, $page['post'] );
			$webpage['dateModified'] = get_post_modified_time( 'c', true, $page['post'] );
		}
		if ( is_front_page() ) {
			$webpage['about'] = array( '@id' => $this->id( 'organization' ) );
		}
		$webpage['potentialAction'] = array( array( '@type' => 'ReadAction', 'target' => array( $page['url'] ) ) );
		if ( $breadcrumb ) {
			$webpage['breadcrumb'] = array( '@id' => $breadcrumb['@id'] );
		}

		$main = null;
		if ( $page['post'] && is_singular() ) {
			$post = $page['post'];
			$questions = $this->get_faq_questions( $post );
			if ( !empty( $questions ) ) {
				$faq = $this->filtered( 'mwseo_schema_faq', array( '@type' => 'FAQPage', 'mainEntity' => $questions ), $post );
				if ( !empty( $faq['mainEntity'] ) ) {
					$webpage['@type'] = array( $webpage['@type'], 'FAQPage' );
					$webpage['mainEntity'] = $faq['mainEntity'];
				}
			}
			$type = $this->get_schema_type( $post );
			switch ( $type ) {
				case 'Product':
					$main = $this->product_node( $post, $page_id );
					// The page of one product: Yoast and Google call it an ItemPage.
					if ( $main && in_array( $main['@type'] ?? '', array( 'Product', 'ProductGroup' ), true ) && $webpage['@type'] === 'WebPage' ) {
						$webpage['@type'] = 'ItemPage';
					}
					break;
				case 'Article':
					$main = $this->article_node( $post, $page_id, $image ? $page['url'] . '#primaryimage' : null );
					break;
				default:
					// Custom fields don't have the content's password form: nothing until it is entered.
					if ( $this->types->handles( $type ) && !post_password_required( $post ) ) {
						$built = $this->types->build( $post, $type, $this->get_mapping( $post, $type ), $page_id );
						// Without its required properties, Google reports an error on the page: better none.
						$main = empty( $built['missing'] ) ? $built['node'] : null;
					}
			}
			$webpage = $this->filtered( 'mwseo_schema_webpage', $webpage, $post );
		}

		$graph[] = $webpage;
		$graph[] = $main;
		$graph[] = $breadcrumb;
		return $graph;
	}

	/**
	 * The page being shown: its URL, its type, and the post or term behind it.
	 * Search results, 404 and author or date archives get no page node.
	 */
	private function current_page()
	{
		$object = get_queried_object();
		if ( is_singular() && $object instanceof WP_Post ) {
			$canonical = get_post_meta( $object->ID, '_mwseo_canonical', true );
			return array( 'type' => 'WebPage', 'url' => !empty( $canonical ) ? $canonical : get_permalink( $object ), 'post' => $object, 'term' => null );
		}
		if ( is_front_page() ) {
			return array( 'type' => 'CollectionPage', 'url' => $this->core->get_site_home(), 'post' => null, 'term' => null );
		}
		if ( is_home() && ( $page_for_posts = (int) get_option( 'page_for_posts' ) ) ) {
			return array( 'type' => 'CollectionPage', 'url' => get_permalink( $page_for_posts ), 'post' => null, 'term' => null );
		}
		if ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			$link = get_term_link( $object );
			return is_wp_error( $link ) ? null : array( 'type' => 'CollectionPage', 'url' => $link, 'post' => null, 'term' => $object );
		}
		if ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			$link = get_post_type_archive_link( is_array( $post_type ) ? reset( $post_type ) : $post_type );
			return $link ? array( 'type' => 'CollectionPage', 'url' => $link, 'post' => null, 'term' => null ) : null;
		}
		return null;
	}

	// What one page is and where its details come from, when it differs from its post type.
	const PAGE_TYPE = '_mwseo_schema_type';
	const PAGE_MAPPING = '_mwseo_schema_mapping';

	/**
	 * Says what one page is. An empty type puts it back like the other pages of its post type.
	 * Without a mapping, the one of a post type that uses this type, or the fields with a usual name.
	 */
	public function set_page_type( $post, $type, $mapping = null )
	{
		delete_post_meta( $post->ID, self::PAGE_TYPE );
		delete_post_meta( $post->ID, self::PAGE_MAPPING );
		$handled = $this->types->handles( $type );
		if ( !$handled && !in_array( $type, array( 'Article', 'WebPage' ), true ) ) {
			return;
		}
		update_post_meta( $post->ID, self::PAGE_TYPE, $type );
		if ( !$handled ) {
			return;
		}
		if ( !is_array( $mapping ) ) {
			$same = array_search( $type, (array) $this->core->get_option( 'schema_by_post_type', array() ), true );
			$mapping = $same ? $this->core->get_option( 'schema_mappings', array() )[ $same ] ?? null : null;
		}
		$fields = $this->types->preview( $post->post_type, $type, $mapping, $post->ID )['fields'];
		update_post_meta( $post->ID, self::PAGE_MAPPING, wp_slash( array_map( 'wp_kses_post', array_column( $fields, 'source', 'path' ) ) ) );
	}

	public function get_mapping( $post, $type )
	{
		if ( get_post_meta( $post->ID, self::PAGE_TYPE, true ) === $type ) {
			return (array) ( get_post_meta( $post->ID, self::PAGE_MAPPING, true ) ?: array() );
		}
		$mappings = (array) $this->core->get_option( 'schema_mappings', array() );
		return (array) ( $mappings[ $post->post_type ] ?? array() );
	}

	// The required details that are missing, by name: Google shows nothing extra without them.
	public function get_missing( $post )
	{
		$type = $this->get_schema_type( $post );
		if ( !$this->types->handles( $type ) ) {
			return array();
		}
		$missing = $this->types->build( $post, $type, $this->get_mapping( $post, $type ), (string) get_permalink( $post ) )['missing'];
		return array_map( function ( $path ) use ( $type ) { return $this->types->definitions()[ $type ][ $path ][0]; }, $missing );
	}

	private function get_schema_type( $post )
	{
		$own = get_post_meta( $post->ID, self::PAGE_TYPE, true );
		if ( $own ) {
			return $own;
		}
		$schema_by_post_type = $this->core->get_option( 'schema_by_post_type', array(
			'post' => 'Article',
			'page' => 'WebPage',
			'product' => 'Product',
		) );
		$post_type = get_post_type( $post );
		return isset( $schema_by_post_type[ $post_type ] ) ? $schema_by_post_type[ $post_type ] : 'Article';
	}

	private function image_node( $id, $url, $width = '', $height = '', $caption = '' )
	{
		$node = array( '@type' => 'ImageObject', '@id' => $id, 'url' => $url, 'contentUrl' => $url );
		if ( $width && $height ) {
			$node['width'] = (int) $width;
			$node['height'] = (int) $height;
		}
		if ( $caption !== '' ) {
			$node['caption'] = $caption;
		}
		return $node;
	}

	#endregion

	#region Organization and WebSite

	// The logo set in Schema settings, then the theme's custom logo, then the site icon.
	private function get_logo()
	{
		$url = trim( (string) $this->core->get_option( 'schema_org_logo', '' ) );
		$attachment_id = $url !== '' ? (int) attachment_url_to_postid( $url ) : (int) get_theme_mod( 'custom_logo' );
		if ( $url === '' && $attachment_id ) {
			$url = (string) wp_get_attachment_image_url( $attachment_id, 'full' );
		}
		if ( $url === '' ) {
			$url = (string) get_site_icon_url( 512 );
			$attachment_id = (int) get_option( 'site_icon' );
		}
		if ( $url === '' ) {
			return null;
		}
		$src = $attachment_id ? wp_get_attachment_image_src( $attachment_id, 'full' ) : null;
		return array( 'url' => $url, 'width' => $src ? $src[1] : '', 'height' => $src ? $src[2] : '' );
	}

	private function organization_node()
	{
		$name = trim( (string) $this->core->get_option( 'schema_org_name', '' ) );
		$name = $name !== '' ? $name : $this->core->to_plain_text( get_bloginfo( 'name' ) );
		$node = array(
			'@type' => 'Organization',
			'@id' => $this->id( 'organization' ),
			'name' => $name,
			'url' => $this->core->get_site_home(),
		);
		$fields = array(
			'legalName' => 'schema_org_legal_name',
			'description' => 'schema_org_description',
			'email' => 'schema_org_email',
			'telephone' => 'schema_org_telephone',
			'foundingDate' => 'schema_org_founding_date',
			'vatID' => 'schema_org_vat_id',
			'taxID' => 'schema_org_tax_id',
		);
		foreach ( $fields as $property => $option ) {
			$value = trim( (string) $this->core->get_option( $option, '' ) );
			if ( $value !== '' ) {
				$node[ $property ] = $value;
			}
		}
		$logo = $this->get_logo();
		if ( $logo ) {
			$node['logo'] = $this->image_node( $this->id( 'logo' ), $logo['url'], $logo['width'], $logo['height'], $name );
			$node['image'] = array( '@id' => $this->id( 'logo' ) );
		}
		$employees = trim( (string) $this->core->get_option( 'schema_org_employees', '' ) );
		if ( $employees !== '' && is_numeric( $employees ) ) {
			$node['numberOfEmployees'] = array( '@type' => 'QuantitativeValue', 'value' => (int) $employees );
		}
		$same_as = $this->get_same_as();
		if ( !empty( $same_as ) ) {
			$node['sameAs'] = $same_as;
		}
		$policy = $this->return_policy_node();
		if ( $policy ) {
			$node['hasMerchantReturnPolicy'] = $policy;
		}
		return $this->add_local_business( $node );
	}

	// One location: the Organization also gets its business type, address, coordinates and hours.
	private function add_local_business( $node )
	{
		$get = function ( $option ) {
			return trim( (string) $this->core->get_option( 'schema_local_' . $option, '' ) );
		};
		$type = $get( 'type' );
		$address = array_filter( array(
			'streetAddress' => $get( 'street' ),
			'addressLocality' => $get( 'city' ),
			'addressRegion' => $get( 'region' ),
			'postalCode' => $get( 'postal_code' ),
			'addressCountry' => $get( 'country' ),
		), 'strlen' );
		// Google refuses a local business without an address: it stays an Organization until there is one.
		if ( !preg_match( '/^[A-Za-z]+$/', $type ) || !isset( $address['addressLocality'] ) ) {
			return $node;
		}
		$node['@type'] = $type === 'Organization' ? $type : array( 'Organization', $type );
		$node['address'] = array( '@type' => 'PostalAddress' ) + $address;
		if ( preg_match( '/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/', $get( 'geo' ), $m ) && abs( (float) $m[1] ) <= 90 && abs( (float) $m[2] ) <= 180 ) {
			$node['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => $m[1] + 0, 'longitude' => $m[2] + 0 );
		}
		if ( $get( 'price_range' ) !== '' ) {
			$node['priceRange'] = $get( 'price_range' );
		}
		$hours = $this->opening_hours();
		if ( !empty( $hours ) ) {
			$node['openingHoursSpecification'] = $hours;
		}
		return $node;
	}

	/**
	 * "latitude, longitude" of the place a Google Maps link shows, or ''. The @48.85,2.35 of a link is
	 * only the center of the map, often hundreds of meters away: the place itself is in !3d and !4d.
	 */
	public function coordinates_from_maps_link( $link )
	{
		$link = trim( (string) $link );
		// The Share button gives a short link: its redirect has the full one. No other host is ever requested.
		for ( $i = 0; $i < 3 && preg_match( '#^https?://(maps\.app\.goo\.gl|goo\.gl/maps)/[\w-]+#i', $link, $m ); $i++ ) {
			// Without the default user agent, which has the URL of the site.
			$response = wp_remote_head( $m[0], array( 'redirection' => 0, 'timeout' => 10, 'user-agent' => 'Mozilla/5.0' ) );
			$link = (string) wp_remote_retrieve_header( $response, 'location' );
		}
		$link = rawurldecode( $link );
		$number = '(-?\d{1,3}(?:\.\d+)?)';
		if ( preg_match_all( "/!3d$number!4d$number/", $link, $m, PREG_SET_ORDER ) ) {
			$m = end( $m );
		}
		// A dropped pin or a link made by hand.
		else if ( !preg_match( "#(?:/maps/(?:search|place)/|[?&](?:q|ll|query|destination)=)(?:loc:)?$number,[\s+]*$number(?=[/?&]|$)#", $link, $m ) ) {
			return '';
		}
		return abs( (float) $m[1] ) <= 90 && abs( (float) $m[2] ) <= 180 ? $m[1] . ', ' . $m[2] : '';
	}

	// The days with the same opening times are grouped. The settings screen writes them as 09:00-18:00.
	private function opening_hours()
	{
		$hours = (array) $this->core->get_option( 'schema_local_hours', array() );
		$days_by_range = array();
		foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
			$value = is_string( $hours[ $day ] ?? null ) ? $hours[ $day ] : '';
			if ( preg_match_all( '/(?<![\d:])((?:[01]\d|2[0-3]):[0-5]\d)-((?:[01]\d|2[0-3]):[0-5]\d)(?![\d:])/', $value, $ranges ) ) {
				foreach ( $ranges[0] as $range ) {
					$days_by_range[ $range ][] = $day;
				}
			}
		}
		$specifications = array();
		foreach ( $days_by_range as $range => $days ) {
			list( $opens, $closes ) = explode( '-', $range );
			$specifications[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $days, 'opens' => $opens, 'closes' => $closes );
		}
		return $specifications;
	}

	// The profiles listed in Schema settings, plus the Facebook page and X account from Social Networks.
	private function get_same_as()
	{
		$urls = preg_split( '/[\s,]+/', (string) $this->core->get_option( 'schema_org_same_as', '' ) );
		$urls[] = (string) $this->core->get_option( 'social_networks_facebook_page', '' );
		$twitter = ltrim( trim( (string) $this->core->get_option( 'social_networks_twitter', '' ) ), '@' );
		if ( $twitter !== '' ) {
			$urls[] = 'https://x.com/' . $twitter;
		}
		$same_as = array();
		foreach ( $urls as $url ) {
			$url = esc_url_raw( trim( $url ) );
			if ( $url !== '' && preg_match( '#^https?://#i', $url ) && !in_array( untrailingslashit( $url ), array_map( 'untrailingslashit', $same_as ), true ) ) {
				$same_as[] = $url;
			}
		}
		return $same_as;
	}

	/**
	 * Google reads the return policy from the Organization (or each offer). The window is a
	 * number of days, "unlimited", or "none" for no returns. Countries are ISO codes.
	 */
	private function return_policy_node()
	{
		$window = trim( (string) $this->core->get_option( 'schema_return_window', '' ) );
		$countries = array_values( array_filter( array_map( 'strtoupper', preg_split( '/[\s,]+/', (string) $this->core->get_option( 'schema_return_countries', '' ) ) ) ) );
		if ( $window === '' || empty( $countries ) ) {
			return null;
		}
		$policy = array(
			'@type' => 'MerchantReturnPolicy',
			'applicableCountry' => count( $countries ) === 1 ? $countries[0] : $countries,
		);
		if ( $window === 'none' ) {
			$policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnNotPermitted';
			return $policy;
		}
		if ( $window === 'unlimited' ) {
			$policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnUnlimitedWindow';
		}
		else {
			$policy['returnPolicyCategory'] = 'https://schema.org/MerchantReturnFiniteReturnWindow';
			$policy['merchantReturnDays'] = max( 1, (int) $window );
		}
		$policy['returnMethod'] = 'https://schema.org/ReturnByMail';
		$fees = $this->core->get_option( 'schema_return_fees', '' );
		if ( $fees === 'free' ) {
			$policy['returnFees'] = 'https://schema.org/FreeReturn';
		}
		else if ( $fees === 'customer' ) {
			$policy['returnFees'] = 'https://schema.org/ReturnFeesCustomerResponsibility';
		}
		return $policy;
	}

	private function website_node()
	{
		$node = array(
			'@type' => 'WebSite',
			'@id' => $this->id( 'website' ),
			'url' => $this->core->get_site_home(),
			'name' => $this->core->to_plain_text( get_bloginfo( 'name' ) ),
			'publisher' => array( '@id' => $this->id( 'organization' ) ),
			'potentialAction' => array(
				'@type' => 'SearchAction',
				'target' => array(
					'@type' => 'EntryPoint',
					'urlTemplate' => $this->core->get_site_home() . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$description = $this->core->to_plain_text( get_bloginfo( 'description' ) );
		if ( $description !== '' ) {
			$node['description'] = $description;
		}
		return $node;
	}

	#endregion

	#region Main entities

	private function article_node( $post, $page_id, $image_id )
	{
		$node = array(
			'@type' => 'Article',
			'@id' => $page_id . '#article',
			'isPartOf' => array( '@id' => $page_id ),
			'mainEntityOfPage' => array( '@id' => $page_id ),
			// Titles and names come ready for HTML ("l&#8217;envers", "Tom &amp; Jerry"): JSON wants the letters.
			'headline' => $this->core->to_plain_text( get_the_title( $post ) ),
			'datePublished' => get_post_time( 'c', true, $post ),
			'dateModified' => get_post_modified_time( 'c', true, $post ),
			'publisher' => array( '@id' => $this->id( 'organization' ) ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		$excerpt = $this->core->build_excerpt( $post );
		if ( $excerpt !== '' ) {
			$node['description'] = $excerpt;
		}
		$author = $this->core->to_plain_text( get_the_author_meta( 'display_name', $post->post_author ) );
		if ( !empty( $author ) ) {
			$node['author'] = array(
				'@type' => 'Person',
				'name' => $author,
				'url' => get_author_posts_url( $post->post_author ),
			);
		}
		if ( $image_id ) {
			$node['image'] = array( '@id' => $image_id );
		}
		return $this->filtered( 'mwseo_schema_article', $node, $post );
	}

	private function product_node( $post, $page_id )
	{
		if ( !function_exists( 'wc_get_product' ) || !( $product = wc_get_product( $post->ID ) ) ) {
			return $this->article_node( $post, $page_id, null );
		}
		$node = array(
			'@type' => 'Product',
			'@id' => $page_id . '#product',
			'mainEntityOfPage' => array( '@id' => $page_id ),
			'name' => $this->core->to_plain_text( $product->get_name() ),
			'url' => get_permalink( $post ),
		);
		$description = $this->core->build_excerpt( $post );
		if ( $description === '' ) {
			$description = $this->core->to_plain_text( $product->get_short_description() ?: $product->get_description() );
		}
		if ( $description !== '' ) {
			$node['description'] = $description;
		}
		$image_id = $product->get_image_id();
		if ( $image_id && ( $image_url = wp_get_attachment_url( $image_id ) ) ) {
			$node['image'] = $image_url;
		}
		$sku = $product->get_sku();
		if ( !empty( $sku ) ) {
			$node['sku'] = $sku;
		}
		$gtin = $this->product_gtin( $product );
		if ( $gtin !== '' ) {
			$node['gtin'] = $gtin;
		}
		$brands = taxonomy_exists( 'product_brand' ) ? get_the_terms( $post->ID, 'product_brand' ) : null;
		if ( !empty( $brands ) && !is_wp_error( $brands ) ) {
			$node['brand'] = array( '@type' => 'Brand', 'name' => $this->core->to_plain_text( $brands[0]->name ) );
		}

		$variants = $product->is_type( 'variable' ) ? $this->product_variants( $product, $page_id ) : array();
		if ( !empty( $variants ) ) {
			// Google's product variants: the group, then one Product per variation with its own offer.
			$node['@type'] = 'ProductGroup';
			$node['productGroupID'] = $sku ?: (string) $product->get_id();
			unset( $node['sku'], $node['gtin'] );
			if ( !empty( $variants['variesBy'] ) ) {
				$node['variesBy'] = $variants['variesBy'];
			}
			$node['hasVariant'] = $variants['hasVariant'];
		}
		else {
			$offer = $this->product_offer( $product, get_permalink( $post ) );
			if ( $offer ) {
				$node['offers'] = $offer;
			}
		}
		if ( $product->is_purchasable() && $product->is_in_stock() ) {
			$node['potentialAction'] = array( '@type' => 'BuyAction', 'target' => get_permalink( $post ) );
		}

		$average_rating = $product->get_average_rating();
		$review_count = $product->get_review_count();
		if ( $average_rating > 0 && $review_count > 0 ) {
			$node['aggregateRating'] = array(
				'@type' => 'AggregateRating',
				'ratingValue' => floatval( $average_rating ),
				'reviewCount' => intval( $review_count ),
				'bestRating' => 5,
				'worstRating' => 1,
			);
		}
		$reviews = $this->get_product_reviews( $post->ID );
		if ( !empty( $reviews ) ) {
			$node['review'] = $reviews;
		}
		$node = $this->filtered( 'mwseo_schema_product', $node, $post, $product );
		// Google reports an error on a Product without any of these ("Price on demand", and no review yet): better none.
		if ( ( $node['@type'] ?? '' ) === 'Product' && empty( $node['offers'] ) && empty( $node['review'] ) && empty( $node['aggregateRating'] ) ) {
			return null;
		}
		return $node;
	}

	// WooCommerce 9.2+ has a GTIN, UPC, EAN or ISBN field on each product and variation.
	private function product_gtin( $product )
	{
		$gtin = method_exists( $product, 'get_global_unique_id' ) ? preg_replace( '/[^0-9]/', '', (string) $product->get_global_unique_id() ) : '';
		return in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ? $gtin : '';
	}

	/**
	 * The variations of a variable product as [ 'hasVariant' => Products, 'variesBy' => URLs ],
	 * each with its own SKU, GTIN, price and availability. Empty when there is none to show, or
	 * too many to load on every page view: the product then keeps a single offer for its price range.
	 */
	private function product_variants( $product, $page_id )
	{
		$ids = $product->get_visible_children();
		if ( empty( $ids ) || count( $ids ) > (int) apply_filters( 'mwseo_schema_max_variants', 50, $product ) ) {
			return array();
		}
		$variants = array();
		$varies_by = array();
		foreach ( $ids as $id ) {
			$variation = wc_get_product( $id );
			if ( !$variation || (string) $variation->get_price() === '' ) {
				continue;
			}
			$variant = array(
				'@type' => 'Product',
				'@id' => $page_id . '#variation-' . $id,
				'name' => $this->core->to_plain_text( $variation->get_name() ),
				// A variation without its own SKU reads its parent's: every variant needs a unique one.
				'sku' => $variation->get_sku( 'edit' ) ?: (string) $id,
			);
			$gtin = $this->product_gtin( $variation );
			if ( $gtin !== '' ) {
				$variant['gtin'] = $gtin;
			}
			$image_id = $variation->get_image_id();
			if ( $image_id && ( $image_url = wp_get_attachment_url( $image_id ) ) ) {
				$variant['image'] = $image_url;
			}
			foreach ( $variation->get_attributes() as $attribute => $value ) {
				// Empty: the variation is for "Any" value of this attribute.
				if ( $value === '' || ( $text = $this->core->to_plain_text( $variation->get_attribute( $attribute ) ) ) === '' ) {
					continue;
				}
				$label = $this->core->to_plain_text( wc_attribute_label( $attribute, $product ) );
				$property = $this->variant_property( $attribute, $label );
				if ( $property ) {
					$variant[$property] = $text;
					$varies_by[$property] = 'https://schema.org/' . $property;
				}
				else {
					$variant['additionalProperty'][] = array( '@type' => 'PropertyValue', 'name' => $label, 'value' => $text );
				}
			}
			$variant['offers'] = $this->product_offer( $variation, $variation->get_permalink() );
			$variants[] = $variant;
		}
		return empty( $variants ) ? array() : array( 'hasVariant' => $variants, 'variesBy' => array_values( $varies_by ) );
	}

	/**
	 * The schema.org property (size, color, material, pattern) of a WooCommerce attribute, from its
	 * name in a few languages. Google's variesBy knows no other: the rest is an additionalProperty.
	 */
	private function variant_property( $attribute, $label )
	{
		$names = array(
			'size' => array( 'size', 'sizes', 'taille', 'tailles', 'pointure', 'grosse', 'groesse', 'talla', 'taglia' ),
			'color' => array( 'color', 'colors', 'colour', 'colours', 'couleur', 'couleurs', 'farbe', 'colore' ),
			'material' => array( 'material', 'materials', 'matiere', 'materiau', 'materiale' ),
			'pattern' => array( 'pattern', 'motif', 'muster' ),
		);
		$found = '';
		foreach ( array( preg_replace( '/^pa_/', '', $attribute ), $label ) as $name ) {
			foreach ( $names as $property => $words ) {
				if ( !$found && in_array( sanitize_title( $name ), $words, true ) ) {
					$found = $property;
				}
			}
		}
		return apply_filters( 'mwseo_schema_variant_property', $found, $attribute, $label );
	}

	// Null without a price ("Price on demand"): Google asks for one in every offer. Free is a price.
	private function product_offer( $product, $url )
	{
		$currency = get_woocommerce_currency();
		// is_in_stock() is also true for a product on backorder.
		$availability = 'OutOfStock';
		if ( $product->is_in_stock() ) {
			$availability = $product->get_stock_status() === 'onbackorder' ? 'BackOrder' : 'InStock';
		}
		$offer = array(
			'@type' => 'Offer',
			'url' => $url,
			'priceCurrency' => $currency,
			'availability' => 'https://schema.org/' . $availability,
			'seller' => array( '@id' => $this->id( 'organization' ) ),
		);
		$decimals = wc_get_price_decimals();
		if ( $product->is_type( 'variable' ) ) {
			$low = $product->get_variation_price( 'min' );
			$high = $product->get_variation_price( 'max' );
			if ( $low !== '' && $low !== $high ) {
				$offer['@type'] = 'AggregateOffer';
				$offer['lowPrice'] = wc_format_decimal( $low, $decimals );
				$offer['highPrice'] = wc_format_decimal( $high, $decimals );
				$offer['offerCount'] = count( $product->get_visible_children() );
				return $offer;
			}
		}
		$price = $product->get_price();
		if ( (string) $price === '' ) {
			return null;
		}
		$price = wc_format_decimal( $price, $decimals );
		$offer['price'] = $price;
		$spec = array(
			'@type' => 'UnitPriceSpecification',
			'price' => $price,
			'priceCurrency' => $currency,
			'valueAddedTaxIncluded' => wc_prices_include_tax(),
		);
		$offer['priceSpecification'] = $spec;
		if ( $product->is_on_sale() ) {
			if ( $sale_end = $product->get_date_on_sale_to() ) {
				$offer['priceValidUntil'] = $sale_end->date( 'Y-m-d' );
			}
			// The regular price next to the sale price, as WooCommerce's own markup has it.
			$regular = $product->is_type( 'variable' ) ? $product->get_variation_regular_price( 'min' ) : $product->get_regular_price();
			if ( (float) $regular > (float) $price ) {
				$offer['priceSpecification'] = array( $spec, array_merge( $spec, array(
					'price' => wc_format_decimal( $regular, $decimals ),
					'priceType' => 'https://schema.org/ListPrice',
				) ) );
			}
		}
		return $offer;
	}

	#endregion

	#region FAQ

	/**
	 * Questions from FAQ blocks: Yoast's and Rank Math's (which keep displaying without their
	 * plugin), and core Details or Accordion blocks marked "Use as FAQ" in the editor.
	 */
	public function get_faq_questions( $post )
	{
		$content = (string) $post->post_content;
		if ( strpos( $content, 'faq-block' ) === false && strpos( $content, '"' . self::FAQ_ATTRIBUTE . '":true' ) === false ) {
			return array();
		}
		$questions = array();
		$this->collect_faq_questions( parse_blocks( $content ), $questions, false );
		return $questions;
	}

	private function collect_faq_questions( $blocks, &$questions, $in_faq_accordion )
	{
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();
			if ( $name === 'yoast/faq-block' || $name === 'rank-math/faq-block' ) {
				foreach ( (array) ( $attrs['questions'] ?? array() ) as $item ) {
					if ( $name === 'yoast/faq-block' ) {
						$this->add_question( $questions, $item['jsonQuestion'] ?? '', $item['jsonAnswer'] ?? '' );
					}
					else if ( !isset( $item['visible'] ) || $item['visible'] ) {
						$this->add_question( $questions, $item['title'] ?? '', $item['content'] ?? '' );
					}
				}
				continue;
			}
			if ( $name === 'core/details' && !empty( $attrs[ self::FAQ_ATTRIBUTE ] ) ) {
				$summary = preg_match( '#<summary[^>]*>(.*?)</summary>#is', $block['innerHTML'] ?? '', $m ) ? $m[1] : '';
				$this->add_question( $questions, $summary, $this->render_inner( $block ) );
				continue;
			}
			if ( $name === 'core/accordion-item' && $in_faq_accordion ) {
				$title = '';
				$answer = '';
				foreach ( $block['innerBlocks'] as $inner ) {
					if ( $inner['blockName'] === 'core/accordion-heading' ) {
						$title = preg_match( '#wp-block-accordion-heading__toggle-title[^>]*>(.*?)</span>#is', $inner['innerHTML'] ?? '', $m ) ? $m[1] : '';
					}
					else if ( $inner['blockName'] === 'core/accordion-panel' ) {
						$answer = $this->render_inner( $inner );
					}
				}
				$this->add_question( $questions, $title, $answer );
				continue;
			}
			if ( !empty( $block['innerBlocks'] ) ) {
				$faq_accordion = $in_faq_accordion || ( $name === 'core/accordion' && !empty( $attrs[ self::FAQ_ATTRIBUTE ] ) );
				$this->collect_faq_questions( $block['innerBlocks'], $questions, $faq_accordion );
			}
		}
	}

	private function render_inner( $block )
	{
		$html = '';
		foreach ( $block['innerBlocks'] ?? array() as $inner ) {
			$html .= render_block( $inner );
		}
		return $html;
	}

	#region Yoast FAQ converter

	private function yoast_faq_post_ids( $limit = 0 )
	{
		global $wpdb;
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'customize_changeset' )
			AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_content LIKE %s ORDER BY ID";
		if ( $limit ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, '%' . $wpdb->esc_like( '<!-- wp:yoast/faq-block' ) . '%' ) ) );
	}

	public function count_yoast_faq_posts()
	{
		return count( $this->yoast_faq_post_ids() );
	}

	/**
	 * Rewrites Yoast FAQ blocks as core Details blocks marked "Use as FAQ": same questions and
	 * answers, still FAQPage in the schema, and editable without Yoast. Saved as a normal update,
	 * so the previous version stays in the revisions.
	 */
	public function convert_yoast_faq_posts( $limit = 20 )
	{
		$converted = 0;
		foreach ( $this->yoast_faq_post_ids( $limit ) as $post_id ) {
			$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
			$new_content = preg_replace_callback( '#<!-- wp:yoast/faq-block (\{.*?\}) -->.*?<!-- /wp:yoast/faq-block -->#s', function( $m ) {
				$attrs = json_decode( $m[1], true );
				$blocks = '';
				foreach ( (array) ( $attrs['questions'] ?? array() ) as $item ) {
					$question = trim( (string) ( $item['jsonQuestion'] ?? '' ) );
					$answer = trim( (string) ( $item['jsonAnswer'] ?? '' ) );
					if ( $question === '' ) {
						continue;
					}
					$blocks .= serialize_block( array(
						'blockName' => 'core/details',
						'attrs' => array( self::FAQ_ATTRIBUTE => true ),
						'innerBlocks' => array( array(
							'blockName' => 'core/paragraph',
							'attrs' => array(),
							'innerBlocks' => array(),
							'innerHTML' => '<p>' . $answer . '</p>',
							'innerContent' => array( '<p>' . $answer . '</p>' ),
						) ),
						'innerHTML' => '<details class="wp-block-details"><summary>' . $question . '</summary></details>',
						'innerContent' => array( '<details class="wp-block-details"><summary>' . $question . '</summary>', null, '</details>' ),
					) ) . "\n\n";
				}
				return trim( $blocks );
			}, $content );
			if ( $new_content !== null && $new_content !== $content ) {
				$result = wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => $new_content ) ), true );
				if ( !is_wp_error( $result ) ) {
					$converted++;
				}
			}
		}
		return array( 'converted' => $converted, 'remaining' => $this->count_yoast_faq_posts() );
	}

	#endregion

	// Google accepts a few tags in answers: links, lists, paragraphs and emphasis.
	private function add_question( &$questions, $question, $answer )
	{
		$question = trim( html_entity_decode( wp_strip_all_tags( (string) $question ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$allowed = array( 'a' => array( 'href' => true ), 'br' => array(), 'p' => array(), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'h2' => array(), 'h3' => array(), 'h4' => array(), 'h5' => array(), 'h6' => array(), 'div' => array() );
		$answer = trim( preg_replace( '/\s+/', ' ', wp_kses( (string) $answer, $allowed ) ) );
		if ( $question === '' || $answer === '' ) {
			return;
		}
		$questions[] = array(
			'@type' => 'Question',
			'name' => $question,
			'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $answer ),
		);
	}

	#endregion

	private function get_product_reviews( $product_id, $limit = 10 )
	{
		$reviews = array();

		$comments = get_comments( array(
			'post_id' => $product_id,
			'status' => 'approve',
			'type' => 'review',
			'number' => $limit,
			'orderby' => 'comment_date_gmt',
			'order' => 'DESC',
		) );

		if ( empty( $comments ) ) {
			return $reviews;
		}

		foreach ( $comments as $comment ) {
			$rating = get_comment_meta( $comment->comment_ID, 'rating', true );
			
			// Skip reviews without a rating
			if ( empty( $rating ) ) {
				continue;
			}

			$review = array(
				'@type' => 'Review',
				'reviewRating' => array(
					'@type' => 'Rating',
					'ratingValue' => intval( $rating ),
					'bestRating' => 5,
					'worstRating' => 1,
				),
				'author' => array(
					'@type' => 'Person',
					'name' => $this->core->to_plain_text( $comment->comment_author ),
				),
				'datePublished' => get_comment_date( 'c', $comment ),
			);

			// Add review body if available
			$review_body = $this->core->to_plain_text( $comment->comment_content );
			if ( !empty( $review_body ) ) {
				$review['reviewBody'] = $review_body;
			}

			$reviews[] = $review;
		}

		return $reviews;
	}
}
