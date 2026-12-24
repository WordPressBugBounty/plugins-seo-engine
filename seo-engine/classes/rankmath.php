<?php

/**
 * Imports what SEO Engine has an equivalent for from Rank Math: SEO of posts and terms, Organization
 * and Local SEO, social settings, archives, schema types, sitemap and redirections. What is already
 * set in SEO Engine's settings is kept, and what could not be carried over is listed in 'notes'.
 */
class Meow_MWSEO_RankMath
{
	private $core = null;
	private $titles = array();
	private $notes = array();

	public function __construct( $core )
	{
		$this->core = $core;
		$titles = get_option( 'rank-math-options-titles', array() );
		$this->titles = is_array( $titles ) ? $titles : array();
	}

	public function import()
	{
		$settings = $this->import_settings();
		$result = array(
			'posts' => $this->import_posts(),
			'terms' => $this->import_terms(),
			'settings' => $settings,
			'redirects' => $this->core->redirects_module ? (int) $this->core->redirects_module->import_from_rank_math() : 0,
		);
		$this->check_not_imported();
		$result['notes'] = $this->notes;
		return $result;
	}

	#region Posts and terms

	private function import_posts()
	{
		global $wpdb;
		$types = "'" . implode( "','", array_map( 'esc_sql', $this->core->get_post_types() ) ) . "'";
		$ids = $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			WHERE p.post_type IN ( $types ) AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND m.meta_value != ''
			AND m.meta_key IN ( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_robots',
				'rank_math_canonical_url', 'rank_math_facebook_image', 'rank_math_twitter_image', 'rank_math_primary_category', 'rank_math_rich_snippet' )
			OR p.post_type IN ( $types ) AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND m.meta_key LIKE 'rank\_math\_schema\_%'" );
		$imported = 0;
		$noindexed = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( !$post ) {
				continue;
			}
			$meta = function ( $key ) use ( $post ) { return get_post_meta( $post->ID, 'rank_math_' . $key, true ); };
			$robots = $this->robots( $meta( 'robots' ) );
			if ( in_array( 'noindex', $robots, true ) ) {
				$noindexed[] = $post->ID;
			}
			$keywords = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', (string) $meta( 'focus_keyword' ) ) ) ) ), 0, 5 );
			// The SEO texts come from Rank Math; the rest only where nothing is set here yet.
			$values = array_filter( array(
				$this->core->meta_key_seo_title => sanitize_text_field( $this->replace_vars( $meta( 'title' ), $post ) ),
				$this->core->meta_key_seo_excerpt => sanitize_textarea_field( $this->replace_vars( $meta( 'description' ), $post ) ),
				$this->core->meta_key_seo_keywords => $keywords,
			) );
			$values += array_filter( array(
				'_mwseo_canonical' => esc_url_raw( (string) $meta( 'canonical_url' ) ),
				'_mwseo_social_image' => esc_url_raw( (string) ( $meta( 'facebook_image' ) ?: $meta( 'twitter_image' ) ) ),
				'_mwseo_robots' => implode( ',', array_diff( $robots, array( 'noindex' ) ) ),
				Meow_MWSEO_Modules_Breadcrumbs::PRIMARY_CATEGORY_META => (int) $meta( 'primary_category' ),
			), function ( $value, $key ) use ( $post ) {
				return !empty( $value ) && !get_post_meta( $post->ID, $key, true );
			}, ARRAY_FILTER_USE_BOTH );
			foreach ( $values as $key => $value ) {
				update_post_meta( $post->ID, $key, wp_slash( $value ) );
			}
			$typed = $this->import_schema( $post );
			if ( $typed || !empty( $values ) || in_array( 'noindex', $robots, true ) ) {
				$imported++;
			}
		}
		if ( !empty( $noindexed ) ) {
			$this->core->set_posts_noindex( $noindexed, true );
		}
		return $imported;
	}

	// The kind of a page, with the details written in Rank Math (dates, ingredients, price...) kept as they are.
	private function import_schema( $post )
	{
		$schema = $this->core->get_schema_module();
		if ( get_post_meta( $post->ID, Meow_MWSEO_Modules_Schema::PAGE_TYPE, true ) ) {
			return false;
		}
		if ( get_post_meta( $post->ID, 'rank_math_rich_snippet', true ) === 'off' ) {
			$schema->set_page_type( $post, 'WebPage' );
			return true;
		}
		foreach ( get_post_meta( $post->ID ) as $key => $rows ) {
			$data = strpos( $key, 'rank_math_schema_' ) === 0 ? maybe_unserialize( $rows[0] ) : null;
			$type = is_array( $data ) ? $data['@type'] ?? '' : '';
			if ( !$schema->types->handles( $type ) || isset( $data['metadata']['isPrimary'] ) && !$data['metadata']['isPrimary'] ) {
				continue;
			}
			$mapping = array();
			foreach ( array_keys( $schema->types->definitions()[ $type ] ) as $path ) {
				$value = $data;
				foreach ( explode( '.', $path ) as $part ) {
					$value = is_array( $value ) ? $value[ $part ] ?? null : null;
				}
				// A list of steps, an organization or an image: the text or the address in it.
				$lines = array();
				foreach ( is_array( $value ) && wp_is_numeric_array( $value ) ? $value : array( $value ) as $item ) {
					$lines[] = is_array( $item ) ? $item['text'] ?? $item['url'] ?? $item['name'] ?? '' : $item;
				}
				$text = trim( $this->replace_vars( implode( "\n", array_filter( $lines, 'is_scalar' ) ), $post ) );
				if ( $text !== '' && strpos( $text, '%' ) === false ) {
					$mapping[ $path ] = 'text:' . $text;
				}
			}
			if ( empty( $schema->types->build( $post, $type, $mapping, '' )['missing'] ) ) {
				$schema->set_page_type( $post, $type, $mapping );
				return true;
			}
		}
		return false;
	}

	private function import_terms()
	{
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_value != '' AND meta_key IN
			( 'rank_math_title', 'rank_math_description', 'rank_math_robots', 'rank_math_facebook_image', 'rank_math_twitter_image' )" );
		$imported = 0;
		foreach ( $ids as $id ) {
			$term = get_term( (int) $id );
			if ( !$term instanceof WP_Term ) {
				continue;
			}
			$meta = function ( $key ) use ( $term ) { return get_term_meta( $term->term_id, 'rank_math_' . $key, true ); };
			$extra = array( 'term' => $term->name, 'term_title' => $term->name, 'title' => $term->name, 'term_description' => wp_strip_all_tags( $term->description ) );
			$values = array_filter( array(
				'_mwseo_title' => sanitize_text_field( $this->replace_vars( $meta( 'title' ), null, $extra ) ),
				'_mwseo_description' => sanitize_textarea_field( $this->replace_vars( $meta( 'description' ), null, $extra ) ),
				'_mwseo_robots' => implode( ',', $this->robots( $meta( 'robots' ) ) ),
				'_mwseo_social_image' => esc_url_raw( (string) ( $meta( 'facebook_image' ) ?: $meta( 'twitter_image' ) ) ),
			) );
			foreach ( $values as $key => $value ) {
				update_term_meta( $term->term_id, $key, wp_slash( $value ) );
			}
			$imported += empty( $values ) ? 0 : 1;
		}
		return $imported;
	}

	private function robots( $robots )
	{
		return array_values( array_intersect( array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), (array) $robots ) );
	}

	/**
	 * Rank Math's %variables%, in plain text. They are Yoast's with a single %, plus a few of its own
	 * and arguments: %customfield(price)%, %date(Y)%. "50% off" has none and stays as it is.
	 */
	public function replace_vars( $text, $post, $extra = array() )
	{
		$text = preg_replace_callback( '/%([a-z_]+)(?:\(([^)%]*)\))?%/i', function ( $m ) use ( $post ) {
			$name = strtolower( $m[1] );
			$argument = $m[2] ?? '';
			if ( $post instanceof WP_Post && $argument !== '' ) {
				switch ( $name ) {
					case 'customfield':
						$value = get_post_meta( $post->ID, $argument, true );
						return is_scalar( $value ) ? (string) $value : '';
					case 'customterm':
						$terms = get_the_terms( $post, $argument );
						return is_array( $terms ) ? $terms[0]->name : '';
					case 'date': return get_the_date( $argument, $post );
					case 'modified': return get_the_modified_date( $argument, $post );
				}
			}
			if ( $name === 'currenttime' && $argument !== '' ) {
				return date_i18n( $argument );
			}
			return '%%' . $name . '%%';
		}, (string) $text );
		if ( $post instanceof WP_Post ) {
			$categories = wp_list_pluck( get_the_category( $post->ID ) ?: array(), 'name' );
			$tags = wp_list_pluck( get_the_tags( $post->ID ) ?: array(), 'name' );
			$extra += array(
				'category' => $categories[0] ?? '',
				'categories' => implode( ', ', $categories ),
				'tag' => $tags[0] ?? '',
				'tags' => implode( ', ', $tags ),
				'post_author' => get_the_author_meta( 'display_name', $post->post_author ),
				'seo_title' => $post->post_title,
				'focuskw' => explode( ',', (string) get_post_meta( $post->ID, 'rank_math_focus_keyword', true ) )[0],
				'url' => get_permalink( $post ),
			);
		}
		$extra += array( 'org_name' => $this->text( 'knowledgegraph_name' ) ?: get_bloginfo( 'name' ), 'org_url' => home_url( '/' ) );
		return $this->core->yoast_replace_vars( $text, $post, $this->separator(), $extra );
	}

	private function separator()
	{
		return html_entity_decode( $this->text( 'title_separator' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ?: '-';
	}

	#endregion

	#region Settings

	private function text( $key )
	{
		return is_scalar( $this->titles[ $key ] ?? '' ) ? trim( (string) ( $this->titles[ $key ] ?? '' ) ) : '';
	}

	private function import_settings()
	{
		if ( empty( $this->titles ) ) {
			return 0;
		}
		$options = array(
			'title_separator' => $this->separator(),
			'social_networks_facebook_page' => $this->text( 'social_url_facebook' ),
			'social_networks_twitter' => ltrim( preg_replace( '#^https?://(www\.)?(x|twitter)\.com/#i', '', $this->text( 'twitter_author_names' ) ), '@' ),
			'social_networks_facebook_app_id' => $this->text( 'facebook_app_id' ),
			'social_networks_default_image' => $this->text( 'open_graph_image' ),
		);
		// A site about a person has no Organization to fill.
		if ( $this->text( 'knowledgegraph_type' ) === 'company' ) {
			$options += $this->organization();
		}
		return $this->core->fill_empty_options( $options )
			+ $this->import_archives()
			+ $this->import_schema_types()
			+ $this->import_sitemap();
	}

	private function organization()
	{
		$info = array();
		foreach ( (array) ( $this->titles['additional_info'] ?? array() ) as $row ) {
			if ( !empty( $row['type'] ) && !empty( $row['value'] ) ) {
				$info[ $row['type'] ] = $row['value'];
			}
		}
		$phones = array_values( array_filter( array_column( (array) ( $this->titles['phone_numbers'] ?? array() ), 'number' ) ) );
		if ( count( $phones ) > 1 ) {
			$this->notes[] = sprintf( __( 'Only the first of your %d phone numbers was kept.', 'seo-engine' ), count( $phones ) );
		}
		$options = array(
			'schema_org_name' => $this->text( 'knowledgegraph_name' ),
			'schema_org_logo' => $this->text( 'knowledgegraph_logo' ),
			'schema_org_description' => $this->text( 'organization_description' ),
			'schema_org_email' => $this->text( 'email' ),
			'schema_org_telephone' => $phones[0] ?? '',
			'schema_org_same_as' => $this->text( 'social_additional_profiles' ),
			'schema_org_legal_name' => $info['legalName'] ?? '',
			'schema_org_founding_date' => $info['foundingDate'] ?? '',
			'schema_org_vat_id' => $info['vatID'] ?? '',
			'schema_org_tax_id' => $info['taxID'] ?? '',
			'schema_org_employees' => $info['numberOfEmployees'] ?? '',
		);
		$address = (array) ( $this->titles['local_address'] ?? array() );
		if ( empty( $address['addressLocality'] ) ) {
			// Rank Math fills in 9 to 5 every day by default: without an address, nobody chose that.
			return $options;
		}
		$geo = array_values( array_filter( preg_split( '/[\s,]+/', $this->text( 'geo' ) ), 'is_numeric' ) );
		$hours = array();
		foreach ( (array) ( $this->titles['opening_hours'] ?? array() ) as $row ) {
			if ( !empty( $row['day'] ) && preg_match( '/^(\d{1,2}):(\d\d)\s*-\s*(\d{1,2}):(\d\d)$/', trim( $row['time'] ?? '' ), $m ) ) {
				$hours[ $row['day'] ][] = sprintf( '%02d:%s-%02d:%s', $m[1], $m[2], $m[3] % 24 === 0 && $m[3] > 0 ? 23 : $m[3], $m[3] % 24 === 0 && $m[3] > 0 ? '59' : $m[4] );
			}
		}
		return $options + array(
			'schema_local_type' => $this->text( 'local_business_type' ) ?: 'Organization',
			'schema_local_street' => $address['streetAddress'] ?? '',
			'schema_local_city' => $address['addressLocality'],
			'schema_local_region' => $address['addressRegion'] ?? '',
			'schema_local_postal_code' => $address['postalCode'] ?? '',
			'schema_local_country' => $address['addressCountry'] ?? '',
			'schema_local_geo' => count( $geo ) === 2 ? implode( ', ', $geo ) : '',
			'schema_local_price_range' => $this->text( 'price_range' ),
			'schema_local_hours' => array_map( function ( $ranges ) { return implode( ', ', $ranges ); }, $hours ),
		);
	}

	private function import_archives()
	{
		$archives = array();
		foreach ( get_post_types( array( 'public' => true, 'has_archive' => true ), 'objects' ) as $type ) {
			$title = $this->text( 'pt_' . $type->name . '_archive_title' );
			$extra = array( 'title' => $type->label, 'pt_plural' => $type->label, 'pt_single' => $type->labels->singular_name );
			$archives[ $type->name ] = array(
				// Rank Math's default says no more than ours.
				'title' => $title === '%title% %page% %sep% %sitename%' ? '' : $this->replace_vars( $title, null, $extra ),
				'description' => $this->replace_vars( $this->text( 'pt_' . $type->name . '_archive_description' ), null, $extra ),
			);
		}
		return $this->core->fill_archive_seo( $archives );
	}

	private function import_schema_types()
	{
		$types = (array) $this->core->get_option( 'schema_by_post_type', array() );
		$count = 0;
		foreach ( $this->core->get_post_types() as $post_type ) {
			// Only Rank Math's own choice of no schema differs from our defaults.
			if ( !isset( $types[ $post_type ] ) && $this->text( 'pt_' . $post_type . '_default_rich_snippet' ) === 'off' ) {
				$types[ $post_type ] = 'WebPage';
				$count++;
			}
		}
		if ( $count ) {
			$this->core->update_option( 'schema_by_post_type', $types );
		}
		return $count;
	}

	private function import_sitemap()
	{
		$sitemap = get_option( 'rank-math-options-sitemap', array() );
		if ( !is_array( $sitemap ) ) {
			return 0;
		}
		$count = 0;
		$lists = array(
			'sitemap_excluded_post_types' => array( 'pt_', $this->core->get_post_types() ),
			'sitemap_excluded_taxonomies' => array( 'tax_', get_taxonomies( array( 'public' => true ) ) ),
		);
		foreach ( $lists as $option => list( $prefix, $names ) ) {
			$excluded = (array) $this->core->get_option( $option, array() );
			$off = array_filter( $names, function ( $name ) use ( $sitemap, $prefix ) { return ( $sitemap[ $prefix . $name . '_sitemap' ] ?? '' ) === 'off'; } );
			$new = array_diff( $off, $excluded );
			if ( !empty( $new ) ) {
				$this->core->update_option( $option, array_values( array_merge( $excluded, $new ) ) );
				$count++;
			}
		}
		// Our list of excluded posts also hides them from search: not what Rank Math's does.
		if ( !empty( $sitemap['exclude_posts'] ) ) {
			$this->notes[] = __( 'Posts excluded from the sitemap only are listed again.', 'seo-engine' );
		}
		return $count;
	}

	#endregion

	// What would change on the site without the user knowing.
	private function check_not_imported()
	{
		global $wpdb;
		$hidden = array();
		foreach ( array( 'pt_' => $this->core->get_post_types(), 'tax_' => get_taxonomies( array( 'public' => true ) ) ) as $prefix => $names ) {
			foreach ( $names as $name ) {
				$robots = $this->titles[ $prefix . $name . '_robots' ] ?? array();
				if ( !in_array( $name, array( 'attachment', 'post_format' ), true ) && $this->text( $prefix . $name . '_custom_robots' ) === 'on' && in_array( 'noindex', (array) $robots, true ) ) {
					$object = $prefix === 'pt_' ? get_post_type_object( $name ) : get_taxonomy( $name );
					$hidden[] = $object->label;
				}
			}
		}
		if ( !empty( $hidden ) ) {
			$this->notes[] = sprintf( __( 'Rank Math hides these from search as a whole, and SEO Engine does not: %s.', 'seo-engine' ), implode( ', ', $hidden ) );
		}
		$homepage = $this->text( 'homepage_title' );
		if ( get_option( 'show_on_front' ) === 'posts' && ( !in_array( $homepage, array( '', '%sitename% %page% %sep% %sitedesc%' ), true ) || $this->text( 'homepage_description' ) !== '' ) ) {
			$this->notes[] = __( 'The homepage title and description: SEO Engine uses the name and tagline of the site.', 'seo-engine' );
		}
		$schemas = (int) $wpdb->get_var( "SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta}
			WHERE meta_key LIKE 'rank\\_math\\_schema\\_%' AND meta_key NOT LIKE '%Article' AND meta_key NOT LIKE '%Product'
			AND post_id NOT IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mwseo_schema_type' )" );
		if ( $schemas ) {
			$this->notes[] = sprintf( __( 'Posts with a schema made in Rank Math that we could not bring: %d. Choose their rich result in Content.', 'seo-engine' ), $schemas );
		}
	}
}
