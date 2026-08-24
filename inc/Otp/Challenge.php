<?php
/**
 * The shared challenge lifecycle rules.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Otp;

/**
 * Pure rules for one challenge entry: create, check a submitted code
 * with attempt and lockout bookkeeping, and gate a resend. The entry is
 * a plain array; callers own storage (the login flow keeps it in the
 * session record, the registration flow in a transient) and persist
 * whatever these methods return. Hashing stays outside so each call
 * site keeps its own purpose and subject domain separation.
 *
 * Entry shape:
 *   hash         string  Domain separated HMAC of the code, never the code.
 *   exp          int     Unix time the code expires.
 *   attempts     int     Wrong tries so far.
 *   sends        int     Codes sent so far (resend limit).
 *   last_sent    int     Unix time of the last send (cooldown anchor).
 *   locked_until int     Unix time a lockout ends, 0 when not locked.
 */
final class Challenge {

	public const OK       = 'ok';
	public const INVALID  = 'invalid';
	public const EXPIRED  = 'expired';
	public const LOCKED   = 'locked';
	public const COOLDOWN = 'cooldown';
	public const LIMIT    = 'limit';

	/**
	 * A fresh entry for a just-sent code.
	 *
	 * @param string $hash             HMAC of the code.
	 * @param int    $validity_minutes Code validity.
	 * @param int    $now              Current unix time.
	 * @return array<string, int|string>
	 */
	public static function fresh( string $hash, int $validity_minutes, int $now ): array {
		return array(
			'hash'         => $hash,
			'exp'          => $now + ( $validity_minutes * MINUTE_IN_SECONDS ),
			'attempts'     => 0,
			'sends'        => 1,
			'last_sent'    => $now,
			'locked_until' => 0,
		);
	}

	/**
	 * Replace the code on an existing entry (resend), keeping the send
	 * counters. Attempts reset with the new code.
	 *
	 * @param array<string, int|string> $entry            Current entry.
	 * @param string                    $hash             HMAC of the new code.
	 * @param int                       $validity_minutes Code validity.
	 * @param int                       $now              Current unix time.
	 * @return array<string, int|string>
	 */
	public static function resent( array $entry, string $hash, int $validity_minutes, int $now ): array {
		$entry['hash']      = $hash;
		$entry['exp']       = $now + ( $validity_minutes * MINUTE_IN_SECONDS );
		$entry['attempts']  = 0;
		$entry['sends']     = (int) $entry['sends'] + 1;
		$entry['last_sent'] = $now;

		return $entry;
	}

	/**
	 * Check a submitted code against an entry.
	 *
	 * Pure: the caller persists the returned entry (or deletes it on OK)
	 * and maps the status to UI.
	 *
	 * @param array<string, int|string> $entry           Current entry.
	 * @param bool                      $hash_matches    Result of the caller's constant time compare.
	 * @param int                       $max_attempts    Wrong tries before lockout.
	 * @param int                       $lockout_minutes Lockout length.
	 * @param int                       $now             Current unix time.
	 * @return array{0: string, 1: array<string, int|string>} Status and the entry to persist.
	 */
	public static function check( array $entry, bool $hash_matches, int $max_attempts, int $lockout_minutes, int $now ): array {
		if ( (int) $entry['locked_until'] > $now ) {
			return array( self::LOCKED, $entry );
		}

		if ( (int) $entry['exp'] < $now ) {
			return array( self::EXPIRED, $entry );
		}

		if ( $hash_matches ) {
			return array( self::OK, $entry );
		}

		$entry['attempts'] = (int) $entry['attempts'] + 1;

		if ( (int) $entry['attempts'] >= $max_attempts ) {
			// The lockout TTL is written once, here. It must never be
			// recomputed on later requests (a rolling TTL never ends).
			$entry['locked_until'] = $now + ( $lockout_minutes * MINUTE_IN_SECONDS );

			return array( self::LOCKED, $entry );
		}

		return array( self::INVALID, $entry );
	}

	/**
	 * May a new code be sent for this entry right now?
	 *
	 * Order: lockout, then cooldown, then the per-challenge send limit.
	 * Callers apply any cross-challenge caps (the per-account limiter)
	 * after this gate passes.
	 *
	 * @param array<string, int|string> $entry            Current entry.
	 * @param int                       $cooldown_seconds Seconds between sends.
	 * @param int                       $send_max         Total sends allowed.
	 * @param int                       $now              Current unix time.
	 * @return string Challenge::OK or a blocking status.
	 */
	public static function resend_gate( array $entry, int $cooldown_seconds, int $send_max, int $now ): string {
		if ( (int) $entry['locked_until'] > $now ) {
			return self::LOCKED;
		}

		if ( ( (int) $entry['last_sent'] + $cooldown_seconds ) > $now ) {
			return self::COOLDOWN;
		}

		if ( (int) $entry['sends'] >= $send_max ) {
			return self::LIMIT;
		}

		return self::OK;
	}

	/**
	 * Seconds left on the resend cooldown (0 when none).
	 *
	 * @param array<string, int|string> $entry            Current entry.
	 * @param int                       $cooldown_seconds Seconds between sends.
	 * @param int                       $now              Current unix time.
	 */
	public static function cooldown_remaining( array $entry, int $cooldown_seconds, int $now ): int {
		return max( 0, ( (int) $entry['last_sent'] + $cooldown_seconds ) - $now );
	}

	/**
	 * Minutes left on a lockout, rounded up (0 when not locked).
	 *
	 * @param array<string, int|string> $entry Current entry.
	 * @param int                       $now   Current unix time.
	 */
	public static function lockout_remaining_minutes( array $entry, int $now ): int {
		$seconds = max( 0, (int) $entry['locked_until'] - $now );

		return (int) ceil( $seconds / MINUTE_IN_SECONDS );
	}
}
