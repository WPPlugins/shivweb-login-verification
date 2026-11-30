<?php
/**
 * The usage report consent notice, its settings section, and the
 * deactivation survey.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Admin;

use SWLV\Telemetry\Telemetry;

/**
 * Everything an administrator sees about usage data:
 *
 * - a one-time notice asking whether to allow the weekly report,
 *   shown only on the Dashboard, Plugins, and this plugin's settings
 *   screen, and gone for good after Allow or No thanks;
 * - a "Help improve the plugin" checkbox inside the main settings form,
 *   saved by its normal Save Changes button;
 * - an optional survey when the plugin is deactivated from the Plugins
 *   screen. Skipping it deactivates straight away.
 */
final class UsageData {

	public const PRIVACY_URL = 'https://shivweb.com/privacy-policy/';

	private const CHOICE_ACTION = 'swlv_usage_choice';
	private const SURVEY_ACTION = 'swlv_deactivation_feedback';

	/**
	 * The telemetry service stores the choice and sends.
	 */
	public function __construct( private readonly Telemetry $telemetry ) {}

	/**
	 * Attach admin hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
		add_action( 'admin_post_' . self::CHOICE_ACTION, array( $this, 'handle_choice' ) );
		add_action( 'wp_ajax_' . self::SURVEY_ACTION, array( $this, 'handle_survey' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_survey' ) );
	}

	/**
	 * The consent notice, while nobody has decided yet.
	 */
	public function render_notice(): void {
		if ( Telemetry::PENDING !== Telemetry::status() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . SettingsPage::SLUG ), true ) ) {
			return;
		}

		?>
		<div class="notice notice-info swlv-usage-notice">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CHOICE_ACTION ); ?>">
				<?php wp_nonce_field( self::CHOICE_ACTION ); ?>
				<p><strong><?php echo esc_html__( 'Help improve ShivWeb Login Verification', 'shivweb-login-verification' ); ?></strong></p>
				<p><?php echo esc_html__( 'Share a few basic details once a week so we know which setups to test on and which features to improve first: your site address, software versions, and which plugin features are on. Never user accounts, customer data, or login codes. You can switch it off any time under Settings, Email Verification.', 'shivweb-login-verification' ); ?></p>
				<p>
					<label>
						<input type="checkbox" name="email" value="1">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: the site's admin email address. */
								__( 'Also include the admin email (%s) so Shiv Web can tell you about important updates and security fixes.', 'shivweb-login-verification' ),
								(string) get_option( 'admin_email' )
							)
						);
						?>
					</label>
				</p>
				<p>
					<button type="submit" name="choice" value="allow" class="button button-primary"><?php echo esc_html__( 'Allow', 'shivweb-login-verification' ); ?></button>
					<button type="submit" name="choice" value="decline" class="button"><?php echo esc_html__( 'No thanks', 'shivweb-login-verification' ); ?></button>
					<a href="<?php echo esc_url( self::PRIVACY_URL ); ?>" target="_blank" rel="noopener noreferrer" style="margin-left:8px;"><?php echo esc_html__( 'Privacy policy', 'shivweb-login-verification' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Register the choice with the main settings form, so its normal
	 * "Save Changes" button saves it too.
	 */
	public function register_setting(): void {
		register_setting(
			'swlv',
			Telemetry::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_choice' ),
			)
		);
	}

	/**
	 * Turn the settings form checkbox into a stored choice.
	 *
	 * Saving the settings with the box unticked is not a "no" while
	 * nobody has answered yet: the consent notice keeps asking. Only
	 * unticking a box that was ticked switches reports off.
	 *
	 * Internal saves (the stored shape, with a status) pass straight
	 * through, because register_setting() filters every update of this
	 * option, not only the form.
	 *
	 * @param mixed $input Submitted or stored value.
	 * @return array<string, mixed>
	 */
	public function sanitize_choice( mixed $input ): array {
		if ( is_array( $input ) && isset( $input['status'] ) ) {
			return Telemetry::normalize( $input );
		}

		$input  = is_array( $input ) ? $input : array();
		$before = Telemetry::status();

		if ( ! empty( $input['allow'] ) ) {
			$status = Telemetry::ALLOWED;
		} elseif ( Telemetry::PENDING === $before ) {
			$status = Telemetry::PENDING;
		} else {
			$status = Telemetry::DECLINED;
		}

		return Telemetry::choice( $status, ! empty( $input['email'] ) );
	}

	/**
	 * The "Help improve the plugin" rows inside the main settings form.
	 */
	public function render_settings_rows(): void {
		$name = Telemetry::OPTION;

		?>
		<h2 id="swlv-usage-data"><?php echo esc_html__( 'Help improve the plugin', 'shivweb-login-verification' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Usage data', 'shivweb-login-verification' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow]" value="1" <?php checked( Telemetry::ALLOWED, Telemetry::status() ); ?>>
						<?php echo esc_html__( 'Share usage data with Shiv Web to help improve ShivWeb Login Verification', 'shivweb-login-verification' ); ?>
					</label>
					<br>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[email]" value="1" <?php checked( Telemetry::email_allowed() ); ?>>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: the site's admin email address. */
								__( 'Also include the admin email (%s) for important update and security emails', 'shivweb-login-verification' ),
								(string) get_option( 'admin_email' )
							)
						);
						?>
					</label>
					<p class="description">
						<?php echo esc_html( self::what_is_sent() ); ?>
						<a href="<?php echo esc_url( self::PRIVACY_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Privacy policy', 'shivweb-login-verification' ); ?></a>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Store the choice from the consent notice.
	 */
	public function handle_choice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'shivweb-login-verification' ) );
		}

		check_admin_referer( self::CHOICE_ACTION );

		$allow = isset( $_POST['choice'] ) && 'allow' === sanitize_key( wp_unslash( $_POST['choice'] ) );
		$email = ! empty( $_POST['email'] );

		$this->telemetry->decide( $allow, $email );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Load the survey on the Plugins screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_survey( string $hook_suffix ): void {
		if ( 'plugins.php' !== $hook_suffix || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		wp_enqueue_style( 'swlv-deactivation-survey', SWLV_URL . 'assets/css/deactivation-survey.css', array(), SWLV_VERSION );
		wp_enqueue_script( 'swlv-deactivation-survey', SWLV_URL . 'assets/js/deactivation-survey.js', array(), SWLV_VERSION, true );

		$allowed = Telemetry::ALLOWED === Telemetry::status();

		wp_localize_script(
			'swlv-deactivation-survey',
			'swlvSurvey',
			array(
				'plugin'  => plugin_basename( SWLV_FILE ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::SURVEY_ACTION,
				'nonce'   => wp_create_nonce( self::SURVEY_ACTION ),
				'reasons' => Telemetry::survey_reasons(),
				'i18n'    => array(
					'title'       => __( 'Quick question before you go', 'shivweb-login-verification' ),
					'intro'       => __( 'Why are you deactivating ShivWeb Login Verification? Your answer helps fix what went wrong.', 'shivweb-login-verification' ),
					'details'     => __( 'Anything to add? (optional)', 'shivweb-login-verification' ),
					'placeholder' => __( 'For example, which plugin you switched to, or what did not work.', 'shivweb-login-verification' ),
					'privacy'     => $allowed
						? __( 'Sends your answer with your site address and the plugin, WordPress, and PHP versions to Shiv Web.', 'shivweb-login-verification' )
						: __( 'Sends only your answer and the plugin, WordPress, and PHP versions to Shiv Web. Your site address is not included.', 'shivweb-login-verification' ),
					'submit'      => __( 'Send and deactivate', 'shivweb-login-verification' ),
					'skip'        => __( 'Skip and deactivate', 'shivweb-login-verification' ),
					'cancel'      => __( 'Cancel', 'shivweb-login-verification' ),
					'sending'     => __( 'Sending...', 'shivweb-login-verification' ),
				),
			)
		);
	}

	/**
	 * Receive a survey answer and pass it on.
	 */
	public function handle_survey(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}

		check_ajax_referer( self::SURVEY_ACTION, 'nonce' );

		$reason  = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$details = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';

		if ( '' === $reason ) {
			wp_send_json_error( null, 400 );
		}

		$this->telemetry->send_feedback( $reason, $details );

		// The answer is best effort: deactivation goes ahead either way.
		wp_send_json_success();
	}

	/**
	 * Why to share, then what is shared, in two short lines. The full
	 * field list is in the readme under "Usage data (opt-in)".
	 */
	private static function what_is_sent(): string {
		return __( 'Shows us which WordPress, PHP, and WooCommerce versions to test on and which features to improve first. Shares your site address, software versions, and which features are on. Never user accounts, customer data, or login codes.', 'shivweb-login-verification' );
	}
}
