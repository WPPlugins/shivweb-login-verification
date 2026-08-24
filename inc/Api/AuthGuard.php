<?php
/**
 * Blocks the REST and XML-RPC main-password bypass.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Api;

use SWLV\Gate\Eligibility;
use WP_Error;
use WP_User;

/**
 * A post-login screen cannot be shown to a non-interactive client, so
 * without this guard a gated user could authenticate over REST or
 * XML-RPC with only the password, skipping the second step entirely.
 *
 * The guard runs on authenticate at priority 30, after core's password
 * checks at 20. Application Passwords remain allowed: they are a
 * separate, revocable credential and the sanctioned path for
 * automation. Any incoming WP_Error passes through untouched; this
 * guard must never mask another security plugin's IP block or
 * failed-login error.
 */
final class AuthGuard {

	/**
	 * Set when core successfully authenticates an Application Password
	 * on this request (that action fires before our priority 30 run).
	 *
	 * @var bool
	 */
	private bool $app_password_used = false;

	/**
	 * Eligibility decides whether the user is gated at all.
	 */
	public function __construct( private readonly Eligibility $eligibility ) {}

	/**
	 * Attach the authentication hooks.
	 */
	public function register_hooks(): void {
		add_action(
			'application_password_did_authenticate',
			function (): void {
				$this->app_password_used = true;
			}
		);

		add_filter( 'authenticate', array( $this, 'guard' ), 30 );
	}

	/**
	 * Refuse main-password API authentication for gated users.
	 *
	 * @param WP_User|WP_Error|null $user Current authentication result.
	 * @return WP_User|WP_Error|null
	 */
	public function guard( mixed $user ): mixed {
		if ( ! $user instanceof WP_User ) {
			return $user;
		}

		if ( ! $this->is_api_request() || $this->app_password_used ) {
			return $user;
		}

		if ( ! $this->eligibility->enforced_for( $user ) ) {
			return $user;
		}

		return new WP_Error(
			'swlv_api_auth_blocked',
			__( 'This account requires email verification at login, which is not possible over the API. Create an Application Password to authenticate API requests.', 'shivweb-login-verification' )
		);
	}

	/**
	 * Is this a REST or XML-RPC request?
	 */
	private function is_api_request(): bool {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return true;
		}

		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}
}
