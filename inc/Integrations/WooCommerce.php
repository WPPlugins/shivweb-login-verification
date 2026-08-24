<?php
/**
 * WooCommerce glue.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Integrations;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use SWLV\Gate\Gate;
use SWLV\Gate\Screen;

/**
 * There is deliberately almost nothing here. WooCommerce logins (My
 * Account, classic checkout) go through the same wp_signon() auth
 * cookie path as everything else, so the post-login gate covers them
 * with no per-form code. The block checkout logs in client side over
 * the Store API, which the gate's REST filter already refuses for
 * pending sessions; the one thing WooCommerce needs is the nudge script
 * that turns that refusal into a redirect to the OTP screen.
 *
 * Loaded only when WooCommerce is active. On a plain WordPress site
 * none of this runs and the gate still protects every login.
 */
final class WooCommerce {

	/**
	 * Attach hooks.
	 */
	public function register_hooks(): void {
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_nudge' ) );
	}

	/**
	 * HPOS: compatible, the plugin never touches orders (the abandoned
	 * accounts sweep only reads them through wc_get_orders()).
	 * Block checkout: compatible, the Store API is gated and the nudge
	 * routes the shopper to the OTP screen.
	 */
	public function declare_compatibility(): void {
		if ( ! class_exists( FeaturesUtil::class ) ) {
			return;
		}

		FeaturesUtil::declare_compatibility( 'custom_order_tables', SWLV_FILE, true );
		FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SWLV_FILE, true );
	}

	/**
	 * Load the nudge on the checkout page only. It enqueues before the
	 * shopper can become pending (logging in at checkout is what flips
	 * them), so the script itself is never behind the gate.
	 */
	public function enqueue_checkout_nudge(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_enqueue_script(
			'swlv-checkout-nudge',
			SWLV_URL . 'assets/js/checkout-nudge.js',
			array(),
			SWLV_VERSION,
			true
		);

		wp_localize_script(
			'swlv-checkout-nudge',
			'swlvNudge',
			array(
				'errorCode' => Gate::ERROR_CODE,
				'screenUrl' => Screen::url( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '' ),
			)
		);
	}
}
