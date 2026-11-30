<?php
/**
 * Plugin Name: ShivWeb Login Verification: Email OTP & Two-Factor (2FA) for WooCommerce
 * Description: Two-factor authentication (2FA) by email OTP for WordPress and WooCommerce logins, including the block checkout. Choose which roles need a code.
 * Version: 1.0.1
 * Requires at least: 7.0
 * Requires PHP: 8.2
 * Author: Shiv Web
 * Author URI: https://shivweb.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shivweb-login-verification
 *
 * @package ShivwebLoginVerification
 */

/*
 * This bootstrap must stay parseable on PHP 5.6 so an unsupported site
 * gets an admin notice instead of a white screen. All modern (8.2) code
 * lives under inc/ and is only loaded after the requirement checks pass.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWLV_VERSION', '1.0.1' );
define( 'SWLV_FILE', __FILE__ );
define( 'SWLV_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWLV_URL', plugin_dir_url( __FILE__ ) );

/**
 * Print an admin notice when the environment does not meet requirements.
 *
 * Translation happens inside the admin_notices callback, never here:
 * this function runs at plugin include time, and loading a text domain
 * before init is an error since WordPress 6.7.
 *
 * @param string $requirement Which requirement failed: 'php' or 'wp'.
 * @param string $current     The version the site actually runs.
 * @return void
 */
function swlv_requirements_notice( $requirement, $current ) {
	add_action(
		'admin_notices',
		function () use ( $requirement, $current ) {
			if ( 'php' === $requirement ) {
				$message = sprintf(
					/* translators: %s: current PHP version. */
					__( 'ShivWeb Login Verification requires PHP 8.2 or newer. Your site runs PHP %s, so the plugin is inactive.', 'shivweb-login-verification' ),
					$current
				);
			} else {
				$message = sprintf(
					/* translators: %s: current WordPress version. */
					__( 'ShivWeb Login Verification requires WordPress 7.0 or newer. Your site runs WordPress %s, so the plugin is inactive.', 'shivweb-login-verification' ),
					$current
				);
			}

			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	);
}

/**
 * Check PHP and WordPress versions, then hand off to the loader.
 *
 * @return void
 */
function swlv_bootstrap() {
	global $wp_version;

	if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
		swlv_requirements_notice( 'php', PHP_VERSION );
		return;
	}

	if ( version_compare( $wp_version, '7.0', '<' ) ) {
		swlv_requirements_notice( 'wp', $wp_version );
		return;
	}

	require SWLV_DIR . 'inc/loader.php';
}

swlv_bootstrap();
