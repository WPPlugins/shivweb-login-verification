<?php
/**
 * The settings screen.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Admin;

use SWLV\Core\Settings;
use SWLV\Otp\Hasher;
use SWLV\Otp\Mailer;

/**
 * Settings > ShivWeb Login Verification. A plain Settings API form,
 * rendered manually. The one involved piece is the enable flow: turning
 * enforcement on requires sending yourself a test code and entering it,
 * a deliberate no-AJAX round trip that proves real inbox delivery
 * before anyone can be locked out (see Settings::sanitize()).
 */
final class SettingsPage {

	public const SLUG       = 'shivweb-login-verification';
	private const TEST_SEND = 'swlv_send_test';

	/**
	 * Settings supply the data and the sanitizer; the mailer sends the
	 * enable-guard test codes; usage data renders its own section.
	 */
	public function __construct(
		private readonly Settings $settings,
		private readonly Mailer $mailer,
		private readonly UsageData $usage_data,
	) {}

	/**
	 * Attach admin hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::TEST_SEND, array( $this, 'handle_send_test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SWLV_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Register the option with its sanitizer.
	 */
	public function register_setting(): void {
		register_setting(
			'swlv',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
			)
		);
	}

	/**
	 * Add the menu entry.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'ShivWeb Login Verification', 'shivweb-login-verification' ),
			__( 'Email Verification', 'shivweb-login-verification' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Settings link on the plugins list row.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ),
				esc_html__( 'Settings', 'shivweb-login-verification' )
			)
		);

		return $links;
	}

	/**
	 * Email a test code to the current admin and remember its hash.
	 */
	public function handle_send_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'shivweb-login-verification' ) );
		}

		check_admin_referer( self::TEST_SEND );

		$user = wp_get_current_user();
		$code = Hasher::generate( $this->settings->code_length() );

		$sent = $this->mailer->send( $user->user_email, $code, 10, $user->display_name );

		if ( $sent ) {
			set_transient( 'swlv_test_' . $user->ID, Hasher::hash( $code, Hasher::PURPOSE_TEST, (string) $user->ID ), 10 * MINUTE_IN_SECONDS );
		}

		// A transient, not a query flag: options.php redirects back to the
		// referer after a save, so a flag in the URL would re-show this
		// notice next to "Settings saved." forever.
		set_transient( 'swlv_test_notice_' . $user->ID, $sent ? 'sent' : 'failed', MINUTE_IN_SECONDS );

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Render the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$all = $this->settings->all();

		$test_notice = (string) get_transient( 'swlv_test_notice_' . get_current_user_id() );
		if ( '' !== $test_notice ) {
			delete_transient( 'swlv_test_notice_' . get_current_user_id() );
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'ShivWeb Login Verification', 'shivweb-login-verification' ); ?></h1>

			<?php settings_errors( Settings::OPTION ); ?>

			<?php if ( 'sent' === $test_notice ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html__( 'Test code sent. Check your inbox, then enter the code below and save with "Require a code at login" ticked.', 'shivweb-login-verification' ); ?></p></div>
			<?php elseif ( 'failed' === $test_notice ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html__( 'The test email could not be sent. Fix your site email delivery (an SMTP plugin is recommended) and try again.', 'shivweb-login-verification' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php settings_fields( 'swlv' ); ?>

				<h2><?php echo esc_html__( 'Enforcement', 'shivweb-login-verification' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Require a code at login', 'shivweb-login-verification' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[enabled]" value="1" <?php checked( (bool) $all['enabled'] ); ?>>
								<?php echo esc_html__( 'Hold new sessions of the roles below until an emailed code is entered', 'shivweb-login-verification' ); ?>
							</label>
							<?php if ( ! $all['enabled'] ) : ?>
								<p class="description"><?php echo esc_html__( 'Enabling requires a delivered test code: send one, enter it here, tick the box, and save.', 'shivweb-login-verification' ); ?></p>
								<p>
									<input type="text" name="<?php echo esc_attr( Settings::OPTION ); ?>[test_code]" value="" placeholder="<?php echo esc_attr__( 'Test code', 'shivweb-login-verification' ); ?>" autocomplete="off">
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Roles requiring a code', 'shivweb-login-verification' ); ?></th>
						<td>
							<?php foreach ( wp_roles()->roles as $slug => $role ) : ?>
								<label style="display:block;margin-bottom:4px;">
									<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $all['roles'], true ) ); ?>>
									<?php echo esc_html( translate_user_role( $role['name'] ) ); ?>
								</label>
							<?php endforeach; ?>
							<p class="description"><?php echo esc_html__( 'Keep your own role unticked until you have confirmed the flow works, so you cannot lock yourself out.', 'shivweb-login-verification' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Verify email at registration', 'shivweb-login-verification' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[verify_at_registration]" value="1" <?php checked( (bool) $all['verify_at_registration'] ); ?>>
								<?php echo esc_html__( 'New sign-ups of the roles above must confirm a code before their first session works', 'shivweb-login-verification' ); ?>
							</label>
							<p class="description"><?php echo esc_html__( 'Register forms verify with a popup before the account is created. Checkout registrations are verified right after, and abandoned unverified accounts are cleaned up daily.', 'shivweb-login-verification' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Code behavior', 'shivweb-login-verification' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->number_row( 'code_length', __( 'Code length (digits)', 'shivweb-login-verification' ), 4, 8, (int) $all['code_length'] );
					$this->number_row( 'validity_minutes', __( 'Code validity (minutes)', 'shivweb-login-verification' ), 1, 60, (int) $all['validity_minutes'] );
					$this->number_row( 'resend_cooldown', __( 'Resend cooldown (seconds)', 'shivweb-login-verification' ), 30, 900, (int) $all['resend_cooldown'] );
					$this->number_row( 'resend_max', __( 'Codes per login attempt', 'shivweb-login-verification' ), 3, 10, (int) $all['resend_max'] );
					$this->number_row( 'max_attempts', __( 'Wrong tries before lockout', 'shivweb-login-verification' ), 1, 20, (int) $all['max_attempts'] );
					$this->number_row( 'lockout_minutes', __( 'Lockout length (minutes)', 'shivweb-login-verification' ), 1, 1440, (int) $all['lockout_minutes'] );
					$this->number_row( 'account_send_max', __( 'Codes per account per window', 'shivweb-login-verification' ), 1, 100, (int) $all['account_send_max'] );
					$this->number_row( 'account_window_minutes', __( 'Account send window (minutes)', 'shivweb-login-verification' ), 5, 1440, (int) $all['account_window_minutes'] );
					$this->number_row( 'trusted_days', __( 'Trust devices for (days, 0 disables)', 'shivweb-login-verification' ), 0, 365, (int) $all['trusted_days'] );
					?>
				</table>

				<h2><?php echo esc_html__( 'Email', 'shivweb-login-verification' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'from_name', __( 'From name (optional)', 'shivweb-login-verification' ), (string) $all['from_name'] );
					$this->text_row( 'from_email', __( 'From email (optional)', 'shivweb-login-verification' ), (string) $all['from_email'], __( 'Leave empty to let WordPress or your SMTP plugin decide.', 'shivweb-login-verification' ) );
					$this->text_row( 'email_subject', _x( 'Subject', 'email subject line field', 'shivweb-login-verification' ), (string) $all['email_subject'] );
					?>
					<tr>
						<th scope="row"><label for="swlv-email-body"><?php echo esc_html__( 'Body (HTML)', 'shivweb-login-verification' ); ?></label></th>
						<td>
							<textarea id="swlv-email-body" name="<?php echo esc_attr( Settings::OPTION ); ?>[email_body]" rows="7" class="large-text code"><?php echo esc_textarea( (string) $all['email_body'] ); ?></textarea>
							<p class="description"><?php echo esc_html__( 'Placeholders: {otp}, {site_name}, {user_name}, {user_email}, {validity_minutes}. Allowed tags: a, br, p, strong, em, span.', 'shivweb-login-verification' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'On-screen messages', 'shivweb-login-verification' ); ?></h2>
				<p class="description"><?php echo esc_html__( 'The placeholders {email}, {seconds}, and {minutes} work in every message below.', 'shivweb-login-verification' ); ?></p>
				<table class="form-table" role="presentation">
					<?php
					$this->text_row( 'msg_sent', __( 'Code sent', 'shivweb-login-verification' ), (string) $all['msg_sent'] );
					$this->text_row( 'msg_invalid', __( 'Wrong code', 'shivweb-login-verification' ), (string) $all['msg_invalid'] );
					$this->text_row( 'msg_expired', __( 'Code expired', 'shivweb-login-verification' ), (string) $all['msg_expired'] );
					$this->text_row( 'msg_resent', __( 'Code resent', 'shivweb-login-verification' ), (string) $all['msg_resent'] );
					$this->text_row( 'msg_cooldown', __( 'Resend cooldown', 'shivweb-login-verification' ), (string) $all['msg_cooldown'] );
					$this->text_row( 'msg_resend_limit', __( 'Resend limit reached', 'shivweb-login-verification' ), (string) $all['msg_resend_limit'] );
					$this->text_row( 'msg_locked', __( 'Locked out', 'shivweb-login-verification' ), (string) $all['msg_locked'] );
					$this->text_row( 'msg_send_failed', __( 'Email failed to send', 'shivweb-login-verification' ), (string) $all['msg_send_failed'] );
					?>
				</table>

				<?php $this->usage_data->render_settings_rows(); ?>

				<?php submit_button(); ?>
			</form>

			<?php if ( ! $all['enabled'] ) : ?>
				<hr>
				<h2><?php echo esc_html__( 'Delivery test', 'shivweb-login-verification' ); ?></h2>
				<p><?php echo esc_html__( 'Send a code to your own email to prove delivery works. This is required before enforcement can be enabled.', 'shivweb-login-verification' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_SEND ); ?>">
					<?php wp_nonce_field( self::TEST_SEND ); ?>
					<?php submit_button( __( 'Send a test code to my email', 'shivweb-login-verification' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A number field row.
	 */
	private function number_row( string $key, string $label, int $min, int $max, int $value ): void {
		?>
		<tr>
			<th scope="row"><label for="swlv-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input id="swlv-<?php echo esc_attr( $key ); ?>" type="number" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" class="small-text">
			</td>
		</tr>
		<?php
	}

	/**
	 * A text field row.
	 */
	private function text_row( string $key, string $label, string $value, string $description = '' ): void {
		?>
		<tr>
			<th scope="row"><label for="swlv-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input id="swlv-<?php echo esc_attr( $key ); ?>" type="text" name="<?php echo esc_attr( Settings::OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" class="regular-text">
				<?php if ( '' !== $description ) : ?>
					<p class="description"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
