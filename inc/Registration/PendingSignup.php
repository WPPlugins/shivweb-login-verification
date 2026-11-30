<?php
/**
 * Pre-account registration challenges and their throttles.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Registration;

use SWLV\Core\Settings;
use SWLV\Otp\Challenge;
use SWLV\Otp\Hasher;
use SWLV\Otp\Mailer;

/**
 * Before an account exists there is no user to attach anything to, so
 * pre-account challenges live in self-expiring transients keyed by a
 * random token the browser holds. Codes are stored as domain separated
 * HMACs with the target email as subject, so a registration hash can
 * never be replayed against a login challenge.
 *
 * Send throttles are per email and per IP: registration endpoints are
 * reachable logged out, so without them anyone could email-bomb an
 * arbitrary address or burn the site's mail quota. The per email cap is
 * the tight one, because it protects the inbox being targeted. The per
 * IP cap is deliberately loose: behind Cloudflare or another proxy every
 * visitor can share one address, and a tight cap there would block all
 * sign-ups on the site.
 */
final class PendingSignup {

	private const TOKEN_TTL_MIN = 15 * MINUTE_IN_SECONDS;
	private const MAX_ATTEMPTS  = 5;

	private const EMAIL_SENDS_PER_WINDOW = 5;
	private const IP_SENDS_PER_WINDOW    = 100;
	private const SEND_WINDOW            = HOUR_IN_SECONDS;

	/**
	 * Code policy comes from settings; delivery goes through the mailer.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Mailer $mailer,
	) {}

	/**
	 * Start (or restart) a challenge for an email address.
	 *
	 * @return array{ok: bool, token?: string, error?: string}
	 */
	public function start( string $email, string $ip ): array {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return array(
				'ok'    => false,
				'error' => 'invalid_email',
			);
		}

		$email_key = 'swlv_regsend_e_' . hash( 'sha256', strtolower( $email ) );
		$ip_key    = 'swlv_regsend_i_' . hash( 'sha256', $ip );

		/**
		 * Registration codes one IP address may request per hour.
		 *
		 * @param int $limit Default 100. Each email address is separately
		 *                   capped at 5 per hour.
		 */
		$ip_limit = max( 1, (int) apply_filters( 'swlv_registration_ip_send_limit', self::IP_SENDS_PER_WINDOW ) );

		if ( $this->throttle_count( $email_key ) >= self::EMAIL_SENDS_PER_WINDOW
			|| $this->throttle_count( $ip_key ) >= $ip_limit ) {
			return array(
				'ok'    => false,
				'error' => 'throttled',
			);
		}

		$code = Hasher::generate( $this->settings->code_length() );

		if ( ! $this->mailer->send( $email, $code, $this->settings->validity_minutes() ) ) {
			return array(
				'ok'    => false,
				'error' => 'send_failed',
			);
		}

		// Recorded only after the mailer accepted the message, so a flaky
		// mailer cannot burn a registrant's whole window with failures.
		$this->throttle_record( $email_key );
		$this->throttle_record( $ip_key );

		$token = bin2hex( random_bytes( 16 ) );

		set_transient(
			'swlv_reg_' . $token,
			array(
				'email' => $email,
				'entry' => Challenge::fresh( Hasher::hash( $code, Hasher::PURPOSE_REGISTRATION, strtolower( $email ) ), $this->settings->validity_minutes(), time() ),
			),
			max( self::TOKEN_TTL_MIN, ( $this->settings->validity_minutes() + 5 ) * MINUTE_IN_SECONDS )
		);

		return array(
			'ok'    => true,
			'token' => $token,
		);
	}

	/**
	 * Verify a submitted code for a challenge token.
	 *
	 * On success the email is marked pre-verified; the auto-login seed
	 * consumes that flag so exactly one first session skips the gate.
	 *
	 * @return array{ok: bool, error?: string}
	 */
	public function verify( string $token, string $code ): array {
		if ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return array(
				'ok'    => false,
				'error' => 'invalid_token',
			);
		}

		$stored = get_transient( 'swlv_reg_' . $token );

		if ( ! is_array( $stored ) || ! isset( $stored['email'], $stored['entry'] ) ) {
			return array(
				'ok'    => false,
				'error' => 'expired',
			);
		}

		$email = (string) $stored['email'];
		$entry = (array) $stored['entry'];

		$matches = '' !== $code && Hasher::verify( (string) $entry['hash'], $code, Hasher::PURPOSE_REGISTRATION, strtolower( $email ) );

		[ $status, $entry ] = Challenge::check( $entry, $matches, self::MAX_ATTEMPTS, $this->settings->lockout_minutes(), time() );

		if ( Challenge::OK === $status ) {
			delete_transient( 'swlv_reg_' . $token );
			set_transient( 'swlv_prever_' . hash( 'sha256', strtolower( $email ) ), 1, 10 * MINUTE_IN_SECONDS );

			return array( 'ok' => true );
		}

		$stored['entry'] = $entry;
		set_transient( 'swlv_reg_' . $token, $stored, max( self::TOKEN_TTL_MIN, ( $this->settings->validity_minutes() + 5 ) * MINUTE_IN_SECONDS ) );

		return array(
			'ok'    => false,
			'error' => match ( $status ) {
				Challenge::LOCKED  => 'locked',
				Challenge::EXPIRED => 'expired',
				default            => 'invalid',
			},
		);
	}

	/**
	 * Tag a just-created self-registration so its auto-login seed can be
	 * special-cased. Called from user_register on anonymous requests
	 * only: an account created by a logged-in actor (an admin) is not a
	 * self-registration.
	 */
	public static function flag_registered( int $user_id ): void {
		set_transient( 'swlv_registered_' . $user_id, 1, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Was this user just self-registered? Consumes the flag.
	 */
	public static function consume_registered_flag( int $user_id ): bool {
		if ( ! get_transient( 'swlv_registered_' . $user_id ) ) {
			return false;
		}

		delete_transient( 'swlv_registered_' . $user_id );

		return true;
	}

	/**
	 * Was this email verified pre-account? Consumes the flag, so only
	 * one first session can ride it.
	 */
	public static function consume_preverified( string $email ): bool {
		$key = 'swlv_prever_' . hash( 'sha256', strtolower( $email ) );

		if ( ! get_transient( $key ) ) {
			return false;
		}

		delete_transient( $key );

		return true;
	}

	/**
	 * The window state for a throttle key.
	 *
	 * The window's end is stored inside the value and written once, when
	 * the window opens. Re-deriving the TTL on every send would roll the
	 * window forward forever and the throttle would never release.
	 *
	 * @return array{0: int, 1: int} Current count and window end.
	 */
	private function throttle_state( string $key ): array {
		$stored = get_transient( $key );
		$now    = time();

		if ( is_array( $stored ) && isset( $stored['count'], $stored['reset'] ) && (int) $stored['reset'] > $now ) {
			return array( (int) $stored['count'], (int) $stored['reset'] );
		}

		return array( 0, $now + self::SEND_WINDOW );
	}

	/**
	 * The current count for a throttle key, without consuming anything.
	 */
	private function throttle_count( string $key ): int {
		[ $count ] = $this->throttle_state( $key );

		return $count;
	}

	/**
	 * Count one delivered send against a window.
	 */
	private function throttle_record( string $key ): void {
		[ $count, $reset ] = $this->throttle_state( $key );

		set_transient(
			$key,
			array(
				'count' => $count + 1,
				'reset' => $reset,
			),
			max( 1, $reset - time() )
		);
	}
}
