<?php

class Meow_MWSEO_Modules_Insights
{
  private $core = null;
  private $ready = false;
  private $key = null;
  private $timeout = 120; // Timeout in seconds

  private $url = "https://pagespeedonline.googleapis.com/pagespeedonline/v5/runPagespeed";
  private $crux_url = "https://chromeuxreport.googleapis.com/v1/records:queryRecord";
  private $transient_name = 'mwseo_last_insights';

  // Constructor to initialize the class
  public function __construct( $core )
  {
    $this->core = $core;
    $this->init();
    if ( wp_doing_cron() ) {
      add_action( 'init', array( $this, 'lighten_stored' ) );
    }
  }

  // Initialize Google Insights settings
  public function init()
  {
    if ( !$this->check_api_settings() ) {
      return;
    }

    $this->ready = true;
  }

  function check_api_settings()
  {
    $this->key = $this->core->get_option( 'google_api_key', '' );

    if ( empty( $this->key ) ) {
      return false;
    }

    return true;
  }

  // $device: 'mobile' (what Google ranks a page on) or 'desktop'.
  function get_insights_for_post( $post_id, $device = 'mobile' )
  {
    if( $post_id === 'delete' ) {
      $cached = get_transient( $this->transient_name );
      if ( $cached !== false ) {
        delete_transient( $this->transient_name );
        $this->core->log( '✅ Google Insights cache cleared.' );
        return true;
      }
      $this->core->log( '⚠️ No Google Insights cache found to clear.' );
      return false;
    }
    
    $url = $post_id != 'main' ? get_permalink( $post_id ) : get_home_url();

    if ( empty( $url ) ) {
      return false;
    }

    return $this->get_insights( $url, $device, $post_id );
  }

  function get_insights( $url, $device = 'mobile', $post_id = null )
  {
    if ( !$this->ready ) {
      $this->core->log( '⚠️ Google Insights not ready.' );
      return false;
    }

    $categories = ['performance', 'accessibility', 'best-practices', 'seo'];
    $categoryQueryString = '';
    foreach ( $categories as $category ) {
        $categoryQueryString .= '&category=' . urlencode( $category );
    }

    $args = array(
      'url' => $url,
      'key' => $this->key,
      'strategy' => $device === 'desktop' ? 'desktop' : 'mobile',
      // The advice comes in the language of the person who asked. Only 'fr' or 'fr-FR', so not 'de_DE_formal'.
      'locale' => implode( '-', array_slice( explode( '_', get_user_locale() ), 0, 2 ) ),
    );

    $queryString = http_build_query( $args );
    $fullQueryString = $queryString . $categoryQueryString;

    $response = wp_remote_get( $this->url . '?' . $fullQueryString, array(
        'timeout' => $this->timeout,
        'headers' => array(
            'referer' => home_url(),
        ),
    ) );

    $pagespeed_ok = false;
    $result = null;

    if ( !is_wp_error( $response ) ) {
      $code = wp_remote_retrieve_response_code( $response );
      $result = json_decode( wp_remote_retrieve_body( $response ), true );
      // PageSpeed returned a real result (no API-level error and lighthouse data present).
      if ( $code === 200 && is_array( $result ) && empty( $result['error'] ) && isset( $result['lighthouseResult'] ) ) {
        $result['_source'] = 'pagespeed';
        $pagespeed_ok = true;
      }
    }

    if ( !$pagespeed_ok ) {
      // Fall back to CrUX (real-user Core Web Vitals). Common when the user's
      // GCP project has PageSpeed API disabled but CrUX API enabled.
      $crux = $this->get_crux_data( $url, $device );
      if ( $crux !== false ) {
        $result = $crux;
      } else if ( !is_array( $result ) ) {
        return false;
      }
    }

    $result = $this->lighten( $result );
    $result['_post'] = $post_id;
    $result['_device'] = $device === 'desktop' ? 'desktop' : 'mobile';
    // With an end date: without one, WordPress loads it on every page of the site.
    set_transient( $this->transient_name, $result, YEAR_IN_SECONDS );

    return $result;
  }

  // Google sends about a megabyte, screenshots included. Keeps the same shape, with only what is read.
  private function lighten( $result )
  {
    if ( !isset( $result['lighthouseResult'] ) ) {
      return $result;
    }
    $lighthouse = array_intersect_key( $result['lighthouseResult'], array_flip( [ 'requestedUrl', 'finalUrl', 'fetchTime', 'lighthouseVersion', 'runWarnings', 'categories', 'audits' ] ) );
    foreach ( $lighthouse['audits'] ?? [] as $id => $audit ) {
      if ( in_array( $audit['scoreDisplayMode'] ?? '', [ 'notApplicable', 'manual' ], true ) || in_array( $id, [ 'screenshot-thumbnails', 'final-screenshot', 'script-treemap-data', 'network-requests', 'main-thread-tasks' ], true ) ) {
        unset( $lighthouse['audits'][$id] );
        continue;
      }
      if ( isset( $audit['details'] ) ) {
        $lighthouse['audits'][$id]['details'] = array_intersect_key( $audit['details'], array_flip( [ 'type', 'overallSavingsMs', 'overallSavingsBytes' ] ) );
      }
    }
    // No reference to an audit that left: SEO Engine 1.1.0 and older stop on it when somebody goes back to them.
    foreach ( $lighthouse['categories'] ?? [] as $id => $category ) {
      $lighthouse['categories'][$id]['auditRefs'] = array_values( array_filter( $category['auditRefs'] ?? [], function ( $ref ) use ( $lighthouse ) {
        return isset( $lighthouse['audits'][ $ref['id'] ?? '' ] );
      } ) );
    }
    $result['lighthouseResult'] = $lighthouse;
    return $result;
  }

  // Older versions stored the whole answer, without an end date.
  function lighten_stored()
  {
    $stored = get_transient( $this->transient_name );
    if ( is_array( $stored ) && !isset( $stored['_device'] ) ) {
      $stored = $this->lighten( $stored );
      $stored['_device'] = 'desktop';
      set_transient( $this->transient_name, $stored, YEAR_IN_SECONDS );
    }
    return $stored;
  }

  private function get_crux_data( $url, $device )
  {
    $body = wp_json_encode( array(
      'url' => $url,
      'formFactor' => $device === 'desktop' ? 'DESKTOP' : 'PHONE',
    ) );

    $response = wp_remote_post( $this->crux_url . '?key=' . urlencode( $this->key ), array(
      'timeout' => $this->timeout,
      'headers' => array(
        'Content-Type' => 'application/json',
        'referer' => home_url(),
      ),
      'body' => $body,
    ) );

    if ( is_wp_error( $response ) ) {
      return false;
    }

    $code = wp_remote_retrieve_response_code( $response );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $code !== 200 || !is_array( $data ) || !empty( $data['error'] ) || empty( $data['record']['metrics'] ) ) {
      return false;
    }

    $data['_source'] = 'crux';
    return $data;
  }

  function get_last_insights()
  {
    return $this->lighten_stored();
  }

}