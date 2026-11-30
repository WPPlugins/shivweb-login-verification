<?php
/**
 * Service wiring and lifecycle.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core;

use SWLV\Admin\SettingsPage;
use SWLV\Admin\UsageData;
use SWLV\Api\AuthGuard;
use SWLV\Cli\Commands;
use SWLV\Gate\Eligibility;
use SWLV\Gate\Gate;
use SWLV\Gate\Screen;
use SWLV\Integrations\WooCommerce;
use SWLV\Otp\AccountLimiter;
use SWLV\Otp\Mailer;
use SWLV\Otp\TrustedDevice;
use SWLV\Registration\AbandonedAccounts;
use SWLV\Registration\PendingSignup;
use SWLV\Registration\RegistrationGate;
use SWLV\Telemetry\Telemetry;

/**
 * Builds every service exactly once and wires their hooks. There is no
 * container library; the object graph is small enough to be spelled out
 * by hand and read top to bottom.
 */
final class Plugin {

	/**
	 * Guards against double boot.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Migrations::maybe_run();

		// The sanitize callback is not idempotent (the enable guard
		// consumes its test-code transient), and update_option falls back
		// to add_option when the row is missing, which sanitizes twice.
		// Guarantee the row exists so a settings save is always a single
		// pass. On init because defaults() contains translated strings.
		add_action(
			'init',
			static function (): void {
				if ( false === get_option( Settings::OPTION ) ) {
					add_option( Settings::OPTION, Settings::defaults() );
				}
			},
			1
		);

		$settings    = new Settings();
		$eligibility = new Eligibility( $settings );
		$mailer      = new Mailer( $settings );
		$limiter     = new AccountLimiter( $settings );
		$trusted     = new TrustedDevice( $settings );
		$sessions    = new SessionStore( $eligibility, $trusted, $settings );
		$screen      = new Screen( $sessions, $settings, $mailer, $limiter, $trusted, $eligibility );
		$gate        = new Gate( $sessions, $eligibility );
		$auth_guard  = new AuthGuard( $eligibility );
		$signups     = new PendingSignup( $settings, $mailer );
		$reg_gate    = new RegistrationGate( $settings, $eligibility, $signups );
		$abandoned   = new AbandonedAccounts( $settings, $eligibility );
		$telemetry   = new Telemetry( $settings );

		$sessions->register_hooks();
		$screen->register_hooks();
		$gate->register_hooks();
		$auth_guard->register_hooks();
		$trusted->register_hooks();
		$reg_gate->register_hooks();
		$abandoned->register_hooks();
		$telemetry->register_hooks();

		if ( class_exists( 'WooCommerce' ) ) {
			( new WooCommerce() )->register_hooks();
		}

		if ( is_admin() ) {
			$usage_data = new UsageData( $telemetry );
			$usage_data->register_hooks();
			( new SettingsPage( $settings, $mailer, $usage_data ) )->register_hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'swlv', new Commands( $settings, $limiter, $trusted ) );
		}
	}

	/**
	 * Activation: seed the option so the settings screen shows real
	 * defaults. Enforcement is off; activating the plugin must never
	 * change who can log in.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION, Settings::defaults() );
		Telemetry::on_activate();
	}

	/**
	 * Deactivation: leave settings in place, remove our scheduled events.
	 * A site that allowed usage reports sends one last report saying so.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( AbandonedAccounts::CRON_HOOK );
		Telemetry::on_deactivate();
	}
}
