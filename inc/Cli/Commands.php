<?php
/**
 * WP-CLI recovery commands.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Cli;

use SWLV\Core\Settings;
use SWLV\Otp\AccountLimiter;
use SWLV\Otp\TrustedDevice;
use SWLV\Registration\AbandonedAccounts;
use WP_CLI;
use WP_Session_Tokens;
use WP_User;

/**
 * The last-resort recovery toolkit. WP-CLI requests are never gated, so
 * these commands always work, even when every browser session on the
 * site is locked out.
 */
final class Commands {

	/**
	 * The commands operate directly on settings, the account limiter
	 * and trusted devices.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly AccountLimiter $limiter,
		private readonly TrustedDevice $trusted,
	) {}

	/**
	 * Turn all enforcement off (lockout recovery).
	 *
	 * Disables both the login OTP and registration verification.
	 *
	 * ## EXAMPLES
	 *
	 *     wp swlv disable
	 *
	 * @when after_wp_load
	 */
	public function disable(): void {
		$this->settings->update( 'enabled', false );
		$this->settings->update( 'verify_at_registration', false );

		WP_CLI::success( 'Login OTP and registration verification are now OFF.' );
	}

	/**
	 * Show the current enforcement state.
	 *
	 * ## EXAMPLES
	 *
	 *     wp swlv status
	 *
	 * @when after_wp_load
	 */
	public function status(): void {
		$override = defined( 'SWLV_DISABLE_OTP' ) && SWLV_DISABLE_OTP;

		WP_CLI::log( 'Login OTP enabled:          ' . ( $this->settings->enabled() ? 'yes' : 'no' ) );
		WP_CLI::log( 'Registration verification:  ' . ( $this->settings->verify_at_registration() ? 'yes' : 'no' ) );
		WP_CLI::log( 'SWLV_DISABLE_OTP override:  ' . ( $override ? 'ACTIVE (everything bypassed)' : 'not set' ) );
		WP_CLI::log( 'Gated roles:                ' . ( implode( ', ', $this->settings->roles() ) ?: '(none)' ) );
		WP_CLI::log(
			sprintf(
				'Code policy:                %d digits, valid %d min, %d attempts, lockout %d min',
				$this->settings->code_length(),
				$this->settings->validity_minutes(),
				$this->settings->max_attempts(),
				$this->settings->lockout_minutes()
			)
		);
	}

	/**
	 * Reset one user's OTP state.
	 *
	 * Clears the account send counter, trusted devices, and the
	 * unverified-registration tag, and destroys the user's sessions
	 * (which also removes any pending challenge and logs the user out
	 * everywhere; their next login starts clean).
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login, or email.
	 *
	 * ## EXAMPLES
	 *
	 *     wp swlv reset-user jane@example.com
	 *
	 * @subcommand reset-user
	 * @when after_wp_load
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function reset_user( array $args ): void {
		$user = $this->resolve_user( $args[0] );

		if ( ! $user instanceof WP_User ) {
			WP_CLI::error( 'User not found: ' . $args[0] );
		}

		$this->limiter->reset( (int) $user->ID );
		$this->trusted->revoke_all( (int) $user->ID );
		delete_user_meta( (int) $user->ID, AbandonedAccounts::META );

		WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();

		WP_CLI::success( sprintf( 'Reset OTP state for %s (#%d). All their sessions were logged out.', $user->user_login, $user->ID ) );
	}

	/**
	 * Find a user by ID, login, or email.
	 */
	private function resolve_user( string $identifier ): ?WP_User {
		if ( is_numeric( $identifier ) ) {
			$user = get_user_by( 'id', (int) $identifier );
			if ( $user ) {
				return $user;
			}
		}

		foreach ( array( 'login', 'email', 'slug' ) as $field ) {
			$user = get_user_by( $field, $identifier );
			if ( $user ) {
				return $user;
			}
		}

		return null;
	}
}
