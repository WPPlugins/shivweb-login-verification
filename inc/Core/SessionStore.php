<?php
/**
 * Per-session state and challenge storage on the session record.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core;

use SWLV\Gate\Eligibility;
use SWLV\Otp\TrustedDevice;
use SWLV\Registration\AbandonedAccounts;
use SWLV\Registration\PendingSignup;
use WP_Session_Tokens;
use WP_User;

/**
 * The anti-bypass primitive. Both the verification state and the code
 * challenge for a session live inside the WordPress session record,
 * under one payload key, reached only through the public
 * WP_Session_Tokens API (never the raw session_tokens user meta).
 *
 * Why the session record: the pending or verified decision must be
 * bound to the session token, which lives server side. A browser can
 * only present its auth cookie; it cannot forge a verified state. The
 * payload also auto-cleans on logout, expiry, and log-out-everywhere,
 * and it works with session token drop-ins (for example Redis).
 *
 * The challenge (code hash, attempts, expiry) shares the same record:
 * it is strictly per session data, so keeping it next to the state
 * removes a second store, all pruning code, and any uninstall residue.
 *
 * Payload shape under the 'swlv' key:
 *   state     string 'pending' | 'verified' | 'exempt'
 *   challenge array|absent  A SWLV\Otp\Challenge entry.
 *
 * Invariant: never trust a client supplied value to decide
 * verification. Only state() may gate.
 */
final class SessionStore {

	public const SESSION_KEY = 'swlv';

	/**
	 * Eligibility and trusted devices feed the seeding decision;
	 * settings drive the registration-verification branch.
	 */
	public function __construct(
		private readonly Eligibility $eligibility,
		private readonly TrustedDevice $trusted,
		private readonly Settings $settings,
	) {}

	/**
	 * Wire the seeding filter. attach_session_information runs the
	 * moment an auth cookie is created, which covers every standard
	 * login path: wp-login.php, WooCommerce My Account, classic and
	 * block checkout, social login plugins, and programmatic
	 * wp_set_auth_cookie() calls.
	 */
	public function register_hooks(): void {
		add_filter( 'attach_session_information', array( $this, 'seed' ), 10, 2 );
	}

	/**
	 * Decide the initial state for a brand new session.
	 *
	 * @param array<string, mixed> $session Session payload being created.
	 * @param int                  $user_id User logging in.
	 * @return array<string, mixed>
	 */
	public function seed( array $session, int $user_id ): array {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof WP_User ) {
			return $session;
		}

		$session[ self::SESSION_KEY ] = array( 'state' => $this->initial_state( $user )->value );

		return $session;
	}

	/**
	 * The current session's state.
	 *
	 * Sessions created before the plugin was active carry no payload key
	 * and are treated as exempt: activating the plugin must not lock out
	 * everyone who was already logged in.
	 */
	public function state(): State {
		$payload = $this->payload();

		$raw = is_array( $payload ) ? (string) ( $payload['state'] ?? State::Exempt->value ) : State::Exempt->value;

		return State::tryFrom( $raw ) ?? State::Pending;
	}

	/**
	 * Flip the current session to verified and drop its challenge.
	 */
	public function mark_verified(): void {
		$this->mutate(
			static function ( array $data ): array {
				$data['state'] = State::Verified->value;
				unset( $data['challenge'] );

				return $data;
			}
		);
	}

	/**
	 * The current session's challenge entry, if any.
	 *
	 * @return array<string, int|string>|null
	 */
	public function challenge(): ?array {
		$payload = $this->payload();

		$challenge = is_array( $payload ) ? ( $payload['challenge'] ?? null ) : null;

		return is_array( $challenge ) ? $challenge : null;
	}

	/**
	 * Persist the current session's challenge entry.
	 *
	 * @param array<string, int|string> $entry Challenge entry.
	 */
	public function put_challenge( array $entry ): void {
		$this->mutate(
			static function ( array $data ) use ( $entry ): array {
				$data['challenge'] = $entry;

				return $data;
			}
		);
	}

	/**
	 * Initial state for a user's brand new session.
	 */
	private function initial_state( WP_User $user ): State {
		// A genuine anonymous self-registration is auto-logged-in right
		// after signup. Interrupting that first session with an OTP wall
		// (mid-checkout especially) kills conversion, and a typo'd email
		// would dead-end the signup entirely. So with registration
		// verification off, that one session passes; with it on, only an
		// email the registration gate already proved passes, and
		// everything else fails closed to pending.
		$fresh_signup = PendingSignup::consume_registered_flag( (int) $user->ID );

		$this->clear_dormant_registration_tag( $user );

		if ( ! $this->eligibility->enforced_for( $user ) ) {
			// Even when the login gate does not apply, a fresh signup
			// under registration verification must still be challenged.
			if ( $fresh_signup && $this->registration_challenge_applies( $user ) ) {
				return State::Pending;
			}

			return State::Exempt;
		}

		if ( $fresh_signup ) {
			return $this->registration_challenge_applies( $user ) ? State::Pending : State::Verified;
		}

		if ( $this->trusted->is_trusted( (int) $user->ID ) ) {
			return State::Verified;
		}

		return State::Pending;
	}

	/**
	 * Under verify_at_registration, must this just-registered user's
	 * auto-login session still be challenged?
	 */
	private function registration_challenge_applies( WP_User $user ): bool {
		if ( ! $this->settings->verify_at_registration() || $this->eligibility->kill_switch_active() ) {
			return false;
		}

		if ( ! $this->eligibility->role_gated( $user ) ) {
			return false;
		}

		if ( PendingSignup::consume_preverified( $user->user_email ) ) {
			return false;
		}

		// Not proven pre-account: create-then-verify. Tag the account so
		// the abandoned account sweep can find it if the owner walks away.
		update_user_meta( (int) $user->ID, AbandonedAccounts::META, time() );

		return true;
	}

	/**
	 * Drop a dormant unverified-registration tag on login.
	 *
	 * With registration verification off, or the kill switch pulled, the
	 * tag can never be cleared by verifying, yet the account is clearly
	 * in use: its owner is logging in right now. Left in place, turning
	 * the feature back on later would hand this live account to the
	 * abandoned account sweep. While the feature is on, the tag stays:
	 * verifying on the OTP screen is what clears it.
	 */
	private function clear_dormant_registration_tag( WP_User $user ): void {
		if ( $this->settings->verify_at_registration() && ! $this->eligibility->kill_switch_active() ) {
			return;
		}

		if ( '' === (string) get_user_meta( (int) $user->ID, AbandonedAccounts::META, true ) ) {
			return;
		}

		delete_user_meta( (int) $user->ID, AbandonedAccounts::META );
	}

	/**
	 * The current session's plugin payload.
	 *
	 * @return array<string, mixed>|null
	 */
	private function payload(): ?array {
		$session = $this->current_session();

		if ( null === $session ) {
			return null;
		}

		$payload = $session[ self::SESSION_KEY ] ?? null;

		return is_array( $payload ) ? $payload : null;
	}

	/**
	 * Read, transform, and write back the current session's payload.
	 *
	 * @param callable $transform Receives the payload array, returns the
	 *                            payload array to store.
	 */
	private function mutate( callable $transform ): void {
		$user_id = get_current_user_id();
		$token   = wp_get_session_token();

		if ( $user_id < 1 || '' === $token ) {
			return;
		}

		$manager = WP_Session_Tokens::get_instance( $user_id );
		$session = $manager->get( $token );

		if ( ! is_array( $session ) ) {
			return;
		}

		$data = $session[ self::SESSION_KEY ] ?? array();
		$data = is_array( $data ) ? $data : array();

		$session[ self::SESSION_KEY ] = $transform( $data );

		$manager->update( $token, $session );
	}

	/**
	 * The full current session record.
	 *
	 * @return array<string, mixed>|null
	 */
	private function current_session(): ?array {
		$user_id = get_current_user_id();
		$token   = wp_get_session_token();

		if ( $user_id < 1 || '' === $token ) {
			return null;
		}

		$session = WP_Session_Tokens::get_instance( $user_id )->get( $token );

		return is_array( $session ) ? $session : null;
	}
}
