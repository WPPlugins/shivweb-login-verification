<?php
/**
 * Email delivery of codes.
 *
 * @package ShivwebLoginVerification
 */

declare( strict_types=1 );

namespace SWLV\Otp;

use SWLV\Core\Contracts\OtpProvider;
use SWLV\Core\Settings;
use WP_User;

/**
 * The only OtpProvider in v1. Sends through wp_mail() and nothing else:
 * SMTP transport, deliverability, and mail logging belong to the site's
 * dedicated mail plugin. wp_mail() returning true means handed off, not
 * delivered, which is exactly why enabling enforcement requires a real
 * test code round trip.
 */
final class Mailer implements OtpProvider {

	/**
	 * Subject, body and From configuration come from settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Email a code to the user.
	 *
	 * @param WP_User $user             Recipient.
	 * @param string  $code             The plain code.
	 * @param int     $validity_minutes How long the code stays valid.
	 */
	public function deliver( WP_User $user, string $code, int $validity_minutes ): bool {
		return $this->send( $user->user_email, $code, $validity_minutes, $user->display_name );
	}

	/**
	 * Send a code to an arbitrary address (pre-account registration,
	 * admin test codes).
	 *
	 * @param string $email            Recipient address.
	 * @param string $code             The plain code.
	 * @param int    $validity_minutes How long the code stays valid.
	 * @param string $name             Recipient display name, may be empty.
	 */
	public function send( string $email, string $code, int $validity_minutes, string $name = '' ): bool {
		$placeholders = array(
			'{otp}'              => esc_html( $code ),
			'{site_name}'        => esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'{user_name}'        => esc_html( '' !== $name ? $name : $email ),
			'{user_email}'       => esc_html( $email ),
			'{validity_minutes}' => esc_html( (string) $validity_minutes ),
		);

		$subject = strtr( $this->settings->email_subject(), $this->text_placeholders( $code, $email, $name, $validity_minutes ) );

		// The body was wp_kses sanitized on save. Dynamic values are escaped
		// per placeholder above; the body itself must never be run through
		// esc_html(), which would destroy its markup.
		$body = strtr( $this->settings->email_body(), $placeholders );

		$headers = array();

		$from_email = $this->settings->from_email();
		if ( '' !== $from_email ) {
			$from_name = $this->settings->from_name();
			$headers[] = '' !== $from_name
				? sprintf( 'From: %s <%s>', $from_name, $from_email )
				: sprintf( 'From: %s', $from_email );
		}

		// Scope the HTML content type to this one send. Leaving the filter
		// attached would corrupt every other plugin's plain text email.
		$content_type = static fn (): string => 'text/html';

		add_filter( 'wp_mail_content_type', $content_type );
		$sent = wp_mail( $email, $subject, $body, $headers );
		remove_filter( 'wp_mail_content_type', $content_type );

		return $sent;
	}

	/**
	 * Placeholder map for plain text contexts (the subject line).
	 *
	 * @return array<string, string>
	 */
	private function text_placeholders( string $code, string $email, string $name, int $validity_minutes ): array {
		return array(
			'{otp}'              => $code,
			'{site_name}'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'{user_name}'        => '' !== $name ? $name : $email,
			'{user_email}'       => $email,
			'{validity_minutes}' => (string) $validity_minutes,
		);
	}
}
