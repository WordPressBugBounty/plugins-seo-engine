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

// Some themes (Neve) see yoast_breadcrumb() and call WPSEO_Options::get() without checking that the
// class is there: a fatal error in the middle of the page. The class is provided only at that moment.
// class_exists() and the like still answer no: that's how Divi, Neve and others detect Yoast itself.
spl_autoload_register( function( $class ) {
	if ( $class !== 'WPSEO_Options' || defined( 'WPSEO_VERSION' ) ) {
		return;
	}
	// Used by code, the class has a file in the first frame. Only looked for, PHP 8.4 and newer give a file
	// too, and the second frame is the function that looks.
	$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 );
	$looks = array( 'class_exists', 'method_exists', 'property_exists', 'is_callable', 'is_a', 'is_subclass_of' );
	if ( isset( $trace[0]['file'] ) && !in_array( $trace[1]['function'] ?? '', $looks, true ) ) {
		require_once __DIR__ . '/yoast-options.php';
	}
} );
