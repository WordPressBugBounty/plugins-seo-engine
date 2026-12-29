<?php

/**
 * The visitors sent by AI chatbots (somebody clicked a link in an answer of ChatGPT), from whichever
 * counter the site uses. Not the robots that read the site: those are the AI agents of the analytics.
 *
 * Always lower than the truth: the apps of the chatbots often do not say where a visitor comes from.
 */
class Meow_MWSEO_Modules_Chatbots
{
	private $core;

	// Domains, and the bare names some counters use instead ("Perplexity", or utm_source=openai).
	const CHATBOTS = array(
		'ChatGPT' => array( 'chatgpt.com', 'chat.openai.com', 'chatgpt', 'openai' ),
		'Claude' => array( 'claude.ai', 'claude' ),
		'Perplexity' => array( 'perplexity.ai', 'perplexity' ),
		'Gemini' => array( 'gemini.google.com', 'bard.google.com', 'gemini' ),
		'Copilot' => array( 'copilot.microsoft.com', 'copilot.com', 'copilot.cloud.microsoft', 'copilot' ),
		'Meta AI' => array( 'meta.ai' ),
		'Grok' => array( 'grok.com', 'grok' ),
		'DeepSeek' => array( 'deepseek.com', 'deepseek' ),
		'Mistral' => array( 'mistral.ai' ),
		'Poe' => array( 'poe.com' ),
		'You.com' => array( 'you.com' ),
		'Duck.ai' => array( 'duck.ai' ),
		'Kimi' => array( 'kimi.com', 'kimi.ai', 'kimi.moonshot.cn' ),
		'Doubao' => array( 'doubao.com' ),
	);

	public function __construct( $core ) {
		$this->core = $core;
	}

	// The chatbot behind a source, a host or a full address. Null for anything else: "thankyou.com" is not "you.com".
	public static function name_of( $source ) {
		$source = strtolower( trim( (string) $source ) );
		if ( strpos( $source, '//' ) !== false ) {
			$source = (string) wp_parse_url( $source, PHP_URL_HOST );
		}
		$source = explode( '/', $source )[0];
		if ( $source === '' ) { return null; }
		foreach ( self::CHATBOTS as $name => $sources ) {
			foreach ( $sources as $known ) {
				$is_domain = strpos( $known, '.' ) !== false;
				if ( $source === $known || ( $is_domain && substr( $source, -strlen( $known ) - 1 ) === '.' . $known ) ) {
					return $name;
				}
			}
		}
		return null;
	}

	/**
	 * What the counter of the site knows, and the same number of days before to compare with.
	 *
	 * @return array|null { start, visits: [ { date, name, host, visits } ], pages: [ { name, host, url, post_id, title, image, visits } ] }.
	 *                    "visits" goes back to the days before "start", "pages" does not. Null when the counter cannot tell.
	 */
	public function get_report( $start_date, $end_date ) {
		$method = $this->core->get_option( 'analytics_method', 'private' );
		$key = 'mwseo_chatbots_' . md5( implode( '|', array( MWSEO_VERSION, $method, $this->core->get_option( 'google_analytics_property_id', '' ),
			$this->core->get_option( 'plausible_site_id', '' ), $this->core->get_option( 'matomo_server_url', '' ), $this->core->get_option( 'matomo_site_id', '' ), $start_date, $end_date ) ) );
		$report = get_transient( $key );
		if ( is_array( $report ) ) { return $report; }

		$length = (int) round( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1;
		$before = gmdate( 'Y-m-d', strtotime( "$start_date -$length days" ) );
		switch ( $method ) {
			case 'google':
				$found = $this->core->get_google_analytics_sources( $before, $start_date, $end_date, $this->pattern() );
				break;
			case 'plausible':
				$found = $this->core->get_plausible_analytics_sources( $before, $start_date, $end_date, array( self::class, 'name_of' ) );
				break;
			case 'matomo':
				$found = $this->core->get_matomo_analytics_sources( $before, $start_date, $end_date, $this->pattern() );
				break;
			case 'private':
				$found = $this->get_private_sources( $before, $start_date, $end_date );
				break;
			default:
				return null;
		}
		if ( !is_array( $found ) ) { return null; }

		$report = array(
			'start' => $start_date,
			'visits' => $this->add_up( $found['days'], array( 'date', 'name', 'host' ) ),
			'pages' => $this->with_posts( $this->add_up( $found['pages'], array( 'name', 'host', 'path', 'post_id' ) ) ),
		);
		// Nothing at all can be a hiccup of the counter: it is asked again next time.
		if ( !empty( $report['visits'] ) ) {
			set_transient( $key, $report, 30 * MINUTE_IN_SECONDS );
		}
		return $report;
	}

	// The totals of a report, for somebody who reads instead of clicking (MCP).
	public function get_summary( $start_date, $end_date, $limit = 20 ) {
		$report = $this->get_report( $start_date, $end_date );
		if ( !$report ) { return null; }
		$total = array( 'visits' => 0, 'visits_before' => 0 );
		$chatbots = array();
		foreach ( $report['visits'] as $row ) {
			$when = $row['date'] >= $start_date ? 'visits' : 'visits_before';
			$chatbots[ $row['name'] ] = $chatbots[ $row['name'] ] ?? array( 'name' => $row['name'], 'visits' => 0, 'visits_before' => 0 );
			$chatbots[ $row['name'] ][ $when ] += $row['visits'];
			$total[ $when ] += $row['visits'];
		}
		$pages = array();
		foreach ( $report['pages'] as $row ) {
			$page = $row['post_id'] ?: $row['url'];
			$pages[ $page ] = $pages[ $page ] ?? array( 'post_id' => $row['post_id'], 'title' => $row['title'], 'url' => $row['url'], 'visits' => 0, 'chatbots' => array() );
			$pages[ $page ]['visits'] += $row['visits'];
			$pages[ $page ]['chatbots'][ $row['name'] ] = ( $pages[ $page ]['chatbots'][ $row['name'] ] ?? 0 ) + $row['visits'];
		}
		$biggest = function( $a, $b ) { return $b['visits'] - $a['visits']; };
		usort( $chatbots, $biggest );
		usort( $pages, $biggest );
		return $total + array( 'chatbots' => $chatbots, 'pages' => array_slice( $pages, 0, $limit ) );
	}

	// The same chatbot has several sources ("perplexity" and "perplexity.ai"): one row for all, and none for what is not a chatbot.
	private function add_up( $rows, $by ) {
		$all = array();
		foreach ( $rows as $row ) {
			$row['name'] = self::name_of( $row['source'] );
			if ( !$row['name'] ) { continue; }
			$row += array( 'host' => '', 'path' => '', 'post_id' => 0 );
			$one = array_intersect_key( $row, array_flip( $by ) );
			$key = implode( '|', $one );
			$all[ $key ] = $all[ $key ] ?? $one + array( 'visits' => 0 );
			$all[ $key ]['visits'] += (int) $row['visits'];
		}
		return array_values( $all );
	}

	// The post behind each address. Only for the most visited: finding one can take a few queries.
	private function with_posts( $rows, $limit = 100 ) {
		usort( $rows, function( $a, $b ) { return $b['visits'] - $a['visits']; } );
		$pro = $this->core->pro->search_console ?? null;
		$known = array();
		$pages = array();
		foreach ( $rows as $row ) {
			$url = $row['path'] === '' ? '' : ( $row['host'] !== '' ? 'https://' . $row['host'] . $row['path'] : home_url( $row['path'] ) );
			$key = $row['post_id'] ?: $url;
			if ( !isset( $known[ $key ] ) ) {
				if ( count( $known ) >= $limit ) { continue; }
				$id = (int) $row['post_id'];
				if ( !$id && trim( $row['path'], '/' ) !== '' ) {
					$id = (int) ( $pro ? $pro->resolve_local_post_id( $url ) : ( url_to_postid( $url ) ?: url_to_postid( home_url( $row['path'] ) ) ) );
				}
				$post = $id ? get_post( $id ) : null;
				if ( !$post && $url === '' ) { continue; }
				$known[ $key ] = array(
					'post_id' => $post ? $id : 0,
					'title' => $post ? html_entity_decode( get_the_title( $post ), ENT_QUOTES ) : '',
					'image' => $post ? ( get_the_post_thumbnail_url( $post, 'thumbnail' ) ?: null ) : null,
					'url' => $url !== '' ? $url : (string) get_permalink( $post ),
				);
			}
			$pages[] = $known[ $key ] + array( 'name' => $row['name'], 'host' => $row['host'], 'visits' => $row['visits'] );
		}
		return $pages;
	}

	// Wide on purpose, for the counters that filter by themselves: name_of() has the last word.
	private function pattern() {
		return implode( '|', array_map( 'preg_quote', array_unique( array_merge( ...array_values( self::CHATBOTS ) ) ) ) );
	}

	private function get_private_sources( $before, $start_date, $end_date ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mwseo_analytics';
		$likes = array();
		foreach ( array_merge( ...array_values( self::CHATBOTS ) ) as $source ) {
			if ( strpos( $source, '.' ) !== false ) {
				$likes[] = $wpdb->prepare( 'referer LIKE %s', '%' . $wpdb->esc_like( $source ) . '%' );
			}
		}
		// Only the page they arrive on has the chatbot as referer.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE( visit_date ) AS date, referer AS source, post_id, COALESCE( session_id, user_ip ) AS visitor FROM $table
			WHERE visit_date >= %s AND visit_date <= %s AND ( " . implode( ' OR ', $likes ) . ' ) ORDER BY id',
			$before, $end_date . ' 23:59:59'
		), ARRAY_A );
		// A visit is one visitor on one day, and its page is the first one.
		$visits = array();
		foreach ( $rows as $row ) {
			$visits[ $row['date'] . '|' . self::name_of( $row['source'] ) . '|' . $row['visitor'] ] ??= $row + array( 'visits' => 1 );
		}
		$visits = array_values( $visits );
		return array( 'days' => $visits, 'pages' => array_filter( $visits, function( $row ) use ( $start_date ) { return $row['date'] >= $start_date; } ) );
	}
}
