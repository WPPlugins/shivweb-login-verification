<?php
/**
 * Per-account send cap.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Otp;

use SWLV\Core\Settings;

/**
 * Per-session limits alone do not stop an attacker who knows the
 * password from spawning many sessions to email-bomb the account owner.
 * This caps the total codes emailed per user per rolling window, across
 * all sessions. The window TTL is written once when the window opens.
 */
final class AccountLimiter {

	public const META = 'swlv_account_sends';

	/**
	 * Cap and window length come from settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * May another code be emailed to this account right now?
	 */
	public function allows( int $user_id ): bool {
		$window = $this->window( $user_id );

		return $window['count'] < $this->settings->account_send_max();
	}

	/**
	 * Record one send against the account's window.
	 */
	public function record( int $user_id ): void {
		$window = $this->window( $user_id );

		if ( 0 === $window['count'] ) {
			$window['reset'] = time() + ( $this->settings->account_window_minutes() * MINUTE_IN_SECONDS );
		}

		++$window['count'];

		update_user_meta( $user_id, self::META, $window );
	}

	/**
	 * Clear the window (recovery tooling).
	 */
	public function reset( int $user_id ): void {
		delete_user_meta( $user_id, self::META );
	}

	/**
	 * The current window, rolled over when its reset time has passed.
	 *
	 * @return array{count: int, reset: int}
	 */
	private function window( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META, true );

		if ( ! is_array( $stored ) || ! isset( $stored['count'], $stored['reset'] ) || (int) $stored['reset'] < time() ) {
			return array(
				'count' => 0,
				'reset' => 0,
			);
		}

		return array(
			'count' => (int) $stored['count'],
			'reset' => (int) $stored['reset'],
		);
	}
}
