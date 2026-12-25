<?php
/**
 * Merchant support desk: system report and request email.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Support;

use WoassistcartAi\Admin\System_Status;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a secret-free support report and emails a merchant request.
 *
 * API keys and conversation contents are never included.
 *
 * @since 1.0.17
 */
final class Support_Desk {

	public const OPTION_REQUESTS = 'woassistcart_ai_support_requests';

	private const COOLDOWN = 60;

	private const MAX_STORED = 20;

	/**
	 * Settings.
	 *
	 * @since 1.0.17
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * System status.
	 *
	 * @since 1.0.17
	 * @var System_Status
	 */
	private System_Status $status;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.17
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.17
	 *
	 * @param Settings          $settings  Settings.
	 * @param System_Status     $status    System status.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Settings $settings, System_Status $status, Content_Sanitizer $sanitizer ) {
		$this->settings  = $settings;
		$this->status    = $status;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Destination inbox for merchant support requests.
	 *
	 * @since 1.0.17
	 *
	 * @return string
	 */
	public function recipient(): string {
		$custom = sanitize_email( $this->settings->get_string( 'support_email', '' ) );

		if ( '' !== $custom && is_email( $custom ) ) {
			return $custom;
		}

		$admin = sanitize_email( (string) get_option( 'admin_email' ) );

		return is_email( $admin ) ? $admin : '';
	}

	/**
	 * Plain-text environment report. Never includes secrets.
	 *
	 * @since 1.0.17
	 *
	 * @return string
	 */
	public function report(): string {
		$lines   = array();
		$lines[] = 'WoAssistCart AI support report';
		$lines[] = 'Site: ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines[] = 'URL: ' . home_url( '/' );
		$lines[] = 'WordPress: ' . get_bloginfo( 'version' );
		$lines[] = 'PHP: ' . PHP_VERSION;
		$lines[] = 'Locale: ' . determine_locale();

		foreach ( $this->status->collect() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}

		$theme = wp_get_theme();
		$lines[] = 'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );

		return implode( "\n", $lines );
	}

	/**
	 * Recent stored requests, newest first.
	 *
	 * @since 1.0.17
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		$stored = get_option( self::OPTION_REQUESTS, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Sends one merchant support request and stores a local copy.
	 *
	 * @since 1.0.17
	 *
	 * @param string $name    Merchant name.
	 * @param string $email   Reply email.
	 * @param string $subject Subject.
	 * @param string $message Message.
	 * @return array{sent:bool,message:string}
	 */
	public function submit( string $name, string $email, string $subject, string $message ): array {
		$user_id = get_current_user_id();
		$lock    = 'woassistcart_ai_support_' . $user_id;

		if ( get_transient( $lock ) ) {
			return array(
				'sent'    => false,
				'message' => __( 'A support request was already sent. Please wait a moment before sending another.', 'woassistcart-ai' ),
			);
		}

		$name    = $this->sanitizer->sanitize( $name, 80 );
		$email   = sanitize_email( $email );
		$subject = $this->sanitizer->sanitize( $subject, 120 );
		$message = $this->sanitizer->sanitize( $message, 2000 );
		$to      = $this->recipient();

		if ( '' === $name ) {
			return array(
				'sent'    => false,
				'message' => __( 'Please enter your name.', 'woassistcart-ai' ),
			);
		}

		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'sent'    => false,
				'message' => __( 'Enter a valid email address.', 'woassistcart-ai' ),
			);
		}

		if ( mb_strlen( $subject ) < 3 ) {
			return array(
				'sent'    => false,
				'message' => __( 'Please enter a short subject.', 'woassistcart-ai' ),
			);
		}

		if ( mb_strlen( $message ) < 10 ) {
			return array(
				'sent'    => false,
				'message' => __( 'Please describe the problem in a little more detail.', 'woassistcart-ai' ),
			);
		}

		if ( '' === $to ) {
			return array(
				'sent'    => false,
				'message' => __( 'No support email is configured.', 'woassistcart-ai' ),
			);
		}

		$mail_subject = sprintf(
			/* translators: 1: site name, 2: request subject */
			__( '[%1$s] WoAssistCart AI support: %2$s', 'woassistcart-ai' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$subject
		);

		$body  = __( 'A store manager sent a WoAssistCart AI support request.', 'woassistcart-ai' ) . "\n\n";
		$body .= __( 'Name:', 'woassistcart-ai' ) . ' ' . $name . "\n";
		$body .= __( 'Email:', 'woassistcart-ai' ) . ' ' . $email . "\n";
		$body .= __( 'Subject:', 'woassistcart-ai' ) . ' ' . $subject . "\n\n";
		$body .= $message . "\n\n";
		$body .= $this->report();

		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'Reply-To: ' . $name . ' <' . $email . '>',
		);

		$sent = wp_mail( $to, $mail_subject, $body, $headers );

		$this->store(
			array(
				'time'    => time(),
				'name'    => $name,
				'email'   => $email,
				'subject' => $subject,
				'to'      => $to,
				'sent'    => (bool) $sent,
			)
		);

		set_transient( $lock, 1, self::COOLDOWN );

		if ( ! $sent ) {
			return array(
				'sent'    => false,
				'message' => __( 'The request was saved, but the email could not be sent. Copy the system report and send it yourself.', 'woassistcart-ai' ),
			);
		}

		return array(
			'sent'    => true,
			'message' => __( 'Support request sent. A copy of the system report was included.', 'woassistcart-ai' ),
		);
	}

	/**
	 * Prepends one request to the stored list.
	 *
	 * @since 1.0.17
	 *
	 * @param array<string,mixed> $row Request row.
	 * @return void
	 */
	private function store( array $row ): void {
		$rows = $this->recent();
		array_unshift( $rows, $row );
		$rows = array_slice( $rows, 0, self::MAX_STORED );

		update_option( self::OPTION_REQUESTS, $rows, false );
	}
}
