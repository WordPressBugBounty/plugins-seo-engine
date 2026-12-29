<?php

class Meow_MWSEO_Rest
{
	private $core = null;
	private $namespace = 'seo-engine/v1';

	public function __construct( $core, $admin ) {
		$this->core = $core;
		$is_admin = current_user_can( 'administrator' );
		add_action( 'rest_api_init', array( $this, $is_admin ? 'rest_api_init' : 'rest_api_init_limited' ) );
	}

	// Everyone but administrators: only what they were explicitly given.
	function rest_api_init_limited() {
		if ( $this->core->can_manage_redirects() ) {
			$this->register_redirects_routes();
		}
	}

	private function register_redirects_routes() {
		register_rest_route( $this->namespace, '/redirects/list', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_list' )
		) );
		register_rest_route( $this->namespace, '/redirects/save', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_save' )
		) );
		register_rest_route( $this->namespace, '/redirects/delete', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_delete' )
		) );
		register_rest_route( $this->namespace, '/redirects/bulk', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_bulk' )
		) );
		register_rest_route( $this->namespace, '/redirects/404/convert', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_404_convert' )
		) );
		register_rest_route( $this->namespace, '/redirects/404/ignore', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_404_ignore' )
		) );
		register_rest_route( $this->namespace, '/redirects/404/clear', array(
			'methods' => 'POST',
			'permission_callback' => array( $this->core, 'can_manage_redirects' ),
			'callback' => array( $this, 'rest_redirects_404_clear' )
		) );
	}

	/**
	 * STANDARDIZED API RESPONSE HELPERS
	 * Ensures consistent response structure and appropriate HTTP codes
	 */

	/**
	 * Return successful response
	 * @param mixed $data Response data
	 * @param string $message Optional success message
	 * @param int $status HTTP status code (default 200)
	 */
	private function success_response( $data = null, $message = '', $status = 200 ) {
		$response = [ 'success' => true ];
		if ( $data !== null ) {
			$response['data'] = $data;
		}
		if ( !empty( $message ) ) {
			$response['message'] = $message;
		}
		return new WP_REST_Response( $response, $status );
	}

	/**
	 * Return error response
	 * @param string $message Error message
	 * @param string $code Error code
	 * @param int $status HTTP status code (default 400)
	 * @param mixed $data Additional error data
	 */
	private function error_response( $message, $code = 'error', $status = 400, $data = null ) {
		$response = [
			'success' => false,
			'message' => $message,
			'code' => $code
		];
		if ( $data !== null ) {
			$response['data'] = $data;
		}
		return new WP_REST_Response( $response, $status );
	}

	function rest_api_init() {
		try {
			#region REST LOGS
			register_rest_route( $this->namespace, '/get_logs', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_get_logs' )
			) );
			register_rest_route( $this->namespace, '/clear_logs', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_clear_logs' )
			) );
			#endregion

			#region REST MAINTENANCE
			register_rest_route( $this->namespace, '/reset_data', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_reset_data' )
			) );
			#endregion
			
			#region REST  Robots.txt
			register_rest_route( $this->namespace, '/get_robots_txt', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_get_robots_txt' )
			) );
			register_rest_route( $this->namespace, '/update_robots_txt', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_update_robots_txt' )
			) );
			register_rest_route( $this->namespace, '/ai_generate_robots_txt', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_ai_generate_robots_txt' )
			) );
			
			#endregion

			#region REST LLMs.txt
			register_rest_route( $this->namespace, '/get_llms_txt', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_get_llms_txt' )
			) );
			register_rest_route( $this->namespace, '/update_llms_txt', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_update_llms_txt' )
			) );
			register_rest_route( $this->namespace, '/ai_generate_llms_txt', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_ai_generate_llms_txt' )
			) );
			register_rest_route( $this->namespace, '/delete_llms_txt', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_delete_llms_txt' )
			) );

			#endregion

			#region REST POSTS

			register_rest_route( $this->namespace, '/fetch_posts', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_features' ),
				'callback' => array( $this, 'rest_fetch_posts' ),
				'args' => array(
					'search' => array( 'required' => false ),
					'offset' => array( 'required' => false, 'default' => 0 ),
					'limit' => array( 'required' => false, 'default' => 10 ),
				)
			) );

			register_rest_route( $this->namespace, '/post_types', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_post_types' ),
			) );
			register_rest_route( $this->namespace, '/categories', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_categories' ),
			) );
			register_rest_route( $this->namespace, '/category_seo', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_category_seo' ),
				'args' => array(
					'category_id' => array( 'required' => true ),
				)
			) );
			register_rest_route( $this->namespace, '/category_seo', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_update_category_seo' ),
			) );
			register_rest_route( $this->namespace, '/ai_generate_category_seo', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_generate_category_seo' ),
			) );
			register_rest_route( $this->namespace, '/posts', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_posts' ),
			) );
			register_rest_route( $this->namespace, '/scored_posts', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_scored_posts' ),
			) );
			register_rest_route( $this->namespace, '/update_post', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_update_post' )
			) );
			register_rest_route( $this->namespace, '/aggregate_issues', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_aggregate_issues' )
			) );
			register_rest_route( $this->namespace, '/issue_posts', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_issue_posts' )
			) );
			register_rest_route( $this->namespace, '/bulk_robots', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_bulk_robots' )
			) );
			register_rest_route( $this->namespace, '/post_action', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_post_action' )
			) );
			register_rest_route( $this->namespace, '/ignore_seo_issue', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ignore_seo_issue' )
			) );
			register_rest_route( $this->namespace, '/reset_ignored_issues', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_reset_ignored_issues' )
			) );
			register_rest_route( $this->namespace, '/one_or_last_post', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_one_or_last_post' )
			) );

			register_rest_route( $this->namespace, '/get_ai_keywords', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_ai_keywords' )
			) );
			
			register_rest_route( $this->namespace, '/get_score_factors', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_score_factors' )
			) );

			register_rest_route( $this->namespace, '/get_post_statuses', array(
				'methods' => 'POST',
				'args' => array(
					'type' => array( 'required' => true ),
				),
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_post_statuses' )
			) );

			#endregion

			#region REST SETTINGS
			register_rest_route( $this->namespace, '/settings/update', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_settings_update' )
			) );
			register_rest_route( $this->namespace, '/settings/list', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_settings_list' ),
			) );
			register_rest_route( $this->namespace, '/settings/reset', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_settings_reset' ),
			) );

			
			register_rest_route( $this->namespace, '/update_skip_option', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_update_skip_option' )
			) );
			
			register_rest_route( $this->namespace, '/import_data', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_import_data' )
			) );

			register_rest_route( $this->namespace, '/clear_ai_cache', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_clear_ai_cache' )
			) );

			#endregion

			#region REST Performance Insights
			register_rest_route( $this->namespace, '/get_insights', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_insights' )
			) );

			register_rest_route( $this->namespace, '/get_last_insights', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_last_insights' )
			) );

			#endregion

			#region REST WooCommerce

			register_rest_route( $this->namespace, '/generate_fields', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_generate_fields' )
			) );

			register_rest_route( $this->namespace, '/apply_woo_fields', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_apply_woo_fields' )
			) );

			// SEO
			register_rest_route( $this->namespace, '/start_analysis', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_start_analysis' )
			) );
			register_rest_route( $this->namespace, '/analysis/baseline', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_analysis_baseline' )
			) );
			register_rest_route( $this->namespace, '/analysis/ai-step', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_analysis_ai_step' )
			) );
			// NEW UNIFIED ANALYSIS API
			register_rest_route( $this->namespace, '/analysis/init', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_analysis_init' )
			) );
			register_rest_route( $this->namespace, '/analysis/tech-step', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_analysis_tech_step' )
			) );
			register_rest_route( $this->namespace, '/get_all_ids', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_all_ids' )
			) );
			
			#endregion

			#region REST AI Engine
			register_rest_route( $this->namespace, '/ai_suggestion', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_suggest' )
			) );
			register_rest_route( $this->namespace, '/write_for_google', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_write_for_google' )
			) );
			register_rest_route( $this->namespace, '/changes', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_changes' )
			) );
			register_rest_route( $this->namespace, '/changes/result', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_changes_result' )
			) );
			register_rest_route( $this->namespace, '/magic_fix_generate', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_generate' )
			) );
			register_rest_route( $this->namespace, '/magic_fix_apply', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_apply' )
			) );

			// Internal Links Magic Fix - Multi-step endpoints
			register_rest_route( $this->namespace, '/magic_fix_internal_links_step1', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_internal_links_step1' )
			) );
			register_rest_route( $this->namespace, '/magic_fix_internal_links_step2', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_internal_links_step2' )
			) );
			register_rest_route( $this->namespace, '/magic_fix_internal_links_step3', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_internal_links_step3' )
			) );
			register_rest_route( $this->namespace, '/magic_fix_internal_links_step4', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_magic_fix_internal_links_step4' )
			) );
			register_rest_route( $this->namespace, '/ai_improvement_plan', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_improvement_plan' )
			) );

			register_rest_route( $this->namespace, '/generate_daily_insight', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_generate_daily_insight' )
			) );

			register_rest_route( $this->namespace, '/get_daily_insight', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_daily_insight' )
			) );

			#region REST Languages
			register_rest_route( $this->namespace, '/ai_environments', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => function() { return $this->success_response( $this->core->get_ai_environments() ); }
			) );
			register_rest_route( $this->namespace, '/get_languages', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_languages' )
			) );

			#endregion

			#region REST Analytics
			register_rest_route( $this->namespace, '/analytics/data', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_analytics_data' )
			) );
			register_rest_route( $this->namespace, '/analytics/posts_visitor_series', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_posts_visitor_series' )
			) );
			register_rest_route( $this->namespace, '/analytics/summary', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_analytics_summary' )
			) );
			register_rest_route( $this->namespace, '/analytics/chatbots', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_chatbot_visits' )
			) );
			register_rest_route( $this->namespace, '/analytics/realtime', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_analytics_realtime' )
			) );
			register_rest_route( $this->namespace, '/analytics/top_posts', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_top_posts' )
			) );
			register_rest_route( $this->namespace, '/analytics/ai_agents_summary', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_ai_agents_summary' )
			) );
			register_rest_route( $this->namespace, '/analytics/ai_agent_details', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_ai_agent_details' )
			) );

			register_rest_route( $this->namespace, '/analytics/ai_agents_by_post', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_ai_agents_by_post' )
			) );

			#endregion

			#region REST Google Analytics
			
			register_rest_route( $this->namespace, '/google-analytics/check_auth', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_check_google_analytics_authenticated' )
			) );

			register_rest_route( $this->namespace, '/google-analytics/get_auth', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_google_analytics_auth' )
			) );
			register_rest_route( $this->namespace, '/google-analytics/unlink', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_unlink_google_analytics' )
			) );
			register_rest_route( $this->namespace, '/google-analytics/data', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_google_analytics_data' )
			) );
			register_rest_route( $this->namespace, '/google-analytics/summary', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_google_analytics_summary' )
			) );
			register_rest_route( $this->namespace, '/google-analytics/top_posts', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_google_analytics_top_posts' )
			) );
			register_rest_route( $this->namespace, '/google-analytics/realtime', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_google_analytics_realtime' )
			) );

			#endregion

			#region REST Google Search Console

			register_rest_route( $this->namespace, '/google-search-console/check_auth', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_check_gsc_authenticated' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/get_auth', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_auth' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/unlink', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_unlink_gsc' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/list_properties', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_list_gsc_properties' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/set_property', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_set_gsc_property' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/toggle_tracked', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_toggle_gsc_tracked' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/timeseries', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_timeseries' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/movers', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_movers' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/summary', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_summary' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/quick_wins', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_quick_wins' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/ai_performance', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_ai_performance' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/top_pages', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_top_pages' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/top_queries', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_top_queries' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/post_metrics_map', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_post_metrics_map' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/post_pulse', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_post_pulse' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/breakdown', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_breakdown' )
			) );
			register_rest_route( $this->namespace, '/google-search-console/pages_with_issues', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_get_gsc_pages_with_issues' )
			) );

			#endregion

			#region REST Sitemap
			register_rest_route( $this->namespace, '/sitemap/generate', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_sitemap_generate' )
			) );

			#endregion

			#region REST Schema
			register_rest_route( $this->namespace, '/schema/yoast_faq', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_schema_yoast_faq_count' )
			) );
			register_rest_route( $this->namespace, '/schema/yoast_faq/convert', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_schema_yoast_faq_convert' )
			) );
			register_rest_route( $this->namespace, '/schema/maps_link', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_schema_maps_link' )
			) );
			register_rest_route( $this->namespace, '/schema/preview', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_schema_preview' )
			) );
			#endregion

			#region REST Redirects + 404
			$this->register_redirects_routes();
			#endregion

			#region REST AI Visibility
			register_rest_route( $this->namespace, '/ai_visibility/config', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_config' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/surfaces', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_save_surfaces' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/brands', array(
				'methods' => 'GET',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_brands' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/brand/save', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_save_brand' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/brand/delete', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_delete_brand' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/brand/detail', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_brand_detail' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/generate_queries', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_generate_queries' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/scan/plan', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_scan_plan' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/scan/one', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_scan_one' )
			) );
			register_rest_route( $this->namespace, '/ai_visibility/scan/finalize', array(
				'methods' => 'POST',
				'permission_callback' => array( $this->core, 'can_access_settings' ),
				'callback' => array( $this, 'rest_ai_visibility_scan_finalize' )
			) );
			#endregion

		}
		catch (Exception $e) {
			var_dump($e);
		}
	}

	#region General
	function get_param( $request, $key, $default = null ) {
		$params = $request->get_json_params();
		return ( array_key_exists( $key, $params ) ) ? $params[$key] : $default;
	}
	#endregion

	#region Logs
	function rest_get_logs() {
		$logs = $this->core->get_logs();
		return new WP_REST_Response( [ 'success' => true, 'data' => $logs ], 200 );
	}

	function rest_clear_logs() {
		$this->core->clear_logs();
		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	#endregion

	#region Update Options

	function rest_settings_list() {

		return new WP_REST_Response( [
			'success' => true,
			// Includes the dynamic lists (terms, archive post types) the UI needs.
			'options' => $this->core->sanitized_options()
		], 200 );
	}

	function rest_settings_update( $request ) {
		try {
			$params = $request->get_json_params();
			// The settings screen sends only what changed ('changes'): posting every option at once
			// (300 KB and more) was refused by some hosts with a bare 400 Bad Request.
			if ( isset( $params['changes'] ) && is_array( $params['changes'] ) ) {
				$options = $this->core->patch_options( $params['changes'] );
				$success = !!$options;
				// A static custom sitemap only changes when rebuilt, so apply the change right away.
				if ( $success && preg_grep( '/^(sitemap|disable_wp_sitemap)/', array_keys( $params['changes'] ) ) ) {
					$this->core->generate_sitemap();
				}
				return new WP_REST_Response([ 'success' => $success, 'message' => $success ? 'OK' : __( 'Could not update options.', 'seo-engine' ), 'options' => $options ], 200 );
			}
			$value = $params['options'] ?? null;
			// An empty payload (e.g. an old {} settings export) would otherwise wipe every option.
			if ( !is_array( $value ) || empty( $value ) ) {
				return new WP_REST_Response([ 'success' => false, 'message' => __( 'No settings were provided.', 'seo-engine' ) ], 400 );
			}
			$options = $this->core->update_options( $value );
			$success = !!$options;
			$message = __( $success ? 'OK' : "Could not update options.", 'seo-engine' );
			return new WP_REST_Response([ 'success' => $success, 'message' => $message, 'options' => $options ], 200 );
		}
		catch ( Exception $e ) {
			$message = apply_filters( 'mwai_ai_exception', $e->getMessage() );
			return new WP_REST_Response([ 'success' => false, 'message' => $message ], 500 );
		}
	}

	function rest_settings_reset() {
		try {
			$options = $this->core->reset_options();
			$success = !!$options;
			$message = __( $success ? 'OK' : "Could not reset options.", 'seo-engine' );
			return new WP_REST_Response([ 'success' => $success, 'message' => $message, 'options' => $options ], 200 );
		}
		catch ( Exception $e ) {
			$message = apply_filters( 'mwai_ai_exception', $e->getMessage() );
			return new WP_REST_Response([ 'success' => false, 'message' => $message ], 500 );
		}
	}

	#endregion

	#region Posts
	function rest_post_types() {
		$data = $this->core->make_post_type_list( $this->core->get_post_types() );
		return new WP_REST_Response( [
			'success' => true,
			'data' => $data,
		], 200 );
	}

	function rest_categories() {
		$data = $this->core->make_category_list( $this->core->get_categories() );
		return new WP_REST_Response( [
			'success' => true,
			'data' => $data,
		], 200 );
	}

	function rest_get_category_seo( $request ) {
		$category_id = $request->get_param( 'category_id' );
		if ( empty( $category_id ) ) {
			return $this->error_response( 'Category ID is required.', 'missing_category_id' );
		}
		
		$category = get_term( $category_id );
		if ( !$category || is_wp_error( $category ) ) {
			return $this->error_response( 'Category not found.', 'category_not_found', 404 );
		}
		
		$seo_title = get_term_meta( $category_id, '_mwseo_title', true );
		$seo_description = get_term_meta( $category_id, '_mwseo_description', true );
		
		return $this->success_response( [
			'category_id' => $category_id,
			'name' => $category->name,
			'slug' => $category->slug,
			'description' => $category->description,
			'count' => $category->count,
			'seo_title' => $seo_title ?: '',
			'seo_description' => $seo_description ?: '',
		] );
	}

	function rest_update_category_seo( $request ) {
		$params = $request->get_json_params();
		$category_ids = isset( $params['category_ids'] ) ? array_map( 'intval', $params['category_ids'] ) : [];
		$seo_title = isset( $params['seo_title'] ) ? sanitize_text_field( $params['seo_title'] ) : '';
		$seo_description = isset( $params['seo_description'] ) ? sanitize_textarea_field( $params['seo_description'] ) : '';
		
		if ( empty( $category_ids ) ) {
			return $this->error_response( 'Category ID is required.', 'missing_category_id' );
		}

		foreach ( $category_ids as $category_id ) {
			$category = get_term( $category_id );
			if ( !$category || is_wp_error( $category ) ) {
				return $this->error_response( 'Category not found.', 'category_not_found', 404 );
			}
			
			update_term_meta( $category_id, '_mwseo_title', $seo_title );
			update_term_meta( $category_id, '_mwseo_description', $seo_description );
		}
		
		return $this->success_response( [
			'category_ids' => $category_ids,
			'seo_title' => $seo_title,
			'seo_description' => $seo_description,
		], __( 'Category SEO settings saved successfully.', 'seo-engine' ) );
	}

	function rest_ai_generate_category_seo( $request ) {
		try {
			$params = $request->get_json_params();
			$individual = isset( $params['individual'] ) ? boolval( $params['individual'] ) : false;
			$category_ids = isset( $params['category_ids'] ) ? array_map( 'intval', $params['category_ids'] ) : [];

			if ( empty( $category_ids ) ) {
				return $this->error_response( 'Category ID is required.', 'missing_category_id' );
			}

			global $mwai;
			if ( is_null( $mwai ) || !isset( $mwai ) ) {
				return $this->error_response( 'AI Engine is required for this feature.', 'missing_ai_engine' );
			}

			$site_name = get_bloginfo( 'name' );
			$site_description = get_bloginfo( 'description' );

			// Helper function to generate SEO for a single category
			$generate_for_category = function( $category_id ) use ( $mwai, $site_name, $site_description ) {
				$category = get_term( $category_id );
				if ( !$category || is_wp_error( $category ) ) {
					return [ 'error' => 'Category not found', 'category_id' => $category_id ];
				}

				$category_name = $category->name;
				$category_description = $category->description;
				$category_slug = $category->slug;
				$category_count = $category->count;

				// Get some posts from this term for context
				$posts = get_posts( [
					'post_type' => 'any',
					'tax_query' => [ [ 'taxonomy' => $category->taxonomy, 'terms' => $category_id ] ],
					'numberposts' => 5,
					'post_status' => 'publish',
				] );
				$post_titles = array_map( function( $post ) {
					return $post->post_title;
				}, $posts );

				$taxonomy = get_taxonomy( $category->taxonomy );
				$taxonomy_label = $taxonomy ? $taxonomy->labels->singular_name : 'Category';
				$instructions = "Generate SEO metadata for a WordPress {$taxonomy_label} archive page. Provide a compelling SEO title (max 60 characters) and SEO description (max 160 characters) that will appear in search engine results.\n\n";
				$instructions .= "Website: {$site_name}\n";
				$instructions .= "Website description: {$site_description}\n\n";
				$instructions .= "Category name: {$category_name}\n";
				$instructions .= "Category slug: {$category_slug}\n";
				$instructions .= "Category description: " . ( $category_description ?: 'No description' ) . "\n";
				$instructions .= "Number of posts: {$category_count}\n";
				if ( !empty( $post_titles ) ) {
					$instructions .= "Sample post titles: " . implode( ', ', $post_titles ) . "\n";
				}
				$instructions .= "\nRespond ONLY with valid JSON in this exact format (no markdown, no code blocks):\n";
				$instructions .= '{"seo_title": "Your SEO title here", "seo_description": "Your SEO description here"}';

				$ai_response = $mwai->simpleTextQuery( $instructions, $this->core->ai_params() );
				if ( empty( $ai_response ) ) {
					return [ 'error' => 'AI failed to generate content', 'category_id' => $category_id ];
				}

				// Parse JSON response
				$ai_response = trim( $ai_response );
				// Remove potential markdown code blocks
				$ai_response = preg_replace( '/^```json\s*/i', '', $ai_response );
				$ai_response = preg_replace( '/```$/', '', $ai_response );
				$ai_response = trim( $ai_response );

				$parsed = json_decode( $ai_response, true );
				if ( json_last_error() !== JSON_ERROR_NONE || !isset( $parsed['seo_title'] ) || !isset( $parsed['seo_description'] ) ) {
					return [ 'error' => 'Failed to parse AI response', 'category_id' => $category_id ];
				}

				return [
					'category_id' => $category_id,
					'category_name' => $category_name,
					'seo_title' => sanitize_text_field( $parsed['seo_title'] ),
					'seo_description' => sanitize_textarea_field( $parsed['seo_description'] ),
				];
			};

			// If individual mode with multiple categories, generate for each and return all propositions
			if ( $individual && count( $category_ids ) > 1 ) {
				$propositions = [];
				foreach ( $category_ids as $category_id ) {
					$result = $generate_for_category( $category_id );
					$propositions[] = $result;
				}
				return $this->success_response( [
					'individual' => true,
					'propositions' => $propositions,
				] );
			}

			// Single category or non-individual mode: generate for first category only
			$category_id = $category_ids[0];
			$result = $generate_for_category( $category_id );

			if ( isset( $result['error'] ) ) {
				return $this->error_response( $result['error'], 'generation_error' );
			}

			return $this->success_response( [
				'individual' => false,
				'seo_title' => $result['seo_title'],
				'seo_description' => $result['seo_description'],
			] );

		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception' );
		}
	}

	function rest_scored_posts( ) {
		$scored_posts = $this->core->get_all_posts_with_seo_score();

		return new WP_REST_Response( [
			'success' => true,
			'data' => $scored_posts,
		], 200);
	}

	// The candidates no other published content links to. Links are matched by their last
	// path segment against the post slug (works for any permalink structure) or by ?p= /
	// page_id= ids. Self-links don't count.
	// ponytail: a full content scan per call, cache it in a transient if big sites feel it.
	private function get_orphan_ids( $candidate_ids ) {
		global $wpdb;
		if ( empty( $candidate_ids ) ) return [];
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$linked = []; // slug or #id => source id, or -1 once linked from two different sources
		$mark = function( $key, $src ) use ( &$linked ) {
			if ( !isset( $linked[ $key ] ) ) $linked[ $key ] = $src;
			else if ( $linked[ $key ] !== $src ) $linked[ $key ] = -1;
		};
		$last_id = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE post_status = 'publish' AND ID > %d AND post_content LIKE '%%href%%'
				ORDER BY ID LIMIT 500", $last_id
			), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$src = $last_id = (int) $r['ID'];
				if ( !preg_match_all( '/href\s*=\s*["\']([^"\']+)["\']/i', $r['post_content'], $m ) ) continue;
				foreach ( $m[1] as $href ) {
					$url = wp_parse_url( html_entity_decode( $href ) );
					if ( !$url || ( !empty( $url['host'] ) && strcasecmp( $url['host'], $home_host ) !== 0 ) ) continue;
					if ( !empty( $url['query'] ) && preg_match( '/(?:^|&)(?:p|page_id)=(\d+)/', $url['query'], $q ) ) {
						$mark( '#' . (int) $q[1], $src );
					}
					$segments = array_filter( explode( '/', isset( $url['path'] ) ? $url['path'] : '' ) );
					if ( $segments ) $mark( strtolower( urldecode( end( $segments ) ) ), $src );
				}
			}
		} while ( count( (array) $rows ) === 500 );

		$front_id = (int) get_option( 'page_on_front' );
		$in_page_list = array_flip( $this->core->get_navigation_linked_ids() );
		$orphans = [];
		foreach ( array_chunk( $candidate_ids, 5000 ) as $chunk ) {
			$in = implode( ',', array_map( 'intval', $chunk ) );
			$rows = $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE ID IN ($in)", ARRAY_A );
			foreach ( (array) $rows as $r ) {
				$pid = (int) $r['ID'];
				if ( $pid === $front_id || isset( $in_page_list[ $pid ] ) ) continue; // Home URL, or in a menu.
				$slug = strtolower( urldecode( $r['post_name'] ) );
				$by_slug = $slug !== '' && isset( $linked[ $slug ] ) ? $linked[ $slug ] : null;
				$by_id = isset( $linked[ '#' . $pid ] ) ? $linked[ '#' . $pid ] : null;
				$linked_from_other = ( $by_slug !== null && $by_slug !== $pid ) || ( $by_id !== null && $by_id !== $pid );
				if ( !$linked_from_other ) $orphans[] = $pid;
			}
		}
		return $orphans;
	}

	function rest_posts($request) {
		// The old implementation hydrated the whole library (full posts + all meta) before
		// slicing one page out: ~110MB for 61 pages, an OOM crash on 128M hosts. It now
		// works in three passes (ids -> targeted meta for counts/sort -> hydrate one page).
		// The raise stays as belt-and-braces for the hosts that allow it; REST requests
		// don't get the admin bump WordPress gives wp-admin.
		wp_raise_memory_limit( 'admin' );
		$post_type = $this->core->get_option('default_post_type', 'post');

		// When 'any' is selected, use only the enabled post types from settings
		if ( $post_type === 'any' ) {
			$post_type = $this->core->get_option( 'select_post_types', ['post', 'page'] );
		}

		$params = $request->get_json_params();

		// Optional post_type override. The standalone Surgical SEO manager scopes itself with
		// it, and the dashboard sends it too (optimistically, before the shared
		// default_post_type option finishes saving, so the list never queries stale filters).
		if ( !empty( $params['post_type'] ) ) {
			$allowed = (array) $this->core->get_option( 'select_post_types', ['post', 'page'] );
			if ( $params['post_type'] === 'any' ) {
				$post_type = $allowed;
			}
			else if ( in_array( $params['post_type'], $allowed, true ) ) {
				$post_type = $params['post_type'];
			}
		}

		$sort = $params['sort'];
		$page = $params['page'];
		$limit = $params['limit'];
		$offset = ($page - 1) * $limit;

		$search = isset($params['search']) ? $params['search'] : null;
		$filter = isset($params['filterBy']) ? $params['filterBy'] : null;
		// Opportunity views are metric-based (Search Console), not status-based: they see
		// every non-skipped post and get filtered after the rows are enriched below.
		$opportunity = in_array( $filter, ['quick_wins', 'low_ctr', 'invisible'], true ) ? $filter : null;
		// Content gap views work the same way: every non-skipped post, narrowed down below.
		$gap = in_array( $filter, ['no_title', 'no_excerpt', 'orphan'], true ) ? $filter : null;
		// By result of the check: 'good' or 'to_improve' (by score), or 'test:<name>' for one problem.
		$check = in_array( $filter, ['good', 'to_improve'], true ) || strpos( (string) $filter, 'test:' ) === 0 ? $filter : null;
		$show_all = $filter == 'all' || $opportunity !== null || $gap !== null || $check !== null;
		$filter = $show_all ? null : $filter;

		// Get language filter. An explicit 'all' from the client means every language; only
		// fall back to the saved option when the request doesn't say (otherwise picking
		// "All Languages" could never win over a saved default_language).
		$language = isset($params['language']) && $params['language'] !== '' ? $params['language'] : null;
		if ($language === null) {
			$language = $this->core->get_option('default_language', 'all');
		}

		// Get the status filter
		$status = $this->core->get_option('default_post_status', 'publish');

		// Allow the request to override the saved status (the standalone manager keeps its
		// status in local state instead of writing the shared option). Enables the Trash view.
		if ( !empty( $params['post_status'] ) ) {
			$allowed_status = ['publish', 'future', 'draft', 'pending', 'private', 'trash', 'any'];
			if ( in_array( $params['post_status'], $allowed_status, true ) ) {
				$status = $params['post_status'];
			}
		}

		$total_counts = [
			'pending' => 0,
			'issue' => 0,
			'skip' => 0,
			'ok' => 0,
			'all' => 0,
		];

		// ---- Pass 1: matching IDs only ----
		// The library is queried as bare IDs (the DB handles the cheap sorts), statuses and
		// counts come from targeted meta queries below, and only the current page is hydrated
		// into full post objects. Loading every matching post with content + full meta cache
		// sat around 110MB for 61 pages on a 128M host, and guaranteed OOM on big libraries.
		$accessor = isset( $sort['accessor'] ) ? $sort['accessor'] : null;
		$sort_dir = isset( $sort['by'] ) && strtolower( (string) $sort['by'] ) === 'asc' ? 'ASC' : 'DESC';

		$args = [
			'post_type' => $post_type,
			'posts_per_page' => -1,
			'post_status' => $status,
			'fields' => 'ids',
			'no_found_rows' => true,
		];

		// id and title order straight from the DB; metric sorts run on the id list below.
		if ( $accessor === 'id' ) {
			$args['orderby'] = 'ID';
			$args['order'] = $sort_dir;
		}
		else if ( $accessor === 'title' ) {
			$args['orderby'] = 'title';
			$args['order'] = $sort_dir;
		}

		// Restrict to one language (Polylang / Bogo) when one is selected.
		$args = $this->core->apply_language_filter( $args, $language );

		if ($search) {
			// Search in post title/content AND also in meta fields
			$args['s'] = $search;
			$args['_kiss_meta_search'] = $search; // Custom flag for our filter
			
			// Add filter to extend search to meta fields
			add_filter('posts_where', function($where, $wp_query) use ($search) {
				global $wpdb;
				if ($wp_query->get('_kiss_meta_search')) {
					$search_term = '%' . $wpdb->esc_like($search) . '%';
					$where = preg_replace(
						"/\(\s*{$wpdb->posts}.post_title\s+LIKE\s*(\'[^\']+\')\s*\)/",
						"({$wpdb->posts}.post_title LIKE $1 OR {$wpdb->posts}.ID IN (
							SELECT post_id FROM {$wpdb->postmeta} 
							WHERE (meta_key = '_kiss_seo_excerpt' OR meta_key = '_kiss_seo_title') 
							AND meta_value LIKE '" . esc_sql($search_term) . "'
						))",
						$where
					);
				}
				return $where;
			}, 10, 2);
		}

		// One page, whatever its type or status: what opens when it is called by its ID.
		if ( !empty( $params['id'] ) ) {
			// Not 'any': it leaves out the types that are excluded from the search.
			$args = [ 'post__in' => [ (int) $params['id'] ], 'post_type' => get_post_type( (int) $params['id'] ) ?: 'any', 'post_status' => array_keys( get_post_stati() ), 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true ];
			$args = $this->core->apply_language_filter( $args, 'all' );
			// Ignored pages are left out of every list, not of this.
			$show_all = false;
			$filter = null;
		}

		$query = new WP_Query($args);
		$post_ids = array_map( 'intval', $query->posts );

		$excluded_posts = $this->core->get_option( 'sitemap_excluded_post_ids', [] );
		$excluded_posts = array_map( 'intval', $excluded_posts );
		$excluded_lookup = array_flip( $excluded_posts );

		// ---- Pass 2: skip status + overall score for every match (scalar metas only) ----
		// The pre-migration keys are read as fallbacks so never-migrated posts still count
		// right; the real key migration happens below, only for the hydrated page. The
		// analysis arrays themselves are NOT pulled here: they can be heavy, and only the
		// scalar overall is needed for counts and the score sort.
		global $wpdb;
		$skip_map = [];
		$overall_map = [];
		$has_analysis = [];
		foreach ( array_chunk( $post_ids, 5000 ) as $chunk ) {
			$in = implode( ',', $chunk );
			$rows = $wpdb->get_results(
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
				WHERE post_id IN ($in)
				AND meta_key IN ('_mwseo_status', '_seo_status', '_mwseo_overall', '_seo_engine_overall')",
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$pid = (int) $r['post_id'];
				if ( $r['meta_key'] === '_mwseo_status' || $r['meta_key'] === '_seo_status' ) {
					if ( $r['meta_value'] === 'skip' ) $skip_map[ $pid ] = true;
				}
				else if ( $r['meta_value'] !== '' && $r['meta_value'] !== null ) {
					$overall_map[ $pid ] = (int) $r['meta_value'];
				}
			}
			// Which posts have an analysis at all: ids only, never the values.
			$with_analysis = $wpdb->get_col(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
				WHERE post_id IN ($in) AND meta_key IN ('_mwseo_analysis', '_seo_engine_data')"
			);
			foreach ( (array) $with_analysis as $pid ) { $has_analysis[ (int) $pid ] = true; }
		}
		// Analyses that predate the scalar overall meta: read just those arrays, in small
		// batches, to recover the score.
		$missing_overall = array_values( array_diff( array_keys( $has_analysis ), array_keys( $overall_map ) ) );
		foreach ( array_chunk( $missing_overall, 500 ) as $chunk ) {
			$in = implode( ',', $chunk );
			$rows = $wpdb->get_results(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta}
				WHERE post_id IN ($in) AND meta_key IN ('_mwseo_analysis', '_seo_engine_data')",
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$pid = (int) $r['post_id'];
				if ( isset( $overall_map[ $pid ] ) ) continue;
				$analysis = maybe_unserialize( $r['meta_value'] );
				if ( is_array( $analysis ) && isset( $analysis['overall'] ) ) {
					$overall_map[ $pid ] = (int) $analysis['overall'];
				}
				unset( $analysis );
			}
		}

		// Work status per post: same rules as the row rendering (skip wins; a score only
		// counts when an analysis actually exists; everything else is pending).
		$statuses = [];
		foreach ( $post_ids as $pid ) {
			if ( isset( $skip_map[ $pid ] ) ) {
				$statuses[ $pid ] = 'skip';
			}
			else if ( isset( $overall_map[ $pid ] ) && isset( $has_analysis[ $pid ] ) ) {
				$statuses[ $pid ] = $overall_map[ $pid ] <= 50 ? 'issue' : 'ok';
			}
			else {
				$statuses[ $pid ] = 'pending';
			}
			$total_counts[ $statuses[ $pid ] ]++;
			if ( $statuses[ $pid ] !== 'skip' ) {
				$total_counts['all']++;
			}
		}

		// ---- Content gaps: posts without a custom SEO title / description, and orphans ----
		// Title/description presence is one cheap meta query, so those counts are always on.
		$has_title = [];
		$has_excerpt = [];
		foreach ( array_chunk( $post_ids, 5000 ) as $chunk ) {
			$in = implode( ',', $chunk );
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT post_id, meta_key FROM {$wpdb->postmeta}
				WHERE post_id IN ($in) AND meta_key IN (%s, %s) AND TRIM(meta_value) != ''",
				$this->core->meta_key_seo_title, $this->core->meta_key_seo_excerpt
			), ARRAY_A );
			foreach ( (array) $rows as $r ) {
				if ( $r['meta_key'] === $this->core->meta_key_seo_title ) $has_title[ (int) $r['post_id'] ] = true;
				else $has_excerpt[ (int) $r['post_id'] ] = true;
			}
		}
		// Orphans need a scan of every published content, so only when that view is active.
		$orphan_lookup = $gap === 'orphan' ? array_flip( $this->get_orphan_ids( $post_ids ) ) : null;
		$gap_match = function( $view, $pid ) use ( $has_title, $has_excerpt, &$orphan_lookup ) {
			if ( $view === 'no_title' ) return !isset( $has_title[ $pid ] );
			if ( $view === 'no_excerpt' ) return !isset( $has_excerpt[ $pid ] );
			return isset( $orphan_lookup[ $pid ] );
		};
		$gap_counts = [ 'no_title' => 0, 'no_excerpt' => 0, 'orphan' => $orphan_lookup !== null ? 0 : null ];

		// ---- Audience metrics (Search Console) ----
		// cached_only: the list never blocks on a cold GSC round trip; a live call is only
		// allowed when the user explicitly picks a metric sort or an opportunity view.
		$needs_gsc_live = in_array( $accessor, ['impressions', 'clicks', 'position', 'gain'], true ) || $opportunity !== null;
		$gsc_map = $this->core->get_gsc_post_metrics_map( $needs_gsc_live ? [] : [ 'cached_only' => true ] );
		$has_gsc_data = !empty( $gsc_map );

		// One rule set shared by the per-post counting below and the view filtering after the loop.
		$opportunity_match = function( $view, $g, $no_index ) {
			if ( $view === 'invisible' ) {
				// No-index posts are invisible on purpose; don't flag them.
				return !$no_index && ( empty( $g ) || (int) $g['impressions'] === 0 );
			}
			if ( empty( $g ) ) return false;
			if ( $view === 'quick_wins' ) {
				return $g['position'] >= 5 && $g['position'] <= 15 && $g['impressions'] >= 50;
			}
			if ( $view === 'low_ctr' ) {
				return $g['impressions'] >= 100 && $g['position'] <= 12 && $g['ctr_pct'] < 1.0;
			}
			return false;
		};
		$opportunity_counts = [ 'quick_wins' => 0, 'low_ctr' => 0, 'invisible' => 0 ];

		// What the pages just below the first ones could gain, in visits. The list only says it for the
		// best ones: on every row it would mean nothing.
		$gains = [];
		foreach ( $post_ids as $pid ) {
			$g = $gsc_map[ $pid ] ?? null;
			if ( $statuses[ $pid ] !== 'skip' && $opportunity_match( 'quick_wins', $g, false ) ) {
				$gains[ $pid ] = $this->core->estimate_gsc_page_gain( $g['clicks'], $g['impressions'], $g['position'] );
			}
		}
		arsort( $gains );
		$top_gains = array_slice( $gains, 0, 20, true );

		$check_ids = [];
		if ( $check === 'good' || $check === 'to_improve' ) {
			foreach ( array_intersect_key( $overall_map, $has_analysis ) as $pid => $overall ) {
				if ( ( $check === 'good' ) === ( $overall >= Meow_MWSEO_Score::GOOD_SCORE ) ) $check_ids[ $pid ] = true;
			}
		}
		// The analyses are only read when the view needs them.
		else if ( $check !== null ) {
			global $mwseo_score;
			$test = substr( $check, 5 );
			foreach ( array_chunk( array_keys( $has_analysis ), 500 ) as $chunk ) {
				$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = '_mwseo_analysis' AND post_id IN (" . implode( ',', $chunk ) . ')', ARRAY_A );
				foreach ( (array) $rows as $r ) {
					$failing = $mwseo_score ? $mwseo_score->failing_tests( maybe_unserialize( $r['meta_value'] ) ) : [];
					if ( in_array( $test, $failing, true ) ) {
						$check_ids[ (int) $r['post_id'] ] = true;
					}
				}
			}
		}

		// Opportunity view counts cover every non-skipped post, whatever filter is active,
		// so the chips always show the library-wide picture. Status filters and opportunity
		// views are applied on the id list in the same pass.
		$filtered_ids = [];
		foreach ( $post_ids as $pid ) {
			$post_status_view = $statuses[ $pid ];
			$gsc_row = isset( $gsc_map[ $pid ] ) ? $gsc_map[ $pid ] : null;
			$no_index = isset( $excluded_lookup[ $pid ] );

			if ( $has_gsc_data && $post_status_view !== 'skip' ) {
				foreach ( [ 'quick_wins', 'low_ctr', 'invisible' ] as $view ) {
					if ( $opportunity_match( $view, $gsc_row, $no_index ) ) {
						$opportunity_counts[ $view ]++;
					}
				}
			}

			if ( $post_status_view !== 'skip' ) {
				foreach ( $gap_counts as $view => $count ) {
					if ( $count !== null && $gap_match( $view, $pid ) ) $gap_counts[ $view ]++;
				}
			}

			// Apply filter (All excludes skip)
			if ( $show_all && $post_status_view === 'skip' ) continue;
			if ( $gap !== null && !$gap_match( $gap, $pid ) ) continue;
			if ( $check !== null && !isset( $check_ids[ $pid ] ) ) continue;
			if ( $filter && $post_status_view !== $filter ) continue;
			if ( $opportunity !== null && !$opportunity_match( $opportunity, $gsc_row, $no_index ) ) continue;

			$filtered_ids[] = $pid;
		}

		// ---- Metric maps for the sorts that need them (batched, filtered ids only) ----
		$visitor_totals = [];
		if ( $accessor === 'visitors' ) {
			// Analytics must never take the posts list down (the GA4 client throws on API
			// errors); the sort simply degrades to zeros.
			try {
				$visitor_totals = $this->core->get_posts_visitor_totals( $filtered_ids, 30 );
			}
			catch ( Exception $e ) {
				$visitor_totals = array();
			}
		}
		$aibots_totals = [];
		if ( $accessor === 'aibots' ) {
			$aibots_totals = $this->core->get_ai_bots_totals_by_posts( $filtered_ids, 30 );
		}

		// ---- Sort the id list (id and title were already ordered by the DB) ----
		if ( in_array( $accessor, [ 'score', 'impressions', 'clicks', 'position', 'gain', 'visitors', 'aibots' ], true ) ) {
			$value_of = function( $pid ) use ( $accessor, $overall_map, $has_analysis, $gsc_map, $gains, $visitor_totals, $aibots_totals ) {
				if ( $accessor === 'gain' ) {
					return $gains[ $pid ] ?? null;
				}
				if ( $accessor === 'score' ) {
					return ( isset( $overall_map[ $pid ] ) && isset( $has_analysis[ $pid ] ) ) ? $overall_map[ $pid ] : null;
				}
				if ( $accessor === 'visitors' ) {
					return isset( $visitor_totals[ $pid ] ) ? (int) $visitor_totals[ $pid ] : 0;
				}
				if ( $accessor === 'aibots' ) {
					return isset( $aibots_totals[ $pid ] ) ? (int) $aibots_totals[ $pid ] : 0;
				}
				$v = isset( $gsc_map[ $pid ][ $accessor ] ) ? (float) $gsc_map[ $pid ][ $accessor ] : null;
				// A zero position means "no ranking data", not "rank zero".
				if ( $accessor === 'position' && $v !== null && $v <= 0 ) $v = null;
				return $v;
			};
			$asc = $sort_dir === 'ASC';
			usort( $filtered_ids, function( $a, $b ) use ( $value_of, $asc ) {
				$va = $value_of( $a );
				$vb = $value_of( $b );
				// Posts without data always go to the end, whatever the direction.
				if ( $va === null && $vb === null ) return 0;
				if ( $va === null ) return 1;
				if ( $vb === null ) return -1;
				if ( $va == $vb ) return 0;
				if ( $asc ) return ( $va < $vb ) ? -1 : 1;
				return ( $va > $vb ) ? -1 : 1;
			} );
		}

		// Library-wide opportunity counts for the view chips (null when GSC has no data yet).
		$total_counts['opportunities'] = $has_gsc_data ? [
			'quick_wins' => $opportunity_counts['quick_wins'],
			'low_ctr' => $opportunity_counts['low_ctr'],
			'invisible' => $opportunity_counts['invisible'],
		] : null;

		// Library-wide content gap counts (orphan is null unless that view is active).
		$total_counts['gaps'] = $gap_counts;

		// The real result count after every filter (status, search, opportunity views), so the
		// pagination reflects what the user is actually looking at, not the whole library.
		$total_counts['results'] = count( $filtered_ids );

		$page_ids = array_slice( $filtered_ids, $offset, $limit );

		// ---- Pass 3: hydrate the visible page only ----
		$data = [];
		if ( !empty( $page_ids ) ) {
			_prime_post_caches( $page_ids, false, true );

			foreach ( $page_ids as $pid ) {
				$post = get_post( $pid );
				if ( !$post ) continue;

				// Migrate old meta keys to new ones (runs once per post)
				$this->core->migrate_post_meta_keys( $post->ID );

				$score_data = get_post_meta( $post->ID, '_mwseo_analysis', true );
				$has_score = !empty( $score_data );

				$gsc_row = isset( $gsc_map[ $post->ID ] ) ? $gsc_map[ $post->ID ] : null;
				$no_index = $this->core->is_post_noindexed( $post->ID );

				$ignored_tests = get_post_meta($post->ID, '_mwseo_ignored_tests', true);
				$magic_fixes_applied = get_post_meta($post->ID, '_mwseo_issues_fixed', true);
				// Get AI agents data for this post
				$ai_agents_data = $this->core->get_ai_agents_by_post($post->ID, 30);

				// TODO: meta_key_seo_title and meta_key_seo_excerpt should migrate to _mwseo_title and _mwseo_excerpt
				$row = [
					'id' => $post->ID,
					'title' => $post->post_title,
					'excerpt' => $post->post_excerpt,
					'slug' => $post->post_name,
					'permalink' => get_permalink($post->ID),
					'status' => $this->core->get_seo_engine_post_meta($post),
					'publish_date' => $post->post_date,
					'featured_image' => get_the_post_thumbnail_url($post->ID, 'medium'),
					'seo_title' => get_post_meta($post->ID, $this->core->meta_key_seo_title, true),
					'seo_excerpt' => get_post_meta($post->ID, $this->core->meta_key_seo_excerpt, true),
					'rendered_title' => $this->core->build_title($post),
					'site_name' => $this->core->get_site_name( $post->ID ),
					'rendered_excerpt' => $this->core->build_excerpt($post),
					'post_type' => $post->post_type,
					'post_status' => $post->post_status,
					'author_name' => get_the_author_meta('display_name', $post->post_author),
					'edit_url' => get_edit_post_link($post->ID, 'raw'),
					'can_edit' => current_user_can('edit_post', $post->ID),
					'can_delete' => current_user_can('delete_post', $post->ID),
					'language' => $this->core->get_post_language_slug( $post->ID ),
					'score' => $has_score ? $score_data : null,
					'ignored_tests' => is_array($ignored_tests) ? $ignored_tests : [],
					'fixed' => is_array($magic_fixes_applied) ? $magic_fixes_applied : [],
					'ai_agents' => $ai_agents_data,
					'ai_bots_total' => is_array( $ai_agents_data['grouped'] ?? null ) ? array_sum( $ai_agents_data['grouped'] ) : 0,
					'gsc' => $gsc_row,
					'gsc_gain' => $gains[ $post->ID ] ?? 0,
					'gsc_top_gain' => isset( $top_gains[ $post->ID ] ),
					'no_index' => $no_index,
					'canonical_url' => get_post_meta($post->ID, '_mwseo_canonical', true),
					'social_image' => get_post_meta($post->ID, '_mwseo_social_image', true),
					'schema_type' => (string) get_post_meta( $post->ID, Meow_MWSEO_Modules_Schema::PAGE_TYPE, true ),
					'schema_mapping' => get_post_meta( $post->ID, Meow_MWSEO_Modules_Schema::PAGE_MAPPING, true ) ?: null,
					'schema_missing' => empty( $params['id'] ) ? [] : $this->core->get_schema_module()->get_missing( $post ),
				];
				if ( $accessor === 'visitors' ) {
					$row['visitors_30d'] = isset( $visitor_totals[ $post->ID ] ) ? (int) $visitor_totals[ $post->ID ] : 0;
				}
				$data[] = $row;
			}
		}

		return new WP_REST_Response([
			'success' => true,
			'posts' => $data,
			'total' => $total_counts,
		], 200);
	}

	function rest_get_all_ids( $request = null ) {
		$post_type = $this->core->get_option( 'default_post_type', 'post' );
		$language  = $this->core->get_option( 'default_language', 'all' );

		// When 'any' is selected, use only the enabled post types from settings
		if ( $post_type === 'any' ) {
			$post_type = $this->core->get_option( 'select_post_types', ['post', 'page'] );
		}

		// Optional post_type override. 'any' = every enabled type (used by Bulk SEO's analysis,
		// so it covers pages too); a single valid type is used by the Surgical SEO manager.
		$req_type = $request ? $request->get_param( 'post_type' ) : null;
		if ( $req_type === 'any' ) {
			$post_type = (array) $this->core->get_option( 'select_post_types', ['post', 'page'] );
		} else if ( !empty( $req_type ) ) {
			$allowed = (array) $this->core->get_option( 'select_post_types', ['post', 'page'] );
			if ( in_array( $req_type, $allowed, true ) ) {
				$post_type = $req_type;
			}
		}

		// Optional language override, used by Bulk SEO so its scan can be scoped without
		// touching the saved default_language option.
		$req_lang = $request ? $request->get_param( 'language' ) : null;
		if ( !empty( $req_lang ) ) {
			$language = $req_lang;
		}

		$args = [
			'post_type' => $post_type,
			'posts_per_page' => -1, // Get all posts
			'fields' => 'ids',
			// Cover the same statuses the analyzer counts (not just published), so a Bulk
			// Analysis leaves nothing unscanned.
			'post_status' => ['publish', 'future', 'draft', 'pending', 'private'],
		];

		// Restrict to one language (Polylang / Bogo) when one is selected.
		$args = $this->core->apply_language_filter( $args, $language );
	
		$query = new WP_Query($args);
		$posts = $query->posts; // Get all posts
	
		wp_reset_postdata();
	
		return new WP_REST_Response([
			'success' => true,
			'ids' => $posts,
		], 200);
	}

	function rest_one_or_last_post( $request ) {

		$post_id = $this->get_param( $request, 'id', $this->core->get_option( 'preview_post_id', null ) );
		$this->core->update_option( 'preview_post_id', $post_id );

		$has_featured_image = $this->get_param( $request, 'has_featured_image', false );

		$post = get_post( $post_id );
		
		if ( !$post ) {
			
			$post_search = [
				'post_type' => 'post',
				'posts_per_page' => 1,
				'orderby' => 'date',
				'order' => 'DESC',
			];

			if ( $has_featured_image ) {
				$post_search['meta_query'] = [
					[
						'key' => '_thumbnail_id',
					],
				];
			}

			$post = get_posts( $post_search )[0] ?? null;

			if ( !$post && $has_featured_image ) {
				unset( $post_search['meta_query'] );
				$post = get_posts( $post_search )[0] ?? null;
			}

		}

		// Same title, description and image as the Open Graph tags on the frontend.
		// The site may have no published post at all: the preview then shows the placeholder.
		$post_id = $post->ID ?? 0;
		$image = $post_id ? $this->core->get_social_image( $post ) : null;
		$featured_image = $image ? $image['url'] : "https://placehold.co/1200x630?text=No+Image";
		$featured_image = apply_filters( 'mwseo_sns_featured_image', $featured_image, $post_id );

		

		return new WP_REST_Response( [
			'success' => true,
			'data' => [

				'title' => $post_id ? $this->core->build_title( $post ) : '',
				'excerpt' => $post_id ? $this->core->build_excerpt( $post ) : '',
				'featured' => $featured_image,
				'domain' => preg_replace( '/^https?:\/\/(www\.)?/', '', get_site_url() ),

			],
		], 200 );
	}

	function rest_start_analysis( $request ) {
		$params = $request->get_json_params();
		$post_ids = $params['ids'] ?? [$params['id']];
		$analysis_type = $params['type'] ?? 'full'; // 'quick' or 'full'

		$results = [];
		$updated_posts = [];
		$success = true;
		$message = 'OK';

		foreach ($post_ids as $post_id) {
			$post = get_post( $post_id );
			if ( !$post ) {
				$success = false;
				$message = 'Post not found for ID: ' . $post_id;
				break;
			}

			$score = $this->core->calculate_seo_score( $post, $analysis_type );
			$results[$post_id] = $score;

			// Build the complete post object (same structure as rest_posts)
			$score_data = get_post_meta($post_id, '_mwseo_analysis', true);
			$has_score = !empty($score_data);
			$skip_status = get_post_meta($post_id, '_mwseo_status', true);
			$ignored_tests = get_post_meta($post_id, '_mwseo_ignored_tests', true);
			$magic_fixes_applied = get_post_meta($post_id, '_mwseo_issues_fixed', true);
			$ai_agents_data = $this->core->get_ai_agents_by_post($post_id, 30);

			$updated_posts[$post_id] = [
				'id' => $post_id,
				'title' => $post->post_title,
				'excerpt' => $post->post_excerpt,
				'slug' => $post->post_name,
				'permalink' => get_permalink($post_id),
				'status' => $this->core->get_seo_engine_post_meta($post),
				'publish_date' => $post->post_date,
				'featured_image' => get_the_post_thumbnail_url($post_id, 'medium'),
				'seo_title' => get_post_meta($post_id, $this->core->meta_key_seo_title, true),
				'seo_excerpt' => get_post_meta($post_id, $this->core->meta_key_seo_excerpt, true),
				'rendered_title' => $this->core->build_title($post),
				'site_name' => $this->core->get_site_name( $post->ID ),
				'rendered_excerpt' => $this->core->build_excerpt($post),
				'post_type' => $post->post_type,
				'language' => $this->core->get_post_language_slug( $post_id ),
				'score' => $has_score ? $score_data : null,
				'ignored_tests' => is_array($ignored_tests) ? $ignored_tests : [],
				'fixed' => is_array($magic_fixes_applied) ? $magic_fixes_applied : [],
				'ai_agents' => $ai_agents_data,
			];
		}

		return new WP_REST_Response( [
			'success' => $success,
			'message' => $message,
			'data' => [
				'results' => $results,
				'updated_posts' => $updated_posts,
			]
		], $success ? 200 : 404 );
	}

	function rest_update_post( $request ) {
		$params = $request->get_json_params();
		// Validation
		if ( empty( $params['id'] ) || !get_post( (int) $params['id'] ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'This page does not exist.',
			], 200 );
		}

		// Only what was sent changes: the page panel saves the search texts alone.
		$post_id = (int) $params['id'];
		$post = array_filter( [
			'post_title' => $params['title'] ?? null,
			'post_excerpt' => $params['excerpt'] ?? null,
			'post_name' => $params['slug'] ?? null,
		], 'is_string' );
		$result = empty( $post ) ? $post_id : wp_update_post( wp_slash( [ 'ID' => $post_id ] + $post ) );
		if ( $result === 0 ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Failed to update the post.',
			], 200 );
		}

		// Update the AI keywords.
		if ( isset( $params['ai_keywords'] ) ) {
			$ai_keywords = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', $params['ai_keywords'] ) ) ) ), 0, 5 );
			$this->update_or_delete_post_meta( $post_id, '_mwseo_keywords', empty( $ai_keywords ) ? null : $ai_keywords );
		}

		// What the page is for Google, when it is not like the others of its type.
		if ( isset( $params['schema_type'] ) ) {
			$this->core->get_schema_module()->set_page_type( get_post( $post_id ), (string) $params['schema_type'],
				is_array( $params['schema_mapping'] ?? null ) ? $params['schema_mapping'] : null );
		}

		// Update the post metadata.
		// TODO: meta_key_seo_title and meta_key_seo_excerpt should migrate to _mwseo_title and _mwseo_excerpt
		$seo_title = $params['seo_title'] ?? null;
		$seo_excerpt = $params['seo_excerpt'] ?? null;
		$this->core->changes_module->set_author( ( $params['by'] ?? '' ) === 'ai' ? 'ai' : 'user' );
		if ( $seo_title !== null ) {
			$this->update_or_delete_post_meta( $post_id, $this->core->meta_key_seo_title, $seo_title );
		}
		if ( $seo_excerpt !== null ) {
			$this->update_or_delete_post_meta( $post_id, $this->core->meta_key_seo_excerpt, $seo_excerpt );
		}

		// Update the no index
		$no_index = isset( $params['no_index'] ) ? boolVal( $params['no_index'] ) : null;
		if ( $no_index !== null && $no_index !== $this->core->is_post_noindexed( $post_id ) ) {
			$this->core->set_posts_noindex( [ $post_id ], $no_index );
			$this->core->calculate_seo_score( get_post( $post_id ), 'quick' );
		}

		// Update the canonical URL
		$canonical_url = $params['canonical_url'] ?? null;
		if ( $canonical_url !== null ) {
			$this->update_or_delete_post_meta( $post_id, '_mwseo_canonical', $canonical_url );
		}

		$social_image = $params['social_image'] ?? null;
		if ( $social_image !== null ) {
			$this->update_or_delete_post_meta( $post_id, '_mwseo_social_image', esc_url_raw( trim( $social_image ) ) );
		}


		return new WP_REST_Response( [
			'success' => true,
		], 200 );
	}

	/**
	 * Site-wide issue aggregation for the Bulk SEO experience. Delegates to the shared
	 * Score::aggregate_issues(). Computed fresh each call (a single indexed query, admin-only
	 * and on-demand) so the view reflects fixes/scans immediately; React Query caches client-side.
	 */
	function rest_aggregate_issues( $request ) {
		global $mwseo_score;
		if ( !$mwseo_score ) {
			return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
		}

		$args = [];
		$post_type = $request->get_param( 'post_type' );
		$status    = $request->get_param( 'status' );
		$language  = $request->get_param( 'language' );
		if ( !empty( $post_type ) ) $args['post_type'] = is_array( $post_type ) ? $post_type : explode( ',', $post_type );
		if ( !empty( $status ) )    $args['status'] = $status;
		if ( !empty( $language ) )  $args['language'] = $language;

		return $this->success_response( $mwseo_score->aggregate_issues( $args ) );
	}

	/**
	 * Returns the analyzed posts failing a specific test (the Bulk SEO work-list).
	 */
	function rest_issue_posts( $request ) {
		global $mwseo_score;
		if ( !$mwseo_score ) {
			return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
		}
		$test = $request->get_param( 'test' );
		if ( empty( $test ) ) {
			return $this->error_response( 'Missing test parameter', 'no_test' );
		}
		$args = [];
		$post_type = $request->get_param( 'post_type' );
		$status    = $request->get_param( 'status' );
		$language  = $request->get_param( 'language' );
		$limit     = $request->get_param( 'limit' );
		if ( !empty( $post_type ) ) $args['post_type'] = is_array( $post_type ) ? $post_type : explode( ',', $post_type );
		if ( !empty( $status ) )    $args['status'] = $status;
		if ( !empty( $language ) )  $args['language'] = $language;
		if ( !empty( $limit ) )     $args['limit'] = (int) $limit;

		$data = $mwseo_score->get_posts_failing_test( sanitize_key( $test ), $args );
		return $this->success_response( $data );
	}

	/**
	 * Bulk hide/show posts from search (the free, non-AI "hide thin pages" action).
	 * A value containing "noindex" hides, an empty value shows them again.
	 */
	function rest_bulk_robots( $request ) {
		$params   = $request->get_json_params();
		$post_ids = ( isset( $params['post_ids'] ) && is_array( $params['post_ids'] ) ) ? array_map( 'intval', $params['post_ids'] ) : [];
		$value    = isset( $params['value'] ) ? (string) $params['value'] : 'noindex,follow';

		if ( empty( $post_ids ) ) {
			return $this->error_response( 'No posts provided', 'no_posts' );
		}

		$post_ids = array_values( array_filter( $post_ids, function( $pid ) { return current_user_can( 'edit_post', $pid ); } ) );
		$this->core->set_posts_noindex( $post_ids, strpos( $value, 'noindex' ) !== false );

		// Re-score (quick keeps AI data) so the cached noindex flag and score match.
		foreach ( $post_ids as $pid ) {
			$post = get_post( $pid );
			if ( $post ) $this->core->calculate_seo_score( $post, 'quick' );
		}

		return $this->success_response( [ 'updated' => count( $post_ids ) ] );
	}

	/**
	 * Post management actions for the standalone Surgical SEO manager: trash, restore,
	 * permanent delete, and quick status change. Per-post capability checks for defense in depth.
	 */
	function rest_post_action( $request ) {
		$params  = $request->get_json_params();
		$post_id = isset( $params['post_id'] ) ? intval( $params['post_id'] ) : 0;
		$action  = isset( $params['action'] ) ? sanitize_key( $params['action'] ) : '';

		$post = get_post( $post_id );
		if ( !$post ) {
			return $this->error_response( 'Post not found', 'not_found', 404 );
		}

		$cap_map = [
			'trash'      => 'delete_post',
			'restore'    => 'delete_post',
			'delete'     => 'delete_post',
			'set_status' => 'edit_post',
		];
		if ( !isset( $cap_map[ $action ] ) ) {
			return $this->error_response( 'Unknown action', 'bad_action' );
		}
		if ( !current_user_can( $cap_map[ $action ], $post_id ) ) {
			return $this->error_response( 'You are not allowed to do this.', 'forbidden', 403 );
		}

		switch ( $action ) {
			case 'trash':
				$ok = (bool) wp_trash_post( $post_id );
				break;
			case 'restore':
				$ok = (bool) wp_untrash_post( $post_id );
				break;
			case 'delete':
				$ok = (bool) wp_delete_post( $post_id, true );
				break;
			case 'set_status':
				$status = ( isset( $params['status'] ) && in_array( $params['status'], ['publish', 'draft', 'pending', 'private'], true ) )
					? $params['status'] : null;
				if ( !$status ) {
					return $this->error_response( 'Invalid status', 'bad_status' );
				}
				$res = wp_update_post( [ 'ID' => $post_id, 'post_status' => $status ], true );
				$ok = !is_wp_error( $res );
				break;
			default:
				$ok = false;
		}

		if ( !$ok ) {
			return $this->error_response( 'Action failed', 'action_failed', 500 );
		}
		return $this->success_response( [ 'post_id' => $post_id, 'action' => $action ] );
	}

	function rest_ignore_seo_issue( $request ) {
		$params = $request->get_json_params();

		// Validation
		if ( !isset( $params['id'] ) || !isset( $params['test'] ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Missing parameters. Required: id, test.',
			], 400 );
		}

		$post_id = $params['id'];
		$test_name = $params['test'];

		// Get current ignored tests
		$ignored_tests = get_post_meta( $post_id, '_mwseo_ignored_tests', true );
		if ( !is_array( $ignored_tests ) ) {
			$ignored_tests = [];
		}

		// Add test to ignored list if not already there
		if ( !in_array( $test_name, $ignored_tests ) ) {
			$ignored_tests[] = $test_name;
			update_post_meta( $post_id, '_mwseo_ignored_tests', $ignored_tests );
		}

		// Recalculate score with ignored tests
		$post = get_post( $post_id );
		if ( $post ) {
			// Get current analysis type from last run (default to 'quick' to preserve AI data)
			$score = $this->core->calculate_seo_score( $post, 'quick' );
		}

		return new WP_REST_Response( [
			'success' => true,
			'message' => 'Issue ignored successfully.',
			'data' => [
				'ignored_tests' => $ignored_tests,
				'new_score' => $score ?? null
			]
		], 200 );
	}

	function rest_reset_ignored_issues( $request ) {
		$params = $request->get_json_params();

		// Validation
		if ( !isset( $params['id'] ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Missing parameter. Required: id.',
			], 400 );
		}

		$post_id = $params['id'];

		// Delete ignored tests meta
		delete_post_meta( $post_id, '_mwseo_ignored_tests' );

		// Recalculate score without ignored tests
		$post = get_post( $post_id );
		if ( $post ) {
			$score = $this->core->calculate_seo_score( $post, 'quick' );
		}

		return new WP_REST_Response( [
			'success' => true,
			'message' => 'Ignored issues reset successfully.',
			'data' => [
				'new_score' => $score ?? null
			]
		], 200 );
	}

	function rest_update_skip_option( $request ) {
		$params = $request->get_json_params();
		// Validation
		if ( !isset( $params['id'] ) || !isset( $params['skip'] )) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Missing some parameters. Required: id and skip.',
			], 200 );
		}

		$post_id = $params['id'];
		$skip = boolVal( $params['skip'] );

		$this->update_or_delete_post_meta( $post_id, '_mwseo_status', $skip ? 'skip' : 'pending' );
		$this->update_or_delete_post_meta( $post_id, '_mwseo_message', $skip ? 'This post has been skipped. No SEO score.' : null );
		$this->update_or_delete_post_meta( $post_id, '_mwseo_score', null );

		return new WP_REST_Response( [
			'success' => true,
		], 200 );
	}

	// Empty values are never stored: the row is removed instead.
	function update_or_delete_post_meta( $post_id, $meta_key, $meta_value ) {
		if ( $meta_value ) {
			update_post_meta( $post_id, $meta_key, wp_slash( $meta_value ) );
		}
		else {
			delete_post_meta( $post_id, $meta_key );
		}
	}

	function rest_fetch_posts( $request ) {
		try {
			$params = $request->get_json_params();
			$search = isset($params['search']) ? $params['search'] : '';
			$offset = isset($params['offset']) ? intval($params['offset']) : 0;
			$limit = isset($params['limit']) ? intval($params['limit']) : 10;
			$ids = isset( $params['ids'] ) ? array_filter( array_map( 'intval', (array) $params['ids'] ) ) : null;

			// 'any' is every public post type (pages, products...), for pickers like the sitemap exclusions.
			$post_types = [ 'post' ];
			if ( ( $params['post_types'] ?? 'post' ) === 'any' ) {
				$post_types = array_values( array_diff( get_post_types( [ 'public' => true ], 'names' ), [ 'attachment' ] ) );
			}

			global $wpdb;
			$where = "p.post_type IN ('" . implode( "','", array_map( 'esc_sql', $post_types ) ) . "')
				AND p.post_status IN ('publish', 'draft', 'private')";
			if ( $ids !== null ) {
				$where .= empty( $ids ) ? ' AND 0' : ' AND p.ID IN (' . implode( ',', $ids ) . ')';
			}
			else if ( $search !== '' ) {
				$like = '%' . $wpdb->esc_like( $search ) . '%';
				$where .= $wpdb->prepare( ' AND ( p.post_title LIKE %s OR p.post_content LIKE %s OR p.post_name LIKE %s', $like, $like, $like );
				// Typing an ID finds that post.
				$where .= ctype_digit( (string) $search ) ? $wpdb->prepare( ' OR p.ID = %d )', (int) $search ) : ' )';
			}

			$posts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, p.post_type, p.post_date, p.post_status, u.display_name as author
					FROM $wpdb->posts p
					LEFT JOIN $wpdb->users u ON p.post_author = u.ID
					WHERE $where
					ORDER BY p.post_date DESC
					LIMIT %d, %d",
					$offset,
					$ids !== null ? max( count( $ids ), 1 ) : $limit
				),
				OBJECT
			);

			$posts_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts p WHERE $where" );

			$multiple_types = count( $post_types ) > 1;
			$data = array_map( function( $post ) use ( $multiple_types ) {
				$title = $post->post_title !== '' ? $post->post_title : '#' . $post->ID;
				if ( $multiple_types ) {
					$type = get_post_type_object( $post->post_type );
					$title .= ' (' . ( $type ? $type->labels->singular_name : $post->post_type ) . ')';
				}
				return [
					'id' => (int) $post->ID,
					'title' => $title,
					'date' => $post->post_date,
					'author' => $post->author,
					'status' => $post->post_status
				];
			}, $posts );

			return new WP_REST_Response([
				'success' => true,
				'data' => $data,
				'total' => $posts_count
			], 200);
		} catch (Exception $e) {
			return new WP_REST_Response(['success' => false, 'message' => $e->getMessage()], 500);
		}
	}
	#endregion

	#region Performance Insights

	function rest_get_last_insights( ) {
		$result = $this->core->get_last_insights( );

		if ( $result === false ) {
			return new WP_REST_Response([
				'success' => false,
				'message' => 'Failed to retrieve last insights.',
			], 500 );
		}

		return new WP_REST_Response([
			'success' => true,
			'data' => $result
		], 200);
	}

	function rest_get_insights( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = isset( $params['post'] ) ? $params['post'] : null;

			if ( !$post_id ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Post ID is required.',
				], 400 );
			}

			// Check if post exists
			$post = get_post( $post_id );
			if ( !$post && $post_id !== 'main' && $post_id !== 'delete' ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Invalid Post ID.',
				], 404 );
			}

			$result = $this->core->get_speed_and_vitals( $post_id, $params['device'] ?? 'mobile' );

			if ( $result === false ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Failed to retrieve insights.',
				], 500 );
			}

			return new WP_REST_Response([
				'success' => true,
				'data' => $result
			], 200);
		} catch (Exception $e) {
			$this->core->log( 'Error in rest_get_insights: ' . $e->getMessage() );
			return new WP_REST_Response(['success' => false, 'message' => 'An unexpected error occurred: ' . $e->getMessage()], 500);
		}
	}


	#endregion

	#region WooCommerce

	function rest_generate_fields( $request ) {
		try {

			$params = $request->get_json_params();
			$meta = $this->core->generate_woocommerce_fields( $params );

			return new WP_REST_Response([
				'success' => true,
				'message' => 'OK',
				'data' => $meta,
			], 200 );
		}
		catch( Exception $e)
		{
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	function rest_apply_woo_fields( $request ) {
		try {
			$params = $request->get_json_params();
			$this->core->apply_woocommerce_fields( $params );

			return new WP_REST_Response([
				'success' => true,
				'message' => 'OK',
			], 200 );
		}
		catch( Exception $e )
		{
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	#endregion

	// Builds a short, post-specific action plan for a content-level issue (originality,
	// completeness, readability...). The diagnosis already exists (stored analysis feedback,
	// passed in by the client); this turns it into concrete next steps for THIS post.
	function rest_ai_improvement_plan( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = isset( $params['id'] ) ? (int) $params['id'] : 0;
			$test = isset( $params['test'] ) ? sanitize_key( $params['test'] ) : '';
			$issue_title = isset( $params['title'] ) ? sanitize_text_field( $params['title'] ) : '';
			$diagnosis = isset( $params['description'] ) ? wp_strip_all_tags( (string) $params['description'] ) : '';

			$post = $post_id ? get_post( $post_id ) : null;
			if ( !$post || empty( $test ) ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Post not found.' ], 404 );
			}

			// Plans are cached per test: the diagnosis only changes when the post is re-analyzed,
			// and re-analysis clears the cache via the timestamp check below.
			$cache = get_post_meta( $post_id, '_mwseo_improve_plans', true );
			$cache = is_array( $cache ) ? $cache : [];
			if ( !empty( $cache[ $test ]['actions'] ) && !empty( $cache[ $test ]['time'] )
				&& ( time() - (int) $cache[ $test ]['time'] ) < 7 * DAY_IN_SECONDS ) {
				return new WP_REST_Response([
					'success' => true,
					'data' => [ 'actions' => $cache[ $test ]['actions'], 'cached' => true ],
				], 200 );
			}

			global $mwai;
			if ( is_null( $mwai ) || !isset( $mwai ) ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Missing AI Engine.' ], 500 );
			}

			$content = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
			$content = mb_substr( $content, 0, 4000 );

			$prompt = "You are an SEO content coach helping improve one specific post.\n"
				. "Post title: " . $post->post_title . "\n"
				. "Issue: " . $issue_title . "\n"
				. ( $diagnosis ? "Diagnosis from the analysis: " . $diagnosis . "\n" : '' )
				. "Beginning of the post content (plain text):\n" . $content . "\n\n"
				. "Give 3 to 5 concrete, specific actions the author should take in the editor to fix this issue for this exact post. "
				. "Reference actual sections or phrases from the post where possible. Write in the same language as the post content. "
				. "Each action must be one short sentence. "
				. "Reply with a JSON object: {\"actions\": [\"...\", \"...\"]}.";

			// Not simpleJsonQuery(): people read this, and AI Engine has another default model for JSON. On a site with
			// only Gemini it could still be one of OpenAI: "The model 'gpt-5.6-luna' is not available" (wp.org 12-2026).
			$reply = (string) $mwai->simpleTextQuery( $prompt, $this->core->ai_params() );
			$result = preg_match( '/\{.*\}/s', $reply, $json ) ? json_decode( $json[0], true ) : null;
			$actions = [];
			if ( is_array( $result ) && !empty( $result['actions'] ) && is_array( $result['actions'] ) ) {
				foreach ( array_slice( $result['actions'], 0, 6 ) as $action ) {
					if ( is_string( $action ) && trim( $action ) !== '' ) {
						$actions[] = sanitize_text_field( $action );
					}
				}
			}
			if ( empty( $actions ) ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'The plan could not be generated.' ], 400 );
			}

			$cache[ $test ] = [ 'actions' => $actions, 'time' => time() ];
			update_post_meta( $post_id, '_mwseo_improve_plans', $cache );

			return new WP_REST_Response([
				'success' => true,
				'data' => [ 'actions' => $actions, 'cached' => false ],
			], 200 );
		}
		catch ( Exception $e ) {
			return new WP_REST_Response([ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	function rest_ai_suggest( $request ) {
		try {

			$params = $request->get_json_params();
			$post = get_post( $params[ 'id' ] );
	
			if ( !$post ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Post not found.',
				], 404 );
			}
			
			global $mwai;
			if (is_null( $mwai ) || !isset( $mwai ) ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Missing AI Engine.',
				], 500 );
			}else{
				$ai_suggestion = Meow_MWSEO_Modules_Suggestions::prompt( $post, $params[ 'field' ] );
			}

			if (empty($ai_suggestion) || is_null($ai_suggestion)) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'AI suggestion is invalid.',
				], 400 );
			}
	
			return new WP_REST_Response([
				'success' => true,
				'message' => 'OK',
				'data' => str_replace('"', '', $ai_suggestion),
			], 200 );
	
		}
		catch( Exception $e)
		{
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	/**
	 * A title and a description for Google, from the page and from what people search for. Nothing is saved.
	 */
	function rest_write_for_google( $request ) {
		$params = $request->get_json_params();
		$post = get_post( (int) ( $params['id'] ?? 0 ) );
		if ( !$post ) {
			return $this->error_response( 'This page does not exist.', 'not_found', 404 );
		}
		if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
			return $this->error_response( 'This is a feature of SEO Engine Pro.', 'no_pro', 403 );
		}
		try {
			return $this->success_response( $this->core->pro->magic_fix->write_for_google( $post, (string) ( $params['avoid'] ?? '' ) ) );
		}
		catch ( Exception $e ) {
			$this->core->log( '❌ ' . $e->getMessage() );
			return $this->error_response( $e->getMessage(), 'ai_failed', 200 );
		}
	}

	// The titles and descriptions that were changed, of one page (id) or of all of them.
	function rest_get_changes( $request ) {
		$limit = max( 1, min( 100, (int) ( $request->get_param( 'limit' ) ?: 50 ) ) );
		return $this->success_response( $this->core->changes_module->get( (int) $request->get_param( 'id' ), $limit ) );
	}

	// What Google brought before and after a day, page by page. Null without Search Console.
	function rest_get_changes_result( $request ) {
		$day = (string) $request->get_param( 'day' );
		if ( !preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return $this->error_response( 'Which day?', 'no_day' );
		}
		$google = $this->core->pro ? $this->core->pro->search_console : null;
		return $this->success_response( $google ? $google->compare_around( $day ) : null );
	}

	/**
	 * Generate a solution for a specific SEO issue
	 */
	function rest_magic_fix_generate( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];
			$issue_type = $params['issue_type'];

			$post = get_post( $post_id );
			if ( !$post ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Post not found.',
				], 404 );
			}

			// Check if AI Engine is available
			global $mwai;
			if ( is_null( $mwai ) || !isset( $mwai ) ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'AI Engine is not available. Please make sure AI Engine plugin is installed and activated.',
				], 500 );
			}

			// Use premium Magic Fix class
			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Magic Fix is not available. This is a premium feature.',
				], 500 );
			}

			$result = $this->core->pro->magic_fix->generate_solution( $post, $issue_type );

			if ( $result === false ) {
				$reason = $this->core->pro->magic_fix->last_error;
				return new WP_REST_Response([
					'success' => false,
					'message' => $reason ?: 'Could not generate solution. Please try again.',
				], 200 );
			}

			return new WP_REST_Response([
				'success' => true,
				'data' => $result
			], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ ' . $e->getMessage());
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	/**
	 * Apply a solution to fix a specific SEO issue
	 */
	function rest_magic_fix_apply( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];
			$issue_type = $params['issue_type'];
			$solution = $params['solution'];

			$post = get_post( $post_id );
			if ( !$post ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Post not found.',
				], 404 );
			}

			// Use premium Magic Fix class
			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Magic Fix is not available. This is a premium feature.',
				], 500 );
			}

			$result = $this->core->pro->magic_fix->apply_solution( $post, $issue_type, $solution );

			if ( $result === false ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Could not apply solution.',
				], 200 );
			}

			// Check if result contains an error
			if ( is_array( $result ) && isset( $result['success'] ) && $result['success'] === false ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => $result['error'] ?? 'Could not apply solution.',
				], 200 );
			}

			// Don't recalculate score here - let user run analysis when ready
			// This preserves the _mwseo_issues_fixed markers

			return new WP_REST_Response([
				'success' => true,
				'message' => 'Solution applied successfully.',
				'data' => $result
			], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ ' . $e->getMessage());
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	/**
	 * Internal Links Step 1: Extract keywords from current post
	 */
	function rest_magic_fix_internal_links_step1( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];

			$post = get_post( $post_id );
			if ( !$post ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Post not found.' ], 404 );
			}

			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Magic Fix is not available.' ], 500 );
			}

			// Call the magic_fix method for step 1
			$result = $this->core->pro->magic_fix->internal_links_step1( $post );

			return new WP_REST_Response([ 'success' => true, 'data' => $result ], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ Step 1 error: ' . $e->getMessage());
			return new WP_REST_Response([ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Internal Links Step 2: Build candidate list
	 */
	function rest_magic_fix_internal_links_step2( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];
			$keywords = $params['keywords'];

			$post = get_post( $post_id );
			if ( !$post ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Post not found.' ], 404 );
			}

			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Magic Fix is not available.' ], 500 );
			}

			$result = $this->core->pro->magic_fix->internal_links_step2( $post, $keywords );

			return new WP_REST_Response([ 'success' => true, 'data' => $result ], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ Step 2 error: ' . $e->getMessage());
			return new WP_REST_Response([ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Internal Links Step 3: AI selects top posts
	 */
	function rest_magic_fix_internal_links_step3( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];
			$candidates = $params['candidates'];

			$post = get_post( $post_id );
			if ( !$post ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Post not found.' ], 404 );
			}

			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Magic Fix is not available.' ], 500 );
			}

			$result = $this->core->pro->magic_fix->internal_links_step3( $post, $candidates );

			return new WP_REST_Response([ 'success' => true, 'data' => $result ], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ Step 3 error: ' . $e->getMessage());
			return new WP_REST_Response([ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Internal Links Step 4: Generate placements for a single post
	 */
	function rest_magic_fix_internal_links_step4( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'];
			$target_id = $params['target_id'];

			$post = get_post( $post_id );
			$target_post = get_post( $target_id );

			if ( !$post || !$target_post ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Post not found.' ], 404 );
			}

			if ( !$this->core->pro || !$this->core->pro->magic_fix ) {
				return new WP_REST_Response([ 'success' => false, 'message' => 'Magic Fix is not available.' ], 500 );
			}

			$result = $this->core->pro->magic_fix->internal_links_step4( $post, $target_post );

			return new WP_REST_Response([ 'success' => true, 'data' => $result ], 200 );

		} catch( Exception $e ) {
			$this->core->log('❌ Step 4 error: ' . $e->getMessage());
			return new WP_REST_Response([ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	function rest_generate_daily_insight( $request ) {
		// 'auto' is the Dashboard being opened, once a day at most. Without it, someone asked for another one.
		$result = $request->get_param( 'auto' ) ? $this->core->open_daily_insight() : $this->core->generate_daily_insight();
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			return $this->error_response( $result->get_error_message(), $result->get_error_code(), is_int( $status ) ? $status : 500 );
		}
		return $this->success_response( $result );
	}

	function rest_get_daily_insight( $request ) {
		$due = $this->core->is_daily_insight_due();
		$text = $this->core->get_option( 'daily_insight_text', null );
		$generated_at = $this->core->get_option( 'daily_insight_generated_at', null );

		if ( !$text ) {
			return $this->success_response( [
				'text' => null,
				'generated_at' => null,
				'generated_at_ts' => null,
				'due' => $due
			] );
		}

		// generated_at is a local "mysql" datetime; convert it to a real UTC timestamp so the
		// frontend's ago() helper (which compares against Date.now()) is timezone-correct.
		$ts = $generated_at ? strtotime( get_gmt_from_date( $generated_at ) . ' UTC' ) : null;

		return $this->success_response( [
			'text' => $text,
			'generated_at' => $generated_at,
			'generated_at_ts' => $ts,
			'due' => $due
		] );
	}

	function rest_import_data( $request ) {
		try {
			$params = $request->get_json_params();
			$plugin = $params[ 'plugin' ];

			// Not something to put back page by page.
			$this->core->changes_module->set_author( null );
			switch ( $plugin ) {
				case 'rankmath':
					$status = $this->core->import_rank_math();
					break;
				case 'yoast':
					$status = $this->core->import_yoast();
					break;
				case 'seopress':
					$status = $this->core->import_seopress();
					break;
				default:
					return new WP_REST_Response([
						'success' => true,
						'message' => 'Invalid plugin.',
					], 200 );
			}

			$posts = isset( $status['posts'] ) ? (int) $status['posts'] : 0;
			$terms = isset( $status['terms'] ) ? (int) $status['terms'] : 0;
			$redirects = isset( $status['redirects'] ) ? (int) $status['redirects'] : 0;

			// Build a separate message for posts and redirections.
			$messages = [];
			if ( $posts > 0 ) {
				$messages[] = "$posts post(s) SEO data imported.";
			}
			if ( $terms > 0 ) {
				$messages[] = "SEO data imported for $terms term(s) (categories, tags, product categories).";
			}
			if ( $redirects > 0 ) {
				$messages[] = "$redirects redirection(s) imported.";
			}
			if ( !empty( $status['settings'] ) ) {
				$messages[] = (int) $status['settings'] . ' setting(s) imported.';
			}
			if ( empty( $messages ) ) {
				$messages[] = 'Nothing new to import.';
			}
			if ( !empty( $status['notes'] ) ) {
				$messages[] = "\n\n" . __( 'Not carried over:', 'seo-engine' ) . "\n- " . implode( "\n- ", $status['notes'] );
			}

			return new WP_REST_Response([
				'success' => true,
				'message' => implode( ' ', $messages ),
				'data' => [
					'posts' => $posts,
					'terms' => $terms,
					'redirects' => $redirects,
				],
			], 200 );

		}
		catch( Exception $e)
		{
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	/**
	 * Transient prefixes holding score data. The AI analysis of a post is cached for a
	 * week under seo_engine_ai_*, the JS-rendering probe for a day under mwseo_js_render_*,
	 * and image vision results for a week under mwseo_vision_*.
	 */
	private static $score_transient_prefixes = [ 'seo_engine_ai_', 'mwseo_js_render_', 'mwseo_vision_' ];

	/**
	 * Delete every transient whose name starts with one of the given prefixes.
	 * Only transients stored in the options table can be enumerated this way, which is
	 * why callers also bump the score cache version — that covers external object caches.
	 */
	private function delete_transients_by_prefix( $prefixes ) {
		global $wpdb;
		$deleted = 0;

		foreach ( $prefixes as $prefix ) {
			$names = $wpdb->get_col( $wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $prefix ) . '%'
			) );

			foreach ( $names as $name ) {
				// Go through delete_transient() rather than deleting the rows directly, so
				// the timeout row and any object cache entry go with it.
				if ( delete_transient( substr( $name, strlen( '_transient_' ) ) ) ) {
					$deleted++;
				}
			}
		}

		return $deleted;
	}

	function rest_clear_ai_cache( $request ) {
		try {
			global $wpdb;

			// Get all posts with SEO analysis data
			$results = $wpdb->get_results(
				"SELECT post_id, meta_value
				FROM {$wpdb->postmeta}
				WHERE meta_key = '_mwseo_analysis'",
				ARRAY_A
			);

			$cleared_count = 0;

			foreach ( $results as $row ) {
				$post_id = $row['post_id'];
				$analysis = maybe_unserialize( $row['meta_value'] );

				// If analysis has AI data, remove it
				if ( is_array( $analysis ) && isset( $analysis['ai'] ) ) {
					unset( $analysis['ai'] );
					update_post_meta( $post_id, '_mwseo_analysis', $analysis );
					$cleared_count++;
				}
			}

			// Stored analysis is only half of it: the AI results also sit in transients,
			// keyed by a hash of the content. Without this, a re-analysis of unchanged
			// content would come straight back out of the cache.
			$transients_count = $this->delete_transients_by_prefix( self::$score_transient_prefixes );
			Meow_MWSEO_Score::bump_cache_version();

			$message = ( $cleared_count > 0 || $transients_count > 0 )
				? "Score cache cleared ($cleared_count post(s), $transients_count cached result(s))."
				: "No score cache found to clear.";

			return $this->success_response(
				[ 'cleared_count' => $cleared_count, 'transients_count' => $transients_count ],
				$message
			);

		} catch ( Exception $e ) {
			$this->core->log( '❌ Clear AI cache error: ' . $e->getMessage() );
			return $this->error_response( $e->getMessage(), 'clear_cache_failed', 500 );
		}
	}

	function rest_get_ai_keywords( $request ){
		try{
			$params = $request->get_json_params();
			$post = get_post( $params[ 'id' ] );
	
			if ( !$post ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Post not found.',
				], 404 );
			}
	
			$keywords = get_post_meta( $post->ID, '_mwseo_keywords', true );
	
			return new WP_REST_Response([
				'success' => true,
				'message' => 'OK',
				'data' => [
					'id_received' => $params[ 'id' ],
					'keywords' => $keywords == '' ? [] : $keywords,
				]
			], 200 );
	
		}
		catch( Exception $e)
		{
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	function rest_get_post_statuses( $request ) {
		$post_type = $request->get_param('type');

		if( empty($post_type) ) {
			return new WP_REST_Response([
				'success' => true,
				'data' => [],
			], 200 );
		}

		$type_to_domain = [
			'product' => 'woocommerce',
		];

		$statuses = get_post_stati( [] , 'objects' );

		$status_list = [];
		foreach ( $statuses as $status ) {
			$domain = $status->label_count["domain"] ?? 'core';

			if( $domain === 'core' || ( isset($type_to_domain[$post_type]) && $domain === $type_to_domain[$post_type] ) ) {
				$status_list[] = [
					'slug' => $status->name,
					'name' => $status->label,
				];
			}
		}

		return new WP_REST_Response([
			'success' => true,
			'data' => $status_list
		], 200 );
	}
	
	function rest_get_score_factors() {
		try {
			global $mwseo_score;
			
			if ( !$mwseo_score ) {
				return new WP_REST_Response([
					'success' => false,
					'message' => 'Score module not initialized.',
				], 500 );
			}
			
			$factors = $mwseo_score->get_score_factors();
			
			return new WP_REST_Response([
				'success' => true,
				'data' => $factors
			], 200 );
		}
		catch( Exception $e ) {
			return new WP_REST_Response([
				'success' => false,
				'message' => $e->getMessage(),
			], 500 );
		}
	}

	function rest_get_languages() {
		// Polylang / Bogo; empty when no supported multilingual plugin is active.
		return new WP_REST_Response([
			'success' => true,
			'languages' => $this->core->get_available_languages(),
		], 200 );
	}

	#region Robots.txt
	function rest_get_robots_txt() {
		$robots = $this->core->get_robots_txt();

		$robotsTxt = $robots['content'] ?? '';
		$source    = $robots['source'] ?? 'default';

		
		return new WP_REST_Response( [ 'success' => true, 'data' => $robotsTxt, 'source' => $source ], 200 );
	}

	function rest_update_robots_txt( $request) {
		
		
		$params = $request->get_json_params();
		$content = $params['content'] ?? '';

		if ( empty( $content ) ) {
			return new WP_REST_Response( [ 
				'success' => false, 
				'message' => 'Content is empty. Please provide valid content.'
			], 400 );
		}

		// Validate the content (basic validation)
		if ( strlen( $content ) > 5000 ) {
			return new WP_REST_Response( [ 
				'success' => false, 
				'message' => 'Content is too long. Please limit it to 5000 characters.'
			], 400 );
		}
		
		$result = $this->core->set_robots_txt( $content );
		
		if ($result === false) {
			return new WP_REST_Response( [ 
				'success' => false, 
				'message' => 'Could not write to robots.txt file. Please check file permissions.'
			], 500 );
		}
		
		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	function rest_ai_generate_robots_txt( $request ) {
		try {
			$params  = $request->get_json_params();

			$prompt  = empty( $params['prompt'] ) ? 'Generate a robots.txt file for a WordPress website.' : $params['prompt'];
			$content = $params['content'];

			if ( empty( $prompt ) ) {
				return new WP_REST_Response( [ 
					'success' => false, 
					'message' => 'Prompt is empty. Please provide a valid prompt.'
				], 400 );
			}

			global $mwai;
			if (is_null( $mwai ) || !isset( $mwai ) ) {
				return new WP_REST_Response( [ 
					'success' => false, 
					'message' => 'Missing AI Engine.'
				], 500 );
			}

			// Gather the necessary data for the prompt
			$site_url          = get_site_url();
			$site_name         = get_bloginfo( 'name' );
			$site_description  = get_bloginfo( 'description' );
			$site_language     = get_option( 'WPLANG' );
			$site_admin_email  = get_option( 'admin_email' );
			$site_post_types   = get_post_types( [ 'public' => true ], 'names' );
			$site_categories   = get_categories( [ 'hide_empty' => false ] );
			$site_taxonomies   = get_taxonomies( [ 'public' => true ], 'names' );
			$site_sitemap      = get_option( 'home' ) . '/sitemap.xml';
			$site_last_updated = date( 'Y-m-d H:i:s' );

			$site_data = [
				'site_url'          => $site_url,
				'site_name'         => $site_name,
				'site_description'  => $site_description,
				'site_language'     => $site_language,
				'site_admin_email'  => $site_admin_email,
				'site_post_types'   => implode( ', ', $site_post_types ),
				'site_categories'   => implode( ', ', wp_list_pluck( $site_categories, 'name' ) ),
				'site_taxonomies'   => implode( ', ', $site_taxonomies ),
				'site_sitemap'      => $site_sitemap,
				'site_last_updated' => $site_last_updated,
			];

			$site_data_json = json_encode( $site_data, JSON_PRETTY_PRINT );


			$instructions = "Generate a robots.txt file for a WordPress website. The content should be SEO optimized. Here are the details of the website:\n\n";
			$instructions .= "Website Data:\n";
			$instructions .= $site_data_json . "\n\n";
			$instructions .= "Here is the prompt from the user:\n";
			$instructions .= $prompt . "\n\n";
			$instructions .= "The current content of the robots.txt file is:\n";
			$instructions .= $content . "\n\n";
			$instructions .= "Please generate a robots.txt file based on the above information. Don't include any explanations, just provide the raw text of the robots.txt file. No quotes, no code blocks, just the text. The content should be SEO optimized and follow best practices for a WordPress website.\n\n";

			$robots_txt = $mwai->simpleTextQuery( $instructions, $this->core->ai_params() );
			if ( empty( $robots_txt ) || is_null( $robots_txt ) ) {
				return new WP_REST_Response( [ 
					'success' => false, 
					'message' => 'AI suggestion is invalid.'
				], 400 );
			}

			// Validate the generated robots.txt content
			if ( strlen( $robots_txt ) > 5000 ) {
				return new WP_REST_Response( [ 
					'success' => false, 
					'message' => 'Generated content is too long. Please limit it to 5000 characters.'
				], 400 );
			}

			// Send the generated robots.txt content back to the client
			return new WP_REST_Response( [ 
				'success' => true, 
				'message' => 'OK', 
				'data' => $robots_txt 
			], 200 );
			
		} catch (Exception $e) {
			return new WP_REST_Response( [ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	#endregion

	#region LLMs.txt
	function rest_get_llms_txt() {
		$llms = $this->core->get_llms_txt();

		$llmsTxt = $llms['content'] ?? '';
		$source  = $llms['source'] ?? 'default';

		
		return new WP_REST_Response( [ 'success' => true, 'data' => $llmsTxt, 'source' => $source ], 200 );
	}

	function rest_update_llms_txt( $request ) {
		$params  = $request->get_json_params();
		$content = $params['content'] ?? '';

		// Validate the content (basic validation)
		if ( strlen( $content ) > 50000 ) {
			return new WP_REST_Response( [ 
				'success' => false, 
				'message' => 'Content is too long. Please limit it to 50000 characters.'
			], 400 );
		}
		
		$result = $this->core->set_llms_txt( $content );
		
		if ( $result === false ) {
			return new WP_REST_Response( [ 
				'success' => false, 
				'message' => 'Could not write to llms.txt file. Please check file permissions.'
			], 500 );
		}
		
		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	function rest_delete_llms_txt( $request ) {
		$result = $this->core->delete_llms_txt();

		if ( $result === false ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Could not delete the llms.txt file. It may not exist or the file is not writable.'
			], 500 );
		}

		return new WP_REST_Response( [ 'success' => true ], 200 );
	}

	function rest_ai_generate_llms_txt( $request ) {
		try {
			$params  = $request->get_json_params();
			$notes   = isset( $params['notes'] ) ? trim( (string) $params['notes'] ) : '';

			global $mwai;
			if ( is_null( $mwai ) || !isset( $mwai ) ) {
				return new WP_REST_Response( [
					'success' => false,
					'message' => 'Missing AI Engine.'
				], 500 );
			}

			$payload = $this->collect_llms_content();

			$payload_json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			$instructions  = "You are generating an llms.txt index file for a website, following the llmstxt.org specification.\n\n";
			$instructions .= "Output ONLY raw markdown (no preamble, no code fences, no commentary). The exact structure MUST be:\n\n";
			$instructions .= "# {site_name}\n\n";
			$instructions .= "> One-sentence summary that helps an AI decide whether to fetch more from this site. Factual, concrete, no marketing fluff.\n\n";
			$instructions .= "## Pages\n";
			$instructions .= "* [Title](URL): One-line factual description (max ~120 chars).\n";
			$instructions .= "...\n\n";
			$instructions .= "## Articles\n";
			$instructions .= "* [Title](URL): One-line factual description.\n";
			$instructions .= "...\n\n";
			$instructions .= "## Optional\n";
			$instructions .= "* [Title](URL): One-line factual description.\n";
			$instructions .= "...\n\n";
			$instructions .= "Rules:\n";
			$instructions .= "- Use the titles and URLs from the JSON below EXACTLY as provided. Do not invent links. Do not rewrite titles.\n";
			$instructions .= "- Only the one-line descriptions are yours to write.\n";
			$instructions .= "- Descriptions must be specific to that page, not generic. Mention the actual topic or purpose.\n";
			$instructions .= "- Use the page excerpt as a guide for the description, but rewrite it tightly. No jargon. No em-dashes.\n";
			$instructions .= "- Write in the same language as the site content.\n";
			$instructions .= "- If a section has no entries in the JSON, omit that section entirely.\n";
			$instructions .= "- Keep the total file under 8KB.\n";

			if ( !empty( $notes ) ) {
				$instructions .= "\nAdditional tone notes from the site owner (do not let these override the structure rules):\n";
				$instructions .= $notes . "\n";
			}

			$instructions .= "\nSite + content JSON:\n";
			$instructions .= $payload_json . "\n";

			$llms_txt = $mwai->simpleTextQuery( $instructions, $this->core->ai_params() );
			if ( empty( $llms_txt ) || is_null( $llms_txt ) ) {
				return new WP_REST_Response( [
					'success' => false,
					'message' => 'AI suggestion is invalid.'
				], 400 );
			}

			// Strip leading/trailing code fences if the model added them despite instructions.
			$llms_txt = trim( $llms_txt );
			$llms_txt = preg_replace( '/^```[a-zA-Z]*\s*\n/', '', $llms_txt );
			$llms_txt = preg_replace( '/\n```\s*$/', '', $llms_txt );

			if ( strlen( $llms_txt ) > 50000 ) {
				return new WP_REST_Response( [
					'success' => false,
					'message' => 'Generated content is too long. Please limit it to 50000 characters.'
				], 400 );
			}

			return new WP_REST_Response( [
				'success' => true,
				'message' => 'OK',
				'data'    => $llms_txt
			], 200 );

		} catch ( Exception $e ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	/**
	 * Build the structured content payload the AI uses to write an llms.txt:
	 * site identity + a deduped list of Pages, Articles, Optional.
	 *
	 * Sources blended: front/blog page, main-menu pages, top-level pages by menu_order
	 * (Pages tier); top SEO-scored posts merged with top GSC pages if available
	 * (Articles tier); recent posts (Optional tier). All deduped by URL.
	 */
	private function collect_llms_content() {
		$site_url  = get_site_url();
		$site_name = get_bloginfo( 'name' );
		$site_desc = get_bloginfo( 'description' );

		$pages     = [];
		$articles  = [];
		$optional  = [];
		$seen      = [];

		$add = function( &$bucket, $url, $title, $excerpt ) use ( &$seen ) {
			if ( empty( $url ) || empty( $title ) ) return;
			$url = $this->normalize_url( $url );
			if ( isset( $seen[ $url ] ) ) return;
			$seen[ $url ] = true;
			$bucket[] = [
				'title'   => $this->shorten( $title, 90 ),
				'url'     => $url,
				'excerpt' => $this->shorten( $excerpt, 240 ),
			];
		};

		// ---- Pages tier ----------------------------------------------------
		// Front page (if static), blog page, then main-menu pages, then top-level pages by menu_order.
		$front_id = (int) get_option( 'page_on_front' );
		$blog_id  = (int) get_option( 'page_for_posts' );
		if ( $front_id ) {
			$p = get_post( $front_id );
			if ( $p ) $add( $pages, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
		}
		if ( $blog_id && $blog_id !== $front_id ) {
			$p = get_post( $blog_id );
			if ( $p ) $add( $pages, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
		}

		$menu_items = $this->fetch_primary_menu_pages();
		foreach ( $menu_items as $p ) {
			$add( $pages, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
		}

		$top_pages = get_posts( [
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'orderby'        => 'menu_order title',
			'order'          => 'ASC',
			'post_parent'    => 0,
		] );
		foreach ( $top_pages as $p ) {
			$add( $pages, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
			if ( count( $pages ) >= 12 ) break;
		}

		// ---- Articles tier -------------------------------------------------
		// Top GSC pages first (if available), then top SEO-scored posts.
		$gsc_pages = [];
		if ( method_exists( $this->core, 'get_gsc_top_pages' ) ) {
			$gsc_pages = $this->core->get_gsc_top_pages( [ 'days' => 28, 'limit' => 15 ] );
			if ( !is_array( $gsc_pages ) ) $gsc_pages = [];
		}
		foreach ( $gsc_pages as $row ) {
			$post_id = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
			$url     = isset( $row['url'] ) ? (string) $row['url'] : '';
			$title   = isset( $row['post_title'] ) && !empty( $row['post_title'] ) ? $row['post_title'] : '';
			$excerpt = '';
			if ( $post_id ) {
				$p = get_post( $post_id );
				if ( $p ) {
					if ( empty( $title ) ) $title = $this->core->get_seo_title( $p );
					$excerpt = $this->core->get_seo_excerpt( $p );
				}
			}
			$add( $articles, $url, $title, $excerpt );
			if ( count( $articles ) >= 12 ) break;
		}

		if ( count( $articles ) < 12 ) {
			$scored = $this->core->get_all_posts_with_seo_score();
			if ( is_array( $scored ) ) {
				usort( $scored, function( $a, $b ) {
					return (int) ( $b['score'] ?? 0 ) - (int) ( $a['score'] ?? 0 );
				} );
				foreach ( $scored as $row ) {
					if ( (int) ( $row['score'] ?? 0 ) < 60 ) break;
					$pid = (int) ( $row['id'] ?? 0 );
					if ( !$pid ) continue;
					$p = get_post( $pid );
					if ( !$p || $p->post_status !== 'publish' ) continue;
					$add( $articles, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
					if ( count( $articles ) >= 12 ) break;
				}
			}
		}

		// ---- Optional tier -------------------------------------------------
		$recent = wp_get_recent_posts( [
			'numberposts' => 15,
			'post_status' => 'publish',
		], OBJECT );
		if ( is_array( $recent ) ) {
			foreach ( $recent as $p ) {
				$add( $optional, get_permalink( $p ), $this->core->get_seo_title( $p ), $this->core->get_seo_excerpt( $p ) );
				if ( count( $optional ) >= 8 ) break;
			}
		}

		return [
			'site_name'        => $site_name,
			'site_url'         => $site_url,
			'site_description' => $site_desc,
			'pages'            => $pages,
			'articles'         => $articles,
			'optional'         => $optional,
		];
	}

	private function fetch_primary_menu_pages() {
		$locations = get_nav_menu_locations();
		$menu = null;
		foreach ( [ 'primary', 'main', 'top', 'header' ] as $slug ) {
			if ( !empty( $locations[ $slug ] ) ) {
				$menu = wp_get_nav_menu_object( $locations[ $slug ] );
				if ( $menu ) break;
			}
		}
		if ( !$menu && !empty( $locations ) ) {
			$first = reset( $locations );
			$menu = wp_get_nav_menu_object( $first );
		}
		if ( !$menu ) return [];

		$items = wp_get_nav_menu_items( $menu->term_id );
		if ( !is_array( $items ) ) return [];

		$posts = [];
		foreach ( $items as $item ) {
			if ( $item->object === 'page' || $item->object === 'post' ) {
				$p = get_post( $item->object_id );
				if ( $p && $p->post_status === 'publish' ) $posts[] = $p;
			}
			if ( count( $posts ) >= 10 ) break;
		}
		return $posts;
	}

	private function normalize_url( $url ) {
		$url = trim( (string) $url );
		// Some GSC URLs come with a trailing slash mismatch; keep them as-is but strip fragments.
		return preg_replace( '/#.*$/', '', $url );
	}

	private function shorten( $text, $max ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( $text === '' ) return '';
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) <= $max : strlen( $text ) <= $max ) {
			return $text;
		}
		if ( function_exists( 'mb_substr' ) ) {
			return rtrim( mb_substr( $text, 0, $max ) );
		}
		return rtrim( substr( $text, 0, $max ) );
	}

	#endregion

	#region Sitemap

	function rest_sitemap_generate() {
		try {
			$res = $this->core->generate_sitemap();
			return new WP_REST_Response( [
				'success' => true,
				'data' => $res
			], 200 );
		} catch ( Exception $e ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	#endregion

	#region Redirects + 404

	private function get_redirects_module() {
		if ( !$this->core->redirects_module ) {
			return null;
		}
		return $this->core->redirects_module;
	}

	function rest_schema_yoast_faq_count( $request ) {
		return new WP_REST_Response( [ 'success' => true, 'data' => [ 'count' => $this->core->get_schema_module()->count_yoast_faq_posts() ] ], 200 );
	}

	function rest_schema_yoast_faq_convert( $request ) {
		$result = $this->core->get_schema_module()->convert_yoast_faq_posts( 20 );
		return new WP_REST_Response( [ 'success' => true, 'data' => $result ], 200 );
	}

	function rest_schema_maps_link( $request ) {
		$link = $request->get_json_params()['link'] ?? '';
		$coordinates = is_string( $link ) ? $this->core->get_schema_module()->coordinates_from_maps_link( $link ) : '';
		return new WP_REST_Response( [ 'success' => true, 'data' => [ 'coordinates' => $coordinates ] ], 200 );
	}

	function rest_schema_preview( $request ) {
		$params = $request->get_json_params();
		$types = $this->core->get_schema_module()->types;
		$post_type = sanitize_key( $params['post_type'] ?? '' );
		$type = $params['type'] ?? '';
		if ( !post_type_exists( $post_type ) || !$types->handles( $type ) ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => __( 'Unknown post type or schema type.', 'seo-engine' ) ], 400 );
		}
		$mapping = isset( $params['mapping'] ) && is_array( $params['mapping'] ) ? $params['mapping'] : null;
		return new WP_REST_Response( [ 'success' => true, 'data' => $types->preview( $post_type, $type, $mapping, (int) ( $params['post_id'] ?? 0 ) ) ], 200 );
	}

	function rest_redirects_list( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$type = isset( $params['type'] ) && $params['type'] === 'not_found' ? 'not_found' : 'rule';

			$args = array(
				'search' => isset( $params['search'] ) ? (string) $params['search'] : '',
				'sort' => isset( $params['sort'] ) ? (string) $params['sort'] : null,
				'order' => isset( $params['order'] ) ? (string) $params['order'] : 'DESC',
				'page' => isset( $params['page'] ) ? intval( $params['page'] ) : 1,
				'limit' => isset( $params['limit'] ) ? intval( $params['limit'] ) : 50,
			);
			if ( $args['sort'] === null ) { unset( $args['sort'] ); }

			if ( $type === 'not_found' ) {
				$args['include_ignored'] = !empty( $params['include_ignored'] );
				$args['include_probes'] = !empty( $params['include_probes'] );
				$data = $mod->list_404s( $args );
			} else {
				if ( isset( $params['enabled'] ) && $params['enabled'] !== '' && $params['enabled'] !== null ) {
					$args['enabled'] = (int) (bool) $params['enabled'];
				}
				$data = $mod->list_redirects( $args );
			}

			return $this->success_response( $data );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_save( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$result = $mod->save_redirect( $params );
			if ( is_wp_error( $result ) ) {
				$status = $result->get_error_code() === 'pro_required' ? 403 : 400;
				return $this->error_response( $result->get_error_message(), $result->get_error_code(), $status );
			}
			return $this->success_response( $result );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_delete( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$ids = isset( $params['ids'] ) ? $params['ids'] : ( isset( $params['id'] ) ? array( $params['id'] ) : array() );
			$count = $mod->delete_redirects( $ids );
			return $this->success_response( array( 'deleted' => $count ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_bulk( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$action = isset( $params['action'] ) ? (string) $params['action'] : '';
			$ids = isset( $params['ids'] ) ? $params['ids'] : array();
			if ( !in_array( $action, array( 'enable', 'disable', 'delete' ), true ) ) {
				return $this->error_response( 'Unknown bulk action.', 'invalid_action', 400 );
			}
			$count = $mod->bulk_redirects( $action, $ids );
			return $this->success_response( array( 'affected' => $count ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_404_convert( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			if ( $id <= 0 ) {
				return $this->error_response( 'Missing 404 entry id.', 'invalid_id', 400 );
			}
			$extra = array(
				'target_url' => isset( $params['target_url'] ) ? (string) $params['target_url'] : '',
				'status_code' => isset( $params['status_code'] ) ? intval( $params['status_code'] ) : 301,
				'notes' => isset( $params['notes'] ) ? (string) $params['notes'] : 'Created from 404 log',
			);
			$result = $mod->convert_404( $id, $extra );
			if ( is_wp_error( $result ) ) {
				return $this->error_response( $result->get_error_message(), $result->get_error_code(), 400 );
			}
			return $this->success_response( $result );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_404_ignore( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$ids = isset( $params['ids'] ) ? $params['ids'] : ( isset( $params['id'] ) ? array( $params['id'] ) : array() );
			$ignored = !isset( $params['ignored'] ) ? true : (bool) $params['ignored'];
			$count = $mod->ignore_404( $ids, $ignored );
			return $this->success_response( array( 'affected' => $count ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_redirects_404_clear( $request ) {
		try {
			$mod = $this->get_redirects_module();
			if ( !$mod ) { return $this->error_response( 'Redirects module unavailable.', 'no_module', 500 ); }

			$params = $request->get_json_params();
			$mode = isset( $params['mode'] ) ? (string) $params['mode'] : 'all';
			if ( $mode === 'ids' ) {
				$ids = isset( $params['ids'] ) ? $params['ids'] : array();
				$count = $mod->delete_404s( $ids );
			} else {
				$older_than = isset( $params['older_than_days'] ) ? intval( $params['older_than_days'] ) : 0;
				$count = $mod->clear_404s( $older_than );
			}
			return $this->success_response( array( 'deleted' => $count ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	#endregion

	#region AI Visibility

	private function get_ai_visibility_module() {
		$mod = $this->core->ai_visibility();
		// The module object exists even when the feature is off, but its tables
		// do not, so anything that touches them must check is_enabled() first.
		return ( $mod && $mod->is_enabled() ) ? $mod : null;
	}

	function rest_ai_visibility_config( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			return $this->success_response( array(
				'overview' => $mod->get_overview(),
				'surfaces' => $mod->get_surfaces(),
				'options'  => $mod->get_surfaces_options(),
				'cost'     => $mod->estimate_scan_cost( 1 ),
			) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_save_surfaces( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$surfaces = isset( $params['surfaces'] ) ? $params['surfaces'] : array();
			return $this->success_response( array( 'surfaces' => $mod->save_surfaces( $surfaces ) ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_brands( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			return $this->success_response( array( 'brands' => $mod->list_brands() ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_save_brand( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$result = $mod->save_brand( $request->get_json_params() );
			if ( is_wp_error( $result ) ) {
				return $this->error_response( $result->get_error_message(), $result->get_error_code(), 400 );
			}
			return $this->success_response( array( 'brand' => $result ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_delete_brand( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			return $this->success_response( array( 'deleted' => $mod->delete_brand( $id ) ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_brand_detail( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			$brand = $mod->get_brand( $id );
			if ( !$brand ) { return $this->error_response( 'Brand not found.', 'not_found', 404 ); }
			return $this->success_response( array(
				'brand'       => $brand,
				'queries'     => $mod->get_brand_queries( $id ),
				'competitors' => $mod->get_brand_competitors( $id ),
				'transcripts' => $mod->get_brand_transcripts( $id ),
				'timeseries'  => $mod->get_brand_timeseries( $id ),
				'elsewhere'   => $mod->get_brand_elsewhere( $id ),
			) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_generate_queries( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$result = $mod->generate_queries( $request->get_json_params() );
			if ( is_wp_error( $result ) ) {
				return $this->error_response( $result->get_error_message(), $result->get_error_code(), 400 );
			}
			return $this->success_response( array( 'queries' => $result ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_scan_plan( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			$plan = $mod->build_scan_plan( $id );
			if ( is_wp_error( $plan ) ) {
				return $this->error_response( $plan->get_error_message(), $plan->get_error_code(), 400 );
			}
			return $this->success_response( $plan );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_scan_one( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			$query = isset( $params['query'] ) ? (string) $params['query'] : '';
			$surface = isset( $params['surface'] ) && is_array( $params['surface'] ) ? $params['surface'] : array();
			$batch = isset( $params['batch'] ) ? (string) $params['batch'] : '';
			$result = $mod->scan_one( $id, $query, $surface, $batch );
			if ( is_wp_error( $result ) ) {
				return $this->error_response( $result->get_error_message(), $result->get_error_code(), 400 );
			}
			return $this->success_response( $result );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	function rest_ai_visibility_scan_finalize( $request ) {
		try {
			$mod = $this->get_ai_visibility_module();
			if ( !$mod ) { return $this->error_response( 'AI Visibility module unavailable.', 'no_module', 500 ); }
			$params = $request->get_json_params();
			$id = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
			return $this->success_response( array( 'brand' => $mod->finalize_scan( $id ) ) );
		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'exception', 500 );
		}
	}

	#endregion

	#region Analytics

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_posts_visitor_series( $request ) {
		$params = $request->get_json_params();
		$post_ids = isset( $params['post_ids'] ) && is_array( $params['post_ids'] ) ? $params['post_ids'] : array();
		$days = isset( $params['days'] ) ? (int) $params['days'] : 30;
		return new WP_REST_Response( [
			'success' => true,
			'data' => $this->core->get_posts_visitor_series( $post_ids, $days )
		], 200 );
	}

	function rest_get_analytics_data( $request ) {
		try {
			$params = $request->get_json_params();
			$args = array(
				'post_id' => isset( $params['post_id'] ) ? intval( $params['post_id'] ) : null,
				'start_date' => isset( $params['start_date'] ) ? $params['start_date'] : null,
				'end_date' => isset( $params['end_date'] ) ? $params['end_date'] : null,
				'group_by' => isset( $params['group_by'] ) ? $params['group_by'] : 'day',
				'limit' => isset( $params['limit'] ) ? intval( $params['limit'] ) : 100
			);
			$data = $this->core->get_analytics_data( $args );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_analytics_summary( $request ) {
		try {
			$params = $request->get_json_params();
			$start_date = isset( $params['start_date'] ) ? $params['start_date'] : null;
			$end_date = isset( $params['end_date'] ) ? $params['end_date'] : null;
			$data = $this->core->get_analytics_summary( $start_date, $end_date );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_get_chatbot_visits( $request ) {
		$params = $request->get_json_params();
		$day = function( $name, $default ) use ( $params ) {
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $params[ $name ] ?? '' ) ) ? $params[ $name ] : $default;
		};
		try {
			$chatbots = new Meow_MWSEO_Modules_Chatbots( $this->core );
			$data = $chatbots->get_report( $day( 'start_date', wp_date( 'Y-m-d', strtotime( '-27 days' ) ) ), $day( 'end_date', wp_date( 'Y-m-d' ) ) );
			return new WP_REST_Response( [ 'success' => true, 'data' => $data ], 200 );
		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [ 'success' => false, 'message' => $e->getMessage() ], 500 );
		}
	}

	function rest_get_analytics_realtime( $request ) {
		// Realtime is a bonus card, never a reason to fail the whole dashboard.
		try {
			$data = $this->core->get_analytics_realtime_data();
		} catch ( Exception $e ) {
			$data = array();
		}

		return new WP_REST_Response( [
			'success' => true,
			'data' => $data
		], 200 );
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_top_posts( $request ) {
		try {
			$params = $request->get_json_params();
			$args = array(
				'start_date' => isset( $params['start_date'] ) ? $params['start_date'] : null,
				'end_date' => isset( $params['end_date'] ) ? $params['end_date'] : null,
				'limit' => isset( $params['limit'] ) ? intval( $params['limit'] ) : 10
			);
			$data = $this->core->get_top_posts( $args );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_get_ai_agents_summary( $request ) {
		try {
			$params = $request->get_json_params();
			$start_date = isset( $params['start_date'] ) ? $params['start_date'] : null;
			$end_date = isset( $params['end_date'] ) ? $params['end_date'] : null;
			$data = $this->core->get_ai_agents_summary( $start_date, $end_date );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_get_ai_agent_details( $request ) {
		try {
			$params = $request->get_json_params();
			$bot_name = isset( $params['bot_name'] ) ? $params['bot_name'] : null;
			$start_date = isset( $params['start_date'] ) ? $params['start_date'] : null;
			$end_date = isset( $params['end_date'] ) ? $params['end_date'] : null;
			
			if ( !$bot_name ) {
				return new WP_REST_Response( [
					'success' => false,
					'message' => 'Bot name is required'
				], 400 );
			}

			$data = $this->core->get_ai_agent_details( $bot_name, $start_date, $end_date );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_get_ai_agents_by_post( $request ) {
		try {
			$params = $request->get_json_params();
			$post_id = isset( $params['post_id'] ) ? intval( $params['post_id'] ) : null;
			$days = isset( $params['days'] ) ? intval( $params['days'] ) : 30;

			if ( !$post_id ) {
				return new WP_REST_Response( [
					'success' => false,
					'message' => 'Post ID is required'
				], 400 );
			}

			$data = $this->core->get_ai_agents_by_post( $post_id, $days );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		}
		catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => $e->getMessage()
			], 500 );
		}
	}

	function rest_check_google_analytics_authenticated() {
		$is_authenticated = $this->core->get_is_authenticated();
		return new WP_REST_Response( [
			'success' => true,
			'is_authenticated' => $is_authenticated,
		], 200 );
	}

	function rest_get_google_analytics_auth() {
		$auth_url = $this->core->get_google_auth_url();
		if ( $auth_url ) {
			return new WP_REST_Response( [
				'success' => true,
				'auth_url' => $auth_url
			], 200 );
		}
		else {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Failed to get Google Analytics redirect URL.'
			], 500 );
		}
	}

	function rest_unlink_google_analytics() {
		$res = $this->core->unlink_google_analytics();
		if ( $res ) {
			return new WP_REST_Response( [
				'success' => true,
				'message' => 'Google Analytics unlinked successfully.'
			], 200 );
		}
		else {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Failed to unlink Google Analytics.'
			], 500 );
		}
	}

	function rest_check_gsc_authenticated() {
		return new WP_REST_Response( [
			'success' => true,
			'is_authenticated' => $this->core->is_gsc_authenticated(),
			'property' => $this->core->pro && $this->core->pro->search_console
				? $this->core->pro->search_console->get_property() : '',
		], 200 );
	}

	function rest_get_gsc_auth() {
		$auth_url = $this->core->get_gsc_auth_url();
		if ( $auth_url ) {
			return new WP_REST_Response( [
				'success' => true,
				'auth_url' => $auth_url
			], 200 );
		}
		return new WP_REST_Response( [
			'success' => false,
			'message' => 'Search Console requires Pro and your Google Client ID/Secret in settings.'
		], 500 );
	}

	function rest_unlink_gsc() {
		$res = $this->core->unlink_gsc();
		if ( $res ) {
			return new WP_REST_Response( [
				'success' => true,
				'message' => 'Google Search Console unlinked successfully.'
			], 200 );
		}
		return new WP_REST_Response( [
			'success' => false,
			'message' => 'Failed to unlink Google Search Console.'
		], 500 );
	}

	function rest_list_gsc_properties() {
		$properties = $this->core->list_gsc_properties();
		$last_error = '';
		if ( $this->core->pro && $this->core->pro->search_console ) {
			$last_error = $this->core->pro->search_console->get_last_error() ?: '';
		}
		return new WP_REST_Response( [
			'success' => true,
			'properties' => $properties,
			'last_error' => $last_error,
		], 200 );
	}

	function rest_set_gsc_property( $request ) {
		$params = $request->get_json_params();
		$property = isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : '';
		if ( empty( $property ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'property is required.'
			], 400 );
		}
		$this->core->set_gsc_property( $property );
		return new WP_REST_Response( [
			'success' => true,
			'property' => $property,
			'tracked' => $this->core->pro && $this->core->pro->search_console
				? $this->core->pro->search_console->get_tracked_properties() : [],
			'message' => 'Active Search Console property updated.'
		], 200 );
	}

	function rest_get_gsc_movers( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 4,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		$movers = $this->core->get_gsc_page_movers( $args );
		foreach ( [ 'risers', 'fallers' ] as $way ) {
			if ( !empty( $movers[ $way ] ) ) $movers[ $way ] = $this->add_images( $movers[ $way ] );
		}
		return new WP_REST_Response( [ 'success' => true, 'data' => $movers ], 200 );
	}

	// The pictures of the pages, for the short lists of the Dashboard.
	private function add_images( $rows ) {
		return array_map( function( $row ) {
			$row['image'] = empty( $row['post_id'] ) ? null : ( get_the_post_thumbnail_url( $row['post_id'], 'thumbnail' ) ?: null );
			return $row;
		}, $rows );
	}

	function rest_get_gsc_timeseries( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_timeseries( $args ) ], 200 );
	}

	function rest_get_gsc_summary( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_summary( $args ) ], 200 );
	}

	function rest_get_gsc_quick_wins( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'min_impressions' => isset( $params['min_impressions'] ) ? (int) $params['min_impressions'] : 50,
			'limit_per_category' => isset( $params['limit_per_category'] ) ? (int) $params['limit_per_category'] : 3,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( $this->core->get_gsc_quick_wins( $args ), 200 );
	}

	function rest_get_gsc_ai_performance( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 10,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( $this->core->get_gsc_ai_performance( $args ), 200 );
	}

	function rest_get_gsc_top_pages( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 10,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		$pages = $this->core->get_gsc_top_pages( $args );
		return new WP_REST_Response( [ 'success' => true, 'data' => $args['limit'] <= 10 ? $this->add_images( $pages ) : $pages ], 200 );
	}

	function rest_get_gsc_top_queries( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 10,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_top_queries( $args ) ], 200 );
	}

	function rest_get_gsc_post_metrics_map( $request ) {
		$days = $request->get_param( 'days' ) ? (int) $request->get_param( 'days' ) : 28;
		$args = [ 'days' => $days, 'fresh' => !empty( $request->get_param( 'fresh' ) ) ];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_post_metrics_map( $args ) ], 200 );
	}

	function rest_get_gsc_post_pulse( $request ) {
		$post_id = (int) $request->get_param( 'post_id' );
		if ( !$post_id ) {
			return $this->error_response( 'Missing post_id', 'no_post_id' );
		}
		$days = $request->get_param( 'days' ) ? (int) $request->get_param( 'days' ) : 28;
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_post_pulse( $post_id, $days ) ], 200 );
	}

	function rest_get_gsc_breakdown( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 12,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_search_breakdown( $args ) ], 200 );
	}

	function rest_get_gsc_pages_with_issues( $request ) {
		$params = $request->get_json_params();
		$args = [
			'days' => isset( $params['days'] ) ? (int) $params['days'] : 28,
			'limit' => isset( $params['limit'] ) ? (int) $params['limit'] : 12,
			'property' => isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : null,
			'fresh' => !empty( $params['fresh'] ),
		];
		return new WP_REST_Response( [ 'success' => true, 'data' => $this->core->get_gsc_pages_with_issues( $args ) ], 200 );
	}

	function rest_toggle_gsc_tracked( $request ) {
		$params = $request->get_json_params();
		$property = isset( $params['property'] ) ? sanitize_text_field( $params['property'] ) : '';
		$tracked = isset( $params['tracked'] ) ? (bool) $params['tracked'] : false;
		if ( empty( $property ) ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'property is required.'
			], 400 );
		}
		$ok = $this->core->toggle_gsc_tracked_property( $property, $tracked );
		if ( !$ok ) {
			return new WP_REST_Response( [
				'success' => false,
				'message' => 'Could not change tracked state — the active default cannot be untracked.'
			], 400 );
		}
		return new WP_REST_Response( [
			'success' => true,
			'tracked' => $this->core->pro && $this->core->pro->search_console
				? $this->core->pro->search_console->get_tracked_properties() : [],
		], 200 );
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_google_analytics_data( $request ) {
		try {
			$params = $request->get_json_params();
			$args = array(
				'start_date' => isset( $params['start_date'] ) ? $params['start_date'] : null,
				'end_date' => isset( $params['end_date'] ) ? $params['end_date'] : null,
				'group_by' => isset( $params['group_by'] ) ? $params['group_by'] : 'day',
				'limit' => isset( $params['limit'] ) ? intval( $params['limit'] ) : 100
			);
			$data = $this->core->get_google_analytics_data( $args );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data,
				'has_error' => false,
				'error_message' => null
			], 200 );

		}
		catch ( Exception $e ) {
			// Return error in the same format as success, but with has_error flag
			return new WP_REST_Response( [
				'success' => true,
				'data' => array(),
				'has_error' => true,
				'error_message' => $e->getMessage()
			], 200 );
		}
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_google_analytics_summary( $request ) {
		try {
			$params = $request->get_json_params();

			$start_date = isset( $params['start_date'] ) ? $params['start_date'] : null;
			$end_date = isset( $params['end_date'] ) ? $params['end_date'] : null;

			$data = $this->core->get_google_analytics_summary( $start_date, $end_date );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data,
				'has_error' => false,
				'error_message' => null
			], 200 );

		} catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => true,
				'data' => array(),
				'has_error' => true,
				'error_message' => $e->getMessage()
			], 200 );
		}
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_google_analytics_top_posts( $request ) {
		try {
			$params = $request->get_json_params();

			$args = array(
				'start_date' => isset( $params['start_date'] ) ? $params['start_date'] : null,
				'end_date' => isset( $params['end_date'] ) ? $params['end_date'] : null,
				'limit' => isset( $params['limit'] ) ? intval( $params['limit'] ) : 10
			);

			$data = $this->core->get_google_analytics_top_posts( $args );

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data,
				'has_error' => false,
				'error_message' => null
			], 200 );

		} catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => true,
				'data' => array(),
				'has_error' => true,
				'error_message' => $e->getMessage()
			], 200 );
		}
	}

	// TODO [2025]: Refactor to unified analytics provider interface
	function rest_get_google_analytics_realtime( $request ) {
		try {
			$data = $this->core->get_google_analytics_realtime_data();

			return new WP_REST_Response( [
				'success' => true,
				'data' => $data
			], 200 );

		} catch ( Exception $e ) {
			// Note: Realtime errors are not fatal, just return empty data
			// The main data/summary/top_posts will show the error
			return new WP_REST_Response( [
				'success' => true,
				'data' => array()
			], 200 );
		}
	}

	function rest_reset_data( $request ) {
		try {
			global $wpdb;
			$prefix = $wpdb->prefix;

			// Delete all SEO analysis data from post meta
			$wpdb->query( "DELETE FROM {$prefix}postmeta WHERE meta_key LIKE '_mwseo_%'" );

			// Delete analytics tables if they exist
			$analytics_table = $prefix . 'mwseo_analytics';
			$ai_agents_table = $prefix . 'mwseo_ai_agents';

			$wpdb->query( "TRUNCATE TABLE {$analytics_table}" );
			$wpdb->query( "TRUNCATE TABLE {$ai_agents_table}" );

			// Clear any cached data. wp_cache_flush() misses transients kept in the options
			// table, so the score caches have to be removed explicitly.
			$this->delete_transients_by_prefix( self::$score_transient_prefixes );
			Meow_MWSEO_Score::bump_cache_version();
			wp_cache_flush();

			return $this->success_response( null, 'All SEO Engine data has been reset successfully.' );

		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'reset_data_failed', 500 );
		}
	}

	/**
	 * Baseline analysis - runs technical checks only, returns AI steps to run
	 * POST /analysis/baseline
	 * Body: { post_id: 123, keep_ai: true }
	 */
	function rest_analysis_baseline( $request ) {
		global $mwseo_score;

		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'] ?? null;

			if ( !$post_id ) {
				return $this->error_response( 'Missing post_id parameter', 'missing_post_id', 400 );
			}

			$post = get_post( $post_id );
			if ( !$post ) {
				return $this->error_response( 'Post not found', 'post_not_found', 404 );
			}

			if ( !$mwseo_score ) {
				return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
			}

			// Generate a session ID
			$session_id = wp_generate_uuid4();

			// Store session metadata
			set_transient( 'mwseo_analysis_session_' . $post_id, [
				'session_id' => $session_id,
				'started_at' => time(),
			], HOUR_IN_SECONDS );

			// The rules only. The earlier answers of the AI stay when it is not asked again right after.
			$result = $this->core->calculate_seo_score( $post, empty( $params['keep_ai'] ) ? 'baseline' : 'quick' );

			// Get list of AI steps to run
			$ai_steps = $mwseo_score->get_enabled_ai_steps();

			// Get the updated post data
			$score_data = get_post_meta( $post_id, '_mwseo_analysis', true );

			return new WP_REST_Response( [
				'success' => true,
				'session_id' => $session_id,
				'ai_steps' => $ai_steps,
				'result' => $result,
				'analysis' => $score_data,
			], 200 );

		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'baseline_analysis_failed', 500 );
		}
	}

	/**
	 * Run a single AI analysis step
	 * POST /analysis/ai-step
	 * Body: { post_id: 123, step: 'grammar', session_id: 'uuid' }
	 */
	function rest_analysis_ai_step( $request ) {
		global $mwseo_score;

		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'] ?? null;
			$step = $params['step'] ?? null;
			$session_id = $params['session_id'] ?? null;

			if ( !$post_id || !$step || !$session_id ) {
				return $this->error_response( 'Missing required parameters', 'missing_parameters', 400 );
			}

			// Check if session is still valid
			$session_meta = get_transient( 'mwseo_analysis_session_' . $post_id );
			if ( !$session_meta || $session_meta['session_id'] !== $session_id ) {
				return new WP_REST_Response( [
					'success' => false,
					'code' => 'stale_session',
					'message' => 'Session has been superseded by a newer analysis'
				], 200 ); // Return 200 so client can handle gracefully
			}

			$post = get_post( $post_id );
			if ( !$post ) {
				return $this->error_response( 'Post not found', 'post_not_found', 404 );
			}

			if ( !$mwseo_score ) {
				return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
			}

			// Run the AI step
			$step_result = $mwseo_score->run_ai_step( $post, $step );

			// A check that failed inside its step answers "NA" instead of failing the step: it is
			// a failure all the same, and merging it would store "NA" as if it were a result.
			$ai_error = $mwseo_score->get_ai_error();
			if ( $step_result === false || $ai_error ) {
				return new WP_REST_Response( [
					'success' => false,
					'code' => 'ai_error',
					'message' => $ai_error ? $ai_error : 'AI step failed',
					'step' => $step
				], 200 ); // Return 200 so client can decide to retry or skip
			}

			// Merge the step result into the analysis
			$merged = $mwseo_score->merge_ai_step( $post_id, $step_result );

			if ( !$merged ) {
				return $this->error_response( 'Failed to merge AI step result', 'merge_failed', 500 );
			}

			// Get updated analysis data
			$analysis = get_post_meta( $post_id, '_mwseo_analysis', true );

			// Extract issues found in this AI step
			$step_issues = $this->extract_ai_step_issues( $step, $step_result, $analysis );

			// Map step name to penalty key
			$step_to_penalty_map = [
				'summary' => 'semantic_alignment',
				'grammar' => 'grammar_typos',
				'authenticity' => 'authenticity_originality',
				'personality' => 'personality_engagement',
				'structure' => 'structure_quality',
				'readability' => 'readability_score',
				'topic' => 'topic_completeness'
			];

			// Get penalties for this specific step
			$step_penalties = [];
			$penalty_key = $step_to_penalty_map[$step] ?? null;
			if ( $penalty_key && isset( $analysis['penalties'][$penalty_key] ) ) {
				$step_penalties[$penalty_key] = $analysis['penalties'][$penalty_key];
			}

			// Debug logging
			error_log( "SEO Engine - AI Step '{$step}' completed:" );
			error_log( "  Penalty key: {$penalty_key}" );
			error_log( "  Test value: " . ( isset( $analysis['tests'][$penalty_key] ) ? $analysis['tests'][$penalty_key] : 'NOT SET' ) );
			error_log( "  Penalty value: " . ( isset( $analysis['penalties'][$penalty_key] ) ? $analysis['penalties'][$penalty_key] : 'NOT SET' ) );
			error_log( "  Step penalties: " . json_encode( $step_penalties ) );
			error_log( "  AI data: " . json_encode( $analysis['ai'] ?? [] ) );

			// Return unified response format
			return $this->success_response( [
				'step' => $step,
				'completed' => true,
				'score' => $analysis['overall'] ?? 0,
				'step_issues' => $step_issues,
				'step_penalties' => $step_penalties,
				'analysis' => $analysis
			] );

		} catch ( Exception $e ) {
			return new WP_REST_Response( [
				'success' => false,
				'code' => 'ai_step_exception',
				'message' => $e->getMessage(),
				'step' => $step ?? 'unknown'
			], 200 ); // Return 200 so client can handle gracefully
		}
	}

	/**
	 * NEW UNIFIED ANALYSIS API
	 * Initialize analysis session and return metadata about what will be analyzed
	 * POST /analysis/init
	 * Body: { post_id: 123, mode: 'quick' | 'full' }
	 */
	function rest_analysis_init( $request ) {
		global $mwseo_score;

		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'] ?? null;
			$mode = $params['mode'] ?? 'quick'; // 'quick' or 'full'

			if ( !$post_id ) {
				return $this->error_response( 'Missing post_id parameter', 'missing_post_id', 400 );
			}

			$post = get_post( $post_id );
			if ( !$post ) {
				return $this->error_response( 'Post not found', 'post_not_found', 404 );
			}

			if ( !$mwseo_score ) {
				return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
			}

			// Generate a session ID
			$session_id = wp_generate_uuid4();

			// Store session metadata
			set_transient( 'mwseo_analysis_session_' . $post_id, [
				'session_id' => $session_id,
				'started_at' => time(),
				'mode' => $mode,
			], HOUR_IN_SECONDS );

			// Get list of AI steps (if full mode)
			$ai_steps = [];
			if ( $mode === 'full' ) {
				$ai_steps = $mwseo_score->get_enabled_ai_steps();
			}

			// Return metadata about what will be analyzed
			return $this->success_response( [
				'session_id' => $session_id,
				'mode' => $mode,
				'steps' => [
					'tech' => [
						'enabled' => true,
						'name' => 'Technical Analysis'
					],
					'ai' => [
						'enabled' => $mode === 'full' && count( $ai_steps ) > 0,
						'steps' => $ai_steps
					]
				]
			] );

		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'init_failed', 500 );
		}
	}

	/**
	 * Run technical analysis step
	 * POST /analysis/tech-step
	 * Body: { post_id: 123, session_id: 'uuid' }
	 * Returns: Unified response with score, issues_found, penalties, analysis
	 */
	function rest_analysis_tech_step( $request ) {
		global $mwseo_score;

		try {
			$params = $request->get_json_params();
			$post_id = $params['post_id'] ?? null;
			$session_id = $params['session_id'] ?? null;

			if ( !$post_id || !$session_id ) {
				return $this->error_response( 'Missing required parameters', 'missing_parameters', 400 );
			}

			// Check if session is still valid
			$session_meta = get_transient( 'mwseo_analysis_session_' . $post_id );
			if ( !$session_meta || $session_meta['session_id'] !== $session_id ) {
				return $this->error_response( 'Session has been superseded by a newer analysis', 'stale_session', 409 );
			}

			$post = get_post( $post_id );
			if ( !$post ) {
				return $this->error_response( 'Post not found', 'post_not_found', 404 );
			}

			if ( !$mwseo_score ) {
				return $this->error_response( 'Score module not initialized', 'score_module_error', 500 );
			}

			// Run technical analysis (baseline)
			$result = $this->core->calculate_seo_score( $post, 'baseline' );

			// Get updated analysis data
			$analysis = get_post_meta( $post_id, '_mwseo_analysis', true );

			// Extract issues found in this technical step
			$step_issues = $this->extract_technical_issues( $analysis );

			return $this->success_response( [
				'step' => 'tech',
				'completed' => true,
				'score' => $analysis['overall'] ?? 0,
				'step_issues' => $step_issues,
				'step_penalties' => $analysis['penalties'] ?? [],
				'analysis' => $analysis
			] );

		} catch ( Exception $e ) {
			return $this->error_response( $e->getMessage(), 'tech_step_failed', 500 );
		}
	}

	/**
	 * Helper to extract technical issues from analysis
	 * Returns list of issues with test, title, description, penalty
	 */
	private function extract_technical_issues( $analysis ) {
		if ( !isset( $analysis['tests'] ) ) {
			return [];
		}

		$issues = [];
		$tests = $analysis['tests'];
		$penalties = $analysis['penalties'] ?? [];
		$max_penalties = $analysis['max_penalties'] ?? [];

		// Technical tests (non-AI)
		$technical_tests = [
			'title_exists', 'title_unique_sitewide', 'title_length', 'slug_structure',
			'excerpt_exists', 'excerpt_length', 'author_visible', 'content_depth',
			'not_orphaned', 'internal_links', 'external_link_present', 'alt_coverage',
			'schema_integrity', 'featured_image', 'meta_robots_tag', 'js_rendered_content'
		];

		foreach ( $technical_tests as $test_name ) {
			if ( isset( $tests[$test_name] ) && $tests[$test_name] === 'fail' ) {
				$issues[] = [
					'test' => $test_name,
					'penalty' => $penalties[$test_name] ?? 0,
					'max_penalty' => $max_penalties[$test_name] ?? 0
				];
			}
		}

		return $issues;
	}

	/**
	 * Helper to extract AI step issues from step result
	 */
	private function extract_ai_step_issues( $step, $step_result, $analysis ) {
		$issues = [];

		// Map step name to test/penalty key
		$step_to_test_map = [
			'summary' => 'semantic_alignment',
			'grammar' => 'grammar_typos',
			'authenticity' => 'authenticity_originality',
			'personality' => 'personality_engagement',
			'structure' => 'structure_quality',
			'readability' => 'readability_score',
			'topic' => 'topic_completeness'
		];

		$test_name = $step_to_test_map[$step] ?? null;
		if ( !$test_name ) {
			return $issues;
		}

		$tests = $analysis['tests'] ?? [];
		$penalties = $analysis['penalties'] ?? [];

		// Check if this AI step has a penalty (score < 100 or test failed)
		// AI tests return numeric scores (0-100), not 'fail'
		if ( isset( $tests[$test_name] ) ) {
			$test_value = $tests[$test_name];
			$has_penalty = ( is_numeric( $test_value ) && $test_value < 100 ) || $test_value === 'fail' || $test_value === 0;

			if ( $has_penalty && isset( $penalties[$test_name] ) && $penalties[$test_name] > 0 ) {
				$issues[] = [
					'test' => $test_name,
					'penalty' => $penalties[$test_name]
				];
			}
		}

		return $issues;
	}

	#endregion
}
