<?php
/**
 * Admin lead capture screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Leads\Lead_Book;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and saved shopper leads.
 *
 * @since 1.0.10
 */
final class Leads_Page {

	/**
	 * Lead book.
	 *
	 * @since 1.0.10
	 * @var Lead_Book
	 */
	private Lead_Book $leads;

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Lead_Book $leads    Lead book.
	 * @param Settings  $settings Settings.
	 */
	public function __construct( Lead_Book $leads, Settings $settings ) {
		$this->leads    = $leads;
		$this->settings = $settings;
	}

	/**
	 * Handles lead delete.
	 *
	 * @since 1.0.10
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! isset( $_POST['woassistcart_ai_lead_delete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		check_admin_referer( 'woassistcart_ai_lead_delete' );

		$id = isset( $_POST['lead_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['lead_id'] ) ) : '';

		if ( '' !== $id ) {
			$this->leads->delete( $id );
		}
	}

	/**
	 * Renders the leads tab.
	 *
	 * @since 1.0.10
	 *
	 * @return void
	 */
	public function render(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Lead Capture', 'woassistcart-ai' ),
			__( 'Ask shoppers for a name and email in the assistant. Marketing consent is optional and stored only when the shopper ticks it.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array(
				'lead_capture_enabled',
				'lead_capture_required',
				'lead_capture_consent',
			)
		);

		Ui::field_toggle(
			$name . '[lead_capture_enabled]',
			__( 'Ask for name and email', 'woassistcart-ai' ),
			$this->settings->get_bool( 'lead_capture_enabled', false ),
			__( 'Off by default. The form appears when the shopper opens the assistant.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[lead_capture_required]',
			__( 'Require the form before chatting', 'woassistcart-ai' ),
			$this->settings->get_bool( 'lead_capture_required', false ),
			__( 'When this is off, shoppers can skip and keep shopping.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[lead_capture_consent]',
			__( 'Show a marketing consent checkbox', 'woassistcart-ai' ),
			$this->settings->get_bool( 'lead_capture_consent', true ),
			__( 'The lead is saved either way. Consent is stored only when the shopper ticks the box.', 'woassistcart-ai' )
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		Ui::card_open(
			__( 'Saved leads', 'woassistcart-ai' ),
			__( 'Newest first. Delete a row to remove that name and email.', 'woassistcart-ai' ),
			'chatbot'
		);

		$rows = $this->leads->all();

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No leads have been saved yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Name', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Email', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Marketing consent', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Saved', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Delete', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $rows as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( $row['name'] ) . '</td>';
				echo '<td>' . esc_html( $row['email'] ) . '</td>';
				echo '<td>' . esc_html( $row['consent'] ? __( 'Yes', 'woassistcart-ai' ) : __( 'No', 'woassistcart-ai' ) ) . '</td>';
				echo '<td>' . esc_html( $row['created'] > 0 ? wp_date( 'Y-m-d H:i', $row['created'] ) : '' ) . '</td>';
				echo '<td>';
				echo '<form method="post">';
				wp_nonce_field( 'woassistcart_ai_lead_delete' );
				echo '<input type="hidden" name="lead_id" value="' . esc_attr( $row['id'] ) . '" />';
				echo '<button type="submit" class="button" name="woassistcart_ai_lead_delete" value="1">' . esc_html__( 'Delete', 'woassistcart-ai' ) . '</button>';
				echo '</form>';
				echo '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}
}
