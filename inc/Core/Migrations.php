<?php
/**
 * One-time settings schema migrations.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Core;

/**
 * On boot, an option stored with a schema_version lower than
 * Settings::SCHEMA_VERSION (or missing one) is stepped forward one
 * version at a time and re-saved, before anything reads settings.
 */
final class Migrations {

	/**
	 * Run any pending migrations.
	 */
	public static function maybe_run(): void {
		$stored = get_option( Settings::OPTION, null );

		if ( ! is_array( $stored ) ) {
			return;
		}

		$version = (int) ( $stored['schema_version'] ?? 0 );

		if ( $version >= Settings::SCHEMA_VERSION ) {
			return;
		}

		while ( $version < Settings::SCHEMA_VERSION ) {
			++$version;
			$stored = self::step( $stored, $version );
		}

		$stored['schema_version'] = Settings::SCHEMA_VERSION;
		update_option( Settings::OPTION, $stored );
	}

	/**
	 * Transform the stored array up to one target version.
	 *
	 * Add a case here together with every SCHEMA_VERSION bump.
	 *
	 * @param array<string, mixed> $stored Stored option value.
	 * @param int                  $target The version being stepped to.
	 * @return array<string, mixed>
	 */
	private static function step( array $stored, int $target ): array {
		switch ( $target ) {
			case 1:
				// Version 1 is the initial schema. Nothing to transform.
				break;
		}

		return $stored;
	}
}
