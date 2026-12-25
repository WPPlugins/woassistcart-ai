<?php
/**
 * Admin back-in-stock alerts screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Settings;
use WoassistcartAi\Stock\Stock_Alert_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, waiting demand and recent subscriptions.
 *
 * @since 1.0.12
 */
final class Stock_Alerts_Page {

	/**
	 * Alert service.
	 *
	 * @since 1.0.12
	 * @var Stock_Alert_Service
	 */
	private Stock_Alert_Service $alerts;

	/**
	 * Settings.
	 *
	 * @since 1.0.12
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.12
	 *
	 * @param Stock_Alert_Service $alerts   Alerts.
	 * @param Settings            $settings Settings.
	 */
	public function __construct( Stock_Alert_Service $alerts, Settings $settings ) {
		$this->alerts   = $alerts;
		$this->settings = $settings;
	}

	/**
	 * Renders the stock alerts tab.
	 *
	 * @since 1.0.12
	 *
	 * @return void
	 */
	public function render(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();

		Ui::card_open(
			__( 'Back-in-Stock Alerts', 'woassistcart-ai' ),
			__( 'Shoppers can leave an email on an out-of-stock product. When WooCommerce marks it in stock, the store sends a live product link and price.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array(
				'stock_alerts_enabled',
				'stock_alerts_from_name',
				'stock_alerts_from_email',
				'stock_alerts_subject',
				'stock_alerts_retention_days',
			)
		);

		Ui::field_toggle(
			$name . '[stock_alerts_enabled]',
			__( 'Allow back-in-stock alerts', 'woassistcart-ai' ),
			$this->settings->get_bool( 'stock_alerts_enabled', false ),
			__( 'Off by default. Out-of-stock products can appear in assistant search while this is on, so shoppers can subscribe.', 'woassistcart-ai' )
		);
		Ui::field_text( $name . '[stock_alerts_from_name]', __( 'From name', 'woassistcart-ai' ), (string) ( $values['stock_alerts_from_name'] ?? '' ) );
		Ui::field_text( $name . '[stock_alerts_from_email]', __( 'From email', 'woassistcart-ai' ), (string) ( $values['stock_alerts_from_email'] ?? '' ), '', 'email' );
		Ui::field_text( $name . '[stock_alerts_subject]', __( 'Email subject', 'woassistcart-ai' ), (string) ( $values['stock_alerts_subject'] ?? '' ) );
		Ui::field_number( $name . '[stock_alerts_retention_days]', __( 'Keep alert records (days)', 'woassistcart-ai' ), (int) ( $values['stock_alerts_retention_days'] ?? 90 ), 7, 365 );

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		Ui::card_open(
			__( 'Waiting demand', 'woassistcart-ai' ),
			__( 'Pending alerts grouped by product.', 'woassistcart-ai' ),
			'cart'
		);

		$demand = $this->alerts->demand();

		if ( array() === $demand ) {
			echo '<p>' . esc_html__( 'No shoppers are waiting for a restock.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Product', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Waiting', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $demand as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( (string) $row['name'] ) . '</td>';
				echo '<td>' . esc_html( (string) $row['waiting'] ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();

		Ui::card_open(
			__( 'Recent alerts', 'woassistcart-ai' ),
			__( 'Latest subscribe, notify and unsubscribe records.', 'woassistcart-ai' ),
			'cart'
		);

		$rows = $this->alerts->recent();

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No stock alerts have been saved yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Email', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Product', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Status', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Created', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $rows as $row ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) ( $row['product_id'] ?? 0 ) ) : null;
				echo '<tr>';
				echo '<td>' . esc_html( (string) ( $row['email'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( $product instanceof \WC_Product ? $product->get_name() : (string) ( $row['product_id'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['status'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['created_at'] ?? '' ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}
}
