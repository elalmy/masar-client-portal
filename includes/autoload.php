<?php
/**
 * Class autoloader.
 *
 * Maps Masar\Sub\Class_Name to includes/sub/class-class-name.php.
 *
 * @package Masar
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Masar\\' ) ) {
			return;
		}
		$relative = substr( $class, 6 );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$file     = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		$path     = implode( '/', array_map( 'strtolower', $parts ) );
		$full     = MASAR_DIR . 'includes/' . ( $path ? $path . '/' : '' ) . $file;
		if ( is_readable( $full ) ) {
			require_once $full;
		}
	}
);
