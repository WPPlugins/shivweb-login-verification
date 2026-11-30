<?php
/**
 * Opt-in usage reports and deactivation feedback.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Telemetry;

use SWLV\Core\Settings;

/**
 * Nothing leaves the site until an administrator clicks Allow (or ticks
 * the box on the settings screen). This class owns that choice, builds
 * the report, and sends it. The report never contains user accounts,
 * customer data, codes, or anything typed into the site: only the site
 * address, software versions, and which plugin features are switched on.
 *
 * Choice states:
 *   pending   nobody decided yet; the consent notice is shown.
 *   allowed   a weekly report is sent.
 *   declined  nothing is sent, and the notice never returns.
 *
 * Deactivation feedback is separate: it is sent only when someone fills
 * in the survey and clicks the send button, which is its own consent.
 */
final class Telemetry {

	public const OPTION    = 'swlv_telemetry';
	public const CRON_HOOK = 'swlv_telemetry_ping';

	public const PENDING  = 'pending';
	public const ALLOWED  = 'allowed';
	public const DECLINED = 'declined';

	private const ENDPOINT = 'https://shivweb.com/wp-json/shivweb-insights/v1/';
	private const PLUGIN   = 'shivweb-login-verification';

	/**
	 * Reasons offered in the deactivation survey. Keys are what is sent.
	 *
	 * @return array<string, string>
	 */
	public static function survey_reasons(): array {
		return array(
			'temporary'     => __( 'I only need to turn it off for a short time', 'shivweb-login-verification' ),
			'emails'        => __( 'Login codes did not arrive by email', 'shivweb-login-verification' ),
			'compatibility' => __( 'It did not work with my login, checkout, or another plugin', 'shivweb-login-verification' ),
			'setup'         => __( 'It was hard to set up', 'shivweb-login-verification' ),
			'missing'       => __( 'It is missing a feature I need', 'shivweb-login-verification' ),
			'better_plugin' => __( 'I found a better plugin', 'shivweb-login-verification' ),
			'other'         => __( 'Other', 'shivweb-login-verification' ),
		);
	}

	/**
	 * Settings supply the feature flags reported in the weekly ping.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Keep the weekly event in step with the stored choice.
	 */
	public function register_hooks(): void {
		add_action( self::CRON_HOOK, array( $this, 'send_report' ) );
		add_action( 'init', array( $this, 'sync_schedule' ) );

		// The choice can change from the consent notice or the settings
		// form. Reacting to the option itself covers both.
		add_action( 'update_option_' . self::OPTION, array( $this, 'on_choice_changed' ), 10, 2 );
		add_action(
			'add_option_' . self::OPTION,
			function ( string $option, mixed $value ): void {
				$this->on_choice_changed( array(), $value );
			},
			10,
			2
		);
	}

	/**
	 * Schedule the weekly report while allowed, remove it otherwise.
	 */
	public function sync_schedule(): void {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( self::ALLOWED === self::status() ) {
			if ( ! $scheduled ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON_HOOK );
			}
			return;
		}

		if ( $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * The stored choice, merged over defaults.
	 *
	 * @return array{status: string, email: bool, site_id: string, decided: int, last_sent: int}
	 */
	public static function stored(): array {
		return self::normalize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Coerce any stored or submitted value into the choice shape.
	 *
	 * @param mixed $stored Raw value.
	 * @return array{status: string, email: bool, site_id: string, decided: int, last_sent: int}
	 */
	public static function normalize( mixed $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();

		$status = (string) ( $stored['status'] ?? self::PENDING );

		return array(
			'status'    => in_array( $status, array( self::PENDING, self::ALLOWED, self::DECLINED ), true ) ? $status : self::PENDING,
			'email'     => ! empty( $stored['email'] ),
			'site_id'   => (string) ( $stored['site_id'] ?? '' ),
			'decided'   => (int) ( $stored['decided'] ?? 0 ),
			'last_sent' => (int) ( $stored['last_sent'] ?? 0 ),
		);
	}

	/**
	 * The current choice: pending, allowed, or declined.
	 */
	public static function status(): string {
		return self::stored()['status'];
	}

	/**
	 * May the admin email be included in reports?
	 */
	public static function email_allowed(): bool {
		$stored = self::stored();

		return self::ALLOWED === $stored['status'] && $stored['email'];
	}

	/**
	 * The choice that results from a decision, built on what is stored.
	 *
	 * @param string $status New status.
	 * @param bool   $email  Include the admin email (only kept when allowed).
	 * @return array{status: string, email: bool, site_id: string, decided: int, last_sent: int}
	 */
	public static function choice( string $status, bool $email ): array {
		$before = self::stored();

		return array(
			'status'    => $status,
			'email'     => self::ALLOWED === $status && $email,
			'site_id'   => '' !== $before['site_id'] ? $before['site_id'] : wp_generate_uuid4(),
			'decided'   => $status === $before['status'] && self::PENDING !== $status ? $before['decided'] : time(),
			'last_sent' => $before['last_sent'],
		);
	}

	/**
	 * Record an administrator's choice from the consent notice.
	 */
	public function decide( bool $allow, bool $email ): void {
		self::save( self::choice( $allow ? self::ALLOWED : self::DECLINED, $email ) );
	}

	/**
	 * React to a changed choice, wherever it was made.
	 *
	 * Allowing sends the first report right away. Switching from allowed
	 * to anything else sends one last message carrying only the random
	 * site ID, so the receiving end can delete everything it holds for
	 * this site.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $value     New option value.
	 */
	public function on_choice_changed( mixed $old_value, mixed $value ): void {
		$was = self::normalize( $old_value )['status'];
		$now = self::normalize( $value );

		if ( $was === $now['status'] ) {
			return;
		}

		$this->sync_schedule();

		if ( self::ALLOWED === $now['status'] ) {
			$this->send_report( 'allowed' );
			return;
		}

		if ( self::ALLOWED === $was && '' !== $now['site_id'] ) {
			self::post(
				'ping',
				array(
					'event'   => 'opt_out',
					'plugin'  => self::PLUGIN,
					'site_id' => $now['site_id'],
				),
				3
			);
		}
	}

	/**
	 * Send the usage report, if allowed.
	 *
	 * @param string $event Why the report is sent: weekly, allowed, activated, or deactivated.
	 */
	public function send_report( string $event = 'weekly' ): void {
		if ( self::ALLOWED !== self::status() ) {
			return;
		}

		// Deactivation waits at most 3 seconds, so a slow receiver never
		// holds up the Plugins screen for long.
		$sent = self::post( 'ping', $this->report( $event ), 'deactivated' === $event ? 3 : 5 );

		if ( $sent ) {
			$stored              = self::stored();
			$stored['last_sent'] = time();
			self::save( $stored );
		}
	}

	/**
	 * The exact report this site sends.
	 *
	 * @param string $event Why the report is sent.
	 * @return array<string, mixed>
	 */
	public function report( string $event = 'weekly' ): array {
		global $wp_version;

		$all = $this->settings->all();

		return array(
			'event'          => $event,
			'plugin'         => self::PLUGIN,
			'site_id'        => self::site_id(),
			'site_url'       => home_url(),
			'email'          => self::email_allowed() ? (string) get_option( 'admin_email' ) : '',
			'plugin_version' => SWLV_VERSION,
			'wp_version'     => (string) $wp_version,
			'php_version'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
			'wc_version'     => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			'locale'         => get_locale(),
			'multisite'      => is_multisite(),
			'theme'          => get_stylesheet(),
			'features'       => array(
				'login_codes'        => (bool) $all['enabled'],
				'registration_codes' => (bool) $all['verify_at_registration'],
				'roles'              => array_values( (array) $all['roles'] ),
				'trusted_days'       => (int) $all['trusted_days'],
			),
		);
	}

	/**
	 * Send one deactivation survey answer.
	 *
	 * The site address is included only when usage reports are allowed;
	 * otherwise the answer arrives with versions and a random ID only.
	 */
	public function send_feedback( string $reason, string $details ): bool {
		global $wp_version;

		$reasons = self::survey_reasons();
		$reason  = array_key_exists( $reason, $reasons ) ? $reason : 'other';
		$allowed = self::ALLOWED === self::status();

		return self::post(
			'feedback',
			array(
				'plugin'         => self::PLUGIN,
				'site_id'        => self::site_id(),
				'site_url'       => $allowed ? home_url() : '',
				'email'          => self::email_allowed() ? (string) get_option( 'admin_email' ) : '',
				'reason'         => $reason,
				'details'        => mb_substr( $details, 0, 1000 ),
				'plugin_version' => SWLV_VERSION,
				'wp_version'     => (string) $wp_version,
				'php_version'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
				'wc_version'     => defined( 'WC_VERSION' ) ? (string) WC_VERSION : '',
			),
			5
		);
	}

	/**
	 * Reactivation on a site that already allowed reports: say it is
	 * back, so the receiver stops listing it as deactivated. A brand new
	 * install is still pending here and sends nothing.
	 */
	public static function on_activate(): void {
		if ( self::ALLOWED === self::status() ) {
			( new self( new Settings() ) )->send_report( 'activated' );
		}
	}

	/**
	 * Deactivation: one last report if allowed, then stop the schedule.
	 */
	public static function on_deactivate(): void {
		if ( self::ALLOWED === self::status() ) {
			( new self( new Settings() ) )->send_report( 'deactivated' );
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * This site's random ID, created on first use. It is not derived
	 * from anything on the site.
	 */
	private static function site_id(): string {
		$stored = self::stored();

		if ( '' === $stored['site_id'] ) {
			$stored['site_id'] = wp_generate_uuid4();
			self::save( $stored );
		}

		return $stored['site_id'];
	}

	/**
	 * Persist the choice. Not autoloaded: only admin screens and the
	 * weekly event read it.
	 *
	 * @param array<string, mixed> $value Choice array.
	 */
	private static function save( array $value ): void {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, $value, '', false );
			return;
		}

		update_option( self::OPTION, $value, false );
	}

	/**
	 * POST a JSON body to the receiver.
	 *
	 * Always waits for the answer: a request sent without waiting is
	 * dropped by many servers the moment the sender hangs up.
	 *
	 * @param string               $route   Endpoint route: ping or feedback.
	 * @param array<string, mixed> $body    Data to send.
	 * @param int                  $timeout Seconds to wait at most.
	 * @return bool Whether the receiver accepted it.
	 */
	private static function post( string $route, array $body, int $timeout ): bool {
		/**
		 * Base URL of the usage report receiver.
		 *
		 * @param string $endpoint Default https://shivweb.com/wp-json/shivweb-insights/v1/.
		 */
		$endpoint = trailingslashit( (string) apply_filters( 'swlv_telemetry_endpoint', self::ENDPOINT ) );

		$response = wp_safe_remote_post(
			$endpoint . $route,
			array(
				'timeout'    => $timeout,
				'headers'    => array( 'Content-Type' => 'application/json' ),
				'body'       => (string) wp_json_encode( $body ),
				'user-agent' => 'ShivWebLoginVerification/' . SWLV_VERSION,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}
}
