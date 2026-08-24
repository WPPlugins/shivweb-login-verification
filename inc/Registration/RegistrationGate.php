<?php
/**
 * Pre-account email verification on the registration forms.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Registration;

use SWLV\Core\Settings;
use SWLV\Gate\Eligibility;

/**
 * The pre-account flow is UX, not the security layer. A small script on
 * the WordPress and WooCommerce register forms intercepts the submit,
 * verifies the email with a code in a popup, and only then lets the
 * form through. Nothing here blocks account creation server side:
 * whatever the popup did not verify (JavaScript off, checkout
 * registration over the Store API, another plugin creating users on an
 * anonymous request) is created anyway and then fails closed. Its
 * auto-login session is seeded pending by the session store, so the
 * post-login gate challenges it, and the abandoned accounts sweep
 * removes it if the owner never verifies. Failing closed at the seed is
 * what makes skipping the popup pointless.
 */
final class RegistrationGate {

	private const NONCE = 'swlv_reg';

	/**
	 * Settings and eligibility decide whether the popup is active;
	 * PendingSignup owns the pre-account challenges.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Eligibility $eligibility,
		private readonly PendingSignup $signups,
	) {}

	/**
	 * Attach hooks.
	 *
	 * The self-registration tag is always wired: the session store needs
	 * it to recognise a fresh signup's auto-login session even when
	 * registration verification is off (that is how the smooth-signup
	 * exemption knows the session is a signup and not a login).
	 *
	 * The feature hooks attach on init: deciding them reads the settings,
	 * whose defaults contain translated strings, and translations must
	 * not load before init (WP 6.7+). Every deferred hook fires well
	 * after init, so nothing is missed.
	 */
	public function register_hooks(): void {
		add_action( 'user_register', array( $this, 'tag_self_registration' ) );
		add_action( 'init', array( $this, 'register_feature_hooks' ) );
	}

	/**
	 * Attach the registration-verification hooks once the settings are
	 * safe to read.
	 */
	public function register_feature_hooks(): void {
		if ( ! $this->settings->verify_at_registration() || $this->eligibility->kill_switch_active() ) {
			return;
		}

		add_action( 'wp_ajax_nopriv_swlv_reg_send', array( $this, 'ajax_send' ) );
		add_action( 'wp_ajax_nopriv_swlv_reg_verify', array( $this, 'ajax_verify' ) );

		// The popup is only loaded where a register form actually
		// renders: these two actions fire inside the forms themselves.
		add_action( 'register_form', array( $this, 'enqueue_for_login_page' ) );
		add_action( 'woocommerce_register_form', array( $this, 'enqueue_for_front_end' ) );
	}

	/**
	 * Tag a genuine anonymous self-registration. Accounts created by a
	 * logged-in actor (an administrator adding a user), by WP-CLI, or
	 * by a cron job are not signups and must be gated normally at their
	 * first login.
	 */
	public function tag_self_registration( int $user_id ): void {
		if ( is_user_logged_in() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		PendingSignup::flag_registered( $user_id );
	}

	/**
	 * Email a code to a prospective registrant.
	 */
	public function ajax_send(): void {
		check_ajax_referer( self::NONCE );

		// is_string: unlike sanitize_text_field(), sanitize_email() has no
		// array guard, and email[]=x would fatal on PHP 8.
		$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		$result = $this->signups->start( $email, $this->client_ip() );

		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'code' => $result['error'] ) );
		}

		wp_send_json_success( array( 'token' => $result['token'] ) );
	}

	/**
	 * Check a prospective registrant's code.
	 */
	public function ajax_verify(): void {
		check_ajax_referer( self::NONCE );

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$code  = isset( $_POST['code'] ) ? preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';

		$result = $this->signups->verify( $token, $code );

		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'code' => $result['error'] ) );
		}

		wp_send_json_success();
	}

	/**
	 * Print the script directly on wp-login.php, which has no footer
	 * enqueue point for calls this late (register_form fires inside the
	 * form). wp-login.php registrations receive the site's default role.
	 */
	public function enqueue_for_login_page(): void {
		if ( ! $this->registration_role_gated( (string) get_option( 'default_role', 'subscriber' ) ) ) {
			return;
		}

		$this->register_script();
		wp_print_scripts( 'swlv-registration' );
	}

	/**
	 * Front end register forms (WooCommerce My Account) can enqueue into
	 * the normal footer. WooCommerce sign-ups become customers.
	 */
	public function enqueue_for_front_end(): void {
		if ( ! $this->registration_role_gated( 'customer' ) ) {
			return;
		}

		$this->register_script();
		wp_enqueue_script( 'swlv-registration' );
	}

	/**
	 * Does the popup apply to the role this form will assign? The popup
	 * mirrors the session seed, which only challenges gated roles, so
	 * showing it to anyone else would demand a code the gate never
	 * requires. Fail-closed still holds: a sign-up that skips the popup
	 * but lands in a gated role is challenged after login anyway.
	 */
	private function registration_role_gated( string $role ): bool {
		return in_array( $role, $this->settings->roles(), true );
	}

	/**
	 * Register the popup script with its settings object.
	 */
	private function register_script(): void {
		if ( wp_script_is( 'swlv-registration', 'registered' ) ) {
			return;
		}

		wp_register_script(
			'swlv-registration',
			SWLV_URL . 'assets/js/registration.js',
			array(),
			SWLV_VERSION,
			true
		);

		wp_localize_script(
			'swlv-registration',
			'swlvReg',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'codeLength' => $this->settings->code_length(),
				'i18n'       => array(
					'title'      => __( 'Verify your email', 'shivweb-login-verification' ),
					'sending'    => __( 'Sending a code to your address…', 'shivweb-login-verification' ),
					'codeLabel'  => __( 'Verification code', 'shivweb-login-verification' ),
					'sent'       => __( 'We emailed a code to your address. Enter it to finish signing up.', 'shivweb-login-verification' ),
					'invalid'    => __( 'That code is not correct. Please try again.', 'shivweb-login-verification' ),
					'expired'    => __( 'That code has expired. Send a new one.', 'shivweb-login-verification' ),
					'locked'     => __( 'Too many incorrect attempts. Please try again later.', 'shivweb-login-verification' ),
					'throttled'  => __( 'Too many codes were requested. Please try again later.', 'shivweb-login-verification' ),
					'sendFailed' => __( 'We could not send the email. Please check the address and try again.', 'shivweb-login-verification' ),
					'badEmail'   => __( 'Please enter a valid email address first.', 'shivweb-login-verification' ),
					'verify'     => __( 'Verify', 'shivweb-login-verification' ),
					'resend'     => __( 'Send a new code', 'shivweb-login-verification' ),
					'cancel'     => __( 'Cancel', 'shivweb-login-verification' ),
				),
			)
		);
	}

	/**
	 * Best-effort client IP for the send throttle.
	 */
	private function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return (string) $ip;
	}
}
