<?php
/**
 * Who is gated, and is enforcement on at all.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Gate;

use SWLV\Core\Settings;
use WP_User;

/**
 * Central answers to two questions: is enforcement active, and does it
 * apply to this user. Honours the recovery escape hatches everywhere,
 * because operational safety (not locking the owner out) is part of the
 * security model.
 */
final class Eligibility {

	/**
	 * The enabled flag and the roles list come from settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Is the emergency kill switch pulled?
	 *
	 * The SWLV_DISABLE_OTP constant (wp-config.php) and the
	 * swlv_enforce filter both disable enforcement everywhere,
	 * including registration verification, before any setting is
	 * consulted. They are the "I locked myself out" recovery paths.
	 */
	public function kill_switch_active(): bool {
		if ( defined( 'SWLV_DISABLE_OTP' ) && SWLV_DISABLE_OTP ) {
			return true;
		}

		/**
		 * Programmatic master switch for OTP enforcement.
		 *
		 * Returning false disables the login gate and registration
		 * verification everywhere. Intended for recovery and for
		 * environments that gate with their own logic.
		 *
		 * @param bool $enforce Whether enforcement is allowed. Default true.
		 */
		return ! apply_filters( 'swlv_enforce', true );
	}

	/**
	 * Is login OTP enforcement on?
	 */
	public function enforcement_enabled(): bool {
		return $this->settings->enabled() && ! $this->kill_switch_active();
	}

	/**
	 * Is every kind of enforcement off?
	 *
	 * Used by the gate and the screen to release sessions that are
	 * already pending: pulling the kill switch or switching both
	 * features off must actually unlock users who are stuck mid
	 * verification, or the recovery documentation would lie.
	 */
	public function all_enforcement_off(): bool {
		if ( $this->kill_switch_active() ) {
			return true;
		}

		return ! $this->settings->enabled() && ! $this->settings->verify_at_registration();
	}

	/**
	 * Does the user's role set intersect the gated roles?
	 */
	public function role_gated( WP_User $user ): bool {
		return array() !== array_intersect( $this->settings->roles(), (array) $user->roles );
	}

	/**
	 * Is this user subject to the login gate right now?
	 */
	public function enforced_for( WP_User $user ): bool {
		return $this->enforcement_enabled() && $this->role_gated( $user );
	}
}
