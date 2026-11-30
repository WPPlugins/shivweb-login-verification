<?php
/**
 * The enforcer: blocks pending sessions on every surface.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Gate;

use SWLV\Core\SessionStore;
use SWLV\Core\State;
use WP_Error;

/**
 * Default deny for pending sessions. Because the user holds a valid
 * auth cookie during the pending window, security rests entirely on
 * this gate covering every entry point: front end, wp-admin,
 * admin-ajax, and REST. A new request surface that slips past the gate
 * is a hole. That coverage is the single most important invariant in
 * the plugin.
 *
 * What a pending session may still reach:
 * - the OTP screen and its verify/resend POSTs (one virtual URL,
 *   intercepted before this gate runs, see SWLV\Gate\Screen), and
 * - logout, which lives on wp-login.php where none of our hooks fire,
 *   so it can never be blocked by mistake.
 *
 * Skipped contexts: WP-Cron, WP-CLI, XML-RPC (no cookie auth there;
 * password auth is blocked earlier by SWLV\Api\AuthGuard), logged out
 * visitors, and sessions that are verified or exempt.
 */
final class Gate {

	public const ERROR_CODE = 'swlv_otp_required';

	/**
	 * The session store decides pending; eligibility decides whether the
	 * recovery hatches have released everything.
	 */
	public function __construct(
		private readonly SessionStore $sessions,
		private readonly Eligibility $eligibility,
	) {}

	/**
	 * Attach to every gated surface.
	 *
	 * The front end guard runs on template_redirect at -1: WooCommerce dispatches its wc-ajax
	 * endpoints from template_redirect at priority 0 and then dies, so
	 * the gate must run before 0 or a pending session could call every
	 * wc_ajax_* action. The screen intercepts one step earlier at -2.
	 *
	 * pre_comment_on_post: wp-comments-post.php never fires
	 * template_redirect or admin_init, so the comment endpoint needs its
	 * own guard.
	 *
	 * parse_request at -1: WooCommerce dispatches its legacy ?wc-api=
	 * callbacks from parse_request at priority 0 and then dies, long
	 * before template_redirect, so those URLs need a guard of their own.
	 */
	public function register_hooks(): void {
		add_action( 'parse_request', array( $this, 'guard_wc_api' ), -1 );
		add_action( 'template_redirect', array( $this, 'guard_front_end' ), -1 );
		add_action( 'admin_init', array( $this, 'guard_admin' ), 1 );
		add_filter( 'rest_authentication_errors', array( $this, 'guard_rest' ), 99 );
		add_action( 'pre_comment_on_post', array( $this, 'guard_comment_post' ) );
	}

	/**
	 * Front end requests: redirect a pending session to the OTP screen.
	 */
	public function guard_front_end(): void {
		if ( ! $this->should_block() ) {
			return;
		}

		$this->redirect_to_screen();
	}

	/**
	 * Legacy WooCommerce API callbacks (?wc-api=...). Server to server
	 * gateway callbacks carry no auth cookie and are never touched; only
	 * a pending browser session is sent to the OTP screen, carrying the
	 * callback URL so it continues there after verifying.
	 *
	 * @param mixed $wp The current WP request object.
	 */
	public function guard_wc_api( mixed $wp ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only, nothing is processed.
		$requested = ( $wp instanceof \WP && ! empty( $wp->query_vars['wc-api'] ) ) || ! empty( $_GET['wc-api'] );

		if ( ! $requested || ! $this->should_block() ) {
			return;
		}

		$this->redirect_to_screen();
	}

	/**
	 * Guard wp-admin, admin-post.php and admin-ajax.php, which all fire
	 * admin_init. AJAX gets a JSON error (a redirect would be invisible
	 * to the calling script); everything else is redirected to the
	 * screen.
	 */
	public function guard_admin(): void {
		if ( ! $this->should_block() ) {
			return;
		}

		if ( wp_doing_ajax() ) {
			wp_send_json_error(
				array(
					'code'    => self::ERROR_CODE,
					'message' => __( 'Email verification is required before this session can continue.', 'shivweb-login-verification' ),
				),
				403
			);
		}

		$this->redirect_to_screen();
	}

	/**
	 * REST requests from a pending session are refused with a stable
	 * error code. The WooCommerce block checkout runs on the Store API,
	 * so this single filter is what secures block checkout; the
	 * checkout nudge script keys off ERROR_CODE to route the shopper to
	 * the screen.
	 *
	 * @param WP_Error|true|null $result Current authentication result.
	 * @return WP_Error|true|null
	 */
	public function guard_rest( mixed $result ): mixed {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! $this->should_block() ) {
			return $result;
		}

		return new WP_Error(
			self::ERROR_CODE,
			__( 'Email verification is required before this session can continue.', 'shivweb-login-verification' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Comment submissions from a pending session are redirected to the
	 * OTP screen, carrying the post's permalink so the user returns to
	 * the conversation after verifying.
	 *
	 * @param int|string $comment_post_id Post being commented on.
	 */
	public function guard_comment_post( $comment_post_id ): void {
		if ( ! $this->should_block() ) {
			return;
		}

		$permalink = get_permalink( (int) $comment_post_id );

		wp_safe_redirect( Screen::url( is_string( $permalink ) ? $permalink : '' ) );
		exit;
	}

	/**
	 * Does the current request belong to a session that must be held?
	 */
	private function should_block(): bool {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		// The recovery hatches release even sessions already pending:
		// documentation promises the constant and `wp swlv disable`
		// unstick a locked-out site immediately, not at the next login.
		if ( $this->eligibility->all_enforcement_off() ) {
			return false;
		}

		return State::Pending === $this->sessions->state();
	}

	/**
	 * Send the browser to the OTP screen, carrying the original
	 * destination so verification can drop the user back where they
	 * were headed.
	 */
	private function redirect_to_screen(): void {
		$destination = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		wp_safe_redirect( Screen::url( $destination ) );
		exit;
	}
}
