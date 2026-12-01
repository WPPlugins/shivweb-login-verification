<?php
/**
 * The OTP screen: one virtual URL that renders the form and accepts
 * its own verify and resend submissions.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Gate;

use SWLV\Core\SessionStore;
use SWLV\Core\Settings;
use SWLV\Core\State;
use SWLV\Otp\AccountLimiter;
use SWLV\Otp\Challenge;
use SWLV\Otp\Hasher;
use SWLV\Otp\Mailer;
use SWLV\Otp\TrustedDevice;
use WP_User;

/**
 * Why a virtual query-var page and not a real WP Page: a stored page
 * can be trashed, which silently 404s the verification flow. A virtual
 * page has no database row to lose.
 *
 * Why server rendered and server enforced, not a JS modal: a popup
 * drawn in JavaScript can be dismissed or bypassed by requesting a
 * different URL. This screen is a real page the gate forces you onto;
 * it only looks like a modal. It works fully without JavaScript (every
 * state re-renders on POST); JS adds autofocus and the resend countdown.
 *
 * Why the form posts back to this same URL instead of admin-post.php:
 * one URL means one allow-list entry and no action-parameter routing
 * that other surfaces could be tricked into honouring. The handler runs
 * on template_redirect at priority -2, before the gate at -1, so a
 * pending session can always reach it and nothing else. Both run below
 * zero because WooCommerce dispatches wc-ajax from template_redirect at
 * priority 0 and dies there; the gate must win that race.
 *
 * Why inline CSS/JS: separate asset requests from a pending session can
 * be 403'd by caches, CDNs, or security plugins. Inlining keeps the
 * screen self contained; a strict CSP site loses only the JS niceties.
 * The code is attached to src-less registered handles with
 * wp_add_inline_style()/wp_add_inline_script() and printed with
 * wp_print_styles()/wp_print_scripts(), so it flows through the core
 * asset APIs while still producing zero external asset requests (the
 * same pattern core uses for global styles).
 */
final class Screen {

	public const QUERY_VAR = 'swlv_verify';
	public const NONCE     = 'swlv_screen';

	/**
	 * The screen orchestrates sessions, settings, mail, the account
	 * limiter and trusted devices; it owns no state of its own.
	 */
	public function __construct(
		private readonly SessionStore $sessions,
		private readonly Settings $settings,
		private readonly Mailer $mailer,
		private readonly AccountLimiter $limiter,
		private readonly TrustedDevice $trusted,
		private readonly Eligibility $eligibility,
	) {}

	/**
	 * Intercept the virtual URL before the gate runs.
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'handle' ), -2 );
	}

	/**
	 * The screen's canonical URL.
	 *
	 * @param string $redirect_to Destination to return to after verifying.
	 */
	public static function url( string $redirect_to = '' ): string {
		$url = add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );

		if ( '' !== $redirect_to ) {
			$url = add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $url );
		}

		return $url;
	}

	/**
	 * Render the screen, or process one of its submissions.
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; handlers verify their own nonce.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}

		nocache_headers();

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( $this->redirect_target() ) );
			exit;
		}

		// A released session (already verified, exempt, or freed by the
		// recovery hatches) has nothing to do here; sending it a code
		// would fire mail from a screen the gate no longer enforces.
		if ( State::Pending !== $this->sessions->state() || $this->eligibility->all_enforcement_off() ) {
			wp_safe_redirect( $this->redirect_target() );
			exit;
		}

		$user = wp_get_current_user();

		$notice = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']
			? $this->handle_post( $user )
			: $this->ensure_challenge( $user );

		$this->render( $user, $notice );
		exit;
	}

	/**
	 * Process a verify or resend submission.
	 *
	 * @return string Message key for the re-render.
	 */
	private function handle_post( WP_User $user ): string {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return $this->ensure_challenge( $user );
		}

		$action = isset( $_POST['swlv_action'] ) ? sanitize_key( wp_unslash( $_POST['swlv_action'] ) ) : '';

		return 'resend' === $action ? $this->handle_resend( $user ) : $this->handle_verify( $user );
	}

	/**
	 * Check the submitted code.
	 *
	 * @return string Message key for the re-render.
	 */
	private function handle_verify( WP_User $user ): string {
		// Nonce verified in handle_post().
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$code = isset( $_POST['swlv_code'] ) ? preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['swlv_code'] ) ) ) : '';

		$entry = $this->sessions->challenge();

		if ( null === $entry ) {
			return $this->ensure_challenge( $user );
		}

		$matches = '' !== $code && Hasher::verify( (string) $entry['hash'], $code, Hasher::PURPOSE_LOGIN, (string) $user->ID );

		[ $status, $entry ] = Challenge::check(
			$entry,
			$matches,
			$this->settings->max_attempts(),
			$this->settings->lockout_minutes(),
			time()
		);

		if ( Challenge::OK === $status ) {
			$this->sessions->mark_verified();

			// A create-then-verify registration is confirmed by any
			// successful verification.
			delete_user_meta( (int) $user->ID, 'swlv_unverified_registration' );

			// Nonce verified in handle_post().
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! empty( $_POST['swlv_remember'] ) ) {
				$this->trusted->remember( (int) $user->ID );
			}

			wp_safe_redirect( $this->redirect_target() );
			exit;
		}

		$this->sessions->put_challenge( $entry );

		return match ( $status ) {
			Challenge::LOCKED  => 'locked',
			Challenge::EXPIRED => 'expired',
			default            => 'invalid',
		};
	}

	/**
	 * Send a fresh code for an existing challenge.
	 *
	 * @return string Message key for the re-render.
	 */
	private function handle_resend( WP_User $user ): string {
		$entry = $this->sessions->challenge();

		if ( null === $entry ) {
			return $this->ensure_challenge( $user );
		}

		$status = Challenge::resend_gate( $entry, $this->settings->resend_cooldown(), $this->settings->resend_max(), time() );

		if ( Challenge::OK !== $status ) {
			return match ( $status ) {
				Challenge::LOCKED   => 'locked',
				Challenge::COOLDOWN => 'cooldown',
				default             => 'resend_limit',
			};
		}

		if ( ! $this->limiter->allows( (int) $user->ID ) ) {
			return 'resend_limit';
		}

		$code = Hasher::generate( $this->settings->code_length() );

		if ( ! $this->mailer->deliver( $user, $code, $this->settings->validity_minutes() ) ) {
			return 'send_failed';
		}

		$this->limiter->record( (int) $user->ID );
		$this->sessions->put_challenge(
			Challenge::resent( $entry, Hasher::hash( $code, Hasher::PURPOSE_LOGIN, (string) $user->ID ), $this->settings->validity_minutes(), time() )
		);

		return 'resent';
	}

	/**
	 * Lazily create and send the first code of the session.
	 *
	 * Codes are generated on first view of the screen, not at login, so
	 * a login that never reaches the screen never sends mail.
	 *
	 * @return string Message key for the render.
	 */
	private function ensure_challenge( WP_User $user ): string {
		$entry = $this->sessions->challenge();

		if ( null !== $entry ) {
			$now = time();

			if ( (int) $entry['locked_until'] > $now ) {
				return 'locked';
			}

			if ( (int) $entry['exp'] < $now ) {
				return 'expired';
			}

			return 'sent';
		}

		if ( ! $this->limiter->allows( (int) $user->ID ) ) {
			return 'resend_limit';
		}

		$code = Hasher::generate( $this->settings->code_length() );

		if ( ! $this->mailer->deliver( $user, $code, $this->settings->validity_minutes() ) ) {
			return 'send_failed';
		}

		$this->limiter->record( (int) $user->ID );
		$this->sessions->put_challenge(
			Challenge::fresh( Hasher::hash( $code, Hasher::PURPOSE_LOGIN, (string) $user->ID ), $this->settings->validity_minutes(), time() )
		);

		return 'sent';
	}

	/**
	 * The validated post-verification destination. Never the screen
	 * itself (redirect loop), never off site.
	 */
	private function redirect_target(): string {
		// PHP already decoded the query parameter once; decoding again
		// would corrupt destinations whose own query contains %-escapes.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- read-only destination, validated by wp_validate_redirect.
		$raw = isset( $_REQUEST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';

		$fallback = home_url( '/' );

		if ( '' === $raw || str_contains( $raw, self::QUERY_VAR ) ) {
			return $fallback;
		}

		return wp_validate_redirect( $raw, $fallback );
	}

	/**
	 * Mask an email for display: jo***@e***.com.
	 */
	private function mask_email( string $email ): string {
		$at = strrpos( $email, '@' );

		if ( false === $at ) {
			return $email;
		}

		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );

		$local = substr( $local, 0, min( 2, strlen( $local ) ) ) . '***';

		$labels = explode( '.', $domain );
		$tld    = array_pop( $labels );
		$labels = array_map( static fn ( string $l ): string => substr( $l, 0, 1 ) . '***', $labels );

		return $local . '@' . implode( '.', array( ...$labels, $tld ) );
	}

	/**
	 * Fill the {email}, {seconds}, {minutes} placeholders of a screen
	 * message.
	 */
	private function message( string $key, WP_User $user ): string {
		$entry = $this->sessions->challenge();
		$now   = time();

		return strtr(
			$this->settings->message( $key ),
			array(
				'{email}'   => $this->mask_email( $user->user_email ),
				'{seconds}' => (string) ( null !== $entry ? Challenge::cooldown_remaining( $entry, $this->settings->resend_cooldown(), $now ) : 0 ),
				'{minutes}' => (string) ( null !== $entry ? Challenge::lockout_remaining_minutes( $entry, $now ) : 0 ),
			)
		);
	}

	/**
	 * Register and enqueue the screen's inline assets.
	 *
	 * The handles have no src on purpose: a pending session must never
	 * depend on an asset request that a cache, CDN, or security plugin
	 * could block, so the code is attached inline and printed by
	 * render() via wp_print_styles()/wp_print_scripts().
	 */
	private function enqueue_assets(): void {
		wp_register_style( 'swlv-screen', false, array(), SWLV_VERSION );
		wp_add_inline_style( 'swlv-screen', self::inline_css() );
		wp_enqueue_style( 'swlv-screen' );

		wp_register_script( 'swlv-screen', false, array(), SWLV_VERSION, true );
		wp_add_inline_script( 'swlv-screen', self::inline_js() );
		wp_enqueue_script( 'swlv-screen' );
	}

	/**
	 * The screen's stylesheet.
	 */
	private static function inline_css(): string {
		return <<<'CSS'
	body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Oxygen-Sans,Ubuntu,Cantarell,"Helvetica Neue",sans-serif;background:#f0f0f1;color:#1d2327;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px;box-sizing:border-box}
	.swlv-card{background:#fff;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.13);max-width:400px;width:100%;padding:32px;box-sizing:border-box;text-align:center}
	.swlv-card h1{font-size:20px;margin:0 0 12px}
	.swlv-msg{font-size:14px;line-height:1.5;margin:0 0 20px;color:#50575e}
	.swlv-msg.is-error{color:#b32d2e}
	.swlv-code{font-size:24px;letter-spacing:.4em;text-align:center;width:100%;padding:10px 0 10px .4em;border:1px solid #8c8f94;border-radius:4px;box-sizing:border-box}
	.swlv-code:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;outline:none}
	.swlv-btn{display:inline-block;width:100%;margin-top:16px;padding:10px;font-size:14px;font-weight:600;color:#fff;background:#2271b1;border:none;border-radius:4px;cursor:pointer}
	.swlv-btn:hover{background:#135e96}
	.swlv-link{background:none;border:none;color:#2271b1;cursor:pointer;font-size:13px;padding:0;text-decoration:underline}
	.swlv-link:disabled{color:#8c8f94;cursor:default;text-decoration:none}
	.swlv-remember{display:flex;align-items:center;gap:8px;justify-content:center;margin-top:14px;font-size:13px;color:#50575e}
	.swlv-foot{margin-top:22px;font-size:13px}
	.swlv-foot a{color:#50575e}
	.swlv-actions{margin-top:18px}
	.swlv-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
CSS;
	}

	/**
	 * The resend-countdown script. The screen works fully without it.
	 */
	private static function inline_js(): string {
		return <<<'JS'
(function(){
	var b=document.getElementById('swlv-resend');
	if(!b){return;}
	var s=parseInt(b.getAttribute('data-cooldown'),10)||0;
	if(s<1){return;}
	var t=b.textContent;
	b.disabled=true;
	var i=setInterval(function(){
		s--;
		if(s<1){clearInterval(i);b.disabled=false;b.textContent=t;return;}
		b.textContent=t+' ('+s+')';
	},1000);
	b.textContent=t+' ('+s+')';
})();
JS;
	}

	/**
	 * Output the full screen document and its inline assets.
	 *
	 * @param WP_User $user   Current user.
	 * @param string  $notice Message key to display.
	 */
	private function render( WP_User $user, string $notice ): void {
		$entry = $this->sessions->challenge();
		$now   = time();

		$locked  = null !== $entry && (int) $entry['locked_until'] > $now;
		$expired = null !== $entry && ! $locked && (int) $entry['exp'] < $now;

		$show_input  = null !== $entry && ! $locked && ! $expired;
		$show_resend = ! $locked;

		$cooldown = null !== $entry ? Challenge::cooldown_remaining( $entry, $this->settings->resend_cooldown(), $now ) : 0;

		$is_error = in_array( $notice, array( 'invalid', 'expired', 'locked', 'resend_limit', 'send_failed', 'cooldown' ), true );

		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );

		$this->enqueue_assets();

		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html__( 'Verify your email', 'shivweb-login-verification' ); ?></title>
		<?php wp_print_styles( 'swlv-screen' ); ?>
</head>
<body>
<div class="swlv-card">
	<h1><?php echo esc_html__( 'Verify your email', 'shivweb-login-verification' ); ?></h1>
	<p class="swlv-msg<?php echo $is_error ? ' is-error' : ''; ?>" id="swlv-msg"<?php echo $is_error ? ' role="alert"' : ''; ?>><?php echo esc_html( $this->message( $notice, $user ) ); ?></p>

		<?php if ( $show_input ) : ?>
	<form method="post" action="<?php echo esc_url( self::url( $this->redirect_target() ) ); ?>">
			<?php wp_nonce_field( self::NONCE ); ?>
		<input type="hidden" name="swlv_action" value="verify">
		<label class="swlv-hidden" for="swlv-code"><?php echo esc_html__( 'Verification code', 'shivweb-login-verification' ); ?></label>
		<input class="swlv-code" id="swlv-code" type="text" name="swlv_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" maxlength="<?php echo esc_attr( (string) Settings::MAX_CODE_LENGTH ); ?>" aria-describedby="swlv-msg"<?php echo $is_error ? ' aria-invalid="true"' : ''; ?> required autofocus>
			<?php if ( $this->settings->trusted_days() > 0 ) : ?>
		<label class="swlv-remember">
			<input type="checkbox" name="swlv_remember" value="1">
				<?php
				printf(
					esc_html(
						/* translators: %d: number of days. */
						_n(
							'Trust this device for %d day',
							'Trust this device for %d days',
							$this->settings->trusted_days(),
							'shivweb-login-verification'
						)
					),
					(int) $this->settings->trusted_days()
				);
				?>
		</label>
		<?php endif; ?>
		<button type="submit" class="swlv-btn"><?php echo esc_html__( 'Verify', 'shivweb-login-verification' ); ?></button>
	</form>
	<?php endif; ?>

		<?php if ( $show_resend ) : ?>
	<form method="post" action="<?php echo esc_url( self::url( $this->redirect_target() ) ); ?>" class="swlv-actions">
			<?php wp_nonce_field( self::NONCE ); ?>
		<input type="hidden" name="swlv_action" value="resend">
		<button type="submit" class="swlv-link" id="swlv-resend" data-cooldown="<?php echo esc_attr( (string) $cooldown ); ?>">
			<?php echo esc_html__( 'Send a new code', 'shivweb-login-verification' ); ?>
		</button>
	</form>
	<?php endif; ?>

	<p class="swlv-foot">
		<a href="<?php echo esc_url( wp_logout_url() ); ?>"><?php echo esc_html__( 'Log out', 'shivweb-login-verification' ); ?></a>
	</p>
</div>
		<?php wp_print_scripts( 'swlv-screen' ); ?>
</body>
</html>
		<?php
	}
}
