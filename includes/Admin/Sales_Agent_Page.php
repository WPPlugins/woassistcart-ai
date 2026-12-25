<?php
/**
 * Admin sales agent and playbook screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Sales\Guided_Selling;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings for guided selling and category playbooks.
 *
 * @since 1.0.14
 */
final class Sales_Agent_Page {

	/**
	 * Settings.
	 *
	 * @since 1.0.14
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Guided selling.
	 *
	 * @since 1.0.14
	 * @var Guided_Selling
	 */
	private Guided_Selling $guided;

	/**
	 * Constructor.
	 *
	 * @since 1.0.14
	 *
	 * @param Settings       $settings Settings.
	 * @param Guided_Selling $guided   Guided selling.
	 */
	public function __construct( Settings $settings, Guided_Selling $guided ) {
		$this->settings = $settings;
		$this->guided   = $guided;
	}

	/**
	 * Renders the sales agent tab.
	 *
	 * @since 1.0.14
	 *
	 * @return void
	 */
	public function render(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'AI Sales Agent', 'woassistcart-ai' ),
			__( 'Ask a few shopping questions, then search the live WooCommerce catalog. Playbooks set the questions for each product type.', 'woassistcart-ai' ),
			'recommendations'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array(
				'guided_selling_enabled',
				'sales_agent_enabled',
				'sales_ask_clarifying',
				'sales_playbooks',
			)
		);

		Ui::field_toggle(
			$name . '[guided_selling_enabled]',
			__( 'Enable guided selling', 'woassistcart-ai' ),
			$this->settings->get_bool( 'guided_selling_enabled', false ),
			__( 'Off by default. A named product such as Polo still searches immediately.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[sales_agent_enabled]',
			__( 'Keep sales conversation memory', 'woassistcart-ai' ),
			$this->settings->get_bool( 'sales_agent_enabled', true ),
			__( 'Remembers budget and products already shown in this chat.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[sales_ask_clarifying]',
			__( 'Ask clarifying questions', 'woassistcart-ai' ),
			$this->settings->get_bool( 'sales_ask_clarifying', true ),
			__( 'When guided selling is on, ask the playbook questions before showing products.', 'woassistcart-ai' )
		);
		Ui::field_textarea(
			$name . '[sales_playbooks]',
			__( 'Sales playbooks', 'woassistcart-ai' ),
			$this->guided->playbooks_text(),
			__( 'One playbook per block: a name line, a keywords line, then one question per line. Separate playbooks with a blank line.', 'woassistcart-ai' ),
			16
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}
}
