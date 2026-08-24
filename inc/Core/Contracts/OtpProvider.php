<?php
/**
 * The code delivery seam.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core\Contracts;

use WP_User;

/**
 * How a one time code reaches the user. Email is the only implementation
 * in v1 (SWLV\Otp\Mailer). This one interface exists so a future factor
 * (TOTP, SMS) can slot in without touching the gate. Deliberately no
 * registry or multi-provider UI until a second provider actually ships.
 */
interface OtpProvider {

	/**
	 * Deliver a code to the user.
	 *
	 * @param WP_User $user             Recipient.
	 * @param string  $code             The plain code (never stored).
	 * @param int     $validity_minutes How long the code stays valid.
	 * @return bool Whether delivery was handed off successfully.
	 */
	public function deliver( WP_User $user, string $code, int $validity_minutes ): bool;
}
