<?php

// Stands in for Yoast's class when it is not active (see yoast-breadcrumb.php).
class WPSEO_Options {
	public static function get( $key, $default = null ) {
		// We only answer in Yoast's place where breadcrumbs should be shown.
		if ( $key === 'breadcrumbs-enable' ) {
			return true;
		}
		$titles = get_option( 'wpseo_titles' );
		return is_array( $titles ) && isset( $titles[ $key ] ) ? $titles[ $key ] : $default;
	}
}
