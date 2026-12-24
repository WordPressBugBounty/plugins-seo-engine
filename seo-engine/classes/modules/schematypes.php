<?php

/**
 * Schema per post type: an Event, Recipe, Course, JobPosting or LocalBusiness whose properties come
 * from the post, its taxonomies, its custom fields (ACF or not) or a fixed text.
 *
 * A source is a string: post:title, tax:genre, meta:start_date, text:EUR, site:organization, or ''
 * for nothing. The page and the preview in the settings both go through build().
 */
class Meow_MWSEO_Modules_SchemaTypes
{
	private $core = null;

	// The @type of the nested nodes.
	const NESTED = array(
		'location' => 'Place', 'location.address' => 'PostalAddress', 'jobLocation' => 'Place', 'jobLocation.address' => 'PostalAddress',
		'address' => 'PostalAddress', 'geo' => 'GeoCoordinates', 'offers' => 'Offer', 'nutrition' => 'NutritionInformation',
		'baseSalary' => 'MonetaryAmount', 'baseSalary.value' => 'QuantitativeValue', 'applicantLocationRequirements' => 'Country',
	);

	const ENUMS = array(
		'employmentType' => array( 'FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'PER_DIEM', 'OTHER' ),
		'baseSalary.value.unitText' => array( 'HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR' ),
	);

	// Usual names of the custom fields behind each property, to pre-fill the form.
	const ALIASES = array(
		'startDate' => array( 'start_date', 'event_date', 'date_start', 'start' ),
		'endDate' => array( 'end_date', 'date_end', 'end' ),
		'location.name' => array( 'venue', 'venue_name', 'location_name', 'place' ),
		'streetAddress' => array( 'street_address', 'address', 'street' ),
		'addressLocality' => array( 'city', 'town', 'locality' ),
		'postalCode' => array( 'postal_code', 'postcode', 'zip', 'zip_code' ),
		'addressCountry' => array( 'country', 'country_code' ),
		'offers.price' => array( 'price', 'ticket_price' ),
		'offers.priceCurrency' => array( 'currency' ),
		'offers.url' => array( 'ticket_url', 'ticket_link', 'tickets_url', 'booking_url' ),
		'organizer' => array( 'organizer', 'organiser' ),
		'prepTime' => array( 'prep_time', 'preparation_time' ),
		'cookTime' => array( 'cook_time', 'cooking_time' ),
		'totalTime' => array( 'total_time' ),
		'recipeYield' => array( 'servings', 'yield', 'recipe_yield', 'portions' ),
		'recipeIngredient' => array( 'ingredients', 'ingredient', 'recipe_ingredient' ),
		'recipeInstructions' => array( 'instructions', 'steps', 'directions', 'method' ),
		'recipeCuisine' => array( 'cuisine' ),
		'recipeCategory' => array( 'course', 'recipe_category' ),
		'nutrition.calories' => array( 'calories' ),
		'provider' => array( 'provider' ),
		'validThrough' => array( 'valid_through', 'deadline', 'closing_date', 'expiry_date', 'expiration_date' ),
		'hiringOrganization' => array( 'company', 'company_name', 'employer', 'hiring_organization' ),
		'employmentType' => array( 'employment_type', 'job_type', 'contract_type' ),
		'jobLocationType' => array( 'remote', 'is_remote' ),
		'baseSalary.currency' => array( 'currency', 'salary_currency' ),
		'baseSalary.value.value' => array( 'salary' ),
		'baseSalary.value.minValue' => array( 'salary_min', 'min_salary' ),
		'baseSalary.value.maxValue' => array( 'salary_max', 'max_salary' ),
		'baseSalary.value.unitText' => array( 'salary_unit', 'salary_period' ),
		'telephone' => array( 'telephone', 'phone', 'phone_number' ),
		'priceRange' => array( 'price_range' ),
		'geo.latitude' => array( 'latitude', 'lat' ),
		'geo.longitude' => array( 'longitude', 'lng', 'lon' ),
	);

	public function __construct( $core )
	{
		$this->core = $core;
	}

	#region Definitions

	/**
	 * The properties of each type, from Google's documentation: path => [ label, kind, default source,
	 * required ]. Required is true, or the path to check when any part of a node (an address) will do.
	 */
	public function definitions()
	{
		$address = function ( $prefix, $required, $country_required = false ) {
			return array(
				$prefix . '.streetAddress' => array( __( 'Street address', 'seo-engine' ), 'text', '', $required ),
				$prefix . '.addressLocality' => array( __( 'City', 'seo-engine' ), 'text', '' ),
				$prefix . '.postalCode' => array( __( 'Postal code', 'seo-engine' ), 'text', '' ),
				$prefix . '.addressCountry' => array( __( 'Country', 'seo-engine' ), 'text', '', $country_required ),
			);
		};
		$description = array( 'description' => array( __( 'Description', 'seo-engine' ), 'text', 'post:excerpt' ) );
		$image = array( 'image' => array( __( 'Image', 'seo-engine' ), 'image', 'post:image' ) );
		return array(
			'Event' => array_merge( array(
				'name' => array( __( 'Name', 'seo-engine' ), 'text', 'post:title', true ),
				'startDate' => array( __( 'Start date', 'seo-engine' ), 'datetime', '', true ),
				'endDate' => array( __( 'End date', 'seo-engine' ), 'datetime', '' ),
				'location.name' => array( __( 'Venue', 'seo-engine' ), 'text', '' ),
			), $address( 'location.address', 'location.address' ), $description, $image, array(
				'offers.price' => array( __( 'Ticket price', 'seo-engine' ), 'number', '' ),
				'offers.priceCurrency' => array( __( 'Currency', 'seo-engine' ), 'text', '' ),
				'offers.url' => array( __( 'Ticket page', 'seo-engine' ), 'url', '' ),
				'organizer' => array( __( 'Organizer', 'seo-engine' ), 'organization', '' ),
			) ),
			'Recipe' => array_merge( array(
				'name' => array( __( 'Name', 'seo-engine' ), 'text', 'post:title', true ),
				'image' => array( __( 'Image', 'seo-engine' ), 'image', 'post:image', true ),
			), $description, array(
				'author' => array( __( 'Author', 'seo-engine' ), 'person', 'post:author' ),
				'datePublished' => array( __( 'Published', 'seo-engine' ), 'date', 'post:date' ),
				'recipeIngredient' => array( __( 'Ingredients', 'seo-engine' ), 'list', '' ),
				'recipeInstructions' => array( __( 'Instructions', 'seo-engine' ), 'steps', '' ),
				'prepTime' => array( __( 'Preparation time', 'seo-engine' ), 'duration', '' ),
				'cookTime' => array( __( 'Cooking time', 'seo-engine' ), 'duration', '' ),
				'totalTime' => array( __( 'Total time', 'seo-engine' ), 'duration', '' ),
				'recipeYield' => array( __( 'Servings', 'seo-engine' ), 'text', '' ),
				'recipeCategory' => array( __( 'Category', 'seo-engine' ), 'text', '' ),
				'recipeCuisine' => array( __( 'Cuisine', 'seo-engine' ), 'text', '' ),
				'nutrition.calories' => array( __( 'Calories', 'seo-engine' ), 'text', '' ),
			) ),
			'Course' => array(
				'name' => array( __( 'Name', 'seo-engine' ), 'text', 'post:title', true ),
				'description' => array( __( 'Description', 'seo-engine' ), 'text', 'post:excerpt', true ),
				'provider' => array( __( 'Provider', 'seo-engine' ), 'organization', 'site:organization' ),
			) + $image,
			'JobPosting' => array_merge( array(
				'title' => array( __( 'Job title', 'seo-engine' ), 'text', 'post:title', true ),
				'description' => array( __( 'Description', 'seo-engine' ), 'html', 'post:content', true ),
				'datePosted' => array( __( 'Date posted', 'seo-engine' ), 'date', 'post:date', true ),
				'hiringOrganization' => array( __( 'Company', 'seo-engine' ), 'organization', 'site:organization', true ),
				'validThrough' => array( __( 'Closing date', 'seo-engine' ), 'datetime', '' ),
				'employmentType' => array( __( 'Employment type', 'seo-engine' ), 'enum', '' ),
			), $address( 'jobLocation.address', false, true ), array(
				'jobLocationType' => array( __( 'Fully remote', 'seo-engine' ), 'remote', '' ),
				'applicantLocationRequirements.name' => array( __( 'Remote: applicants\' country', 'seo-engine' ), 'text', '' ),
				'baseSalary.value.value' => array( __( 'Salary', 'seo-engine' ), 'number', '' ),
				'baseSalary.value.minValue' => array( __( 'Salary: minimum', 'seo-engine' ), 'number', '' ),
				'baseSalary.value.maxValue' => array( __( 'Salary: maximum', 'seo-engine' ), 'number', '' ),
				'baseSalary.currency' => array( __( 'Salary: currency', 'seo-engine' ), 'text', '' ),
				'baseSalary.value.unitText' => array( __( 'Salary: per hour, month, year...', 'seo-engine' ), 'enum', '' ),
			) ),
			'LocalBusiness' => array_merge( array(
				'name' => array( __( 'Name', 'seo-engine' ), 'text', 'post:title', true ),
			), $address( 'address', 'address' ), array(
				'telephone' => array( __( 'Phone', 'seo-engine' ), 'text', '' ),
			), $description, $image, array(
				'priceRange' => array( __( 'Price range', 'seo-engine' ), 'text', '' ),
				'geo.latitude' => array( __( 'Latitude', 'seo-engine' ), 'number', '' ),
				'geo.longitude' => array( __( 'Longitude', 'seo-engine' ), 'number', '' ),
			) ),
		);
	}

	public function handles( $type )
	{
		return is_string( $type ) && array_key_exists( $type, $this->definitions() );
	}

	#endregion

	#region Node

	/**
	 * The node of a post, with what stops it from being valid: 'missing' holds the required
	 * properties without a value, 'unreadable' the values that don't fit their property.
	 */
	public function build( $post, $type, $mapping, $page_url )
	{
		$node = array( '@type' => $type, '@id' => $page_url . '#' . strtolower( $type ),
			'mainEntityOfPage' => array( '@id' => $page_url ), 'url' => $page_url );
		$unreadable = array();
		$definitions = $this->definitions()[ $type ];
		foreach ( $definitions as $path => $definition ) {
			$source = $this->source( $mapping, $path, $definition );
			$raw = $this->read( $post, $source );
			$value = $this->convert( $raw, $definition[1], $path );
			if ( $value !== null ) {
				$this->set( $node, $path, $value );
			}
			else if ( !$this->is_blank( $raw ) && $definition[1] !== 'remote' ) {
				$unreadable[ $path ] = $this->sample( $raw );
			}
		}
		// A currency or a period mapped for every post means nothing on those without an amount.
		if ( !isset( $node['offers']['price'] ) ) {
			unset( $node['offers'] );
		}
		if ( !array_intersect( array( 'value', 'minValue', 'maxValue' ), array_keys( $node['baseSalary']['value'] ?? array() ) ) ) {
			unset( $node['baseSalary'] );
		}

		$node = apply_filters( 'mwseo_schema_entity', $node, $post, $type );
		$missing = array();
		foreach ( $definitions as $path => $definition ) {
			$required = $definition[3] ?? false;
			// A fully remote job has no place of its own.
			if ( !$required || ( strpos( $path, 'jobLocation.' ) === 0 && isset( $node['jobLocationType'], $node['applicantLocationRequirements'] ) ) ) {
				continue;
			}
			if ( !$this->has( $node, $required === true ? $path : $required ) ) {
				$missing[] = $path;
			}
		}
		return array( 'node' => $node, 'missing' => $missing, 'unreadable' => $unreadable );
	}

	private function source( $mapping, $path, $definition )
	{
		return isset( $mapping[ $path ] ) && is_string( $mapping[ $path ] ) ? $mapping[ $path ] : $definition[2];
	}

	private function set( &$node, $path, $value )
	{
		$parts = explode( '.', $path );
		$last = array_pop( $parts );
		$walked = array();
		$target = &$node;
		foreach ( $parts as $part ) {
			$walked[] = $part;
			if ( !isset( $target[ $part ] ) ) {
				$target[ $part ] = array( '@type' => self::NESTED[ implode( '.', $walked ) ] );
			}
			$target = &$target[ $part ];
		}
		$target[ $last ] = $value;
	}

	private function has( $node, $path )
	{
		foreach ( explode( '.', $path ) as $part ) {
			if ( !is_array( $node ) || !isset( $node[ $part ] ) ) {
				return false;
			}
			$node = $node[ $part ];
		}
		return true;
	}

	#endregion

	#region Sources

	private function read( $post, $source )
	{
		list( $from, $key ) = array_pad( explode( ':', $source, 2 ), 2, '' );
		if ( $from === 'text' ) {
			return trim( $key );
		}
		if ( $from === 'site' ) {
			// Without our Organization on the page, a job or a course names the business itself.
			if ( !$this->core->get_option( 'schema_organization', true ) ) {
				return trim( (string) $this->core->get_option( 'schema_org_name', '' ) ) ?: get_bloginfo( 'name' );
			}
			return array( '@id' => home_url( '/' ) . '#organization' );
		}
		if ( $from === 'tax' ) {
			$terms = get_the_terms( $post, $key );
			return is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : '';
		}
		if ( $from === 'meta' ) {
			return $this->read_meta( $post, $key );
		}
		switch ( $source ) {
			case 'post:title': return get_the_title( $post );
			case 'post:excerpt': return $this->core->build_excerpt( $post );
			// Not the_content: running every plugin's filters from the head has side effects.
			case 'post:content': return wpautop( strip_shortcodes( preg_replace( '/<!--.*?-->/s', '', $post->post_content ) ) );
			case 'post:image': return (string) get_the_post_thumbnail_url( $post, 'full' );
			// In the timezone of the site: in UTC, a morning in Tokyo is still the day before.
			case 'post:date': return get_post_time( 'c', false, $post );
			case 'post:modified': return get_post_modified_time( 'c', false, $post );
			case 'post:author': return get_the_author_meta( 'display_name', $post->post_author );
		}
		return '';
	}

	private function read_meta( $post, $key )
	{
		$value = get_post_meta( $post->ID, $key, true );
		$reference = get_post_meta( $post->ID, '_' . $key, true );
		if ( $this->is_blank( $value ) || !function_exists( 'acf_get_field' ) || !is_string( $reference ) || strpos( $reference, 'field_' ) !== 0 ) {
			return $value;
		}
		$field = acf_get_field( $reference );
		switch ( $field['type'] ?? '' ) {
			case 'repeater':
				// The meta only holds the number of rows.
				return get_field( $key, $post->ID, false );
			case 'post_object':
			case 'relationship':
				return array_map( 'get_the_title', array_map( 'intval', (array) $value ) );
			case 'user':
				return array_map( function ( $id ) { return get_the_author_meta( 'display_name', (int) $id ); }, (array) $value );
			case 'taxonomy':
				return array_filter( array_map( function ( $id ) {
					$term = get_term( (int) $id );
					return $term instanceof WP_Term ? $term->name : '';
				}, (array) $value ) );
		}
		return $value;
	}

	private function is_blank( $raw )
	{
		return $raw === '' || $raw === null || $raw === false || $raw === array();
	}

	#endregion

	#region Values

	// The value in the format Google expects for this kind of property, or null.
	private function convert( $raw, $kind, $path )
	{
		if ( $this->is_blank( $raw ) || is_object( $raw ) ) {
			return null;
		}
		if ( $kind === 'organization' && is_array( $raw ) && isset( $raw['@id'] ) ) {
			return $raw;
		}
		if ( $kind === 'image' || $kind === 'url' ) {
			return $this->to_urls( $raw, $kind );
		}
		if ( $kind === 'list' || $kind === 'steps' ) {
			$items = $this->to_list( $raw );
			if ( $kind === 'steps' ) {
				$items = array_map( function ( $text ) { return array( '@type' => 'HowToStep', 'text' => $text ); }, $items );
			}
			return $items ?: null;
		}
		if ( $kind === 'html' ) {
			$allowed = array_fill_keys( array( 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'h2', 'h3', 'h4', 'h5' ), array() );
			$html = is_scalar( $raw ) ? trim( wp_kses( (string) $raw, $allowed ) ) : '';
			return $this->core->to_plain_text( $html ) !== '' ? $html : null;
		}
		$text = implode( ', ', $this->flatten( $raw ) );
		if ( $text === '' ) {
			return null;
		}
		switch ( $kind ) {
			case 'date': return $this->to_date( $text, false );
			case 'datetime': return $this->to_date( $text, true );
			case 'duration': return $this->to_duration( $text );
			case 'number': return $this->to_number( $text );
			case 'enum': return $this->to_enum( $text, self::ENUMS[ $path ] );
			case 'remote': return in_array( strtolower( $text ), array( '1', 'yes', 'true', 'on', 'remote', 'telecommute' ), true ) ? 'TELECOMMUTE' : null;
			case 'organization': return array( '@type' => 'Organization', 'name' => $text );
			case 'person': return array( '@type' => 'Person', 'name' => $text );
		}
		return $text;
	}

	// Plain texts from a value, an array of values, or rows (each one joined: "200 g" + "flour").
	private function flatten( $raw )
	{
		if ( is_array( $raw ) && isset( $raw['address'] ) && is_string( $raw['address'] ) ) {
			$raw = $raw['address']; // ACF Google Map
		}
		$texts = array();
		foreach ( (array) $raw as $item ) {
			$parts = array_filter( (array) $item, 'is_scalar' );
			$text = trim( preg_replace( '/\s+/u', ' ', $this->core->to_plain_text( implode( ' ', $parts ) ) ) );
			if ( $text !== '' ) {
				$texts[] = $text;
			}
		}
		return $texts;
	}

	// One item per row, list item, paragraph or line.
	private function to_list( $raw )
	{
		if ( is_string( $raw ) ) {
			if ( preg_match_all( '#<li[^>]*>(.*?)</li>#is', $raw, $m ) ) {
				$raw = $m[1];
			}
			else {
				$raw = preg_split( '#\R|<br\s*/?>|</p>#i', $raw );
			}
		}
		return $this->flatten( $raw );
	}

	// Attachment IDs, URLs, or the arrays ACF stores for images and links.
	private function to_urls( $raw, $kind )
	{
		if ( is_array( $raw ) && ( isset( $raw['ID'] ) || isset( $raw['url'] ) ) ) {
			$raw = $raw['ID'] ?? $raw['url'];
		}
		$urls = array();
		foreach ( (array) $raw as $item ) {
			if ( is_numeric( $item ) ) {
				$item = $kind === 'image' ? wp_get_attachment_image_url( (int) $item, 'full' ) : get_permalink( (int) $item );
			}
			$item = is_string( $item ) ? esc_url_raw( trim( $item ) ) : '';
			if ( preg_match( '#^https?://#i', $item ) ) {
				$urls[] = $item;
			}
		}
		return empty( $urls ) ? null : ( count( $urls ) === 1 || $kind === 'url' ? $urls[0] : $urls );
	}

	// ACF's Ymd, timestamps, ISO and written dates. The time is only there when the value has one.
	private function to_date( $text, $with_time )
	{
		$zone = wp_timezone();
		if ( preg_match( '/^(\d{4})(\d\d)(\d\d)$/', $text, $m ) ) {
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? "$m[1]-$m[2]-$m[3]" : null;
		}
		$has_time = true;
		if ( preg_match( '/^\d{9,10}$/', $text ) ) {
			$date = ( new DateTimeImmutable( '@' . $text ) )->setTimezone( $zone );
		}
		else if ( preg_match( '#^\d{1,2}/\d{1,2}/\d{4}$#', $text ) ) {
			// 05/06/2026 is May or June: only the site's own date format can tell.
			$date = DateTimeImmutable::createFromFormat( '!' . get_option( 'date_format' ), $text, $zone );
			$has_time = false;
		}
		else {
			if ( !preg_match( '/\d{4}/', $text ) || preg_match( '#^\d+$|^\d{1,2}/\d#', $text ) ) {
				return null;
			}
			$has_time = (bool) preg_match( '/\d:\d\d|\d\s?[ap]m\b/i', $text );
			try {
				$date = new DateTimeImmutable( $text, $zone );
			}
			catch ( Exception $e ) {
				return null;
			}
		}
		$errors = DateTimeImmutable::getLastErrors();
		if ( !$date || ( $errors && $errors['warning_count'] + $errors['error_count'] > 0 ) ) {
			return null; // February 31
		}
		return $date->format( $with_time && $has_time ? 'c' : 'Y-m-d' );
	}

	// A number alone is in minutes. Also 1:30, 1h30, 45 min, 1 hour 30 minutes, and ISO 8601.
	private function to_duration( $text )
	{
		if ( preg_match( '/^P(?=.*\d)[0-9.YMWDTHS]+$/', $text ) ) {
			return $text;
		}
		if ( !preg_match( '/^(\d+):(\d\d)$/', $text, $m ) &&
			!preg_match( '/^(?:(\d+)\s*h[a-z]*\.?)?\s*(?:(\d+)\s*(?:m[a-z]*\.?)?)?$/iu', $text, $m ) ) {
			return null;
		}
		$hours = (int) ( $m[1] ?? 0 );
		$minutes = (int) ( $m[2] ?? 0 );
		return $hours + $minutes > 0 ? 'PT' . ( $hours ? $hours . 'H' : '' ) . ( $minutes ? $minutes . 'M' : '' ) : null;
	}

	// 25, "$1,250.50", "1 250,50 €". Null for a range or a text.
	private function to_number( $text )
	{
		if ( !is_numeric( $text ) ) {
			if ( !preg_match( '/^[^\d-]*(-?\d[\d\s.,]*)[^\d]*$/u', $text, $m ) ) {
				return null;
			}
			$text = rtrim( preg_replace( '/\s+/u', '', $m[1] ), '.,' );
			// The last separator is the decimal one, unless three digits follow (1,250).
			if ( preg_match( '/^(.*)[.,](\d+)$/', $text, $m ) && strlen( $m[2] ) !== 3 ) {
				$text = preg_replace( '/[.,]/', '', $m[1] ) . '.' . $m[2];
			}
			else {
				$text = preg_replace( '/[.,]/', '', $text );
			}
		}
		return is_numeric( $text ) ? $text + 0 : null;
	}

	// "Full-time", "full_time" and "Fulltime" are FULL_TIME, "Internship" is INTERN, "yearly" is YEAR.
	private function to_enum( $text, $values )
	{
		$clean = preg_replace( '/^PER(?!DIEM)/', '', preg_replace( '/[^A-Z]/', '', strtoupper( $text ) ) );
		foreach ( $values as $value ) {
			$letters = str_replace( '_', '', $value );
			if ( $clean === $letters || ( strlen( $clean ) >= 4 && ( strpos( $clean, $letters ) === 0 || strpos( $letters, $clean ) === 0 ) ) ) {
				return $value;
			}
		}
		return null;
	}

	#endregion

	#region Settings

	private function sample( $raw )
	{
		$text = is_array( $raw ) && isset( $raw['@id'] ) ? get_bloginfo( 'name' ) : implode( ', ', $this->flatten( $raw ) );
		return wp_html_excerpt( $text, 60, '…' );
	}

	/**
	 * What a property can be read from, for the settings: the post, its taxonomies, the ACF fields of
	 * the post type and the custom fields its latest posts have, each with its value in one post.
	 */
	private function sources( $post_type, $post )
	{
		$sources = array(
			'post:title' => __( 'Title', 'seo-engine' ),
			'post:excerpt' => __( 'SEO description or excerpt', 'seo-engine' ),
			'post:content' => __( 'Content', 'seo-engine' ),
			'post:image' => __( 'Featured image', 'seo-engine' ),
			'post:date' => __( 'Published date', 'seo-engine' ),
			'post:modified' => __( 'Modified date', 'seo-engine' ),
			'post:author' => __( 'Author', 'seo-engine' ),
			'site:organization' => __( 'This site (Organization)', 'seo-engine' ),
		);
		$rows = array();
		if ( function_exists( 'acf_get_field_groups' ) ) {
			$add = function ( $fields, $key_prefix, $label_prefix ) use ( &$add, &$sources, &$rows ) {
				foreach ( (array) $fields as $field ) {
					if ( empty( $field['name'] ) ) {
						continue; // Tabs, messages
					}
					$key = $key_prefix . $field['name'];
					$label = $label_prefix . $field['label'];
					if ( $field['type'] === 'group' ) {
						$rows[] = $key;
						$add( $field['sub_fields'] ?? array(), $key . '_', $label . ' › ' );
						continue;
					}
					if ( $field['type'] === 'repeater' || $field['type'] === 'flexible_content' ) {
						$rows[] = $key;
					}
					$sources[ 'meta:' . $key ] = $label;
				}
			};
			foreach ( acf_get_field_groups( array( 'post_type' => $post_type ) ) as $group ) {
				$add( acf_get_fields( $group ), '', '' );
			}
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public ) {
				$sources[ 'tax:' . $taxonomy->name ] = $taxonomy->label;
			}
		}
		foreach ( $this->meta_keys( $post_type ) as $key ) {
			// Rows of a repeater and the value of a group are read through their field.
			$inside = in_array( $key, $rows, true );
			foreach ( $rows as $row ) {
				$inside = $inside || preg_match( '/^' . preg_quote( $row, '/' ) . '_\d+_/', $key );
			}
			if ( !$inside && !isset( $sources[ 'meta:' . $key ] ) ) {
				$sources[ 'meta:' . $key ] = $key;
			}
		}
		$list = array();
		foreach ( $sources as $value => $label ) {
			$list[] = array( 'value' => $value, 'label' => $label, 'sample' => $post ? $this->sample( $this->read( $post, $value ) ) : '' );
		}
		return $list;
	}

	// ponytail: the custom fields of the latest 50 posts, so a big site stays fast. A field only older posts have is missed.
	private function meta_keys( $post_type )
	{
		global $wpdb;
		$ids = get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'posts_per_page' => 50, 'fields' => 'ids', 'no_found_rows' => true ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT meta_key, MAX( meta_value LIKE 'field\\_%' ) AS is_reference FROM {$wpdb->postmeta}
			WHERE post_id IN ( " . implode( ',', array_map( 'intval', $ids ) ) . " ) GROUP BY meta_key" );
		$keys = array();
		foreach ( $rows as $row ) {
			// WordPress' own, ACF's references, and what SEO plugins and page builders keep for themselves.
			if ( !( $row->is_reference && $row->meta_key[0] === '_' ) && !preg_match( '/^_(edit_|wp_|thumbnail_id|encloseme|pingme|mwseo|elementor|yoast|oembed)|^rank_math/', $row->meta_key ) ) {
				$keys[] = $row->meta_key;
			}
		}
		// The hidden ones (_like_this) last.
		usort( $keys, function ( $a, $b ) { return array( $a[0] === '_', $a ) <=> array( $b[0] === '_', $b ); } );
		return $keys;
	}

	private function suggest( $type, $sources, $post )
	{
		$suggestions = array();
		$used = array();
		foreach ( $this->definitions()[ $type ] as $path => $definition ) {
			$last = substr( $path, (int) strrpos( '.' . $path, '.' ) );
			foreach ( $definition[2] === '' || $definition[1] === 'organization' ? ( self::ALIASES[ $path ] ?? self::ALIASES[ $last ] ?? array() ) : array() as $alias ) {
				foreach ( $sources as $source ) {
					if ( strpos( $source['value'], 'post:' ) === 0 || isset( $used[ $source['value'] ] ) ) {
						continue;
					}
					$names = array( substr( $source['value'], strpos( $source['value'], ':' ) + 1 ), sanitize_title( $source['label'] ) );
					if ( !preg_grep( '/(^|_)' . $alias . '$/', str_replace( '-', '_', $names ) ) ) {
						continue;
					}
					// A value that doesn't fit means the name was misleading.
					$raw = $this->read( $post, $source['value'] );
					if ( $definition[1] !== 'remote' && !$this->is_blank( $raw ) && $this->convert( $raw, $definition[1], $path ) === null ) {
						continue;
					}
					$suggestions[ $path ] = $source['value'];
					$used[ $source['value'] ] = true;
					continue 3;
				}
			}
		}
		return $suggestions;
	}

	/**
	 * Everything the settings need to map a type and show the result on a real post. Without a
	 * mapping yet, the custom fields with a usual name are matched to their property.
	 */
	public function preview( $post_type, $type, $mapping, $post_id )
	{
		$posts = get_posts( array( 'post_type' => $post_type, 'post_status' => 'publish', 'posts_per_page' => 20, 'has_password' => false ) );
		$post = $post_id ? get_post( $post_id ) : null;
		if ( !$post || $post->post_type !== $post_type ) {
			$post = $posts[0] ?? null;
		}
		$sources = $this->sources( $post_type, $post );
		if ( $mapping === null ) {
			$mapping = $post ? $this->suggest( $type, $sources, $post ) : array();
		}
		$fields = array();
		foreach ( $this->definitions()[ $type ] as $path => $definition ) {
			$fields[] = array( 'path' => $path, 'label' => $definition[0], 'required' => !empty( $definition[3] ),
				'source' => $this->source( $mapping, $path, $definition ) );
		}
		return array(
			'fields' => $fields,
			'sources' => $sources,
			'posts' => array_map( function ( $p ) { return array( 'id' => $p->ID, 'title' => get_the_title( $p ) ); }, $posts ),
			'post_id' => $post ? $post->ID : 0,
			'result' => $post ? $this->build( $post, $type, $mapping, get_permalink( $post ) ) : null,
		);
	}

	#endregion
}
