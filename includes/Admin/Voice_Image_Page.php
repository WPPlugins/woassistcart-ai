<?php
/**
 * Admin voice and image shopping screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings for microphone input and photo search.
 *
 * @since 1.0.13
 */
final class Voice_Image_Page {

	/**
	 * Settings.
	 *
	 * @since 1.0.13
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Providers.
	 *
	 * @since 1.0.13
	 * @var Provider_Factory
	 */
	private Provider_Factory $providers;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Settings         $settings  Settings.
	 * @param Provider_Factory $providers Providers.
	 */
	public function __construct( Settings $settings, Provider_Factory $providers ) {
		$this->settings  = $settings;
		$this->providers = $providers;
	}

	/**
	 * Renders the voice and image tab.
	 *
	 * @since 1.0.13
	 *
	 * @return void
	 */
	public function render(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Voice & Image Shopping', 'woassistcart-ai' ),
			__( 'Voice uses the shopper’s browser. Image search sends the photo to the configured AI provider, then searches the live WooCommerce catalog.', 'woassistcart-ai' ),
			'search'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array(
				'voice_enabled',
				'image_search_enabled',
			)
		);

		Ui::field_toggle(
			$name . '[voice_enabled]',
			__( 'Allow voice input', 'woassistcart-ai' ),
			$this->settings->get_bool( 'voice_enabled', true ),
			__( 'On by default. The browser turns speech into text, then the assistant searches as usual.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[image_search_enabled]',
			__( 'Allow image search', 'woassistcart-ai' ),
			$this->settings->get_bool( 'image_search_enabled', true ),
			__( 'On by default. Needs a configured OpenAI or Gemini provider that can read images.', 'woassistcart-ai' )
		);

		if ( ! $this->providers->is_configured() ) {
			echo '<p>' . esc_html__( 'No AI provider is configured yet. Voice can still work. Image search will ask shoppers to type instead.', 'woassistcart-ai' ) . '</p>';
		}

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}
}
