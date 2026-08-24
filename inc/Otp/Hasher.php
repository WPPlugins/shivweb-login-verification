<?php
/**
 * Code generation and domain separated hashing.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Otp;

/**
 * Codes are generated with a CSPRNG and stored only as a keyed HMAC.
 * The purpose label and a per-challenge subject are mixed into the key,
 * so a hash minted in one context (say, a registration challenge for
 * one email) can never be compared or replayed in another.
 */
final class Hasher {

	public const PURPOSE_LOGIN        = 'login';
	public const PURPOSE_REGISTRATION = 'registration';
	public const PURPOSE_TEST         = 'test';

	/**
	 * Generate a fixed width numeric code. Leading zeros are preserved.
	 *
	 * @param int $length Code length (digits).
	 */
	public static function generate( int $length ): string {
		$length = max( 4, min( 8, $length ) );

		return str_pad( (string) random_int( 0, ( 10 ** $length ) - 1 ), $length, '0', STR_PAD_LEFT );
	}

	/**
	 * Domain separated HMAC of a code.
	 *
	 * @param string $code    The plain code.
	 * @param string $purpose One of the PURPOSE_* constants.
	 * @param string $subject Per-challenge subject (user ID or target email).
	 */
	public static function hash( string $code, string $purpose, string $subject ): string {
		$key = hash_hmac( 'sha256', $purpose . "\x1f" . $subject, wp_salt( 'auth' ) );

		return hash_hmac( 'sha256', $code, $key );
	}

	/**
	 * Constant time comparison of a stored hash against a submitted code.
	 *
	 * @param string $stored_hash The stored HMAC.
	 * @param string $code        The submitted plain code.
	 * @param string $purpose     One of the PURPOSE_* constants.
	 * @param string $subject     The same subject the hash was minted with.
	 */
	public static function verify( string $stored_hash, string $code, string $purpose, string $subject ): bool {
		return hash_equals( $stored_hash, self::hash( $code, $purpose, $subject ) );
	}
}
