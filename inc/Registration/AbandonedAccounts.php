<?php
/**
 * Daily sweep of abandoned create-then-verify accounts.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Registration;

use SWLV\Core\Settings;
use SWLV\Gate\Eligibility;

/**
 * Checkout and Store API registrations cannot be verified before the
 * account exists, so they are created first and challenged after
 * (create-then-verify). When the owner walks away without ever
 * verifying (usually a typo'd email), the account would sit unverified
 * forever. This sweep deletes those husks after a grace period.
 *
 * Deliberately conservative:
 * - never runs on multisite (user deletion has network semantics),
 * - never deletes an account with a WooCommerce order (a paying
 *   customer keeps the account and is simply challenged at each login),
 * - never deletes an account with elevated capabilities,
 * - a filter can veto any deletion,
 * - bounded to 50 deletions per run.
 */
final class AbandonedAccounts {

	public const CRON_HOOK = 'swlv_cleanup_abandoned_accounts';
	public const META      = 'swlv_unverified_registration';

	private const BATCH = 50;

	/**
	 * The sweep only runs while the feature that tags accounts is on.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Eligibility $eligibility,
	) {}

	/**
	 * Schedule the daily event and attach the worker.
	 */
	public function register_hooks(): void {
		add_action( self::CRON_HOOK, array( $this, 'sweep' ) );

		add_action(
			'init',
			static function (): void {
				if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
					wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
				}
			}
		);
	}

	/**
	 * Delete abandoned unverified accounts past the grace period.
	 */
	public function sweep(): void {
		if ( is_multisite() ) {
			return;
		}

		// With registration verification off or the kill switch pulled,
		// tagged accounts seed exempt sessions and can never clear their
		// tag by verifying, so deleting them would destroy legitimate
		// accounts. The tags stay dormant until the feature returns.
		if ( ! $this->settings->verify_at_registration() || $this->eligibility->kill_switch_active() ) {
			return;
		}

		// WooCommerce data with WooCommerce inactive: the paying-customer
		// guard in must_keep() cannot run, so no deletion is safe. Skip
		// this run; the tags keep and the next active run decides.
		if ( ! function_exists( 'wc_get_orders' ) && false !== get_option( 'woocommerce_db_version', false ) ) {
			return;
		}

		/**
		 * Grace period before an unverified create-then-verify account
		 * is deleted.
		 *
		 * @param int $max_age Seconds. Default two days. Zero or less
		 *                     disables the cleanup entirely.
		 */
		$max_age = (int) apply_filters( 'swlv_abandoned_account_max_age', 2 * DAY_IN_SECONDS );

		if ( $max_age <= 0 ) {
			return;
		}

		$cutoff = time() - $max_age;

		// Only tags already past the cutoff, oldest first. Asking for any
		// tag would let a busy shop fill every batch with accounts still
		// inside their grace period, and the old ones would never be reached.
		$user_ids = get_users(
			array(
				'meta_key'     => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded daily cron query.
				'meta_value'   => $cutoff, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- bounded daily cron query.
				'meta_compare' => '<=',
				'meta_type'    => 'NUMERIC',
				'orderby'      => 'meta_value_num',
				'order'        => 'ASC',
				'number'       => self::BATCH,
				'fields'       => 'ID',
			)
		);

		foreach ( $user_ids as $user_id ) {
			$user_id = (int) $user_id;

			$registered = (int) get_user_meta( $user_id, self::META, true );

			if ( $registered <= 0 || $registered > $cutoff ) {
				continue; // Still inside the grace period.
			}

			if ( $this->must_keep( $user_id ) ) {
				delete_user_meta( $user_id, self::META );
				continue;
			}

			/**
			 * Veto the deletion of one abandoned unverified account.
			 *
			 * @param bool $delete  Whether to delete. Default true.
			 * @param int  $user_id The account in question.
			 */
			if ( ! apply_filters( 'swlv_delete_abandoned_account', true, $user_id ) ) {
				delete_user_meta( $user_id, self::META );
				continue;
			}

			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user_id );
		}
	}

	/**
	 * Built-in keep guards: real customers and privileged accounts.
	 */
	private function must_keep( int $user_id ): bool {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return true;
		}

		if ( $user->has_cap( 'edit_posts' ) || $user->has_cap( 'manage_options' ) ) {
			return true;
		}

		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'customer_id' => $user_id,
					'limit'       => 1,
					'return'      => 'ids',
				)
			);

			if ( array() !== $orders ) {
				return true;
			}
		}

		return false;
	}
}
