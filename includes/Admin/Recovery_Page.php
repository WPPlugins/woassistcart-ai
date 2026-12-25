<?php
/**
 * Admin cart recovery screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Recovery\Cart_Recovery_Service;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, recent abandoned carts, test email and preview.
 *
 * @since 1.0.11
 */
final class Recovery_Page {

	/**
	 * Recovery service.
	 *
	 * @since 1.0.11
	 * @var Cart_Recovery_Service
	 */
	private Cart_Recovery_Service $recovery;

	/**
	 * Settings.
	 *
	 * @since 1.0.11
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.11
	 *
	 * @param Cart_Recovery_Service $recovery Recovery.
	 * @param Settings              $settings Settings.
	 */
	public function __construct( Cart_Recovery_Service $recovery, Settings $settings ) {
		$this->recovery = $recovery;
		$this->settings = $settings;
	}

	/**
	 * Registers preview and test-email AJAX.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_woassistcart_ai_recovery_test_email', array( $this, 'ajax_test_email' ) );
		add_action( 'wp_ajax_woassistcart_ai_recovery_preview', array( $this, 'ajax_preview' ) );
	}

	/**
	 * Renders the recovery tab.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function render(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();

		Ui::card_open(
			__( 'Cart Recovery', 'woassistcart-ai' ),
			__( 'When a shopper leaves items in the cart and an email is known, the store can send a restore link. Product names and prices come from WooCommerce.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array(
				'cart_recovery_enabled',
				'cart_recovery_threshold_minutes',
				'cart_recovery_min_value',
				'cart_recovery_campaign_days',
				'cart_recovery_max_emails',
				'cart_recovery_require_consent',
				'cart_recovery_from_name',
				'cart_recovery_from_email',
				'cart_recovery_subject',
				'cart_recovery_header',
				'cart_recovery_body',
				'cart_recovery_cta',
				'cart_recovery_footer',
				'cart_recovery_redirect',
				'cart_recovery_custom_url',
				'cart_recovery_step2_enabled',
				'cart_recovery_step2_delay_hours',
				'cart_recovery_step3_enabled',
				'cart_recovery_step3_delay_hours',
				'cart_recovery_retention_days',
			)
		);

		Ui::field_toggle(
			$name . '[cart_recovery_enabled]',
			__( 'Send abandoned cart emails', 'woassistcart-ai' ),
			$this->settings->get_bool( 'cart_recovery_enabled', false ),
			__( 'Off by default. Emails go only to a known address after the idle time.', 'woassistcart-ai' )
		);
		Ui::field_number( $name . '[cart_recovery_threshold_minutes]', __( 'Idle minutes before the first email', 'woassistcart-ai' ), (int) ( $values['cart_recovery_threshold_minutes'] ?? 60 ), 5, 10080 );
		Ui::field_text( $name . '[cart_recovery_min_value]', __( 'Minimum cart total', 'woassistcart-ai' ), (string) ( $values['cart_recovery_min_value'] ?? '0' ) );
		Ui::field_number( $name . '[cart_recovery_campaign_days]', __( 'Campaign length (days)', 'woassistcart-ai' ), (int) ( $values['cart_recovery_campaign_days'] ?? 7 ), 1, 30 );
		Ui::field_number( $name . '[cart_recovery_max_emails]', __( 'Maximum emails per cart', 'woassistcart-ai' ), (int) ( $values['cart_recovery_max_emails'] ?? 1 ), 1, 3 );
		Ui::field_toggle(
			$name . '[cart_recovery_require_consent]',
			__( 'Require checkout consent', 'woassistcart-ai' ),
			$this->settings->get_bool( 'cart_recovery_require_consent', true ),
			__( 'Shows a checkbox on checkout. Logged-in shoppers still need consent when this is on.', 'woassistcart-ai' )
		);
		Ui::field_toggle( $name . '[cart_recovery_step2_enabled]', __( 'Send a second email', 'woassistcart-ai' ), $this->settings->get_bool( 'cart_recovery_step2_enabled', false ) );
		Ui::field_number( $name . '[cart_recovery_step2_delay_hours]', __( 'Hours before the second email', 'woassistcart-ai' ), (int) ( $values['cart_recovery_step2_delay_hours'] ?? 24 ), 1, 168 );
		Ui::field_toggle( $name . '[cart_recovery_step3_enabled]', __( 'Send a third email', 'woassistcart-ai' ), $this->settings->get_bool( 'cart_recovery_step3_enabled', false ) );
		Ui::field_number( $name . '[cart_recovery_step3_delay_hours]', __( 'Hours before the third email', 'woassistcart-ai' ), (int) ( $values['cart_recovery_step3_delay_hours'] ?? 48 ), 1, 168 );
		Ui::field_text( $name . '[cart_recovery_from_name]', __( 'From name', 'woassistcart-ai' ), (string) ( $values['cart_recovery_from_name'] ?? '' ) );
		Ui::field_text( $name . '[cart_recovery_from_email]', __( 'From email', 'woassistcart-ai' ), (string) ( $values['cart_recovery_from_email'] ?? '' ), '', 'email' );
		Ui::field_text( $name . '[cart_recovery_subject]', __( 'Email subject', 'woassistcart-ai' ), (string) ( $values['cart_recovery_subject'] ?? '' ) );
		Ui::field_text( $name . '[cart_recovery_header]', __( 'Email heading', 'woassistcart-ai' ), (string) ( $values['cart_recovery_header'] ?? '' ) );
		Ui::field_textarea( $name . '[cart_recovery_body]', __( 'Email body', 'woassistcart-ai' ), (string) ( $values['cart_recovery_body'] ?? '' ) );
		Ui::field_text( $name . '[cart_recovery_cta]', __( 'Button text', 'woassistcart-ai' ), (string) ( $values['cart_recovery_cta'] ?? '' ) );
		Ui::field_text( $name . '[cart_recovery_footer]', __( 'Footer text', 'woassistcart-ai' ), (string) ( $values['cart_recovery_footer'] ?? '' ) );
		Ui::field_select(
			$name . '[cart_recovery_redirect]',
			__( 'Restore link opens', 'woassistcart-ai' ),
			array(
				'cart'     => __( 'Cart', 'woassistcart-ai' ),
				'checkout' => __( 'Checkout', 'woassistcart-ai' ),
				'custom'   => __( 'Custom URL', 'woassistcart-ai' ),
			),
			(string) ( $values['cart_recovery_redirect'] ?? 'cart' )
		);
		Ui::field_text( $name . '[cart_recovery_custom_url]', __( 'Custom restore URL', 'woassistcart-ai' ), (string) ( $values['cart_recovery_custom_url'] ?? '' ), '', 'url' );
		Ui::field_number( $name . '[cart_recovery_retention_days]', __( 'Keep cart records (days)', 'woassistcart-ai' ), (int) ( $values['cart_recovery_retention_days'] ?? 90 ), 7, 365 );

		Ui::save_button();
		echo '</form>';

		echo '<div class="woassistcart-ai-recovery-test" data-woassistcart-ai-recovery-test>';
		echo '<h3>' . esc_html__( 'Test email', 'woassistcart-ai' ) . '</h3>';
		echo '<p><label for="woassistcart-ai-recovery-test-email">' . esc_html__( 'Send a preview to', 'woassistcart-ai' ) . '</label> ';
		echo '<input type="email" id="woassistcart-ai-recovery-test-email" value="' . esc_attr( (string) wp_get_current_user()->user_email ) . '" /></p>';
		echo '<p><button type="button" class="button" data-woassistcart-ai-recovery-preview>' . esc_html__( 'Preview email', 'woassistcart-ai' ) . '</button> ';
		echo '<button type="button" class="button button-primary" data-woassistcart-ai-recovery-send>' . esc_html__( 'Send test email', 'woassistcart-ai' ) . '</button></p>';
		echo '<div class="woassistcart-ai-inline-status" data-woassistcart-ai-recovery-status role="status" aria-live="polite"></div>';
		echo '<div class="woassistcart-ai-recovery-preview" data-woassistcart-ai-recovery-preview-frame hidden></div>';
		echo '</div>';

		Ui::card_close();

		Ui::card_open(
			__( 'Recent carts', 'woassistcart-ai' ),
			__( 'Guest carts appear after WooCommerce has an email, usually from checkout or a logged-in account.', 'woassistcart-ai' ),
			'cart'
		);

		$rows = $this->recovery->recent();

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No carts have been captured yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Email', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Total', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Status', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Emails', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Last activity', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $rows as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( (string) ( $row['email'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['cart_total'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['status'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['emails_sent'] ?? '0' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['last_activity_at'] ?? '' ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}

	/**
	 * Sends a test recovery email.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function ajax_test_email(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().

		if ( ! $this->recovery->send_test( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'The test email could not be sent.', 'woassistcart-ai' ) ), 400 );
		}

		wp_send_json_success( array( 'message' => __( 'Test email sent.', 'woassistcart-ai' ) ) );
	}

	/**
	 * Returns a recovery email preview.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function ajax_preview(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		wp_send_json_success( $this->recovery->preview() );
	}

	/**
	 * Capability and nonce check.
	 *
	 * @since 1.0.11
	 *
	 * @return bool
	 */
	private function authorize(): bool {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage cart recovery.', 'woassistcart-ai' ) ), 403 );
			return false;
		}

		check_ajax_referer( Ajax::NONCE, 'nonce' );

		return true;
	}
}
