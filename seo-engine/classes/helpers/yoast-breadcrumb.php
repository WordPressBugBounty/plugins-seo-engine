<?php

// Loaded only when Yoast SEO is not active and its breadcrumbs were enabled (see breadcrumbs.php).
if ( !function_exists( 'yoast_breadcrumb' ) ) {
	function yoast_breadcrumb( $before = '', $after = '', $display = true ) {
		global $SeoEngineCore;
		$module = isset( $SeoEngineCore ) ? $SeoEngineCore->breadcrumbs_module : null;
		$output = $module ? $module->render_yoast_markup( $before, $after ) : '';
		if ( $display ) {
			echo $output;
			return '';
		}
		return $output;
	}
}
