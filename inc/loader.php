<?php
/**
 * Autoloader registration and plugin boot.
 *
 * Loaded by the bootstrap only after the PHP / WordPress requirement
 * checks have passed, so this file and everything under inc/ may use
 * PHP 8.1 syntax freely.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, 'SWLV\\' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( 'SWLV\\' ) );
		$path     = SWLV_DIR . 'inc/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( SWLV_FILE, array( \SWLV\Core\Plugin::class, 'activate' ) );
register_deactivation_hook( SWLV_FILE, array( \SWLV\Core\Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		\SWLV\Core\Plugin::boot();
	}
);
