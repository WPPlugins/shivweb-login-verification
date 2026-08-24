<?php
/**
 * The per-session verification state.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core;

/**
 * The OTP state of a single login session. Persisted in the session
 * record, so the string values are a storage contract: changing them
 * is a migration.
 */
enum State: string {

	/**
	 * Password accepted, code not yet verified. The gate blocks this
	 * session everywhere except the OTP screen and logout.
	 */
	case Pending = 'pending';

	/**
	 * Code verified (or trusted device / pre-verified registration).
	 * Normal access.
	 */
	case Verified = 'verified';

	/**
	 * Not subject to enforcement (role not gated, enforcement off, or a
	 * session created before the plugin existed). Normal access.
	 */
	case Exempt = 'exempt';
}
