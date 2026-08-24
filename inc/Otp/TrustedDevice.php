<?php
/**
 * Remember-this-device cookies.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Otp;

use SWLV\Core\Settings;
use WP_User;

/**
 * A remembered browser may skip the OTP for N days. The cookie holds a
 * split selector.validator token; only the validator's hash is stored
 * server side, so a database leak does not mint usable cookies. On HTTPS
 * the cookie is __Host- prefixed, which forces Secure, path=/ and no
 * Domain attribute, so a hostile subdomain can neither inject nor fixate
 * a trusted device token for the parent host.
 */
final class TrustedDevice {

	public const META        = 'swlv_trusted_devices';
	public const COOKIE      = 'swlv_td';
	public const COOKIE_HOST = '__Host-swlv_td';

	/**
	 * The trusted-days setting decides everything here.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Wire the revocation hooks. Trust must not survive a password
	 * change or reset.
	 */
	public function register_hooks(): void {
		add_action( 'after_password_reset', fn ( WP_User $user ) => $this->revoke_all( (int) $user->ID ) );
		add_action( 'profile_update', array( $this, 'revoke_on_password_change' ), 10, 2 );
		add_action( 'wp_logout', array( $this, 'forget_current_device' ), 10, 1 );
	}

	/**
	 * Is the current browser a remembered device for this user?
	 */
	public function is_trusted( int $user_id ): bool {
		if ( $this->settings->trusted_days() < 1 ) {
			return false;
		}

		$token = $this->read_cookie();
		if ( null === $token ) {
			return false;
		}

		[ $selector, $validator ] = $token;

		$devices = $this->devices( $user_id );
		if ( ! isset( $devices[ $selector ] ) ) {
			return false;
		}

		$device = $devices[ $selector ];

		if ( (int) $device['exp'] < time() ) {
			unset( $devices[ $selector ] );
			$this->save( $user_id, $devices );
			return false;
		}

		return hash_equals( (string) $device['validator'], hash( 'sha256', $validator ) );
	}

	/**
	 * Remember the current browser for the configured number of days.
	 */
	public function remember( int $user_id ): void {
		$days = $this->settings->trusted_days();
		if ( $days < 1 ) {
			return;
		}

		$selector  = bin2hex( random_bytes( 9 ) );
		$validator = bin2hex( random_bytes( 32 ) );
		$expires   = time() + ( $days * DAY_IN_SECONDS );

		$devices              = $this->prune( $this->devices( $user_id ) );
		$devices[ $selector ] = array(
			'validator' => hash( 'sha256', $validator ),
			'exp'       => $expires,
		);
		$this->save( $user_id, $devices );

		$this->write_cookie( $selector . '.' . $validator, $expires );
	}

	/**
	 * Drop the current browser's trust and expire its cookie.
	 *
	 * The user ID must come from the wp_logout action parameter: core
	 * calls wp_set_current_user( 0 ) before firing the action, so
	 * get_current_user_id() is always 0 here and using it would leave
	 * the server-side record alive after every logout.
	 *
	 * @param int $user_id The user who was logged out.
	 */
	public function forget_current_device( int $user_id = 0 ): void {
		$token = $this->read_cookie();

		if ( null !== $token && $user_id > 0 ) {
			$devices = $this->devices( $user_id );
			unset( $devices[ $token[0] ] );
			$this->save( $user_id, $devices );
		}

		$this->expire_cookies();
	}

	/**
	 * Revoke every remembered device for a user.
	 */
	public function revoke_all( int $user_id ): void {
		delete_user_meta( $user_id, self::META );
	}

	/**
	 * Revoke on password change via profile update.
	 *
	 * @param int      $user_id       User being updated.
	 * @param \WP_User $old_user_data User object before the update.
	 */
	public function revoke_on_password_change( int $user_id, \WP_User $old_user_data ): void {
		$user = get_userdata( $user_id );

		if ( $user && $user->user_pass !== $old_user_data->user_pass ) {
			$this->revoke_all( $user_id );
		}
	}

	/**
	 * Read the split token from the cookie.
	 *
	 * The __Host- variant wins; the plain name is a fallback so trusted
	 * devices survive an HTTP to HTTPS migration.
	 *
	 * @return array{0: string, 1: string}|null Selector and validator.
	 */
	private function read_cookie(): ?array {
		$raw = '';

		if ( isset( $_COOKIE[ self::COOKIE_HOST ] ) ) {
			$raw = (string) wp_unslash( $_COOKIE[ self::COOKIE_HOST ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- token, validated by format below and compared by hash.
		} elseif ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			$raw = (string) wp_unslash( $_COOKIE[ self::COOKIE ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- token, validated by format below and compared by hash.
		}

		if ( 1 !== preg_match( '/^([a-f0-9]{18})\.([a-f0-9]{64})$/', $raw, $m ) ) {
			return null;
		}

		return array( $m[1], $m[2] );
	}

	/**
	 * Set the trusted device cookie, preferring the __Host- prefix.
	 */
	private function write_cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}

		if ( is_ssl() ) {
			setcookie(
				self::COOKIE_HOST,
				$value,
				array(
					'expires'  => $expires,
					'path'     => '/',
					'secure'   => true,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);

			// Clean up any pre-HTTPS leftover so reads stay unambiguous.
			if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
				setcookie( self::COOKIE, '', time() - DAY_IN_SECONDS, '/', '', false, true );
			}

			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => false,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Expire both cookie variants.
	 */
	private function expire_cookies(): void {
		if ( headers_sent() ) {
			return;
		}

		if ( is_ssl() ) {
			setcookie(
				self::COOKIE_HOST,
				'',
				array(
					'expires'  => time() - DAY_IN_SECONDS,
					'path'     => '/',
					'secure'   => true,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		setcookie( self::COOKIE, '', time() - DAY_IN_SECONDS, '/', '', false, true );
	}

	/**
	 * Stored devices for a user.
	 *
	 * @return array<string, array{validator: string, exp: int}>
	 */
	private function devices( int $user_id ): array {
		$stored = get_user_meta( $user_id, self::META, true );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Drop expired devices.
	 *
	 * @param array<string, array{validator: string, exp: int}> $devices Stored devices.
	 * @return array<string, array{validator: string, exp: int}>
	 */
	private function prune( array $devices ): array {
		$now = time();

		return array_filter( $devices, static fn ( array $d ): bool => (int) $d['exp'] >= $now );
	}

	/**
	 * Persist devices, removing the meta row when empty.
	 *
	 * @param int                                               $user_id Owner of the devices.
	 * @param array<string, array{validator: string, exp: int}> $devices Devices to store.
	 */
	private function save( int $user_id, array $devices ): void {
		if ( array() === $devices ) {
			delete_user_meta( $user_id, self::META );
			return;
		}

		update_user_meta( $user_id, self::META, $devices );
	}
}
