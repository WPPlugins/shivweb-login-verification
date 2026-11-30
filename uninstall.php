<?php
/**
 * Uninstall cleanup.
 *
 * Removes everything the plugin stored, on every site of a network.
 * Uninstalling sends nothing anywhere.
 * Session payloads are WordPress session data and vanish with the
 * sessions themselves, so they need no cleanup here.
 *
 * @package ShivwebLoginVerification
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove one site's option, scheduled event, and leftover transients.
 *
 * @return void
 */
function swlv_uninstall_site() {
	delete_option( 'swlv_settings' );
	delete_option( 'swlv_telemetry' );

	wp_clear_scheduled_hook( 'swlv_cleanup_abandoned_accounts' );
	wp_clear_scheduled_hook( 'swlv_telemetry_ping' );

	/*
	 * Transients are self-expiring, but a leftover sweep keeps the options
	 * table clean. A direct query is acceptable in this one-off uninstall
	 * context; there is no API to delete transients by prefix.
	 */
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off uninstall sweep, no prefix delete API exists.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_swlv_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_swlv_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	// Options, cron events, and transients are per site.
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $swlv_site_id ) {
		switch_to_blog( (int) $swlv_site_id );
		swlv_uninstall_site();
		restore_current_blog();
	}
} else {
	swlv_uninstall_site();
}

// User meta lives in one network-global table; clean it once.
// delete_metadata() has no wildcard support, so every key is enumerated.
foreach ( array( 'swlv_trusted_devices', 'swlv_account_sends', 'swlv_unverified_registration' ) as $swlv_meta_key ) {
	delete_metadata( 'user', 0, $swlv_meta_key, '', true );
}
