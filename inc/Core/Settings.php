<?php
/**
 * The single settings option: schema, defaults, typed getters, sanitizer.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core;

use SWLV\Otp\Hasher;

/**
 * All configuration lives in one option (swlv_settings) that is read and
 * written only through this class. Stored values are merged over defaults
 * and unknown keys are dropped, so the stored shape can never drift.
 */
final class Settings {

	public const OPTION = 'swlv_settings';

	/**
	 * Bump together with a matching Migrations::step() case whenever a
	 * stored key is renamed, retyped, or split.
	 */
	public const SCHEMA_VERSION = 1;

	/**
	 * Longest code the settings allow. The OTP screen sizes its input to
	 * this, not to the current setting, so a code minted before an admin
	 * shortened the length stays typeable until it expires.
	 */
	public const MAX_CODE_LENGTH = 8;

	/**
	 * Cached merged settings for the current request.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Default values. Also the activation seed.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'schema_version'         => self::SCHEMA_VERSION,
			'enabled'                => false,
			'roles'                  => array( 'customer' ),
			'verify_at_registration' => false,
			'code_length'            => 6,
			'validity_minutes'       => 5,
			'resend_cooldown'        => 60,
			'resend_max'             => 3,
			'max_attempts'           => 5,
			'lockout_minutes'        => 15,
			'account_send_max'       => 10,
			'account_window_minutes' => 60,
			'trusted_days'           => 30,
			'from_name'              => '',
			'from_email'             => '',
			/* translators: {site_name} is replaced with the site title. Keep the placeholder verbatim. */
			'email_subject'          => __( 'Your {site_name} verification code', 'shivweb-login-verification' ),
			'email_body'             => self::default_email_body(),
			/* translators: {email} is replaced with the user's masked email address. Keep the placeholder verbatim. */
			'msg_sent'               => __( 'We emailed a verification code to {email}. Enter it below to continue.', 'shivweb-login-verification' ),
			'msg_invalid'            => __( 'That code is not correct. Please try again.', 'shivweb-login-verification' ),
			'msg_expired'            => __( 'That code has expired. Send a new one to continue.', 'shivweb-login-verification' ),
			/* translators: {email} is replaced with the user's masked email address. Keep the placeholder verbatim. */
			'msg_resent'             => __( 'A new code is on its way to {email}.', 'shivweb-login-verification' ),
			/* translators: {seconds} is replaced with a live countdown number. Keep the placeholder verbatim. */
			'msg_cooldown'           => __( 'You can request another code in {seconds} sec.', 'shivweb-login-verification' ),
			'msg_resend_limit'       => __( 'Too many codes have been requested. Please try again later.', 'shivweb-login-verification' ),
			/* translators: {minutes} is replaced with the remaining lockout time. Keep the placeholder verbatim. */
			'msg_locked'             => __( 'Too many incorrect attempts. Try again in {minutes} min.', 'shivweb-login-verification' ),
			'msg_send_failed'        => __( 'We could not send the email. Please try again, or contact the site administrator.', 'shivweb-login-verification' ),
		);
	}

	/**
	 * Default HTML body for the code email.
	 */
	public static function default_email_body(): string {
		/* translators: {user_name} is replaced with the recipient's display name. Keep the placeholder verbatim. */
		return '<p>' . __( 'Hi {user_name},', 'shivweb-login-verification' ) . '</p>'
			/* translators: {site_name} is replaced with the site title. Keep the placeholder verbatim. */
			. '<p>' . __( 'Your verification code for {site_name} is:', 'shivweb-login-verification' ) . '</p>'
			. '<p><strong>{otp}</strong></p>'
			/* translators: {validity_minutes} is replaced with the code lifetime in minutes. Keep the placeholder verbatim. */
			. '<p>' . __( 'It expires in {validity_minutes} minutes. If you did not try to sign in, you can ignore this email.', 'shivweb-login-verification' ) . '</p>';
	}

	/**
	 * HTML tags allowed in the email body.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_email_html(): array {
		return array(
			'a'      => array(
				'href' => true,
			),
			'br'     => array(),
			'p'      => array(),
			'strong' => array(),
			'em'     => array(),
			'span'   => array(),
		);
	}

	/**
	 * The full merged settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			$defaults    = self::defaults();
			$this->cache = array_intersect_key( array_merge( $defaults, $stored ), $defaults );
		}

		return $this->cache;
	}

	/**
	 * Drop the request cache (after a programmatic update).
	 */
	public function flush_cache(): void {
		$this->cache = null;
	}

	/**
	 * Is login OTP enforcement switched on?
	 */
	public function enabled(): bool {
		return (bool) $this->all()['enabled'];
	}

	/**
	 * Must new sign-ups verify their email?
	 */
	public function verify_at_registration(): bool {
		return (bool) $this->all()['verify_at_registration'];
	}

	/**
	 * Role slugs whose users are gated.
	 *
	 * @return string[]
	 */
	public function roles(): array {
		return (array) $this->all()['roles'];
	}

	/**
	 * Code length in digits.
	 */
	public function code_length(): int {
		return (int) $this->all()['code_length'];
	}

	/**
	 * How long a code stays valid, in minutes.
	 */
	public function validity_minutes(): int {
		return (int) $this->all()['validity_minutes'];
	}

	/**
	 * Seconds between sends for one challenge.
	 */
	public function resend_cooldown(): int {
		return (int) $this->all()['resend_cooldown'];
	}

	/**
	 * Total sends allowed per login attempt.
	 */
	public function resend_max(): int {
		return (int) $this->all()['resend_max'];
	}

	/**
	 * Wrong tries before a lockout.
	 */
	public function max_attempts(): int {
		return (int) $this->all()['max_attempts'];
	}

	/**
	 * Lockout length in minutes.
	 */
	public function lockout_minutes(): int {
		return (int) $this->all()['lockout_minutes'];
	}

	/**
	 * Codes allowed per account per window.
	 */
	public function account_send_max(): int {
		return (int) $this->all()['account_send_max'];
	}

	/**
	 * The per-account send window, in minutes.
	 */
	public function account_window_minutes(): int {
		return (int) $this->all()['account_window_minutes'];
	}

	/**
	 * How long a trusted device is remembered, in days. Zero disables.
	 */
	public function trusted_days(): int {
		return (int) $this->all()['trusted_days'];
	}

	/**
	 * Optional From name for code emails.
	 */
	public function from_name(): string {
		return (string) $this->all()['from_name'];
	}

	/**
	 * Optional From address for code emails.
	 */
	public function from_email(): string {
		return (string) $this->all()['from_email'];
	}

	/**
	 * Subject template for code emails.
	 */
	public function email_subject(): string {
		return (string) $this->all()['email_subject'];
	}

	/**
	 * HTML body template for code emails.
	 */
	public function email_body(): string {
		return (string) $this->all()['email_body'];
	}

	/**
	 * A msg_* screen string by suffix.
	 */
	public function message( string $key ): string {
		return (string) ( $this->all()[ 'msg_' . $key ] ?? '' );
	}

	/**
	 * Persist one already sanitized key programmatically (CLI, recovery).
	 */
	public function update( string $key, mixed $value ): void {
		$all = $this->all();

		if ( ! array_key_exists( $key, $all ) ) {
			return;
		}

		$all[ $key ] = $value;
		update_option( self::OPTION, $all );
		$this->flush_cache();
	}

	/**
	 * Sanitize the whole settings array. Registered via register_setting(),
	 * so the Settings API has already verified the option page nonce.
	 *
	 * Enabling enforcement is refused unless the admin proves email
	 * delivery by entering a test code that actually arrived (the
	 * enable guard). wp_mail() returning true is not proof of delivery.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string, mixed>
	 */
	public function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();
		$prior = $this->all();

		$clean['roles'] = $this->sanitize_roles( $input['roles'] ?? array() );

		$clean['verify_at_registration'] = ! empty( $input['verify_at_registration'] );

		foreach ( self::int_clamps() as $key => $range ) {
			$value         = isset( $input[ $key ] ) ? (int) $input[ $key ] : $clean[ $key ];
			$clean[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		$clean['from_name'] = sanitize_text_field( (string) ( $input['from_name'] ?? '' ) );

		$from_email          = sanitize_email( (string) ( $input['from_email'] ?? '' ) );
		$clean['from_email'] = is_email( $from_email ) ? $from_email : '';

		$clean['email_subject'] = sanitize_text_field( (string) ( $input['email_subject'] ?? $clean['email_subject'] ) );

		$body                = (string) ( $input['email_body'] ?? '' );
		$clean['email_body'] = '' === trim( $body ) ? $clean['email_body'] : wp_kses( $body, self::allowed_email_html() );

		foreach ( array( 'sent', 'invalid', 'expired', 'resent', 'cooldown', 'resend_limit', 'locked', 'send_failed' ) as $suffix ) {
			$key   = 'msg_' . $suffix;
			$value = sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
			if ( '' !== $value ) {
				$clean[ $key ] = $value;
			}
		}

		$clean['enabled'] = $this->sanitize_enabled( $input, (bool) $prior['enabled'] );

		$clean['schema_version'] = self::SCHEMA_VERSION;

		$this->flush_cache();

		return $clean;
	}

	/**
	 * Integer keys with their inclusive clamp ranges.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	private static function int_clamps(): array {
		return array(
			'code_length'            => array( 4, self::MAX_CODE_LENGTH ),
			'validity_minutes'       => array( 1, 60 ),
			'resend_cooldown'        => array( 30, 900 ),
			'resend_max'             => array( 3, 10 ),
			'max_attempts'           => array( 1, 20 ),
			'lockout_minutes'        => array( 1, 1440 ),
			'account_send_max'       => array( 1, 100 ),
			'account_window_minutes' => array( 5, 1440 ),
			'trusted_days'           => array( 0, 365 ),
		);
	}

	/**
	 * Intersect submitted role slugs with the roles that really exist.
	 *
	 * @param mixed $submitted Raw submitted roles.
	 * @return string[]
	 */
	private function sanitize_roles( mixed $submitted ): array {
		$submitted = array_map( 'sanitize_key', (array) $submitted );
		$real      = array_keys( wp_roles()->roles );

		return array_values( array_intersect( $submitted, $real ) );
	}

	/**
	 * The enable guard: off to on requires a valid test code.
	 */
	private function sanitize_enabled( array $input, bool $was_enabled ): bool {
		$wants_enabled = ! empty( $input['enabled'] );

		if ( ! $wants_enabled ) {
			return false;
		}

		if ( $was_enabled ) {
			return true;
		}

		$submitted = preg_replace( '/\s+/', '', (string) ( $input['test_code'] ?? '' ) );
		$user_id   = get_current_user_id();
		$stored    = get_transient( 'swlv_test_' . $user_id );

		if ( '' !== $submitted && is_string( $stored ) && hash_equals( $stored, Hasher::hash( $submitted, Hasher::PURPOSE_TEST, (string) $user_id ) ) ) {
			delete_transient( 'swlv_test_' . $user_id );
			return true;
		}

		add_settings_error(
			self::OPTION,
			'swlv_enable_guard',
			__( 'Enforcement was NOT enabled. First send yourself a test code, then enter the code you received and save again. This confirms your site can really deliver email before anyone is locked out.', 'shivweb-login-verification' )
		);

		return false;
	}
}
