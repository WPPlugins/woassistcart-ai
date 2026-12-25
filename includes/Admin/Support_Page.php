<?php
/**
 * Admin Help and Support screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Settings;
use WoassistcartAi\Support\Support_Desk;

defined( 'ABSPATH' ) || exit;

/**
 * Help links, secret-free system report, and a merchant support form.
 *
 * @since 1.0.17
 */
final class Support_Page {

	/**
	 * Settings.
	 *
	 * @since 1.0.17
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Support desk.
	 *
	 * @since 1.0.17
	 * @var Support_Desk
	 */
	private Support_Desk $desk;

	/**
	 * Last submit result for this request.
	 *
	 * @since 1.0.17
	 * @var array{sent:bool,message:string}|null
	 */
	private ?array $result = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.17
	 *
	 * @param Settings     $settings Settings.
	 * @param Support_Desk $desk     Support desk.
	 */
	public function __construct( Settings $settings, Support_Desk $desk ) {
		$this->settings = $settings;
		$this->desk     = $desk;
	}

	/**
	 * Handles the support request form.
	 *
	 * @since 1.0.17
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! isset( $_POST['woassistcart_ai_support_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		check_admin_referer( 'woassistcart_ai_support_request' );

		$this->result = $this->desk->submit(
			isset( $_POST['support_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['support_name'] ) ) : '',
			isset( $_POST['support_from'] ) ? sanitize_email( wp_unslash( (string) $_POST['support_from'] ) ) : '',
			isset( $_POST['support_subject'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['support_subject'] ) ) : '',
			isset( $_POST['support_message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['support_message'] ) ) : ''
		);
	}

	/**
	 * Renders the support tab.
	 *
	 * @since 1.0.17
	 *
	 * @return void
	 */
	public function render(): void {
		$name   = Settings::OPTION_MAIN;
		$user   = wp_get_current_user();
		$report = $this->desk->report();

		if ( is_array( $this->result ) ) {
			Ui::notice( ! empty( $this->result['sent'] ) ? 'success' : 'error', (string) $this->result['message'] );
		}

		Ui::card_open(
			__( 'Help & Support', 'woassistcart-ai' ),
			__( 'Send a support request with a secret-free system report. API keys and shopper chats are never included.', 'woassistcart-ai' ),
			'qa'
		);

		echo '<div class="woassistcart-ai-support-help">';
		echo '<p>' . esc_html__( 'Start with these screens before sending a request:', 'woassistcart-ai' ) . '</p>';
		echo '<ul>';
		$this->help_link( 'setup', '', __( 'Setup wizard', 'woassistcart-ai' ) );
		$this->help_link( 'settings', 'provider', __( 'AI Provider', 'woassistcart-ai' ) );
		$this->help_link( 'settings', 'developer', __( 'Developer & Debug', 'woassistcart-ai' ) );
		$this->help_link( 'conversations', '', __( 'Conversations', 'woassistcart-ai' ) );
		echo '</ul></div>';

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys( $name, array( 'support_email' ) );
		Ui::field_text(
			$name . '[support_email]',
			__( 'Support email', 'woassistcart-ai' ),
			$this->settings->get_string( 'support_email', '' ),
			__( 'Leave empty to use the WordPress admin email. Requests include the system report below.', 'woassistcart-ai' ),
			'email'
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		Ui::card_open(
			__( 'System report', 'woassistcart-ai' ),
			__( 'Copy this into a support ticket. It lists versions and plugin status only.', 'woassistcart-ai' ),
			'developer'
		);
		printf(
			'<textarea class="woassistcart-ai-support-report" readonly rows="14" data-woassistcart-ai-support-report>%s</textarea>',
			esc_textarea( $report )
		);
		echo '<p><button type="button" class="button" data-woassistcart-ai-copy-report>' . esc_html__( 'Copy report', 'woassistcart-ai' ) . '</button> ';
		echo '<span class="woassistcart-ai-help" data-woassistcart-ai-copy-status></span></p>';
		Ui::card_close();

		Ui::card_open(
			__( 'Send a support request', 'woassistcart-ai' ),
			sprintf(
				/* translators: %s: destination email */
				__( 'The request goes to %s.', 'woassistcart-ai' ),
				$this->desk->recipient()
			),
			'qa'
		);
		echo '<form method="post" class="woassistcart-ai-form">';
		wp_nonce_field( 'woassistcart_ai_support_request' );
		echo '<input type="hidden" name="woassistcart_ai_support_submit" value="1" />';
		Ui::field_text( 'support_name', __( 'Your name', 'woassistcart-ai' ), (string) $user->display_name );
		Ui::field_text( 'support_from', __( 'Your email', 'woassistcart-ai' ), (string) $user->user_email, '', 'email' );
		Ui::field_text( 'support_subject', __( 'Subject', 'woassistcart-ai' ), '' );
		Ui::field_textarea( 'support_message', __( 'What happened?', 'woassistcart-ai' ), '', __( 'Include the page, the shopper message, and what you expected.', 'woassistcart-ai' ), 6 );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Send support request', 'woassistcart-ai' ) . '</button></p>';
		echo '</form>';
		Ui::card_close();

		$recent = $this->desk->recent();

		Ui::card_open(
			__( 'Recent requests', 'woassistcart-ai' ),
			__( 'Stored on this site so you can see what was sent.', 'woassistcart-ai' ),
			'logs'
		);

		if ( array() === $recent ) {
			echo '<p>' . esc_html__( 'No support requests yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'When', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Subject', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Sent to', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Email', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $recent as $row ) {
				$time = isset( $row['time'] ) ? (int) $row['time'] : 0;
				echo '<tr>';
				echo '<td>' . esc_html( $time > 0 ? wp_date( 'Y-m-d H:i', $time ) : '' ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['subject'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['to'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( ! empty( $row['sent'] ) ? __( 'Sent', 'woassistcart-ai' ) : __( 'Saved only', 'woassistcart-ai' ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}

	/**
	 * One help link.
	 *
	 * @since 1.0.17
	 *
	 * @param string $tab     Tab.
	 * @param string $section Section.
	 * @param string $label   Label.
	 * @return void
	 */
	private function help_link( string $tab, string $section, string $label ): void {
		$args = array(
			'page' => Menu::PAGE_SLUG,
			'tab'  => $tab,
		);

		if ( '' !== $section ) {
			$args['section'] = $section;
		}

		printf(
			'<li><a href="%s">%s</a></li>',
			esc_url( add_query_arg( $args, admin_url( 'admin.php' ) ) ),
			esc_html( $label )
		);
	}
}
