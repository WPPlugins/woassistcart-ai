<?php
/**
 * WordPress privacy tooling registration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the plugin into Tools → Export / Erase Personal Data and the privacy policy guide.
 *
 * @since 1.0.0
 */
final class Privacy_Registrar {

	/**
	 * Personal data exporter.
	 *
	 * @since 1.0.0
	 * @var Personal_Data_Exporter
	 */
	private Personal_Data_Exporter $exporter;

	/**
	 * Personal data eraser.
	 *
	 * @since 1.0.0
	 * @var Personal_Data_Eraser
	 */
	private Personal_Data_Eraser $eraser;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Personal_Data_Exporter $exporter Exporter.
	 * @param Personal_Data_Eraser   $eraser   Eraser.
	 */
	public function __construct( Personal_Data_Exporter $exporter, Personal_Data_Eraser $eraser ) {
		$this->exporter = $exporter;
		$this->eraser   = $eraser;
	}

	/**
	 * Registers WordPress privacy hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Suggested privacy-policy text for store owners.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__(
			'This store uses the WoAssistCart AI plugin. When you chat with the assistant, your messages may be stored on this site and, if an AI provider is configured, sent to that third-party AI service so the assistant can answer. Store staff can read stored chats in the plugin admin. Guest order lookups may include the order number and billing email you provide. If you ask to talk to a person, the name, email and question you submit are emailed to the store team with recent chat history. If lead capture is on and you leave a name and email, those details are stored so the store can follow up, including marketing consent when you tick that box. If you ask to be notified when a product is back in stock, the email and product are stored until the alert is sent or the retention window ends. Voice input is converted to text in your browser. If you search with a photo and an AI provider is configured, that photo is sent to the provider so the store can look up matching products. Conversation and related plugin records are retained according to the store’s retention settings and can be exported or erased through WordPress personal data tools when linked to your account email.',
			'woassistcart-ai'
		) . '</p>';

		wp_add_privacy_policy_content(
			__( 'WoAssistCart AI', 'woassistcart-ai' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Registers the exporter.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string,array<string,mixed>> $exporters Existing exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['woassistcart-ai'] = array(
			'exporter_friendly_name' => __( 'WoAssistCart AI', 'woassistcart-ai' ),
			'callback'               => array( $this->exporter, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string,array<string,mixed>> $erasers Existing erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['woassistcart-ai'] = array(
			'eraser_friendly_name' => __( 'WoAssistCart AI', 'woassistcart-ai' ),
			'callback'             => array( $this->eraser, 'erase' ),
		);

		return $erasers;
	}
}
