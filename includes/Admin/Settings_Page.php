<?php
/**
 * Settings screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Exceptions\Encryption_Exception;
use WoassistcartAi\Frontend\Quick_Actions;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Logging\Log_Level;
use WoassistcartAi\Provider\Provider_Registry;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Security\Encryption;
use WoassistcartAi\Channels\Channel_Gateway;
use WoassistcartAi\Security\Url_Validator;
use WoassistcartAi\Orders\Order_Request_Desk;
use WoassistcartAi\Settings;
use WoassistcartAi\Tools\Approved_Tool_Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * The settings framework: registration, sanitization and the admin UI.
 *
 * Saving still goes through the WordPress Settings API. This class only
 * changes how those same option groups are presented.
 *
 * @since 0.2.0
 */
final class Settings_Page {

	/**
	 * Option group for general settings.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const GROUP_GENERAL = 'woassistcart_ai_general';

	/**
	 * Option group for provider settings.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const GROUP_PROVIDERS = 'woassistcart_ai_providers';

	/**
	 * Option group for tool enablement.
	 *
	 * @since 0.6.1
	 * @var string
	 */
	private const GROUP_TOOLS = 'woassistcart_ai_tools';

	/**
	 * Option group for prompt settings.
	 *
	 * @since 0.6.1
	 * @var string
	 */
	private const GROUP_PROMPTS = 'woassistcart_ai_prompts';

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Credential store.
	 *
	 * @since 0.2.0
	 * @var Credential_Store
	 */
	private Credential_Store $credentials;

	/**
	 * Provider registry.
	 *
	 * @since 0.2.0
	 * @var Provider_Registry
	 */
	private Provider_Registry $providers;

	/**
	 * URL validator.
	 *
	 * @since 0.2.0
	 * @var Url_Validator
	 */
	private Url_Validator $urls;

	/**
	 * Audit logger.
	 *
	 * @since 0.2.0
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * System status renderer.
	 *
	 * @since 0.2.0
	 * @var System_Status
	 */
	private System_Status $status;

	/**
	 * Dashboard stats.
	 *
	 * @since 0.6.1
	 * @var Dashboard
	 */
	private Dashboard $dashboard;

	/**
	 * Conversation inbox.
	 *
	 * @since 1.0.8
	 * @var Conversation_Inbox
	 */
	private Conversation_Inbox $inbox;

	/**
	 * Setup wizard.
	 *
	 * @since 1.0.8
	 * @var Setup_Wizard
	 */
	private Setup_Wizard $setup;

	/**
	 * Analytics screen.
	 *
	 * @since 1.0.10
	 * @var Analytics_Page
	 */
	private Analytics_Page $analytics;

	/**
	 * Cart recovery screen.
	 *
	 * @since 1.0.11
	 * @var Recovery_Page
	 */
	private Recovery_Page $recovery;

	/**
	 * Stock alerts screen.
	 *
	 * @since 1.0.12
	 * @var Stock_Alerts_Page
	 */
	private Stock_Alerts_Page $stock_alerts;

	/**
	 * Voice and image shopping screen.
	 *
	 * @since 1.0.13
	 * @var Voice_Image_Page
	 */
	private Voice_Image_Page $voice_image;

	/**
	 * Sales agent screen.
	 *
	 * @since 1.0.14
	 * @var Sales_Agent_Page
	 */
	private Sales_Agent_Page $sales_agent;

	/**
	 * Help and support screen.
	 *
	 * @since 1.0.17
	 * @var Support_Page
	 */
	private Support_Page $support;

	/**
	 * Lead capture screen.
	 *
	 * @since 1.0.10
	 * @var Leads_Page
	 */
	private Leads_Page $leads;

	/**
	 * Channel gateway.
	 *
	 * @since 1.0.20
	 * @var Channel_Gateway|null
	 */
	private ?Channel_Gateway $channels;

	/**
	 * Cancel and refund request desk.
	 *
	 * @since 1.0.25
	 * @var Order_Request_Desk|null
	 */
	private ?Order_Request_Desk $order_requests;

	/**
	 * Admin test chat.
	 *
	 * @since 1.0.37
	 * @var Test_Chat|null
	 */
	private ?Test_Chat $test_chat;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Settings               $settings    Settings.
	 * @param Credential_Store       $credentials Credential store.
	 * @param Provider_Registry      $providers   Provider registry.
	 * @param Url_Validator          $urls        URL validator.
	 * @param Audit_Logger           $audit       Audit logger.
	 * @param System_Status          $status      System status renderer.
	 * @param Dashboard              $dashboard   Dashboard stats.
	 * @param Conversation_Inbox     $inbox       Conversation inbox.
	 * @param Setup_Wizard           $setup       Setup wizard.
	 * @param Analytics_Page         $analytics   Analytics screen.
	 * @param Recovery_Page          $recovery     Cart recovery screen.
	 * @param Stock_Alerts_Page      $stock_alerts Stock alerts screen.
	 * @param Voice_Image_Page       $voice_image  Voice and image screen.
	 * @param Sales_Agent_Page       $sales_agent  Sales agent screen.
	 * @param Support_Page           $support      Help and support screen.
	 * @param Leads_Page             $leads        Lead capture screen.
	 */
	public function __construct(
		Settings $settings,
		Credential_Store $credentials,
		Provider_Registry $providers,
		Url_Validator $urls,
		Audit_Logger $audit,
		System_Status $status,
		Dashboard $dashboard,
		Conversation_Inbox $inbox,
		Setup_Wizard $setup,
		Analytics_Page $analytics,
		Recovery_Page $recovery,
		Stock_Alerts_Page $stock_alerts,
		Voice_Image_Page $voice_image,
		Sales_Agent_Page $sales_agent,
		Support_Page $support,
		Leads_Page $leads,
		?Channel_Gateway $channels = null,
		?Order_Request_Desk $order_requests = null,
		?Test_Chat $test_chat = null
	) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->providers   = $providers;
		$this->urls        = $urls;
		$this->audit       = $audit;
		$this->status      = $status;
		$this->dashboard   = $dashboard;
		$this->inbox       = $inbox;
		$this->setup       = $setup;
		$this->analytics   = $analytics;
		$this->recovery     = $recovery;
		$this->stock_alerts = $stock_alerts;
		$this->voice_image  = $voice_image;
		$this->sales_agent  = $sales_agent;
		$this->support      = $support;
		$this->leads        = $leads;
		$this->channels     = $channels;
		$this->order_requests = $order_requests;
		$this->test_chat      = $test_chat;
	}

	/**
	 * Registers settings, sections and fields.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_woassistcart_ai_telegram_webhook', array( $this, 'register_telegram_webhook' ) );
		add_action( 'admin_post_woassistcart_ai_webhook_test', array( $this, 'send_webhook_test' ) );

		register_setting(
			self::GROUP_GENERAL,
			Settings::OPTION_MAIN,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize_general' ),
				'default'           => Settings::main_defaults(),
				'show_in_rest'      => false,
				'capability'        => Menu::CAPABILITY,
			)
		);

		register_setting(
			self::GROUP_PROVIDERS,
			Settings::OPTION_PROVIDERS,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize_providers' ),
				'default'           => Settings::provider_defaults(),
				'show_in_rest'      => false,
				'capability'        => 'manage_options',
			)
		);

		register_setting(
			self::GROUP_TOOLS,
			Settings::OPTION_TOOLS,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize_tools' ),
				'default'           => array(),
				'show_in_rest'      => false,
				'capability'        => Menu::CAPABILITY,
			)
		);

		register_setting(
			self::GROUP_PROMPTS,
			Settings::OPTION_PROMPTS,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize_prompts' ),
				'default'           => array(),
				'show_in_rest'      => false,
				'capability'        => Menu::CAPABILITY,
			)
		);
	}

	/**
	 * Returns data localized into the admin script.
	 *
	 * Never includes API keys. Masked placeholders are display-only.
	 *
	 * @since 0.6.1
	 *
	 * @return array<string,mixed>
	 */
	public function script_data(): array {
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( Ajax::NONCE ),
			'restRoot'  => esc_url_raw( rest_url( 'woassistcart-ai/v1' ) ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'providers' => $this->provider_catalog(),
			'widgetColorDefaults' => Settings::default_widget_colors(),
			'fallbackDefaults'    => Fallback_Messages::defaults(),
			'strings'   => array(
				'testing'       => __( 'Testing…', 'woassistcart-ai' ),
				'removing'      => __( 'Removing…', 'woassistcart-ai' ),
				'saving'        => __( 'Saving…', 'woassistcart-ai' ),
				'testFailed'    => __( 'The API key could not be verified.', 'woassistcart-ai' ),
				'removeConfirm' => __( 'Remove the stored API key for this provider?', 'woassistcart-ai' ),
				'genericError'  => __( 'Something went wrong. Please try again.', 'woassistcart-ai' ),
				'testEmailSent' => __( 'Test email sent.', 'woassistcart-ai' ),
				'previewFailed' => __( 'The preview could not be generated.', 'woassistcart-ai' ),
				'copied'        => __( 'Copied.', 'woassistcart-ai' ),
				'copyFailed'    => __( 'Could not copy.', 'woassistcart-ai' ),
				'testChatEmpty' => __( 'Type a question to test.', 'woassistcart-ai' ),
				'testChatAsk'   => __( 'Asking…', 'woassistcart-ai' ),
				'testChatFail'  => __( 'The test question could not be answered. Please try again.', 'woassistcart-ai' ),
				'testChatClear' => __( 'Test chat cleared.', 'woassistcart-ai' ),
				'healthRunning' => __( 'Running health check…', 'woassistcart-ai' ),
				'healthDone'    => __( 'Health check finished.', 'woassistcart-ai' ),
				'healthFail'    => __( 'The health check could not be completed.', 'woassistcart-ai' ),
				/* translators: %s: PHP constant name, e.g. WOASSISTCART_AI_OPENAI_API_KEY. */
				'constantNote'  => __( 'Defined by the %s constant in wp-config.php, which takes precedence over anything stored here.', 'woassistcart-ai' ),
				'chooseAvatar'  => __( 'Choose chatbot avatar', 'woassistcart-ai' ),
				'useAvatar'     => __( 'Use image', 'woassistcart-ai' ),
				'quickActions'  => array(
					'types'       => Quick_Actions::types(),
					'actionTypes' => Quick_Actions::action_types(),
					'icons'       => Quick_Actions::icons(),
					'templates'   => Quick_Actions::templates(),
					'remove'      => __( 'Remove', 'woassistcart-ai' ),
					'moveUp'      => __( 'Move up', 'woassistcart-ai' ),
					'moveDown'    => __( 'Move down', 'woassistcart-ai' ),
					'max'         => Quick_Actions::max_allowed(),
					'freeMax'     => Quick_Actions::MAX,
					'proHint'     => __( 'Free includes up to 3 Quick Action buttons. Upgrade to Pro to add more.', 'woassistcart-ai' ),
				),
			),
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'woassistcart-ai' ) );
		}

		$this->inbox->handle_actions();
		$this->setup->handle_actions();
		$this->support->handle_actions();
		$this->leads->handle_actions();

		$view    = $this->current_view();
		$section = $view['section'];

		echo '<div class="wrap woassistcart-ai-admin">';
		printf(
			'<h1 class="screen-reader-text">%s</h1>',
			esc_html__( 'WoAssistCart AI', 'woassistcart-ai' )
		);

		$this->render_header();
		$this->render_pro_note();

		echo '<div class="woassistcart-ai-layout">';
		$this->render_sidebar( $view );
		echo '<div class="woassistcart-ai-main">';

		if ( 'dashboard' === $view['tab'] ) {
			$this->render_dashboard();
		} elseif ( 'conversations' === $view['tab'] ) {
			$this->inbox->render();
		} elseif ( 'setup' === $view['tab'] ) {
			$this->setup->render();
		} elseif ( 'analytics' === $view['tab'] ) {
			$this->analytics->render();
		} elseif ( 'recovery' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->recovery->render();
		} elseif ( 'stock_alerts' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->stock_alerts->render();
		} elseif ( 'voice_image' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->voice_image->render();
		} elseif ( 'sales_agent' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->sales_agent->render();
		} elseif ( 'support' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->support->render();
		} elseif ( 'leads' === $view['tab'] ) {
			$this->render_wp_notices();
			$this->leads->render();
		} else {
			$this->render_wp_notices();
			$this->render_section( $section );
		}

		echo '</div>';
		$this->render_pro_sidebar();
		echo '</div></div>';
	}

	/**
	 * Sanitizes the general settings.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize_general( $input ): array {
		$current = $this->settings->all();

		if ( ! is_array( $input ) || ! current_user_can( Menu::CAPABILITY ) ) {
			return $current;
		}

		$transport = isset( $input['transport'] ) ? sanitize_key( (string) $input['transport'] ) : 'post';
		$log_level = isset( $input['log_level'] ) ? sanitize_key( (string) $input['log_level'] ) : 'warning';

		$clean = array(
			'enabled'                      => ! empty( $input['enabled'] ),
			'transport'                    => in_array( $transport, array( 'post', 'sse' ), true ) ? $transport : 'post',
			'log_level'                    => Log_Level::is_valid( $log_level ) ? $log_level : Log_Level::WARNING,
			'verbose_provider_logging'     => ! empty( $input['verbose_provider_logging'] ),
			'conversation_ttl'             => $this->clamp_int( $input['conversation_ttl'] ?? DAY_IN_SECONDS, 300, 30 * DAY_IN_SECONDS ),
			'retention_days'               => $this->clamp_int( $input['retention_days'] ?? 90, 7, 730 ),
			'audit_retention_days'         => $this->clamp_int( $input['audit_retention_days'] ?? 365, 365, 730 ),
			'max_message_length'           => $this->clamp_int( $input['max_message_length'] ?? 1000, 50, 4000 ),
			'rate_limit_window'            => $this->clamp_int( $input['rate_limit_window'] ?? 300, 30, HOUR_IN_SECONDS ),
			'rate_limit_message'           => $this->clamp_int( $input['rate_limit_message'] ?? 20, 1, 500 ),
			'rate_limit_mutate'            => $this->clamp_int( $input['rate_limit_mutate'] ?? 10, 1, 200 ),
			'rate_limit_confirm'           => $this->clamp_int( $input['rate_limit_confirm'] ?? 20, 1, 200 ),
			'daily_token_budget'           => $this->clamp_int( $input['daily_token_budget'] ?? 200000, 0, 100000000 ),
			'remove_all_data_on_uninstall' => ! empty( $input['remove_all_data_on_uninstall'] ),
			'sales_agent_enabled'          => ! empty( $input['sales_agent_enabled'] ),
			'sales_ask_clarifying'         => ! empty( $input['sales_ask_clarifying'] ),
			'ai_language'                  => Language_Catalog::sanitize_setting( isset( $input['ai_language'] ) ? (string) $input['ai_language'] : 'auto' ),
			'ai_language_remember'         => ! empty( $input['ai_language_remember'] ),
			'ai_fallback_messages'         => Fallback_Messages::sanitize_overrides( $input['ai_fallback_messages'] ?? array() ),
			'widget_floating'              => ! empty( $input['widget_floating'] ),
			'widget_pages'                 => \WoassistcartAi\Frontend\Widget_Visibility::sanitize_mode( $input['widget_pages'] ?? 'all' ),
			'widget_exclude_page_ids'      => $this->sanitize_page_ids( $input['widget_exclude_page_ids'] ?? array() ),
			'widget_hide_checkout'         => ! empty( $input['widget_hide_checkout'] ),
			'widget_hide_mobile'           => ! empty( $input['widget_hide_mobile'] ),
			'widget_dark_mode'             => Settings::sanitize_dark_mode( $input['widget_dark_mode'] ?? 'off' ),
			'chat_consent_enabled'         => ! empty( $input['chat_consent_enabled'] ),
			'chat_consent_text'            => $this->clamp_textarea( isset( $input['chat_consent_text'] ) ? (string) $input['chat_consent_text'] : '', 400 ),
			'invite_enabled'               => ! empty( $input['invite_enabled'] ),
			'invite_delay'                 => $this->clamp_int( $input['invite_delay'] ?? 8, 0, 120 ),
			'invite_scroll'                => $this->clamp_int( $input['invite_scroll'] ?? 40, 0, 100 ),
			'invite_product'               => ! empty( $input['invite_product'] ),
			'invite_message'               => $this->clamp_text( isset( $input['invite_message'] ) ? (string) $input['invite_message'] : '', 160 ),
			'widget_position'              => $this->sanitize_widget_position( $input['widget_position'] ?? 'bottom-right' ),
			'widget_title'                 => $this->clamp_text( isset( $input['widget_title'] ) ? (string) $input['widget_title'] : '', 80 ),
			'widget_greeting'              => $this->clamp_textarea( isset( $input['widget_greeting'] ) ? (string) $input['widget_greeting'] : '', 400 ),
			'widget_avatar'                => $this->sanitize_widget_avatar( $input['widget_avatar'] ?? 0 ),
			'widget_launcher_icon'         => $this->sanitize_widget_avatar( $input['widget_launcher_icon'] ?? 0 ),
			'widget_accent'                => $this->sanitize_widget_hex( $input['widget_accent'] ?? '#0073ee', '#0073ee' ),
			'widget_color_user'            => $this->sanitize_widget_hex( $input['widget_color_user'] ?? '', '' ),
			'widget_color_user_text'       => $this->sanitize_widget_hex( $input['widget_color_user_text'] ?? '', '' ),
			'widget_color_assistant'       => $this->sanitize_widget_hex( $input['widget_color_assistant'] ?? '', '' ),
			'widget_color_assistant_text'  => $this->sanitize_widget_hex( $input['widget_color_assistant_text'] ?? '', '' ),
			'widget_color_send'            => $this->sanitize_widget_hex( $input['widget_color_send'] ?? '', '' ),
			'widget_color_send_text'       => $this->sanitize_widget_hex( $input['widget_color_send_text'] ?? '', '' ),
			'widget_color_launcher'        => $this->sanitize_widget_hex( $input['widget_color_launcher'] ?? '', '' ),
			'widget_color_launcher_icon'   => $this->sanitize_widget_hex( $input['widget_color_launcher_icon'] ?? '', '' ),
			'quick_actions'                => \WoassistcartAi\Frontend\Quick_Actions::sanitize( $input['quick_actions'] ?? array() ),
			'search_mode'                  => $this->sanitize_search_mode( $input['search_mode'] ?? 'automatic' ),
			'search_ai_intent'            => ! empty( $input['search_ai_intent'] ),
			'search_ai_complex_only'      => ! empty( $input['search_ai_complex_only'] ),
			'search_min_query_length'     => $this->clamp_int( $input['search_min_query_length'] ?? 4, 2, 40 ),
			'search_max_results'          => $this->clamp_int( $input['search_max_results'] ?? 8, 1, 24 ),
			'search_include_out_of_stock' => ! empty( $input['search_include_out_of_stock'] ),
			'search_match_explanation'    => ! empty( $input['search_match_explanation'] ),
			'search_intent_cache_hours'   => $this->clamp_int( $input['search_intent_cache_hours'] ?? 6, 1, 168 ),
			'search_fallback_enabled'     => ! empty( $input['search_fallback_enabled'] ),
			'search_ai_timeout'           => $this->clamp_int( $input['search_ai_timeout'] ?? 0, 0, 60 ),
			'dynamic_search_examples'     => ! empty( $input['dynamic_search_examples'] ),
			'search_typo_enabled'         => ! empty( $input['search_typo_enabled'] ),
			'search_synonyms_enabled'     => ! empty( $input['search_synonyms_enabled'] ),
			'search_synonyms'             => $this->sanitize_synonym_lines( $input['search_synonyms'] ?? '' ),
			'search_gtin_enabled'         => ! empty( $input['search_gtin_enabled'] ),
			'search_semantic_enabled'     => ! empty( $input['search_semantic_enabled'] ),
			'nl_search_enabled'           => ! empty( $input['nl_search_enabled'] ),
			'nl_search_icon'              => ! empty( $input['nl_search_icon'] ),
			'nl_search_heading'           => $this->clamp_text( isset( $input['nl_search_heading'] ) ? (string) $input['nl_search_heading'] : '', 80 ),
			'nl_search_description'       => $this->clamp_textarea( isset( $input['nl_search_description'] ) ? (string) $input['nl_search_description'] : '', 240 ),
			'nl_search_examples'          => $this->sanitize_nl_examples( $input['nl_search_examples'] ?? '' ),
			'nl_search_per_page'          => $this->clamp_int( $input['nl_search_per_page'] ?? 8, 1, 12 ),
			'nl_search_explain'           => ! empty( $input['nl_search_explain'] ),
			'rec_enabled'                 => ! empty( $input['rec_enabled'] ),
			'rec_max_results'             => $this->clamp_int( $input['rec_max_results'] ?? 3, 1, 4 ),
			'rec_product_page'            => ! empty( $input['rec_product_page'] ),
			'rec_cart'                    => ! empty( $input['rec_cart'] ),
			'rec_chat'                    => ! empty( $input['rec_chat'] ),
			'rec_pairings'                => ( new \WoassistcartAi\Recommendation\Recommendation_Pairings( $this->settings ) )->sanitize( $input['rec_pairings'] ?? array() ),
			'policy_enabled'              => ! empty( $input['policy_enabled'] ),
			'policy_page_ids'             => $this->sanitize_page_ids( $input['policy_page_ids'] ?? array() ),
			'faq_page_ids'                => $this->sanitize_page_ids( $input['faq_page_ids'] ?? array() ),
			'knowledge_base_enabled'      => ! empty( $input['knowledge_base_enabled'] ),
			'knowledge_page_ids'          => $this->sanitize_page_ids( $input['knowledge_page_ids'] ?? array() ),
			'knowledge_notes'             => ( new \WoassistcartAi\Knowledge\Knowledge_Base( $this->settings, new \WoassistcartAi\Support\Content_Sanitizer() ) )->sanitize_notes( $input['knowledge_notes'] ?? '' ),
			'handoff_enabled'             => ! empty( $input['handoff_enabled'] ),
			'handoff_email'               => sanitize_email( isset( $input['handoff_email'] ) ? (string) $input['handoff_email'] : '' ),
			'live_chat_enabled'           => ! empty( $input['live_chat_enabled'] ),
			'order_requests_enabled'      => ! empty( $input['order_requests_enabled'] ),
			'whatsapp_enabled'            => ! empty( $input['whatsapp_enabled'] ),
			'whatsapp_number'             => $this->sanitize_whatsapp_number( $input['whatsapp_number'] ?? '' ),
			'whatsapp_prefill'            => $this->clamp_text( isset( $input['whatsapp_prefill'] ) ? (string) $input['whatsapp_prefill'] : '', 200 ),
			'whatsapp_api_enabled'        => ! empty( $input['whatsapp_api_enabled'] ),
			'whatsapp_phone_id'           => $this->sanitize_whatsapp_number( $input['whatsapp_phone_id'] ?? '' ),
			'whatsapp_verify_token'       => $this->sanitize_channel_secret( $input['whatsapp_verify_token'] ?? '', (string) ( $current['whatsapp_verify_token'] ?? '' ) ),
			'telegram_enabled'            => ! empty( $input['telegram_enabled'] ),
			'telegram_username'           => $this->sanitize_telegram_username( $input['telegram_username'] ?? '' ),
			'telegram_prefill'            => $this->clamp_text( isset( $input['telegram_prefill'] ) ? (string) $input['telegram_prefill'] : '', 200 ),
			'telegram_bot_enabled'        => ! empty( $input['telegram_bot_enabled'] ),
			'telegram_webhook_secret'     => $this->sanitize_channel_secret( $input['telegram_webhook_secret'] ?? '', (string) ( $current['telegram_webhook_secret'] ?? '' ) ),
			'mcp_enabled'                 => ! empty( $input['mcp_enabled'] ),
			'in_chat_checkout_enabled'    => ! empty( $input['in_chat_checkout_enabled'] ),
			'free_shipping_meter_enabled' => ! empty( $input['free_shipping_meter_enabled'] ),
			'budget_meter_enabled'        => ! empty( $input['budget_meter_enabled'] ),
			'buy_again_enabled'           => ! empty( $input['buy_again_enabled'] ),
			'recently_viewed_enabled'     => ! empty( $input['recently_viewed_enabled'] ),
			'low_stock_badge_enabled'     => ! empty( $input['low_stock_badge_enabled'] ),
			'card_ratings_enabled'        => ! empty( $input['card_ratings_enabled'] ),
			'gift_finder_enabled'         => ! empty( $input['gift_finder_enabled'] ),
			'size_guide_enabled'          => ! empty( $input['size_guide_enabled'] ),
			'backorder_message_enabled'   => ! empty( $input['backorder_message_enabled'] ),
			'offline_hours_enabled'       => ! empty( $input['offline_hours_enabled'] ),
			'offline_message'             => $this->clamp_textarea( isset( $input['offline_message'] ) ? (string) $input['offline_message'] : '', 240 ),
			'offline_hours'               => \WoassistcartAi\Store\Store_Hours::sanitize_hours( $input['offline_hours'] ?? array() ),
			'wishlist_enabled'            => ! empty( $input['wishlist_enabled'] ),
			'wishlist_from_name'          => $this->clamp_text( isset( $input['wishlist_from_name'] ) ? (string) $input['wishlist_from_name'] : '', 80 ),
			'wishlist_from_email'         => sanitize_email( isset( $input['wishlist_from_email'] ) ? (string) $input['wishlist_from_email'] : '' ),
			'wishlist_subject'            => $this->clamp_text( isset( $input['wishlist_subject'] ) ? (string) $input['wishlist_subject'] : '', 120 ),
			'wishlist_retention_days'     => $this->clamp_int( $input['wishlist_retention_days'] ?? 90, 7, 365 ),
			'webhook_enabled'             => ! empty( $input['webhook_enabled'] ),
			'webhook_url'                 => esc_url_raw( isset( $input['webhook_url'] ) ? (string) $input['webhook_url'] : '' ),
			'webhook_secret'              => $this->sanitize_webhook_secret( $input['webhook_secret'] ?? '', (string) ( $current['webhook_secret'] ?? '' ) ),
			'webhook_allow_local'         => ! empty( $input['webhook_allow_local'] ),
			'webhook_events'              => $this->sanitize_webhook_events( $input['webhook_events'] ?? array() ),
			'support_email'               => sanitize_email( isset( $input['support_email'] ) ? (string) $input['support_email'] : '' ),
			'setup_complete'              => ! empty( $input['setup_complete'] ),
			'ask_product_enabled'         => ! empty( $input['ask_product_enabled'] ),
			'ai_disclosure_enabled'       => ! empty( $input['ai_disclosure_enabled'] ),
			'ai_disclosure_text'          => $this->clamp_textarea( isset( $input['ai_disclosure_text'] ) ? (string) $input['ai_disclosure_text'] : '', 240 ),
			'competitor_blocklist'        => \WoassistcartAi\Agent\Guardrail\Competitor_Blocklist::sanitize( $input['competitor_blocklist'] ?? array() ),
		) + $this->sanitize_analytics_fields( $input ) + $this->sanitize_recovery_fields( $input ) + $this->sanitize_stock_alert_fields( $input ) + $this->sanitize_voice_image_fields( $input ) + $this->sanitize_guided_selling_fields( $input ) + $this->sanitize_lead_fields( $input );

		if ( ! empty( $input['widget_colors_reset'] ) ) {
			foreach ( Settings::default_widget_colors() as $color_key => $hex ) {
				$clean[ $color_key ] = $hex;
			}
		}

		$clean = $this->only_submitted_keys( $clean, $input, array_keys( Settings::main_defaults() ) );

		if ( ! empty( $input['ai_fallback_messages_reset'] ) && isset( $clean['ai_fallback_messages'] ) ) {
			$clean['ai_fallback_messages'] = array();
		}

		$this->maybe_store_channel_secret( Channel_Gateway::TELEGRAM_TOKEN, $input, 'telegram_bot_token' );
		$this->maybe_store_channel_secret( Channel_Gateway::WHATSAPP_TOKEN, $input, 'whatsapp_api_token' );
		$this->maybe_store_channel_secret( Channel_Gateway::WHATSAPP_SECRET, $input, 'whatsapp_app_secret' );
		$this->maybe_store_channel_secret( \WoassistcartAi\Mcp\Mcp_Server::TOKEN_ID, $input, 'mcp_token' );

		if ( ! empty( $clean['mcp_enabled'] ) && ! $this->credentials->has( \WoassistcartAi\Mcp\Mcp_Server::TOKEN_ID ) ) {
			$generated = wp_generate_password( 32, false, false );
			$this->credentials->set( \WoassistcartAi\Mcp\Mcp_Server::TOKEN_ID, $generated );
			set_transient( 'woassistcart_ai_mcp_token_once_' . get_current_user_id(), $generated, 120 );
		} elseif ( isset( $input['mcp_token'] ) && '' !== trim( (string) $input['mcp_token'] ) ) {
			set_transient( 'woassistcart_ai_mcp_token_once_' . get_current_user_id(), trim( (string) $input['mcp_token'] ), 120 );
		}

		if ( ! empty( $clean['telegram_bot_enabled'] ) && '' === (string) ( $clean['telegram_webhook_secret'] ?? $current['telegram_webhook_secret'] ?? '' ) ) {
			$clean['telegram_webhook_secret'] = wp_generate_password( 32, false, false );
		}

		if ( ! empty( $clean['whatsapp_api_enabled'] ) && '' === (string) ( $clean['whatsapp_verify_token'] ?? $current['whatsapp_verify_token'] ?? '' ) ) {
			$clean['whatsapp_verify_token'] = wp_generate_password( 24, false, false );
		}

		$this->audit->record( 'settings.updated', null, array( 'option' => Settings::OPTION_MAIN ) );

		return array_merge( $current, $clean );
	}

	/**
	 * Sanitizes the provider settings and stores any submitted API key.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize_providers( $input ): array {
		$current = $this->settings->providers();

		if ( ! is_array( $input ) || ! current_user_can( 'manage_options' ) ) {
			return $current;
		}

		$primary  = isset( $input['primary'] ) ? sanitize_key( (string) $input['primary'] ) : '';
		$fallback = isset( $input['fallback'] ) ? sanitize_key( (string) $input['fallback'] ) : '';

		if ( '' !== $primary && ! $this->providers->has( $primary ) ) {
			$primary = '';

			add_settings_error(
				Settings::OPTION_PROVIDERS,
				'woassistcart_ai_unknown_provider',
				__( 'That AI provider is not registered on this site.', 'woassistcart-ai' ),
				'error'
			);
		}

		$clean = array(
			'primary'           => $primary,
			'fallback'          => $this->providers->has( $fallback ) ? $fallback : '',
			'model'             => isset( $input['model'] ) ? sanitize_text_field( (string) $input['model'] ) : '',
			'temperature'       => $this->clamp_float( $input['temperature'] ?? 0.2, 0.0, 2.0 ),
			'max_output_tokens' => $this->clamp_int( $input['max_output_tokens'] ?? 1024, 64, 32000 ),
			'timeout'           => $this->clamp_int( $input['timeout'] ?? 30, 5, 120 ),
			'allow_local_host'  => ! empty( $input['allow_local_host'] ),
			'base_url'          => '',
			'custom_model'      => isset( $input['custom_model'] ) ? sanitize_text_field( (string) $input['custom_model'] ) : '',
		);

		if ( '' !== $clean['custom_model'] ) {
			$clean['model'] = $clean['custom_model'];
		}

		$base_url = isset( $input['base_url'] ) ? esc_url_raw( trim( (string) $input['base_url'] ) ) : '';

		if ( '' !== $base_url ) {
			try {
				$clean['base_url'] = $this->urls->validate(
					$base_url,
					$clean['allow_local_host'],
					'openai_compatible' === $primary
				);
			} catch ( Configuration_Exception $exception ) {
				add_settings_error(
					Settings::OPTION_PROVIDERS,
					'woassistcart_ai_bad_base_url',
					__( 'That base URL was rejected. It must use HTTPS and point at an allowed provider host, unless the local-provider option is enabled.', 'woassistcart-ai' ),
					'error'
				);
			}
		}

		if ( 'openai_compatible' === $primary && '' === $clean['base_url'] ) {
			add_settings_error(
				Settings::OPTION_PROVIDERS,
				'woassistcart_ai_missing_base_url',
				__( 'OpenAI-compatible providers need a base URL, for example https://api.groq.com/openai/v1.', 'woassistcart-ai' ),
				'error'
			);
		}

		$clean = $this->only_submitted_keys( $clean, $input, array_keys( Settings::provider_defaults() ) );

		$this->maybe_store_api_key( isset( $clean['primary'] ) ? (string) $clean['primary'] : $primary, $input );

		$this->audit->record( 'settings.updated', null, array( 'option' => Settings::OPTION_PROVIDERS ) );

		return array_merge( $current, $clean );
	}

	/**
	 * Sanitizes per-tool enablement.
	 *
	 * @since 0.6.1
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize_tools( $input ): array {
		$current = $this->settings->tools();

		if ( ! is_array( $input ) || ! current_user_can( Menu::CAPABILITY ) ) {
			return $current;
		}

		$known = $this->known_tool_names();
		$keys  = $this->submitted_key_list( $input, $known );

		foreach ( $keys as $name ) {
			if ( ! in_array( $name, $known, true ) ) {
				continue;
			}

			$current[ $name ]             = isset( $current[ $name ] ) && is_array( $current[ $name ] ) ? $current[ $name ] : array();
			$current[ $name ]['enabled'] = ! empty( $input[ $name ]['enabled'] );
		}

		$this->audit->record( 'settings.updated', null, array( 'option' => Settings::OPTION_TOOLS ) );

		return $current;
	}

	/**
	 * Sanitizes prompt settings.
	 *
	 * @since 0.6.1
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize_prompts( $input ): array {
		$current = $this->settings->prompts();

		if ( ! is_array( $input ) || ! current_user_can( Menu::CAPABILITY ) ) {
			return $current;
		}

		$tone   = isset( $input['tone'] ) ? sanitize_key( (string) $input['tone'] ) : 'friendly';
		$tones  = array( 'friendly', 'professional', 'concise', 'enthusiastic' );
		$clean  = array(
			'persona'    => isset( $input['persona'] ) ? sanitize_text_field( (string) $input['persona'] ) : '',
			'tone'       => in_array( $tone, $tones, true ) ? $tone : 'friendly',
			'custom'     => isset( $input['custom'] ) ? sanitize_textarea_field( (string) $input['custom'] ) : '',
			'store_note' => isset( $input['store_note'] ) ? sanitize_textarea_field( (string) $input['store_note'] ) : '',
		);
		$clean  = $this->only_submitted_keys( $clean, $input, array( 'persona', 'tone', 'custom', 'store_note' ) );

		$this->audit->record( 'settings.updated', null, array( 'option' => Settings::OPTION_PROMPTS ) );

		return array_merge( $current, $clean );
	}

	/**
	 * Stores a submitted API key, if one was entered.
	 *
	 * @since 0.2.0
	 *
	 * @param string       $provider_id Provider the key belongs to.
	 * @param array<mixed> $input       Raw submitted values.
	 * @return void
	 */
	private function maybe_store_api_key( string $provider_id, array $input ): void {
		if ( '' === $provider_id || ! isset( $input['api_key'] ) ) {
			return;
		}

		$api_key = trim( (string) $input['api_key'] );

		if ( '' === $api_key || false !== strpos( $api_key, '*' ) ) {
			return;
		}

		if ( ! Encryption::is_available() ) {
			add_settings_error(
				Settings::OPTION_PROVIDERS,
				'woassistcart_ai_no_encryption',
				__( 'The API key was not saved: this server cannot encrypt it. Define it as a constant in wp-config.php instead.', 'woassistcart-ai' ),
				'error'
			);

			return;
		}

		try {
			$this->credentials->set( $provider_id, $api_key );
		} catch ( Encryption_Exception $exception ) {
			add_settings_error(
				Settings::OPTION_PROVIDERS,
				'woassistcart_ai_key_not_saved',
				__( 'The API key could not be encrypted and was not saved.', 'woassistcart-ai' ),
				'error'
			);
		}
	}

	/**
	 * Small, dismissible note about the separate Pro add-on. Not shown on the storefront.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private function render_pro_note(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( isset( $_GET['woassistcart_ai_dismiss_pro'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			check_admin_referer( 'woassistcart_ai_dismiss_pro' );
			update_user_meta( $user_id, 'woassistcart_ai_dismiss_pro_note', '1' );
			return;
		}

		if ( '1' === (string) get_user_meta( $user_id, 'woassistcart_ai_dismiss_pro_note', true ) ) {
			return;
		}

		$dismiss = wp_nonce_url( add_query_arg( 'woassistcart_ai_dismiss_pro', '1' ), 'woassistcart_ai_dismiss_pro' );

		echo '<div class="woassistcart-ai-pro-notice">';
		echo '<div class="woassistcart-ai-pro-notice-content">';
		echo '<div class="woassistcart-ai-pro-notice-icon">';
		echo '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">';
		echo '<path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z" fill="currentColor"/>';
		echo '</svg>';
		echo '</div>';
		echo '<div class="woassistcart-ai-pro-notice-text">';
		echo '<strong>' . esc_html__( '🚀 Unlock Pro Features:', 'woassistcart-ai' ) . '</strong> ';
		echo esc_html__( 'Priority support is available in the Pro version.', 'woassistcart-ai' );
		echo '</div>';
		echo '<div class="woassistcart-ai-pro-notice-actions">';
		printf(
			'<a href="%s" class="woassistcart-ai-pro-notice-button" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( 'https://wooassistant.com/' ),
			esc_html__( 'Learn More', 'woassistcart-ai' )
		);
		printf(
			'<a href="%s" class="woassistcart-ai-pro-notice-button woassistcart-ai-pro-notice-button-demo" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( 'https://wooassistant.com/demo/' ),
			esc_html__( 'View Demo', 'woassistcart-ai' )
		);
		echo '</div>';
		echo '</div>';
		printf(
			'<button type="button" class="woassistcart-ai-pro-notice-dismiss" onclick="location.href=\'%s\';" aria-label="%s">
				<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M15 5L5 15M5 5L15 15" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
				</svg>
			</button>',
			esc_url( $dismiss ),
			esc_attr__( 'Dismiss', 'woassistcart-ai' )
		);
		echo '</div>';
	}

	/**
	 * Renders the plugin header.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_header(): void {
		$user = wp_get_current_user();
		$name = is_string( $user->display_name ) && '' !== $user->display_name ? $user->display_name : $user->user_login;

		echo '<header class="woassistcart-ai-header">';
		echo '<div class="woassistcart-ai-header-main">';
		echo '<div class="woassistcart-ai-header-logo" aria-hidden="true">' . Ui::icon( 'plugin' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
		echo '<div class="woassistcart-ai-header-title-group">';
		printf(
			'<h2 class="woassistcart-ai-header-title">%s</h2>',
			esc_html(
				sprintf(
					/* translators: %s: current user display name. */
					__( 'Hello, %s', 'woassistcart-ai' ),
					$name
				)
			)
		);
		printf(
			'<p class="woassistcart-ai-header-subtitle">%s</p>',
			esc_html__( 'Help shoppers find products, get recommendations, and manage their cart with an AI assistant grounded in your WooCommerce catalog.', 'woassistcart-ai' )
		);
		echo '</div></div>';
		printf( '<p class="woassistcart-ai-header-brand">%s</p>', esc_html__( 'WoAssistCart AI', 'woassistcart-ai' ) );
		echo '</header>';
	}

	/**
	 * Left navigation groups. Screens and settings share one menu.
	 *
	 * @since 1.0.51
	 *
	 * @return array<string,array<string,array{0:string,1:string,2:string,3:string}>>
	 */
	private function navigation_groups(): array {
		return array(
			__( 'Menu', 'woassistcart-ai' )     => array(
				'dashboard'     => array( __( 'Dashboard', 'woassistcart-ai' ), 'dashboard', 'dashboard', '' ),
				'setup'         => array( __( 'Setup', 'woassistcart-ai' ), 'settings', 'setup', '' ),
				'conversations' => array( __( 'Conversations', 'woassistcart-ai' ), 'chatbot', 'conversations', '' ),
				'analytics'     => array( __( 'Analytics', 'woassistcart-ai' ), 'usage', 'analytics', '' ),
				'recovery'      => array( __( 'Cart Recovery', 'woassistcart-ai' ), 'cart', 'recovery', '' ),
				'stock_alerts'  => array( __( 'Stock Alerts', 'woassistcart-ai' ), 'cart', 'stock_alerts', '' ),
				'voice_image'   => array( __( 'Voice & Image', 'woassistcart-ai' ), 'search', 'voice_image', '' ),
				'sales_agent'   => array( __( 'Sales Agent', 'woassistcart-ai' ), 'recommendations', 'sales_agent', '' ),
				'support'       => array( __( 'Help & Support', 'woassistcart-ai' ), 'qa', 'support', '' ),
				'leads'         => array( __( 'Leads', 'woassistcart-ai' ), 'chatbot', 'leads', '' ),
			),
			__( 'Settings', 'woassistcart-ai' ) => array(
				'provider'        => array( __( 'AI Provider', 'woassistcart-ai' ), 'provider', 'settings', 'provider' ),
				'general'         => array( __( 'General', 'woassistcart-ai' ), 'general', 'settings', 'general' ),
				'search'          => array( __( 'Product Search', 'woassistcart-ai' ), 'search', 'settings', 'search' ),
				'recommendations' => array( __( 'Recommendations', 'woassistcart-ai' ), 'recommendations', 'settings', 'recommendations' ),
				'qa'              => array( __( 'Product Q&A', 'woassistcart-ai' ), 'qa', 'settings', 'qa' ),
				'knowledge'       => array( __( 'Store Knowledge', 'woassistcart-ai' ), 'qa', 'settings', 'knowledge' ),
				'handoff'         => array( __( 'Talk to a Person', 'woassistcart-ai' ), 'qa', 'settings', 'handoff' ),
				'offline_hours'   => array( __( 'Store Hours', 'woassistcart-ai' ), 'chatbot', 'settings', 'offline_hours' ),
				'channels'        => array( __( 'WhatsApp & Telegram', 'woassistcart-ai' ), 'chatbot', 'settings', 'channels' ),
				'mcp'             => array( __( 'MCP Server', 'woassistcart-ai' ), 'settings', 'settings', 'mcp' ),
				'webhooks'        => array( __( 'Webhooks', 'woassistcart-ai' ), 'settings', 'settings', 'webhooks' ),
				'cart'            => array( __( 'Cart Assistant', 'woassistcart-ai' ), 'cart', 'settings', 'cart' ),
				'orders'          => array( __( 'Order Assistant', 'woassistcart-ai' ), 'orders', 'settings', 'orders' ),
				'quick_actions'   => array( __( 'Quick Actions', 'woassistcart-ai' ), 'quick_actions', 'settings', 'quick_actions' ),
				'chatbot'         => array( __( 'Chatbot', 'woassistcart-ai' ), 'chatbot', 'settings', 'chatbot' ),
				'language'        => array( __( 'AI Language', 'woassistcart-ai' ), 'language', 'settings', 'language' ),
				'appearance'      => array( __( 'Appearance', 'woassistcart-ai' ), 'appearance', 'settings', 'appearance' ),
				'privacy'         => array( __( 'Access & Privacy', 'woassistcart-ai' ), 'privacy', 'settings', 'privacy' ),
				'logs'            => array( __( 'Logs', 'woassistcart-ai' ), 'logs', 'settings', 'logs' ),
				'test_chat'       => array( __( 'Test Chat', 'woassistcart-ai' ), 'chatbot', 'settings', 'test_chat' ),
				'site_health'     => array( __( 'Site Health', 'woassistcart-ai' ), 'developer', 'settings', 'site_health' ),
				'developer'       => array( __( 'Developer & Debug', 'woassistcart-ai' ), 'developer', 'settings', 'developer' ),
			),
		);
	}

	/**
	 * Renders the Pro features sidebar.
	 *
	 * @since 1.0.2
	 *
	 * @return void
	 */
	private function render_pro_sidebar(): void {
		echo '<aside class="woassistcart-ai-pro-sidebar">';
		echo '<div class="woassistcart-ai-pro-box">';
		
		printf(
			'<div class="woassistcart-ai-pro-badge">%s</div>',
			esc_html__( 'WOASSISTCART PRO', 'woassistcart-ai' )
		);
		
		printf(
			'<h3 class="woassistcart-ai-pro-title">%s</h3>',
			esc_html__( 'AI shopping assistant for WooCommerce', 'woassistcart-ai' )
		);
		
		printf(
			'<p class="woassistcart-ai-pro-subtitle">%s</p>',
			esc_html__( 'Unlock powerful AI features to boost sales, recover abandoned carts, and provide exceptional customer experience.', 'woassistcart-ai' )
		);
		
		echo '<div class="woassistcart-ai-pro-features">';
		
		$pro_features = array(
			array(
				'icon'  => '🎯',
				'title' => __( 'Semantic Product Search', 'woassistcart-ai' ),
				'desc'  => __( 'Intent-based discovery that understands what customers mean, not just keywords', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '🤖',
				'title' => __( 'AI Sales Agent', 'woassistcart-ai' ),
				'desc'  => __( 'Guided selling with smart questions that lead to perfect product matches', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '📚',
				'title' => __( 'AI Knowledge Base', 'woassistcart-ai' ),
				'desc'  => __( 'Train your assistant with product docs, policies, and expert knowledge', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '📊',
				'title' => __( 'Analytics & Attribution', 'woassistcart-ai' ),
				'desc'  => __( 'Track AI assistant performance and revenue impact with detailed insights', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '🛒',
				'title' => __( 'Cart Recovery', 'woassistcart-ai' ),
				'desc'  => __( 'Automated campaigns to bring back customers who abandoned their carts', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '🔔',
				'title' => __( 'Back-in-Stock Alerts', 'woassistcart-ai' ),
				'desc'  => __( 'Never miss a sale with automated availability notifications', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '🎙️',
				'title' => __( 'Voice & Image Search', 'woassistcart-ai' ),
				'desc'  => __( 'Let customers shop using voice commands or product images', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '📋',
				'title' => __( 'Sales Playbooks', 'woassistcart-ai' ),
				'desc'  => __( 'Create structured selling experiences for different products and scenarios', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '💰',
				'title' => __( 'Smart Upsell & Cross-Sell', 'woassistcart-ai' ),
				'desc'  => __( 'AI-powered recommendations that increase average order value naturally', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '🌍',
				'title' => __( 'Advanced Multilingual', 'woassistcart-ai' ),
				'desc'  => __( 'Serve international customers with enhanced language capabilities', 'woassistcart-ai' ),
			),
			array(
				'icon'  => '⚡',
				'title' => __( 'Priority Support', 'woassistcart-ai' ),
				'desc'  => __( 'Get faster responses and dedicated assistance from our team', 'woassistcart-ai' ),
			),
		);
		
		foreach ( $pro_features as $feature ) {
			printf(
				'<div class="woassistcart-ai-pro-feature">
					<div class="woassistcart-ai-pro-feature-icon">%s</div>
					<div class="woassistcart-ai-pro-feature-content">
						<h4 class="woassistcart-ai-pro-feature-title">%s</h4>
						<p class="woassistcart-ai-pro-feature-desc">%s</p>
					</div>
				</div>',
				esc_html( $feature['icon'] ),
				esc_html( $feature['title'] ),
				esc_html( $feature['desc'] )
			);
		}
		
		echo '</div>';
		
		echo '<div class="woassistcart-ai-pro-buttons">';
		printf(
			'<a href="%s" class="woassistcart-ai-pro-button woassistcart-ai-pro-button-primary" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( 'https://wooassistant.com/' ),
			esc_html__( 'Upgrade to Pro', 'woassistcart-ai' )
		);
		printf(
			'<a href="%s" class="woassistcart-ai-pro-button woassistcart-ai-pro-button-secondary" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( 'https://wooassistant.com/demo/' ),
			esc_html__( 'View Demo', 'woassistcart-ai' )
		);
		echo '</div>';
		
		echo '</div>';
		echo '</aside>';
	}

	/**
	 * Renders the left plugin navigation.
	 *
	 * @since 0.6.1
	 *
	 * @param array{tab:string,section:string} $view Current view.
	 * @return void
	 */
	private function render_sidebar( array $view ): void {
		$active = 'settings' === $view['tab'] ? $view['section'] : $view['tab'];

		if ( '' === $active ) {
			$active = 'dashboard';
		}

		echo '<nav class="woassistcart-ai-sidebar" aria-label="' . esc_attr__( 'Plugin', 'woassistcart-ai' ) . '">';

		foreach ( $this->navigation_groups() as $heading => $items ) {
			printf(
				'<p class="woassistcart-ai-sidebar-heading">%s</p>',
				esc_html( $heading )
			);

			foreach ( $items as $id => $item ) {
				$url = $this->url( $item[2], $item[3] );
				printf(
					'<a class="woassistcart-ai-sidebar-item%1$s" href="%2$s"%3$s><span class="woassistcart-ai-sidebar-icon">%4$s</span><span class="woassistcart-ai-sidebar-label">%5$s</span></a>',
					$id === $active ? ' is-active' : '',
					esc_url( $url ),
					$id === $active ? ' aria-current="page"' : '',
					Ui::icon( $item[1] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
					esc_html( $item[0] )
				);
			}
		}

		echo '</nav>';
	}

	/**
	 * Renders queued WordPress settings notices inside the plugin shell.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_wp_notices(): void {
		echo '<div class="woassistcart-ai-wp-notices">';

		if ( function_exists( 'settings_errors' ) ) {
			\settings_errors();
		}

		echo '</div>';
	}

	/**
	 * Renders the dashboard.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_dashboard(): void {
		Ui::card_open(
			__( 'Dashboard', 'woassistcart-ai' ),
			__( 'Live status for this store. Empty cards mean no data has been recorded yet.', 'woassistcart-ai' ),
			'dashboard'
		);

		if ( ! $this->setup->is_complete() ) {
			printf(
				'<p class="woassistcart-ai-setup-banner"><a href="%1$s">%2$s</a></p>',
				esc_url( $this->url( 'setup' ) ),
				esc_html__( 'Finish setup: WooCommerce, catalog, optional AI key, widget, and a guided demo.', 'woassistcart-ai' )
			);
		}

		echo '<div class="woassistcart-ai-stat-grid">';

		foreach ( $this->dashboard->cards() as $card ) {
			echo '<article class="woassistcart-ai-stat-card">';
			printf( '<span class="woassistcart-ai-stat-icon">%s</span>', Ui::icon( $card['icon'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
			printf( '<p class="woassistcart-ai-stat-label">%s</p>', esc_html( $card['label'] ) );

			if ( $card['empty'] ) {
				printf( '<p class="woassistcart-ai-stat-empty">%s</p>', esc_html__( 'No data yet', 'woassistcart-ai' ) );
			} else {
				printf( '<p class="woassistcart-ai-stat-value">%s</p>', esc_html( $card['value'] ) );
			}

			echo '</article>';
		}

		echo '</div>';

		$this->render_search_insights();

		Ui::card_close();
	}

	/**
	 * Renders query-level search insights below the dashboard cards.
	 *
	 * @since 0.16.2
	 *
	 * @return void
	 */
	private function render_search_insights(): void {
		return;
	}


	/**
	 * Compact KPI tile inside Search insights.
	 *
	 * @since 0.16.2
	 *
	 * @param string $label Label.
	 * @param string $value Primary value.
	 * @param string $meta  Optional supporting line.
	 * @param string $icon  Icon name.
	 * @param string $class Extra class.
	 * @return void
	 */
	private function render_search_insight_kpi( string $label, string $value, string $meta, string $icon, string $class = '' ): void {
		printf(
			'<article class="woassistcart-ai-search-insights-kpi%s">',
			'' !== $class ? ' ' . esc_attr( $class ) : ''
		);
		printf( '<span class="woassistcart-ai-stat-icon">%s</span>', Ui::icon( $icon ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
		printf( '<p class="woassistcart-ai-search-insights-kpi-label">%s</p>', esc_html( $label ) );
		printf( '<p class="woassistcart-ai-search-insights-kpi-value">%s</p>', esc_html( $value ) );

		if ( '' !== $meta ) {
			printf( '<p class="woassistcart-ai-search-insights-kpi-meta">%s</p>', esc_html( $meta ) );
		}

		echo '</article>';
	}

	/**
	 * Percentage caption for a Search insights KPI.
	 *
	 * @since 0.16.2
	 *
	 * @param int $count  Numerator.
	 * @param int $sample Denominator.
	 * @return string
	 */
	private function search_insight_share_label( int $count, int $sample ): string {
		if ( $sample < 1 ) {
			return '';
		}

		return sprintf(
			/* translators: %d: share of sampled catalog searches */
			__( '%d%% of searches', 'woassistcart-ai' ),
			(int) round( ( $count / $sample ) * 100 )
		);
	}

	/**
	 * Renders a settings section.
	 *
	 * @since 0.6.1
	 *
	 * @param string $section Section slug.
	 * @return void
	 */
	private function render_section( string $section ): void {
		switch ( $section ) {
			case 'provider':
				$this->render_provider_section();
				break;
			case 'search':
				$this->render_search_section();
				break;
			case 'recommendations':
				$this->render_recommendations_section();
				break;
			case 'qa':
				$this->render_tools_section(
					'qa',
					__( 'Product Q&A', 'woassistcart-ai' ),
					__( 'Answer questions from product content, variations and availability.', 'woassistcart-ai' ),
					array(
						'get_product_details'          => array(
							__( 'Enable product details', 'woassistcart-ai' ),
							__( 'Retrieves one catalog product by ID previously returned by search.', 'woassistcart-ai' ),
						),
						'list_product_variations'      => array(
							__( 'Enable variation listing', 'woassistcart-ai' ),
							__( 'Lists purchasable variations for a variable product.', 'woassistcart-ai' ),
						),
						'check_availability'           => array(
							__( 'Enable availability checks', 'woassistcart-ai' ),
							__( 'Reports stock status from WooCommerce, never from the model.', 'woassistcart-ai' ),
						),
						'answer_from_product_content'  => array(
							__( 'Enable product content answers', 'woassistcart-ai' ),
							__( 'Answers from the product description and attributes already in your catalog.', 'woassistcart-ai' ),
						),
					)
				);
				break;
			case 'knowledge':
				$this->render_knowledge_section();
				break;
			case 'handoff':
				$this->render_handoff_section();
				break;
			case 'offline_hours':
				$this->render_offline_hours_section();
				break;
			case 'channels':
				$this->render_channels_section();
				break;
			case 'mcp':
				$this->render_mcp_section();
				break;
			case 'webhooks':
				$this->render_webhooks_section();
				break;
			case 'cart':
				$this->render_tools_section(
					'cart',
					__( 'Cart Assistant', 'woassistcart-ai' ),
					__( 'Read and update the shopper cart. Mutations still require confirmation.', 'woassistcart-ai' ),
					array(
						'get_cart'          => array(
							__( 'Enable cart reading', 'woassistcart-ai' ),
							__( 'Lets the assistant describe the current cart.', 'woassistcart-ai' ),
						),
						'add_to_cart'       => array(
							__( 'Enable add to cart', 'woassistcart-ai' ),
							__( 'Stages an add-to-cart action that the shopper must confirm.', 'woassistcart-ai' ),
						),
						'update_quantity'   => array(
							__( 'Enable quantity updates', 'woassistcart-ai' ),
							__( 'Stages a quantity change that the shopper must confirm.', 'woassistcart-ai' ),
						),
						'remove_from_cart'  => array(
							__( 'Enable item removal', 'woassistcart-ai' ),
							__( 'Stages removing a cart item after confirmation.', 'woassistcart-ai' ),
						),
						'clear_cart'        => array(
							__( 'Enable clear cart', 'woassistcart-ai' ),
							__( 'Stages emptying the cart after confirmation.', 'woassistcart-ai' ),
						),
					)
				);
				$this->render_in_chat_checkout_section();
				$this->render_free_shipping_section();
				$this->render_budget_section();
				$this->render_wishlist_section();
				$this->render_recently_viewed_section();
				$this->render_low_stock_section();
				$this->render_card_ratings_section();
				$this->render_gift_finder_section();
				$this->render_size_guide_section();
				$this->render_backorder_section();
				break;
			case 'orders':
				$this->render_tools_section(
					'orders',
					__( 'Order Assistant', 'woassistcart-ai' ),
					__( 'Look up order status and history for the current shopper. Every lookup re-checks ownership. Guests must confirm order number and billing email first.', 'woassistcart-ai' ),
					array(
						'list_my_orders'     => array(
							__( 'Enable order list', 'woassistcart-ai' ),
							__( 'Lets signed-in shoppers ask about their recent orders.', 'woassistcart-ai' ),
						),
						'get_order'          => array(
							__( 'Enable order details', 'woassistcart-ai' ),
							__( 'Returns status, date, items, total, payment, shipping and tracking for an owned order.', 'woassistcart-ai' ),
						),
						'verify_guest_order' => array(
							__( 'Enable guest order verification', 'woassistcart-ai' ),
							__( 'Guests must prove order number and billing email before any order data is shown.', 'woassistcart-ai' ),
						),
					)
				);
				$this->render_buy_again_section();
				break;
			case 'quick_actions':
				$this->render_quick_actions_section();
				break;
			case 'chatbot':
				$this->render_chatbot_section();
				break;
			case 'language':
				$this->render_language_section();
				break;
			case 'appearance':
				$this->render_appearance_section();
				break;
			case 'privacy':
				$this->render_privacy_section();
				break;
			case 'logs':
				$this->render_logs_section();
				break;
			case 'test_chat':
				$this->render_test_chat_section();
				break;
			case 'site_health':
				$this->render_site_health_section();
				break;
			case 'developer':
				$this->render_developer_section();
				break;
			default:
				$this->render_general_section();
				break;
		}
	}

	/**
	 * Renders the AI Provider section.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_provider_section(): void {
		Ui::card_open(
			__( 'AI Provider', 'woassistcart-ai' ),
			__( 'Configure your AI provider and model settings.', 'woassistcart-ai' ),
			'provider'
		);

		if ( ! current_user_can( 'manage_options' ) ) {
			Ui::notice( 'warning', __( 'API keys can only be saved by an Administrator (manage_options). Shop Managers can configure other assistant settings from the remaining tabs.', 'woassistcart-ai' ) );
			Ui::card_close();

			return;
		}

		echo '<p class="description">' . esc_html__( 'API keys require Administrator access (manage_options). Shop Managers can still manage catalog, Quick Actions, appearance, and other non-secret settings.', 'woassistcart-ai' ) . '</p>';

		$values   = $this->settings->providers();
		$name     = Settings::OPTION_PROVIDERS;
		$catalog  = $this->provider_catalog();
		$primary  = (string) ( $values['primary'] ?? '' );
		$ids      = array_keys( $catalog );

		if ( '' === $primary && array() !== $ids ) {
			$primary = (string) $ids[0];
		}

		if ( array() === $catalog ) {
			Ui::notice( 'info', __( 'No AI providers are registered yet. Once adapters are present they appear here automatically.', 'woassistcart-ai' ) );
			Ui::card_close();

			return;
		}

		$current = isset( $catalog[ $primary ] ) ? $catalog[ $primary ] : $catalog[ $ids[0] ];
		$primary = isset( $catalog[ $primary ] ) ? $primary : $ids[0];

		echo '<form method="post" action="options.php" class="woassistcart-ai-form" data-woassistcart-ai-provider-form="1">';
		settings_fields( self::GROUP_PROVIDERS );
		Ui::field_keys(
			$name,
			array( 'primary', 'fallback', 'model', 'custom_model', 'temperature', 'max_output_tokens', 'timeout', 'allow_local_host', 'base_url' )
		);

		printf( '<input type="hidden" name="%s[primary]" id="woassistcart-ai-primary" value="%s" />', esc_attr( $name ), esc_attr( $primary ) );

		echo '<div class="woassistcart-ai-provider-box">';
		echo '<div class="woassistcart-ai-segmented" role="tablist" aria-label="' . esc_attr__( 'AI provider', 'woassistcart-ai' ) . '">';

		foreach ( $catalog as $id => $meta ) {
			printf(
				'<button type="button" class="woassistcart-ai-segmented-item%1$s" role="tab" aria-selected="%2$s" data-woassistcart-ai-provider="%3$s">%4$s</button>',
				$id === $primary ? ' is-active' : '',
				$id === $primary ? 'true' : 'false',
				esc_attr( $id ),
				esc_html( $meta['label'] )
			);
		}

		echo '</div></div>';

		Ui::notice(
			'info',
			__( 'API keys are encrypted before storage and never returned by REST routes. For production stores, a wp-config.php constant takes precedence over anything saved here.', 'woassistcart-ai' )
		);

		echo '<div class="woassistcart-ai-split">';
		echo '<div class="woassistcart-ai-split-card">';
		printf( '<h3 class="woassistcart-ai-subhead">%s</h3>', esc_html__( 'API Key', 'woassistcart-ai' ) );

		printf(
			'<p class="woassistcart-ai-help" data-woassistcart-ai-constant-note="1"%s>%s</p>',
			empty( $current['from_constant'] ) ? ' hidden' : '',
			esc_html(
				sprintf(
					/* translators: %s: PHP constant name. */
					__( 'Defined by the %s constant in wp-config.php, which takes precedence over anything stored here.', 'woassistcart-ai' ),
					$current['constant']
				)
			)
		);

		echo '<div data-woassistcart-ai-key-fields="1"' . ( ! empty( $current['from_constant'] ) ? ' hidden' : '' ) . '>';
		Ui::field_password(
			$name . '[api_key]',
			__( 'API Key', 'woassistcart-ai' ),
			(string) $current['masked'],
			__( 'Leave blank to keep the current key. Encrypted with AES-256-GCM and never exposed to JavaScript.', 'woassistcart-ai' )
		);
		echo '<div class="woassistcart-ai-btn-row">';
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-secondary" data-woassistcart-ai-test-key>%s</button>',
			esc_html__( 'Test API Key', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-remove-key>%s</button>',
			esc_html__( 'Remove API Key', 'woassistcart-ai' )
		);
		echo '</div>';
		echo '<div class="woassistcart-ai-inline-status" data-woassistcart-ai-key-status role="status" aria-live="polite"></div>';
		echo '</div>';

		echo '</div><div class="woassistcart-ai-split-card">';

		$model_choices = array();

		foreach ( $current['models'] as $model ) {
			$model_choices[ $model['id'] ] = $model['label'];
		}

		if ( array() === $model_choices ) {
			$model_choices[ (string) ( $values['model'] ?? '' ) ] = (string) ( $values['model'] ?? __( 'Default', 'woassistcart-ai' ) );
		}

		Ui::field_select(
			$name . '[model]',
			__( 'AI Model', 'woassistcart-ai' ),
			$model_choices,
			(string) ( $values['model'] ?? '' ),
			__( 'Available models depend on the selected provider. The agent loop stays vendor-neutral.', 'woassistcart-ai' ),
			array( 'data-woassistcart-ai-model' => '1' )
		);
		Ui::field_text(
			$name . '[custom_model]',
			__( 'Custom model ID', 'woassistcart-ai' ),
			(string) ( $values['custom_model'] ?? '' ),
			__( 'Optional. Use this for an OpenRouter slug or an OpenAI-compatible model that is not in the list.', 'woassistcart-ai' )
		);
		echo '</div></div>';

		echo '<div class="woassistcart-ai-card-grid">';
		echo '<div class="woassistcart-ai-mini-card">';
		printf( '<h3 class="woassistcart-ai-subhead">%s</h3>', esc_html__( 'AI Configuration', 'woassistcart-ai' ) );
		Ui::field_number(
			$name . '[temperature]',
			__( 'Temperature', 'woassistcart-ai' ),
			(float) ( $values['temperature'] ?? 0.2 ),
			0,
			2,
			__( 'Lower values keep answers closer to catalog facts.', 'woassistcart-ai' ),
			'0.1'
		);
		echo '</div><div class="woassistcart-ai-mini-card">';
		printf( '<h3 class="woassistcart-ai-subhead">%s</h3>', esc_html__( 'Response Configuration', 'woassistcart-ai' ) );
		Ui::field_number(
			$name . '[max_output_tokens]',
			__( 'Max Output Tokens', 'woassistcart-ai' ),
			(int) ( $values['max_output_tokens'] ?? 1024 ),
			64,
			32000
		);
		echo '</div></div>';

		$choices = array( '' => __( '— None —', 'woassistcart-ai' ) );

		foreach ( $catalog as $id => $meta ) {
			$choices[ $id ] = $meta['label'];
		}

		Ui::accordion_open( __( 'Advanced Settings', 'woassistcart-ai' ), 'woassistcart-ai-provider-advanced' );
		Ui::field_select(
			$name . '[fallback]',
			__( 'Fallback provider', 'woassistcart-ai' ),
			$choices,
			(string) ( $values['fallback'] ?? '' ),
			__( 'Used only for transport failures such as a timeout or a 5xx.', 'woassistcart-ai' )
		);
		Ui::field_number(
			$name . '[timeout]',
			__( 'Request timeout (seconds)', 'woassistcart-ai' ),
			(int) ( $values['timeout'] ?? 30 ),
			5,
			120
		);
		Ui::field_text(
			$name . '[base_url]',
			__( 'Custom base URL', 'woassistcart-ai' ),
			(string) ( $values['base_url'] ?? '' ),
			__( 'Required for OpenAI-compatible endpoints. Other providers use their own host unless this URL matches that vendor or a local server.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[allow_local_host]',
			__( 'Allow a local, self-hosted provider', 'woassistcart-ai' ),
			! empty( $values['allow_local_host'] ),
			__( 'Narrowly permits one host and port for a self-hosted model on this machine.', 'woassistcart-ai' )
		);
		Ui::accordion_close();

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the general section.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_general_section(): void {
		$values = $this->settings->all();
		$name   = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'General', 'woassistcart-ai' ),
			__( 'Turn the assistant on and choose how the storefront talks to it.', 'woassistcart-ai' ),
			'general'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'enabled', 'transport', 'daily_token_budget', 'competitor_blocklist' ) );

		echo '<div class="woassistcart-ai-mini-card">';
		printf( '<h3 class="woassistcart-ai-subhead">%s</h3>', esc_html__( 'Agent Configuration', 'woassistcart-ai' ) );
		Ui::field_toggle(
			$name . '[enabled]',
			__( 'Enable AI Agent', 'woassistcart-ai' ),
			! empty( $values['enabled'] ),
			__( 'When off, REST routes refuse traffic and the widget does not render.', 'woassistcart-ai' )
		);
		echo '</div>';

		Ui::field_select(
			$name . '[transport]',
			__( 'Transport', 'woassistcart-ai' ),
			array(
				'post' => __( 'Blocking request (most compatible)', 'woassistcart-ai' ),
				'sse'  => __( 'Streaming, with automatic fallback', 'woassistcart-ai' ),
			),
			(string) ( $values['transport'] ?? 'post' ),
			__( 'Streaming needs a host that does not buffer responses.', 'woassistcart-ai' )
		);

		Ui::field_number(
			$name . '[daily_token_budget]',
			__( 'Daily token budget', 'woassistcart-ai' ),
			(int) ( $values['daily_token_budget'] ?? 200000 ),
			0,
			100000000,
			__( 'Safety cap for your own API key. When it is spent, the assistant falls back to catalog search. Zero means no cap.', 'woassistcart-ai' )
		);

		$blocklist = new \WoassistcartAi\Agent\Guardrail\Competitor_Blocklist( $this->settings );
		Ui::field_textarea(
			$name . '[competitor_blocklist]',
			__( 'Competitor blocklist', 'woassistcart-ai' ),
			$blocklist->to_text(),
			__( 'One competitor per line: Name | alternate spellings | domain. The assistant will not mention, recommend, or compare these brands. Up to 100 competitors.', 'woassistcart-ai' ),
			8
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Product search strategy and tool toggles.
	 *
	 * @since 0.10.0
	 *
	 * @return void
	 */
	private function render_search_section(): void {
		$name = Settings::OPTION_MAIN;
		$keys = array(
			'search_max_results',
			'search_include_out_of_stock',
			'search_fallback_enabled',
			'search_typo_enabled',
			'search_synonyms_enabled',
			'search_synonyms',
			'search_gtin_enabled',
			'search_semantic_enabled',
			'dynamic_search_examples',
			'nl_search_enabled',
			'nl_search_icon',
			'nl_search_heading',
			'nl_search_description',
			'nl_search_examples',
			'nl_search_per_page',
			'nl_search_explain',
		);

		Ui::card_open(
			__( 'Product Search', 'woassistcart-ai' ),
			__( 'The assistant searches your WooCommerce catalog. Prices, stock and product names always come from WooCommerce.', 'woassistcart-ai' ),
			'search'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, $keys );

		Ui::field_number(
			$name . '[search_max_results]',
			__( 'Maximum results', 'woassistcart-ai' ),
			$this->settings->get_int( 'search_max_results', 8 ),
			1,
			24,
			__( 'Number of product cards returned after ranking.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_include_out_of_stock]',
			__( 'Include out-of-stock products', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_include_out_of_stock', false ),
			__( 'When off, in-stock products are preferred and out-of-stock rows are excluded unless the shopper asks for them.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_fallback_enabled]',
			__( 'Fallback to WooCommerce search', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_fallback_enabled', true ),
			__( 'When exact filters match nothing, show similar catalog products instead of an empty list.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_typo_enabled]',
			__( 'Correct typos from catalog words', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_typo_enabled', true ),
			__( 'A misspelling such as “Ploo” can match a live product name such as Polo. Corrections use this store’s product, category, and tag words only.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_synonyms_enabled]',
			__( 'Match shopping synonyms', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_synonyms_enabled', true ),
			__( 'Words such as sweatshirt can match hoodie when that term exists in the catalog.', 'woassistcart-ai' )
		);

		$stored_synonyms = $this->settings->get( 'search_synonyms', array() );
		Ui::field_textarea(
			$name . '[search_synonyms]',
			__( 'Custom synonyms', 'woassistcart-ai' ),
			is_array( $stored_synonyms ) ? implode( "\n", $stored_synonyms ) : '',
			__( 'One group per line, for example: sofa, couch. A synonym is used only when the mapped word exists in this catalog. Up to 40 lines.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_gtin_enabled]',
			__( 'Look up GTIN, UPC, EAN, and ISBN', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_gtin_enabled', true ),
			__( 'Shoppers can paste a barcode. WooCommerce GTIN / UPC / EAN / ISBN is the source of truth. SKU lookup still works.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[search_semantic_enabled]',
			__( 'Match need and use-case searches', 'woassistcart-ai' ),
			$this->settings->get_bool( 'search_semantic_enabled', true ),
			__( 'Phrases such as “something to wear” or “a snack” can match live catalog categories and product words. Results still come from WooCommerce.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[dynamic_search_examples]',
			__( 'Dynamic Search Examples', 'woassistcart-ai' ),
			$this->settings->get_bool( 'dynamic_search_examples', true ),
			__( 'Show store-specific product search examples when the AI assistant is unavailable.', 'woassistcart-ai' )
		);

		echo '<h3 class="woassistcart-ai-color-panel-title">' . esc_html__( 'AI Product Search', 'woassistcart-ai' ) . '</h3>';
		echo '<p class="woassistcart-ai-help">' . esc_html__( 'Opens from the search icon beside the cart. Queries use the same WooCommerce catalog search as chat, including price, color, size and attributes. This does not call the AI provider.', 'woassistcart-ai' ) . '</p>';

		Ui::field_toggle(
			$name . '[nl_search_enabled]',
			__( 'Enable natural language search', 'woassistcart-ai' ),
			$this->settings->get_bool( 'nl_search_enabled', true ),
			__( 'Shoppers can describe a product in their own words.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[nl_search_icon]',
			__( 'Show search icon', 'woassistcart-ai' ),
			$this->settings->get_bool( 'nl_search_icon', true ),
			__( 'Places the search button immediately left of the cart icon.', 'woassistcart-ai' )
		);

		Ui::field_text(
			$name . '[nl_search_heading]',
			__( 'Search heading', 'woassistcart-ai' ),
			$this->settings->get_string( 'nl_search_heading', '' ),
			__( 'Leave blank to use “Search the way you shop”.', 'woassistcart-ai' )
		);

		Ui::field_textarea(
			$name . '[nl_search_description]',
			__( 'Search description', 'woassistcart-ai' ),
			$this->settings->get_string( 'nl_search_description', '' ),
			__( 'Leave blank for the built-in description.', 'woassistcart-ai' )
		);

		$stored_examples = $this->settings->get( 'nl_search_examples', array() );
		Ui::field_textarea(
			$name . '[nl_search_examples]',
			__( 'Example search queries', 'woassistcart-ai' ),
			is_array( $stored_examples ) ? implode( "\n", $stored_examples ) : '',
			__( 'One example per line. Leave blank to use this store’s product and category names. Up to 8.', 'woassistcart-ai' )
		);

		Ui::field_number(
			$name . '[nl_search_per_page]',
			__( 'Results per search', 'woassistcart-ai' ),
			$this->settings->get_int( 'nl_search_per_page', 8 ),
			1,
			12,
			__( 'How many products the search panel shows.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[nl_search_explain]',
			__( 'Show why a product matched', 'woassistcart-ai' ),
			$this->settings->get_bool( 'nl_search_explain', true ),
			__( 'Adds a short note on each card when the catalog search includes one.', 'woassistcart-ai' )
		);

		if ( ! $this->has_usable_provider() ) {
			echo '<p class="description">';
			echo esc_html__( 'No AI API is configured. Shoppers still get WooCommerce catalog results. Product Q&A that needs a model stays unavailable.', 'woassistcart-ai' );
			echo '</p>';
		}

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		$this->render_tools_section(
			'search',
			__( 'Search tools', 'woassistcart-ai' ),
			__( 'Let the assistant browse your WooCommerce catalog with structured filters.', 'woassistcart-ai' ),
			array(
				'search_products' => array(
					__( 'Enable product search', 'woassistcart-ai' ),
					__( 'Allows the assistant to look up products by query, SKU, category, attributes and price.', 'woassistcart-ai' ),
				),
				'list_categories' => array(
					__( 'Enable category listing', 'woassistcart-ai' ),
					__( 'Lets the assistant list store categories when a shopper asks what you sell.', 'woassistcart-ai' ),
				),
			)
		);
	}

	/**
	 * Upsell and cross-sell settings plus tool toggles.
	 *
	 * @since 0.14.0
	 *
	 * @return void
	 */
	private function render_recommendations_section(): void {
		$name = Settings::OPTION_MAIN;
		$keys = array(
			'rec_enabled',
			'rec_max_results',
			'rec_product_page',
			'rec_cart',
			'rec_chat',
			'rec_pairings',
		);

		Ui::card_open(
			__( 'Recommendations', 'woassistcart-ai' ),
			__( 'Suggest related, upsell and cross-sell products from WooCommerce. The assistant does not invent products.', 'woassistcart-ai' ),
			'recommendations'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, $keys );

		Ui::field_toggle(
			$name . '[rec_enabled]',
			__( 'Enable recommendations', 'woassistcart-ai' ),
			$this->settings->get_bool( 'rec_enabled', true ),
			__( 'When off, the assistant will not suggest upgrades or accessories. Product search is unchanged.', 'woassistcart-ai' )
		);

		Ui::field_number(
			$name . '[rec_max_results]',
			__( 'Maximum recommendations', 'woassistcart-ai' ),
			$this->settings->get_int( 'rec_max_results', 3 ),
			1,
			4,
			__( 'Cards shown in each recommendation block.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[rec_product_page]',
			__( 'Enable product-page recommendations', 'woassistcart-ai' ),
			$this->settings->get_bool( 'rec_product_page', true ),
			__( 'Load suggestions when the shopper opens the assistant on a product page. Not on every page load.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[rec_cart]',
			__( 'Enable cart recommendations', 'woassistcart-ai' ),
			$this->settings->get_bool( 'rec_cart', true ),
			__( 'Suggest complementary products from the current cart inside the chatbot mini-cart. WooCommerce linked products are used first; otherwise live catalog matches.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[rec_chat]',
			__( 'Enable chat recommendations', 'woassistcart-ai' ),
			$this->settings->get_bool( 'rec_chat', true ),
			__( 'Answer “what else should I get?” and “is there a better version?” from the catalog.', 'woassistcart-ai' )
		);

		$pairings = new \WoassistcartAi\Recommendation\Recommendation_Pairings( $this->settings );
		Ui::field_textarea(
			$name . '[rec_pairings]',
			__( 'Product pairings', 'woassistcart-ai' ),
			$pairings->textarea(),
			__( 'One pairing per line, such as Polo: Beanie, Cap. WooCommerce linked products are used first. Leave blank to use complementary catalog categories.', 'woassistcart-ai' ),
			6
		);

		if ( ! $this->has_usable_provider() ) {
			echo '<p class="description">';
			echo esc_html__( 'No AI API is configured. Shoppers still get catalog recommendations from WooCommerce relationships and search.', 'woassistcart-ai' );
			echo '</p>';
		}

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		$this->render_tools_section(
			'recommendations',
			__( 'Recommendation tools', 'woassistcart-ai' ),
			__( 'Rank and compare catalog products without inventing prices or stock.', 'woassistcart-ai' ),
			array(
				'recommend_products' => array(
					__( 'Enable recommendations', 'woassistcart-ai' ),
					__( 'Ranks matching products from your catalog for a shopper request.', 'woassistcart-ai' ),
				),
				'compare_products'   => array(
					__( 'Enable product comparison', 'woassistcart-ai' ),
					__( 'Compares two catalog products the shopper is considering.', 'woassistcart-ai' ),
				),
			)
		);
	}

	/**
	 * Renders a tool-toggle section.
	 *
	 * @since 0.6.1
	 *
	 * @param string                                  $icon    Icon name.
	 * @param string                                  $title   Title.
	 * @param string                                  $intro   Description.
	 * @param array<string,array{0:string,1:string}> $tools   Tool id => [label, help].
	 * @return void
	 */
	private function render_tools_section( string $icon, string $title, string $intro, array $tools ): void {
		Ui::card_open( $title, $intro, $icon );

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_TOOLS );
		Ui::field_keys( Settings::OPTION_TOOLS, array_keys( $tools ) );

		foreach ( $tools as $tool => $copy ) {
			echo '<div class="woassistcart-ai-mini-card">';
			Ui::field_toggle(
				Settings::OPTION_TOOLS . '[' . $tool . '][enabled]',
				$copy[0],
				$this->settings->is_tool_enabled( $tool ),
				$copy[1]
			);
			echo '</div>';
		}

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Policy and FAQ pages the assistant may quote.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	private function render_knowledge_section(): void {
		$name  = Settings::OPTION_MAIN;
		$pages = ( new \WoassistcartAi\Knowledge\Store_Knowledge( $this->settings, new \WoassistcartAi\Support\Content_Sanitizer() ) )->selectable_pages();

		Ui::card_open(
			__( 'Store Knowledge', 'woassistcart-ai' ),
			__( 'Choose the published pages the assistant may use for shipping, returns, warranty, payment, privacy and FAQ questions. It will not read any other page.', 'woassistcart-ai' ),
			'qa'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'policy_enabled', 'policy_page_ids', 'faq_page_ids', 'knowledge_base_enabled', 'knowledge_page_ids', 'knowledge_notes' ) );

		Ui::field_toggle(
			$name . '[policy_enabled]',
			__( 'Answer store policy questions', 'woassistcart-ai' ),
			$this->settings->get_bool( 'policy_enabled', true ),
			__( 'When off, shipping and return questions are not answered from store pages.', 'woassistcart-ai' )
		);

		$this->render_page_checkboxes(
			$name . '[policy_page_ids][]',
			__( 'Policy pages', 'woassistcart-ai' ),
			__( 'Shipping, returns, refunds, warranty, payment and privacy pages.', 'woassistcart-ai' ),
			$pages,
			$this->settings->get( 'policy_page_ids', array() )
		);

		$this->render_page_checkboxes(
			$name . '[faq_page_ids][]',
			__( 'FAQ and guide pages', 'woassistcart-ai' ),
			__( 'General store questions that are not product specifications.', 'woassistcart-ai' ),
			$pages,
			$this->settings->get( 'faq_page_ids', array() )
		);

		Ui::field_toggle(
			$name . '[knowledge_base_enabled]',
			__( 'Answer from the knowledge base', 'woassistcart-ai' ),
			$this->settings->get_bool( 'knowledge_base_enabled', true ),
			__( 'Size charts, care notes, manuals and compatibility answers come only from the pages and notes below.', 'woassistcart-ai' )
		);

		$this->render_page_checkboxes(
			$name . '[knowledge_page_ids][]',
			__( 'Knowledge base pages', 'woassistcart-ai' ),
			__( 'Manuals, size charts, care guides and compatibility pages. Policy pages stay in the lists above.', 'woassistcart-ai' ),
			$pages,
			$this->settings->get( 'knowledge_page_ids', array() )
		);

		$knowledge = new \WoassistcartAi\Knowledge\Knowledge_Base( $this->settings, new \WoassistcartAi\Support\Content_Sanitizer() );
		Ui::field_textarea(
			$name . '[knowledge_notes]',
			__( 'Knowledge base notes', 'woassistcart-ai' ),
			$knowledge->notes_to_text(),
			__( 'One note per block. First line is the title, the rest is the answer. Separate notes with a blank line. Up to 20 notes.', 'woassistcart-ai' ),
			10
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		$this->render_tools_section(
			'qa',
			__( 'Store knowledge tool', 'woassistcart-ai' ),
			__( 'Lets the assistant quote only the pages and notes selected above.', 'woassistcart-ai' ),
			array(
				'answer_from_store_pages' => array(
					__( 'Enable store page answers', 'woassistcart-ai' ),
					__( 'Answers policy and FAQ questions from the approved pages. Never invents a policy.', 'woassistcart-ai' ),
				),
				'answer_from_knowledge_base' => array(
					__( 'Enable knowledge base answers', 'woassistcart-ai' ),
					__( 'Answers size-chart, care, manual and compatibility questions from approved pages and notes. Never invents a specification.', 'woassistcart-ai' ),
				),
			)
		);
	}

	/**
	 * Checkbox list of published pages.
	 *
	 * @since 1.0.8
	 *
	 * @param string                             $name     Field name.
	 * @param string                             $label    Label.
	 * @param string                             $help     Help text.
	 * @param array<int,array{id:int,title:string}> $pages Pages.
	 * @param mixed                              $selected Selected IDs.
	 * @return void
	 */
	private function render_page_checkboxes( string $name, string $label, string $help, array $pages, $selected ): void {
		$selected = is_array( $selected ) ? array_map( 'absint', $selected ) : array();

		echo '<div class="woassistcart-ai-field">';
		printf( '<span class="woassistcart-ai-label">%s</span>', esc_html( $label ) );
		printf( '<p class="description">%s</p>', esc_html( $help ) );

		if ( array() === $pages ) {
			echo '<p>' . esc_html__( 'No published pages were found.', 'woassistcart-ai' ) . '</p></div>';

			return;
		}

		echo '<div class="woassistcart-ai-page-list">';

		foreach ( $pages as $page ) {
			printf(
				'<label class="woassistcart-ai-page-item"><input type="checkbox" name="%1$s" value="%2$d"%3$s /> <span>%4$s</span></label>',
				esc_attr( $name ),
				(int) $page['id'],
				checked( in_array( (int) $page['id'], $selected, true ), true, false ),
				esc_html( $page['title'] )
			);
		}

		echo '</div></div>';
	}

	/**
	 * Keeps published page IDs only.
	 *
	 * @since 1.0.8
	 *
	 * @param mixed $value Raw IDs.
	 * @return int[]
	 */
	private function sanitize_page_ids( $value ): array {
		return ( new \WoassistcartAi\Knowledge\Store_Knowledge( $this->settings, new \WoassistcartAi\Support\Content_Sanitizer() ) )->sanitize_ids( $value );
	}

	/**
	 * Human handoff settings.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	private function render_handoff_section(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();

		Ui::card_open(
			__( 'Talk to a Person', 'woassistcart-ai' ),
			__( 'When a shopper asks for a human, collect a name, email and question, then email the store team with recent chat history.', 'woassistcart-ai' ),
			'qa'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'handoff_enabled', 'handoff_email', 'live_chat_enabled', 'order_requests_enabled' ) );

		Ui::field_toggle(
			$name . '[handoff_enabled]',
			__( 'Allow shoppers to request a person', 'woassistcart-ai' ),
			$this->settings->get_bool( 'handoff_enabled', true ),
			__( 'Shows a form in the chat. The store team receives the request by email.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[live_chat_enabled]',
			__( 'Live chat in the assistant', 'woassistcart-ai' ),
			$this->settings->get_bool( 'live_chat_enabled', true ),
			__( 'Shoppers can wait in the chat. Reply from WoAssistCart AI → Conversations.', 'woassistcart-ai' )
		);

		Ui::field_text(
			$name . '[handoff_email]',
			__( 'Handoff email', 'woassistcart-ai' ),
			(string) ( $values['handoff_email'] ?? '' ),
			__( 'Leave blank to use the WordPress admin email.', 'woassistcart-ai' ),
			'email'
		);

		Ui::field_toggle(
			$name . '[order_requests_enabled]',
			__( 'Cancel and refund requests', 'woassistcart-ai' ),
			$this->settings->get_bool( 'order_requests_enabled', true ),
			__( 'Shoppers can ask to cancel or refund an order. The assistant checks WooCommerce ownership, then sends the request to the store team. It never cancels or refunds the order.', 'woassistcart-ai' )
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		$this->render_order_requests_list();
	}

	/**
	 * Store hours and the closed-store chat notice.
	 *
	 * @since 1.0.39
	 *
	 * @return void
	 */
	private function render_offline_hours_section(): void {
		$name    = Settings::OPTION_MAIN;
		$hours   = \WoassistcartAi\Store\Store_Hours::sanitize_hours( $this->settings->get( 'offline_hours', \WoassistcartAi\Store\Store_Hours::default_hours() ) );
		$store   = new \WoassistcartAi\Store\Store_Hours( $this->settings );
		$tz      = wp_timezone_string();
		global $wp_locale;

		Ui::card_open(
			__( 'Store Hours', 'woassistcart-ai' ),
			__( 'When the store is closed, the assistant shows these hours in chat. Shoppers can still search products.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'offline_hours_enabled', 'offline_message', 'offline_hours' ) );

		Ui::field_toggle(
			$name . '[offline_hours_enabled]',
			__( 'Show store hours when closed', 'woassistcart-ai' ),
			$this->settings->get_bool( 'offline_hours_enabled', false ),
			sprintf(
				/* translators: %s: WordPress timezone string. */
				__( 'Uses the WordPress timezone: %s.', 'woassistcart-ai' ),
				$tz
			)
		);

		Ui::field_textarea(
			$name . '[offline_message]',
			__( 'Offline message', 'woassistcart-ai' ),
			$this->settings->get_string( 'offline_message', '' ),
			__( 'Leave blank to use the default closed-store notice.', 'woassistcart-ai' ),
			3
		);

		echo '<div class="woassistcart-ai-field">';
		echo '<p class="woassistcart-ai-label">' . esc_html__( 'Weekly hours', 'woassistcart-ai' ) . '</p>';
		echo '<table class="widefat striped woassistcart-ai-hours-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Day', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Open', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Opens', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Closes', 'woassistcart-ai' ) . '</th>';
		echo '</tr></thead><tbody>';

		for ( $day = 0; $day <= 6; $day++ ) {
			$label = $wp_locale instanceof \WP_Locale ? $wp_locale->get_weekday( $day ) : (string) $day;
			$row   = $hours[ $day ];
			$base  = $name . '[offline_hours][' . $day . ']';

			echo '<tr>';
			echo '<td>' . esc_html( $label ) . '</td>';
			echo '<td><label><input type="checkbox" name="' . esc_attr( $base . '[open]' ) . '" value="1"' . checked( ! empty( $row['open'] ), true, false ) . ' /> ' . esc_html__( 'Open', 'woassistcart-ai' ) . '</label></td>';
			echo '<td><input class="woassistcart-ai-input" type="time" name="' . esc_attr( $base . '[start]' ) . '" value="' . esc_attr( (string) $row['start'] ) . '" /></td>';
			echo '<td><input class="woassistcart-ai-input" type="time" name="' . esc_attr( $base . '[end]' ) . '" value="' . esc_attr( (string) $row['end'] ) . '" /></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'If closing time is earlier than opening time, the store stays open past midnight.', 'woassistcart-ai' ) . '</p>';
		echo '</div>';

		if ( $store->enabled() ) {
			echo '<p class="description">';
			echo esc_html(
				$store->is_open()
					? __( 'The store is open right now.', 'woassistcart-ai' )
					: __( 'The store is closed right now. The chat will show these hours.', 'woassistcart-ai' )
			);
			echo '</p>';
		}

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Recent cancel and refund requests waiting for a person.
	 *
	 * @since 1.0.25
	 *
	 * @return void
	 */
	private function render_order_requests_list(): void {
		$rows = $this->order_requests ? $this->order_requests->recent() : array();

		Ui::card_open(
			__( 'Recent cancel and refund requests', 'woassistcart-ai' ),
			__( 'These requests were verified against WooCommerce. Review the order yourself. The assistant did not change it.', 'woassistcart-ai' ),
			'orders'
		);

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No cancel or refund requests yet.', 'woassistcart-ai' ) . '</p>';
			Ui::card_close();
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'When', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Request', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Order', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Shopper', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Reason', 'woassistcart-ai' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( array_slice( $rows, 0, 20 ) as $row ) {
			$created = isset( $row['created'] ) ? (int) $row['created'] : 0;
			$type    = 'refund' === ( $row['type'] ?? '' ) ? __( 'Refund', 'woassistcart-ai' ) : __( 'Cancel', 'woassistcart-ai' );
			$order   = isset( $row['order_number'] ) ? (string) $row['order_number'] : '';
			$status  = isset( $row['status_label'] ) ? (string) $row['status_label'] : (string) ( $row['status'] ?? '' );
			$name    = isset( $row['name'] ) ? (string) $row['name'] : '';
			$email   = isset( $row['email'] ) ? (string) $row['email'] : '';
			$reason  = isset( $row['reason'] ) ? (string) $row['reason'] : '';

			echo '<tr>';
			echo '<td>' . esc_html( $created > 0 ? wp_date( 'Y-m-d H:i', $created ) : '' ) . '</td>';
			echo '<td>' . esc_html( $type ) . '</td>';
			echo '<td>' . esc_html( '#' . $order . ( '' !== $status ? ' · ' . $status : '' ) ) . '</td>';
			echo '<td>' . esc_html( trim( $name . ' ' . $email ) ) . '</td>';
			echo '<td>' . esc_html( $reason ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		Ui::card_close();
	}

	/**
	 * Renders WhatsApp and Telegram channel settings.
	 *
	 * @since 1.0.20
	 *
	 * @return void
	 */
	private function render_channels_section(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag after a redirect.
		$notice = isset( $_GET['channel_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['channel_notice'] ) ) : '';

		if ( 'telegram_webhook' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Telegram webhook registered.', 'woassistcart-ai' ) . '</p></div>';
		} elseif ( 'telegram_webhook_failed' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Telegram webhook could not be registered. Check the bot token and that this site is reachable over HTTPS.', 'woassistcart-ai' ) . '</p></div>';
		}

		Ui::card_open(
			__( 'WhatsApp & Telegram', 'woassistcart-ai' ),
			__( 'Let shoppers continue on WhatsApp or Telegram. Click-to-chat needs a phone number or bot username. Inbound bots reuse the same assistant answers as the widget.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys(
			$name,
			array(
				'whatsapp_enabled',
				'whatsapp_number',
				'whatsapp_prefill',
				'whatsapp_api_enabled',
				'whatsapp_phone_id',
				'whatsapp_verify_token',
				'telegram_enabled',
				'telegram_username',
				'telegram_prefill',
				'telegram_bot_enabled',
				'telegram_webhook_secret',
			)
		);

		Ui::field_toggle(
			$name . '[whatsapp_enabled]',
			__( 'Show WhatsApp in the assistant', 'woassistcart-ai' ),
			$this->settings->get_bool( 'whatsapp_enabled', false ),
			__( 'Adds a Continue on WhatsApp link in the chat menu.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[whatsapp_number]',
			__( 'WhatsApp number', 'woassistcart-ai' ),
			(string) ( $values['whatsapp_number'] ?? '' ),
			__( 'Country code and number, digits only. Example: 15551234567.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[whatsapp_prefill]',
			__( 'WhatsApp first message', 'woassistcart-ai' ),
			(string) ( $values['whatsapp_prefill'] ?? '' ),
			__( 'Leave blank to use a short default greeting.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[whatsapp_api_enabled]',
			__( 'Answer WhatsApp messages with the assistant', 'woassistcart-ai' ),
			$this->settings->get_bool( 'whatsapp_api_enabled', false ),
			__( 'Needs a WhatsApp Cloud API token and a public HTTPS webhook.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[whatsapp_phone_id]',
			__( 'WhatsApp phone number ID', 'woassistcart-ai' ),
			(string) ( $values['whatsapp_phone_id'] ?? '' )
		);
		Ui::field_text(
			$name . '[whatsapp_verify_token]',
			__( 'WhatsApp verify token', 'woassistcart-ai' ),
			(string) ( $values['whatsapp_verify_token'] ?? '' ),
			__( 'Paste this token in the Meta webhook setup. Leave blank to keep or generate one.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[whatsapp_api_token]',
			__( 'WhatsApp Cloud API token', 'woassistcart-ai' ),
			'',
			$this->credentials->has( Channel_Gateway::WHATSAPP_TOKEN )
				? __( 'A token is saved. Leave blank to keep it.', 'woassistcart-ai' )
				: __( 'Stored encrypted. Never shown again.', 'woassistcart-ai' ),
			'password'
		);
		Ui::field_text(
			$name . '[whatsapp_app_secret]',
			__( 'WhatsApp app secret', 'woassistcart-ai' ),
			'',
			__( 'Optional. When saved, inbound webhooks must include a valid signature.', 'woassistcart-ai' ),
			'password'
		);

		Ui::field_toggle(
			$name . '[telegram_enabled]',
			__( 'Show Telegram in the assistant', 'woassistcart-ai' ),
			$this->settings->get_bool( 'telegram_enabled', false ),
			__( 'Adds a Continue on Telegram link in the chat menu.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[telegram_username]',
			__( 'Telegram bot username', 'woassistcart-ai' ),
			(string) ( $values['telegram_username'] ?? '' ),
			__( 'Without the @. Example: mystorebot.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[telegram_prefill]',
			__( 'Telegram first message', 'woassistcart-ai' ),
			(string) ( $values['telegram_prefill'] ?? '' ),
			__( 'Leave blank to use a short default greeting.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[telegram_bot_enabled]',
			__( 'Answer Telegram messages with the assistant', 'woassistcart-ai' ),
			$this->settings->get_bool( 'telegram_bot_enabled', false ),
			__( 'Needs a bot token and a public HTTPS webhook.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[telegram_webhook_secret]',
			__( 'Telegram webhook secret', 'woassistcart-ai' ),
			(string) ( $values['telegram_webhook_secret'] ?? '' ),
			__( 'Leave blank to keep or generate one.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[telegram_bot_token]',
			__( 'Telegram bot token', 'woassistcart-ai' ),
			'',
			$this->credentials->has( Channel_Gateway::TELEGRAM_TOKEN )
				? __( 'A token is saved. Leave blank to keep it.', 'woassistcart-ai' )
				: __( 'Stored encrypted. Never shown again.', 'woassistcart-ai' ),
			'password'
		);

		echo '<p><strong>' . esc_html__( 'WhatsApp webhook URL', 'woassistcart-ai' ) . '</strong><br /><code>' . esc_html( rest_url( 'woassistcart-ai/v1/channels/whatsapp' ) ) . '</code></p>';
		echo '<p><strong>' . esc_html__( 'Telegram webhook URL', 'woassistcart-ai' ) . '</strong><br /><code>' . esc_html( rest_url( 'woassistcart-ai/v1/channels/telegram' ) ) . '</code></p>';

		Ui::save_button();
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="woassistcart-ai-form">';
		echo '<input type="hidden" name="action" value="woassistcart_ai_telegram_webhook" />';
		wp_nonce_field( 'woassistcart_ai_telegram_webhook' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Register Telegram webhook', 'woassistcart-ai' ) . '</button></p>';
		echo '</form>';

		Ui::card_close();
	}

	/**
	 * Renders the in-chat checkout toggle.
	 *
	 * @since 1.0.22
	 *
	 * @return void
	 */
	private function render_in_chat_checkout_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'In-chat Checkout', 'woassistcart-ai' ),
			__( 'Let shoppers place an order inside the assistant. Prices, shipping, taxes and payment methods come from WooCommerce. Card numbers are never collected in chat; those gateways continue on the payment page.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'in_chat_checkout_enabled' ) );
		Ui::field_toggle(
			$name . '[in_chat_checkout_enabled]',
			__( 'Enable in-chat checkout', 'woassistcart-ai' ),
			$this->settings->get_bool( 'in_chat_checkout_enabled', false ),
			__( 'The Proceed to Checkout button opens a checkout form in the assistant. Offline methods such as cash on delivery can finish in chat.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the free-shipping remaining-amount toggle.
	 *
	 * @since 1.0.26
	 *
	 * @return void
	 */
	private function render_free_shipping_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Free Shipping Remaining', 'woassistcart-ai' ),
			__( 'Show how much more the cart needs to reach a WooCommerce free-shipping minimum. The amount comes from the store shipping zones, not from the assistant.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'free_shipping_meter_enabled' ) );
		Ui::field_toggle(
			$name . '[free_shipping_meter_enabled]',
			__( 'Show free shipping remaining', 'woassistcart-ai' ),
			$this->settings->get_bool( 'free_shipping_meter_enabled', false ),
			__( 'The cart view and “how much left for free shipping” use the live WooCommerce free-shipping method.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the remaining-budget toggle.
	 *
	 * @since 1.0.44
	 *
	 * @return void
	 */
	private function render_budget_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Budget Remaining', 'woassistcart-ai' ),
			__( 'When a shopper names a budget, show how much of that budget is left after the live WooCommerce cart total.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'budget_meter_enabled' ) );
		Ui::field_toggle(
			$name . '[budget_meter_enabled]',
			__( 'Show budget remaining', 'woassistcart-ai' ),
			$this->settings->get_bool( 'budget_meter_enabled', false ),
			__( 'The cart view and “how much budget is left” use the shopper’s stated budget and the live cart total.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the recently viewed toggle.
	 *
	 * @since 1.0.28
	 *
	 * @return void
	 */
	private function render_recently_viewed_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Recently Viewed', 'woassistcart-ai' ),
			__( 'When the chat opens, show products the shopper viewed in this session. Prices and stock come from WooCommerce.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'recently_viewed_enabled' ) );
		Ui::field_toggle(
			$name . '[recently_viewed_enabled]',
			__( 'Show recently viewed products', 'woassistcart-ai' ),
			$this->settings->get_bool( 'recently_viewed_enabled', false ),
			__( 'Shoppers can also ask “recently viewed”. The list stays with the WooCommerce session.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the low stock badge toggle.
	 *
	 * @since 1.0.29
	 *
	 * @return void
	 */
	private function render_low_stock_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Low Stock Badge', 'woassistcart-ai' ),
			__( 'Show “Only 2 left” on assistant product cards when WooCommerce stock is at or below the store low-stock amount.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'low_stock_badge_enabled' ) );
		Ui::field_toggle(
			$name . '[low_stock_badge_enabled]',
			__( 'Show low stock badges', 'woassistcart-ai' ),
			$this->settings->get_bool( 'low_stock_badge_enabled', false ),
			__( 'The quantity comes from WooCommerce. Products that do not manage stock keep the regular in-stock badge.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the product card rating toggle.
	 *
	 * @since 1.0.30
	 *
	 * @return void
	 */
	private function render_card_ratings_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Card Ratings', 'woassistcart-ai' ),
			__( 'Show the WooCommerce average rating and review count on assistant product cards.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'card_ratings_enabled' ) );
		Ui::field_toggle(
			$name . '[card_ratings_enabled]',
			__( 'Show ratings on product cards', 'woassistcart-ai' ),
			$this->settings->get_bool( 'card_ratings_enabled', false ),
			__( 'The rating and review count come from WooCommerce. Products with no reviews stay unchanged.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the gift finder toggle.
	 *
	 * @since 1.0.32
	 *
	 * @return void
	 */
	private function render_gift_finder_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Gift Finder', 'woassistcart-ai' ),
			__( 'Ask who the gift is for, the budget, and the occasion, then show live WooCommerce products. This does not use sales playbooks.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'gift_finder_enabled' ) );
		Ui::field_toggle(
			$name . '[gift_finder_enabled]',
			__( 'Enable gift finder', 'woassistcart-ai' ),
			$this->settings->get_bool( 'gift_finder_enabled', false ),
			__( 'Shoppers can type “gift finder” or tap the Gift finder chip. Named product searches still run immediately.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the size guide toggle.
	 *
	 * @since 1.0.33
	 *
	 * @return void
	 */
	private function render_size_guide_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Size Guide', 'woassistcart-ai' ),
			__( 'Show size and fit notes from WooCommerce product attributes. The assistant does not invent measurements.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'size_guide_enabled' ) );
		Ui::field_toggle(
			$name . '[size_guide_enabled]',
			__( 'Enable size guide', 'woassistcart-ai' ),
			$this->settings->get_bool( 'size_guide_enabled', false ),
			__( 'Shoppers can ask “what sizes” or “size guide”. Answers come from live product attributes such as Size or Fit.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the backorder message toggle.
	 *
	 * @since 1.0.34
	 *
	 * @return void
	 */
	private function render_backorder_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Backorder Message', 'woassistcart-ai' ),
			__( 'When WooCommerce allows orders for a product that is out of stock, say that the shopper can still order it.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'backorder_message_enabled' ) );
		Ui::field_toggle(
			$name . '[backorder_message_enabled]',
			__( 'Show backorder messages', 'woassistcart-ai' ),
			$this->settings->get_bool( 'backorder_message_enabled', false ),
			__( 'Cards and stock answers use the live WooCommerce backorder status. Products that cannot be ordered still show as out of stock.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the buy-again toggle.
	 *
	 * @since 1.0.27
	 *
	 * @return void
	 */
	private function render_buy_again_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Buy Again', 'woassistcart-ai' ),
			__( 'Signed-in shoppers can ask to buy the products from their last order again. Prices and stock come from WooCommerce, and adding to the cart still needs confirmation.', 'woassistcart-ai' ),
			'orders'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'buy_again_enabled' ) );
		Ui::field_toggle(
			$name . '[buy_again_enabled]',
			__( 'Enable buy again', 'woassistcart-ai' ),
			$this->settings->get_bool( 'buy_again_enabled', false ),
			__( 'The assistant uses the shopper’s own last WooCommerce order. Guests are asked to sign in.', 'woassistcart-ai' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders wishlist and price-drop watch settings.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	private function render_wishlist_section(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();

		Ui::card_open(
			__( 'Wishlist & Price Drops', 'woassistcart-ai' ),
			__( 'Shoppers can save products from assistant cards. They can also leave an email and get a message when WooCommerce lowers that product’s price.', 'woassistcart-ai' ),
			'cart'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys(
			$name,
			array(
				'wishlist_enabled',
				'wishlist_from_name',
				'wishlist_from_email',
				'wishlist_subject',
				'wishlist_retention_days',
			)
		);
		Ui::field_toggle(
			$name . '[wishlist_enabled]',
			__( 'Enable wishlist and price-drop watches', 'woassistcart-ai' ),
			$this->settings->get_bool( 'wishlist_enabled', false ),
			__( 'Saved products stay with the shopper session or account. Price-drop emails use the live WooCommerce price.', 'woassistcart-ai' )
		);
		Ui::field_text( $name . '[wishlist_from_name]', __( 'From name', 'woassistcart-ai' ), (string) ( $values['wishlist_from_name'] ?? '' ) );
		Ui::field_text( $name . '[wishlist_from_email]', __( 'From email', 'woassistcart-ai' ), (string) ( $values['wishlist_from_email'] ?? '' ), '', 'email' );
		Ui::field_text( $name . '[wishlist_subject]', __( 'Email subject', 'woassistcart-ai' ), (string) ( $values['wishlist_subject'] ?? '' ) );
		Ui::field_number( $name . '[wishlist_retention_days]', __( 'Keep removed wishlist records (days)', 'woassistcart-ai' ), (int) ( $values['wishlist_retention_days'] ?? 90 ), 7, 365 );
		Ui::save_button();
		echo '</form>';
		Ui::card_close();

		$wishlist = \WoassistcartAi\Plugin::instance()->container()->get( 'wishlist.service' );
		$rows     = $wishlist instanceof \WoassistcartAi\Wishlist\Wishlist_Service ? $wishlist->recent() : array();

		Ui::card_open(
			__( 'Recent wishlist activity', 'woassistcart-ai' ),
			__( 'Latest saved products and price-drop watches.', 'woassistcart-ai' ),
			'cart'
		);

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No wishlist items have been saved yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Product', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Email', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Watching', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Status', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Created', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $rows as $row ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) ( $row['product_id'] ?? 0 ) ) : null;
				echo '<tr>';
				echo '<td>' . esc_html( $product instanceof \WC_Product ? $product->get_name() : (string) ( $row['product_id'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['email'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( ! empty( $row['notify_drop'] ) ? __( 'Yes', 'woassistcart-ai' ) : __( 'No', 'woassistcart-ai' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['status'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['created_at'] ?? '' ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}

	/**
	 * Renders MCP server settings.
	 *
	 * @since 1.0.21
	 *
	 * @return void
	 */
	private function render_mcp_section(): void {
		$name  = Settings::OPTION_MAIN;
		$token = get_transient( 'woassistcart_ai_mcp_token_once_' . get_current_user_id() );

		if ( is_string( $token ) && '' !== $token ) {
			delete_transient( 'woassistcart_ai_mcp_token_once_' . get_current_user_id() );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Copy this MCP token now. It is stored encrypted and will not be shown again.', 'woassistcart-ai' ) . '</p><p><code>' . esc_html( $token ) . '</code></p></div>';
		}

		Ui::card_open(
			__( 'MCP Server', 'woassistcart-ai' ),
			__( 'Let Cursor, Claude Desktop, or another MCP client search this store. Catalog tools stay read-only. Prices and stock come from WooCommerce.', 'woassistcart-ai' ),
			'settings'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'mcp_enabled' ) );
		Ui::field_toggle(
			$name . '[mcp_enabled]',
			__( 'Enable the MCP server', 'woassistcart-ai' ),
			$this->settings->get_bool( 'mcp_enabled', false ),
			__( 'Requires the MCP token below. Cart changes and order lookups stay off this endpoint.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[mcp_token]',
			__( 'MCP token', 'woassistcart-ai' ),
			'',
			$this->credentials->has( \WoassistcartAi\Mcp\Mcp_Server::TOKEN_ID )
				? __( 'A token is saved. Leave blank to keep it, or paste a new token.', 'woassistcart-ai' )
				: __( 'Leave blank to generate a token when you save.', 'woassistcart-ai' ),
			'password'
		);

		echo '<p><strong>' . esc_html__( 'MCP URL', 'woassistcart-ai' ) . '</strong><br /><code>' . esc_html( rest_url( 'woassistcart-ai/v1/mcp' ) ) . '</code></p>';
		echo '<p>' . esc_html__( 'Send Authorization: Bearer TOKEN with each POST. Search, product details, stock, categories, recommendations, comparisons, store pages, knowledge notes and public coupons are available.', 'woassistcart-ai' ) . '</p>';

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders Zapier, Make and n8n webhook settings.
	 *
	 * @since 1.0.24
	 *
	 * @return void
	 */
	private function render_webhooks_section(): void {
		$name     = Settings::OPTION_MAIN;
		$values   = $this->settings->all();
		$events   = isset( $values['webhook_events'] ) && is_array( $values['webhook_events'] )
			? $values['webhook_events']
			: \WoassistcartAi\Webhooks\Webhook_Dispatcher::default_events();
		$dispatch = \WoassistcartAi\Plugin::instance()->container()->get( 'webhook.dispatcher' );
		$rows     = $dispatch instanceof \WoassistcartAi\Webhooks\Webhook_Dispatcher ? $dispatch->recent() : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice flag after a redirect.
		$notice = isset( $_GET['webhook_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['webhook_notice'] ) ) : '';

		if ( 'sent' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test webhook sent.', 'woassistcart-ai' ) . '</p></div>';
		} elseif ( 'failed' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The test webhook could not be delivered. Check the URL and recent deliveries.', 'woassistcart-ai' ) . '</p></div>';
		}

		Ui::card_open(
			__( 'Webhooks', 'woassistcart-ai' ),
			__( 'Send assistant events to Zapier, Make, n8n, or another HTTPS catch hook. Each delivery is JSON and can be signed with your secret.', 'woassistcart-ai' ),
			'settings'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys(
			$name,
			array(
				'webhook_enabled',
				'webhook_url',
				'webhook_secret',
				'webhook_allow_local',
				'webhook_events',
			)
		);
		Ui::field_toggle(
			$name . '[webhook_enabled]',
			__( 'Enable outbound webhooks', 'woassistcart-ai' ),
			$this->settings->get_bool( 'webhook_enabled', false ),
			__( 'Paste a Zapier Catch Hook, Make webhook, or n8n webhook URL. Failed deliveries never block the shopper.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[webhook_url]',
			__( 'Webhook URL', 'woassistcart-ai' ),
			(string) ( $values['webhook_url'] ?? '' ),
			__( 'Must be a public HTTPS URL unless local URLs are allowed below.', 'woassistcart-ai' ),
			'url'
		);
		Ui::field_text(
			$name . '[webhook_secret]',
			__( 'Signing secret', 'woassistcart-ai' ),
			'',
			'' !== (string) ( $values['webhook_secret'] ?? '' )
				? __( 'A secret is saved. Leave blank to keep it, or paste a new secret.', 'woassistcart-ai' )
				: __( 'Optional. When set, each request includes an HMAC SHA-256 signature.', 'woassistcart-ai' ),
			'password'
		);
		Ui::field_toggle(
			$name . '[webhook_allow_local]',
			__( 'Allow local webhook URLs', 'woassistcart-ai' ),
			$this->settings->get_bool( 'webhook_allow_local', false ),
			__( 'Needed only for a webhook listener on this same machine, such as a local n8n install.', 'woassistcart-ai' )
		);

		echo '<fieldset class="woassistcart-ai-field"><legend class="woassistcart-ai-label">' . esc_html__( 'Events to send', 'woassistcart-ai' ) . '</legend>';

		foreach ( \WoassistcartAi\Webhooks\Webhook_Dispatcher::event_labels() as $event => $label ) {
			printf(
				'<label style="display:block;margin:6px 0;"><input type="checkbox" name="%1$s[webhook_events][]" value="%2$s" %3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $event ),
				checked( in_array( $event, $events, true ), true, false ),
				esc_html( $label )
			);
		}

		echo '</fieldset>';
		Ui::save_button();
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="woassistcart-ai-form">';
		echo '<input type="hidden" name="action" value="woassistcart_ai_webhook_test" />';
		wp_nonce_field( 'woassistcart_ai_webhook_test' );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Send test event', 'woassistcart-ai' ) . '</button></p>';
		echo '</form>';
		Ui::card_close();

		Ui::card_open(
			__( 'Recent webhook deliveries', 'woassistcart-ai' ),
			__( 'The last 20 attempts. Secrets and full payloads are not stored here.', 'woassistcart-ai' ),
			'settings'
		);

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No webhook deliveries have been attempted yet.', 'woassistcart-ai' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr>';
			echo '<th>' . esc_html__( 'Event', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Status', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'Result', 'woassistcart-ai' ) . '</th>';
			echo '<th>' . esc_html__( 'When', 'woassistcart-ai' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( array_reverse( $rows ) as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( (string) ( $row['event'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['status'] ?? '' ) ) . '</td>';
				echo '<td>' . esc_html( ! empty( $row['ok'] ) ? __( 'Delivered', 'woassistcart-ai' ) : (string) ( $row['error'] ?? __( 'Failed', 'woassistcart-ai' ) ) ) . '</td>';
				echo '<td>' . esc_html( (string) ( $row['created_at'] ?? '' ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		Ui::card_close();
	}

	/**
	 * Sends a test webhook from the settings screen.
	 *
	 * @since 1.0.24
	 *
	 * @return void
	 */
	public function send_webhook_test(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You cannot send a test webhook.', 'woassistcart-ai' ) );
		}

		check_admin_referer( 'woassistcart_ai_webhook_test' );

		$dispatch = \WoassistcartAi\Plugin::instance()->container()->get( 'webhook.dispatcher' );
		$ok       = $dispatch instanceof \WoassistcartAi\Webhooks\Webhook_Dispatcher
			&& $dispatch->emit(
				\WoassistcartAi\Webhooks\Webhook_Dispatcher::EVENT_TEST,
				array(
					'message' => 'WoAssistCart AI webhook test',
				)
			);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => Menu::PAGE_SLUG,
					'tab'            => 'settings',
					'section'        => 'webhooks',
					'webhook_notice' => $ok ? 'sent' : 'failed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Registers the Telegram webhook with the saved bot token.
	 *
	 * @since 1.0.20
	 *
	 * @return void
	 */
	public function register_telegram_webhook(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change channel settings.', 'woassistcart-ai' ) );
		}

		check_admin_referer( 'woassistcart_ai_telegram_webhook' );

		$ok = $this->channels && $this->channels->register_telegram_webhook();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'woassistcart-ai',
					'tab'            => 'settings',
					'section'        => 'channels',
					'channel_notice' => $ok ? 'telegram_webhook' : 'telegram_webhook_failed',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renders the chatbot / prompt section.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_chatbot_section(): void {
		$values = $this->settings->prompts();
		$name   = Settings::OPTION_PROMPTS;

		Ui::card_open(
			__( 'Chatbot', 'woassistcart-ai' ),
			__( 'A short store note the assistant can use. Catalog facts still come from WooCommerce.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_PROMPTS );
		Ui::field_keys( $name, array( 'store_note' ) );

		Ui::field_textarea(
			$name . '[store_note]',
			__( 'Store note', 'woassistcart-ai' ),
			(string) ( $values['store_note'] ?? '' ),
			__( 'Facts the assistant should know, such as shipping cut-offs or return policy.', 'woassistcart-ai' )
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Merchant AI response language. Separate from WordPress admin translations.
	 *
	 * @since 0.16.0
	 *
	 * @return void
	 */
	private function render_language_section(): void {
		$name = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'AI Language', 'woassistcart-ai' ),
			__( 'Language the assistant uses with shoppers. This is separate from WordPress admin translations.', 'woassistcart-ai' ),
			'language'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'ai_language', 'ai_language_remember', 'ai_fallback_messages' ) );

		Ui::field_select(
			$name . '[ai_language]',
			__( 'AI Language', 'woassistcart-ai' ),
			Language_Catalog::setting_choices(),
			$this->settings->ai_language(),
			__( 'Auto Detect replies in the shopper’s language. A fixed language always overrides detection.', 'woassistcart-ai' )
		);

		echo '<div class="woassistcart-ai-mini-card">';
		Ui::field_toggle(
			$name . '[ai_language_remember]',
			__( 'Remember customer’s language', 'woassistcart-ai' ),
			$this->settings->remembers_ai_language(),
			__( 'When Auto Detect is on, keep the language for this chat session unless the shopper clearly switches. Stored only as a language code on the anonymous AI session.', 'woassistcart-ai' )
		);
		echo '</div>';

		$this->render_fallback_messages_fields( $name );

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Compact per-language fallback copy. Auto Detect has no separate fields.
	 *
	 * @since 0.16.1
	 *
	 * @param string $option_name Main option name.
	 * @return void
	 */
	private function render_fallback_messages_fields( string $option_name ): void {
		$fallbacks = new Fallback_Messages( $this->settings );
		$mode      = $this->settings->ai_language();
		$selected  = Language_Catalog::is_supported( $mode ) ? $mode : Language_Catalog::DEFAULT_CODE;
		$labels    = array(
			Fallback_Messages::KEY_WELCOME              => __( 'Welcome Message', 'woassistcart-ai' ),
			Fallback_Messages::KEY_AI_UNAVAILABLE       => __( 'AI Unavailable', 'woassistcart-ai' ),
			Fallback_Messages::KEY_SEARCH_EXAMPLES_HINT => __( 'Search Examples Hint', 'woassistcart-ai' ),
			Fallback_Messages::KEY_NO_PRODUCTS          => __( 'No Products Found', 'woassistcart-ai' ),
			Fallback_Messages::KEY_ERROR                => __( 'Error Message', 'woassistcart-ai' ),
		);

		echo '<div class="woassistcart-ai-mini-card" data-woassistcart-ai-fallback-messages>';
		echo '<div class="woassistcart-ai-color-panel-head">';
		printf(
			'<h3 class="woassistcart-ai-color-panel-title">%s</h3>',
			esc_html__( 'Fallback Messages', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-fallback-reset>%s</button>',
			esc_html__( 'Reset to defaults', 'woassistcart-ai' )
		);
		echo '</div>';
		printf(
			'<p class="woassistcart-ai-help">%s</p>',
			esc_html__( 'Customize messages shown when AI is unavailable. Built-in messages are used by default.', 'woassistcart-ai' )
		);
		printf(
			'<input type="hidden" name="%1$s[ai_fallback_messages_reset]" value="" data-woassistcart-ai-fallback-reset-flag />',
			esc_attr( $option_name )
		);

		echo '<div class="woassistcart-ai-field">';
		printf(
			'<label class="woassistcart-ai-label" for="woassistcart-ai-fallback-lang">%s</label>',
			esc_html__( 'Language', 'woassistcart-ai' )
		);
		echo '<select class="woassistcart-ai-input" id="woassistcart-ai-fallback-lang" data-woassistcart-ai-fallback-lang>';

		foreach ( Language_Catalog::codes() as $code ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $code ),
				selected( $code, $selected, false ),
				esc_html( Language_Catalog::label( $code ) )
			);
		}

		echo '</select></div>';

		foreach ( Language_Catalog::codes() as $code ) {
			printf(
				'<div data-woassistcart-ai-fallback-panel="%1$s"%2$s>',
				esc_attr( $code ),
				$selected === $code ? '' : ' hidden'
			);

			foreach ( $labels as $key => $label ) {
				$id    = 'woassistcart-ai-fallback-' . $code . '-' . $key;
				$field = sprintf( '%1$s[ai_fallback_messages][%2$s][%3$s]', $option_name, $code, $key );
				$value = $fallbacks->get( $code, $key );

				echo '<div class="woassistcart-ai-field">';
				printf(
					'<label class="woassistcart-ai-label" for="%1$s">%2$s</label>',
					esc_attr( $id ),
					esc_html( $label )
				);
				printf(
					'<textarea class="woassistcart-ai-input woassistcart-ai-textarea" id="%1$s" name="%2$s" rows="3" dir="%3$s" data-woassistcart-ai-fallback-input data-lang="%4$s" data-key="%5$s">%6$s</textarea>',
					esc_attr( $id ),
					esc_attr( $field ),
					esc_attr( Language_Catalog::dir( $code ) ),
					esc_attr( $code ),
					esc_attr( $key ),
					esc_textarea( $value )
				);
				echo '</div>';
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Renders storefront widget appearance settings.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	private function render_appearance_section(): void {
		$values   = $this->settings->all();
		$name     = Settings::OPTION_MAIN;
		$title    = (string) ( $values['widget_title'] ?? '' );
		$greeting = (string) ( $values['widget_greeting'] ?? '' );

		if ( '' === $title ) {
			$title = Settings::default_widget_title();
		}

		if ( '' === $greeting ) {
			$greeting = Settings::default_widget_greeting();
		}

		Ui::card_open(
			__( 'Appearance', 'woassistcart-ai' ),
			__( 'Floating launcher, greeting and accent color for the storefront assistant. Independent of the active theme and page builders.', 'woassistcart-ai' ),
			'appearance'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys(
			$name,
			array( 'widget_floating', 'widget_pages', 'widget_exclude_page_ids', 'widget_hide_checkout', 'widget_hide_mobile', 'widget_dark_mode', 'ask_product_enabled', 'ai_disclosure_enabled', 'ai_disclosure_text', 'invite_enabled', 'invite_delay', 'invite_scroll', 'invite_product', 'invite_message', 'widget_position', 'widget_title', 'widget_greeting', 'widget_avatar', 'widget_launcher_icon', 'widget_accent', 'widget_color_user', 'widget_color_user_text', 'widget_color_assistant', 'widget_color_assistant_text', 'widget_color_send', 'widget_color_send_text', 'widget_color_launcher', 'widget_color_launcher_icon' )
		);

		echo '<div class="woassistcart-ai-identity">';
		echo '<div class="woassistcart-ai-identity-head">';
		printf(
			'<span class="woassistcart-ai-identity-icon">%s</span>',
			Ui::icon( 'user' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
		);
		printf(
			'<h3>%s</h3>',
			esc_html__( 'Chatbot Identity', 'woassistcart-ai' )
		);
		echo '</div>';
		echo '<div class="woassistcart-ai-identity-fields">';
		Ui::field_text(
			$name . '[widget_title]',
			__( 'Chatbot Name', 'woassistcart-ai' ),
			$title,
			sprintf(
				/* translators: %s: default chatbot name */
				__( 'Displayed in the chat header. Default: “%s”.', 'woassistcart-ai' ),
				Settings::default_widget_title()
			)
		);
		Ui::field_textarea(
			$name . '[widget_greeting]',
			__( 'Welcome Message', 'woassistcart-ai' ),
			$greeting,
			__( 'The first assistant message shown when a shopper opens the chat. Use the icon to insert an emoji.', 'woassistcart-ai' ),
			4,
			true
		);
		echo '</div>';
		Ui::field_media(
			$name . '[widget_avatar]',
			__( 'Chatbot Avatar', 'woassistcart-ai' ),
			(int) ( $values['widget_avatar'] ?? 0 ),
			__( '100×100px recommended.', 'woassistcart-ai' )
		);
		Ui::field_media(
			$name . '[widget_launcher_icon]',
			__( 'Launcher icon', 'woassistcart-ai' ),
			(int) ( $values['widget_launcher_icon'] ?? 0 ),
			__( 'Optional image for the floating chat button. Leave empty to keep the default chat icon. 64×64px recommended.', 'woassistcart-ai' )
		);
		echo '</div>';

		echo '<div class="woassistcart-ai-mini-card">';
		Ui::field_toggle(
			$name . '[widget_floating]',
			__( 'Show floating assistant', 'woassistcart-ai' ),
			! empty( $values['widget_floating'] ),
			__( 'Adds a launcher on storefront pages. Hidden automatically on pages that already include the [woassistcart-ai] shortcode.', 'woassistcart-ai' )
		);
		Ui::field_select(
			$name . '[widget_pages]',
			__( 'Show widget on', 'woassistcart-ai' ),
			array(
				'all'     => __( 'All pages', 'woassistcart-ai' ),
				'shop'    => __( 'Shop and product pages only', 'woassistcart-ai' ),
				'exclude' => __( 'All pages except selected pages', 'woassistcart-ai' ),
			),
			\WoassistcartAi\Frontend\Widget_Visibility::sanitize_mode( $values['widget_pages'] ?? 'all' ),
			__( 'Shortcodes still show the assistant on a page even when the floating launcher is hidden there.', 'woassistcart-ai' )
		);
		$this->render_page_checkboxes(
			$name . '[widget_exclude_page_ids][]',
			__( 'Hide widget on these pages', 'woassistcart-ai' ),
			__( 'Used when “All pages except selected pages” is chosen. Shop, cart, checkout and account pages can be selected too.', 'woassistcart-ai' ),
			( new \WoassistcartAi\Knowledge\Store_Knowledge( $this->settings, new \WoassistcartAi\Support\Content_Sanitizer() ) )->selectable_pages(),
			$values['widget_exclude_page_ids'] ?? array()
		);
		Ui::field_toggle(
			$name . '[widget_hide_checkout]',
			__( 'Hide widget on checkout', 'woassistcart-ai' ),
			! empty( $values['widget_hide_checkout'] ),
			__( 'Removes the floating assistant from the WooCommerce checkout and order-received pages.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[widget_hide_mobile]',
			__( 'Hide widget on mobile', 'woassistcart-ai' ),
			! empty( $values['widget_hide_mobile'] ),
			__( 'Hides the floating assistant when the screen is 782px wide or narrower.', 'woassistcart-ai' )
		);
		Ui::field_select(
			$name . '[widget_dark_mode]',
			__( 'Dark mode', 'woassistcart-ai' ),
			array(
				'off'  => __( 'Off', 'woassistcart-ai' ),
				'on'   => __( 'Always on', 'woassistcart-ai' ),
				'auto' => __( 'Follow device', 'woassistcart-ai' ),
			),
			Settings::sanitize_dark_mode( $values['widget_dark_mode'] ?? 'off' ),
			__( 'Dark colors for the chat panel. Follow device uses the shopper’s system setting.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[invite_enabled]',
			__( 'Proactive chat invite', 'woassistcart-ai' ),
			! empty( $values['invite_enabled'] ),
			__( 'Shows a small invitation beside the launcher after a delay, after scrolling, or on product pages. The chat stays closed until the shopper opens it.', 'woassistcart-ai' )
		);
		Ui::field_number(
			$name . '[invite_delay]',
			__( 'Invite delay (seconds)', 'woassistcart-ai' ),
			(int) ( $values['invite_delay'] ?? 8 ),
			0,
			120,
			__( '0 turns off the time trigger. Product-page invites still wait a few seconds.', 'woassistcart-ai' )
		);
		Ui::field_number(
			$name . '[invite_scroll]',
			__( 'Invite after scroll (%)', 'woassistcart-ai' ),
			(int) ( $values['invite_scroll'] ?? 40 ),
			0,
			100,
			__( '0 turns off the scroll trigger.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[invite_product]',
			__( 'Invite on product pages', 'woassistcart-ai' ),
			! empty( $values['invite_product'] ),
			__( 'On a product page, show the invite even if the shopper has not scrolled.', 'woassistcart-ai' )
		);
		Ui::field_text(
			$name . '[invite_message]',
			__( 'Invite message', 'woassistcart-ai' ),
			(string) ( $values['invite_message'] ?? '' ),
			__( 'Leave blank to use the translated default invitation.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[ask_product_enabled]',
			__( 'Ask about this product', 'woassistcart-ai' ),
			! empty( $values['ask_product_enabled'] ),
			__( 'Shows a button under Add to cart. The shortcode [woassistcart-ai-ask] places the same button anywhere.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[ai_disclosure_enabled]',
			__( 'Show assistant disclosure', 'woassistcart-ai' ),
			! empty( $values['ai_disclosure_enabled'] ),
			__( 'Off by default. Turn this on to tell shoppers they are talking to an assistant, not a person.', 'woassistcart-ai' )
		);
		Ui::field_textarea(
			$name . '[ai_disclosure_text]',
			__( 'Custom disclosure', 'woassistcart-ai' ),
			(string) ( $values['ai_disclosure_text'] ?? '' ),
			__( 'Leave blank to use the built-in disclosure. Keep it short.', 'woassistcart-ai' ),
			3
		);
		echo '</div>';

		Ui::field_select(
			$name . '[widget_position]',
			__( 'Launcher position', 'woassistcart-ai' ),
			array(
				'bottom-right' => __( 'Bottom right', 'woassistcart-ai' ),
				'bottom-left'  => __( 'Bottom left', 'woassistcart-ai' ),
			),
			(string) ( $values['widget_position'] ?? 'bottom-right' )
		);

		Ui::field_text(
			$name . '[widget_accent]',
			__( 'Accent color', 'woassistcart-ai' ),
			(string) ( $values['widget_accent'] ?? '#0073ee' ),
			__( 'Used for links, focus rings and comparison highlights.', 'woassistcart-ai' ),
			'color'
		);

		$colors = $this->settings->widget_appearance();

		echo '<div class="woassistcart-ai-color-panel">';
		echo '<div class="woassistcart-ai-color-panel-head">';
		printf(
			'<h3 class="woassistcart-ai-color-panel-title">%s</h3>',
			esc_html__( 'Widget colors', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-reset-colors>%s</button>',
			esc_html__( 'Reset colors', 'woassistcart-ai' )
		);
		echo '</div>';
		printf(
			'<input type="hidden" name="%1$s[widget_colors_reset]" value="" data-woassistcart-ai-reset-flag />',
			esc_attr( $name )
		);
		printf(
			'<p class="woassistcart-ai-help">%s</p>',
			esc_html__( 'Current look is the default. Change any section independently. Reset colors restores the original colors and saves them.', 'woassistcart-ai' )
		);
		echo '<div class="woassistcart-ai-color-grid">';
		$this->render_color_group(
			$name,
			__( 'User message', 'woassistcart-ai' ),
			array(
				'widget_color_user'      => array( __( 'Background', 'woassistcart-ai' ), (string) $colors['user'] ),
				'widget_color_user_text' => array( __( 'Text', 'woassistcart-ai' ), (string) $colors['userText'] ),
			)
		);
		$this->render_color_group(
			$name,
			__( 'Assistant message', 'woassistcart-ai' ),
			array(
				'widget_color_assistant'      => array( __( 'Background', 'woassistcart-ai' ), (string) $colors['assistant'] ),
				'widget_color_assistant_text' => array( __( 'Text', 'woassistcart-ai' ), (string) $colors['assistantText'] ),
			)
		);
		$this->render_color_group(
			$name,
			__( 'Send button', 'woassistcart-ai' ),
			array(
				'widget_color_send'      => array( __( 'Background', 'woassistcart-ai' ), (string) $colors['send'] ),
				'widget_color_send_text' => array( __( 'Text', 'woassistcart-ai' ), (string) $colors['sendText'] ),
			)
		);
		$this->render_color_group(
			$name,
			__( 'Launcher', 'woassistcart-ai' ),
			array(
				'widget_color_launcher'      => array( __( 'Background', 'woassistcart-ai' ), (string) $colors['launcher'] ),
				'widget_color_launcher_icon' => array( __( 'Icon', 'woassistcart-ai' ), (string) $colors['launcherIcon'] ),
			)
		);
		echo '</div></div>';

		printf(
			'<p class="woassistcart-ai-help">%s</p>',
			esc_html__( 'Place the assistant anywhere with the shortcode [woassistcart-ai]. It does not depend on Elementor, Divi, or your theme’s page builder.', 'woassistcart-ai' )
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the Quick Action Buttons settings.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	private function render_quick_actions_section(): void {
		$values = $this->settings->all();
		$name   = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Quick Action Buttons', 'woassistcart-ai' ),
			__( 'Chips shown above the chat box. AI Action uses the existing shopping agent and approved tools. The instruction stays on the server.', 'woassistcart-ai' ),
			'quick_actions'
		);

		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %d: maximum free Quick Action buttons */
					__( 'Free version allows up to %d buttons. More buttons require WoAssistCart AI Pro.', 'woassistcart-ai' ),
					Quick_Actions::MAX
				)
			)
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'quick_actions' ) );

		$rows = is_array( $values['quick_actions'] ?? null ) ? $values['quick_actions'] : array();
		if ( array() === $rows ) {
			$rows = Quick_Actions::defaults();
		}

		$this->render_quick_actions_fields( $name, $rows );

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Quick Action Buttons editor.
	 *
	 * @since 0.11.0
	 *
	 * @param string               $option Option array name.
	 * @param array<int,mixed>     $rows   Stored buttons.
	 * @return void
	 */
	private function render_quick_actions_fields( string $option, array $rows ): void {
		echo '<div class="woassistcart-ai-quick-actions" data-woassistcart-ai-quick-actions>';
		printf(
			'<input type="hidden" name="%s[quick_actions][_present]" value="1" />',
			esc_attr( $option )
		);
		echo '<div class="woassistcart-ai-qa-list" data-woassistcart-ai-qa-list>';
		$index = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$this->render_quick_action_row( $option, $index, $row );
			++$index;
		}
		echo '</div>';
		echo '<div class="woassistcart-ai-qa-toolbar">';
		echo '<select class="woassistcart-ai-input woassistcart-ai-input-narrow" data-woassistcart-ai-qa-template>';
		printf( '<option value="">%s</option>', esc_html__( 'Add button…', 'woassistcart-ai' ) );
		printf( '<option value="chat_message">%s</option>', esc_html__( 'Chat Message', 'woassistcart-ai' ) );
		printf( '<option value="link">%s</option>', esc_html__( 'Link', 'woassistcart-ai' ) );
		printf( '<option value="contact_form">%s</option>', esc_html__( 'Contact Form', 'woassistcart-ai' ) );
		printf( '<option value="ai_action">%s</option>', esc_html__( 'Custom AI Action', 'woassistcart-ai' ) );
		echo '<optgroup label="' . esc_attr__( 'AI Action templates', 'woassistcart-ai' ) . '">';
		foreach ( Quick_Actions::templates() as $tid => $tpl ) {
			printf(
				'<option value="ai:%s">%s</option>',
				esc_attr( $tid ),
				esc_html( (string) $tpl['label'] )
			);
		}
		echo '</optgroup>';
		echo '</select>';
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-outline" data-woassistcart-ai-qa-add>%s</button>',
			esc_html__( 'Add', 'woassistcart-ai' )
		);
		echo '</div>';
		echo '<template data-woassistcart-ai-qa-blank>';
		$this->render_quick_action_row(
			$option,
			'__i__',
			array(
				'id'          => '',
				'type'        => 'chat_message',
				'label'       => '',
				'icon'        => 'chat',
				'enabled'     => true,
				'message'     => '',
				'url'         => '',
				'action_type' => 'custom',
				'instruction' => '',
			)
		);
		echo '</template>';
		echo '</div>';
	}

	/**
	 * One Quick Action row.
	 *
	 * @since 0.11.0
	 *
	 * @param string              $option Option name.
	 * @param int|string          $index  Row index.
	 * @param array<string,mixed> $row    Button.
	 * @return void
	 */
	private function render_quick_action_row( string $option, int|string $index, array $row ): void {
		$base  = $option . '[quick_actions][' . $index . ']';
		$type  = isset( $row['type'] ) ? (string) $row['type'] : 'chat_message';
		$label = isset( $row['label'] ) ? (string) $row['label'] : '';
		$id    = isset( $row['id'] ) ? (string) $row['id'] : '';

		printf(
			'<fieldset class="woassistcart-ai-qa-row" data-woassistcart-ai-qa-row data-qa-type="%s">',
			esc_attr( $type )
		);
		printf( '<input type="hidden" name="%s[id]" value="%s" />', esc_attr( $base ), esc_attr( $id ) );
		echo '<div class="woassistcart-ai-qa-row-head">';
		printf(
			'<strong class="woassistcart-ai-qa-row-title">%s</strong>',
			'' !== $label ? esc_html( $label ) : esc_html__( 'New button', 'woassistcart-ai' )
		);
		echo '<div class="woassistcart-ai-btn-row">';
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-qa-up>%s</button>',
			esc_html__( 'Up', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-qa-down>%s</button>',
			esc_html__( 'Down', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-qa-remove>%s</button>',
			esc_html__( 'Remove', 'woassistcart-ai' )
		);
		echo '</div></div>';

		echo '<div class="woassistcart-ai-qa-grid">';
		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'Button Label', 'woassistcart-ai' ) );
		printf(
			'<input class="woassistcart-ai-input" type="text" name="%s[label]" value="%s" maxlength="48" required />',
			esc_attr( $base ),
			esc_attr( $label )
		);
		echo '</div>';

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'Button Type', 'woassistcart-ai' ) );
		printf( '<select class="woassistcart-ai-input" name="%s[type]" data-woassistcart-ai-qa-type>', esc_attr( $base ) );
		foreach ( Quick_Actions::types() as $key => $name ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $key ),
				selected( $type, $key, false ),
				esc_html( $name )
			);
		}
		echo '</select></div>';

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'Icon', 'woassistcart-ai' ) );
		printf( '<select class="woassistcart-ai-input" name="%s[icon]">', esc_attr( $base ) );
		$icon = isset( $row['icon'] ) ? (string) $row['icon'] : 'chat';
		foreach ( Quick_Actions::icons() as $key => $name ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $key ),
				selected( $icon, $key, false ),
				esc_html( $name )
			);
		}
		echo '</select></div>';

		echo '<div class="woassistcart-ai-field woassistcart-ai-field-toggle">';
		echo '<div class="woassistcart-ai-field-copy">';
		printf( '<span class="woassistcart-ai-label">%s</span>', esc_html__( 'Enabled', 'woassistcart-ai' ) );
		echo '</div>';
		printf( '<input type="hidden" name="%s[enabled]" value="0" />', esc_attr( $base ) );
		printf(
			'<label class="woassistcart-ai-switch"><input type="checkbox" name="%s[enabled]" value="1" %s /><span class="woassistcart-ai-switch-ui" aria-hidden="true"></span></label>',
			esc_attr( $base ),
			checked( ! empty( $row['enabled'] ), true, false )
		);
		echo '</div></div>';

		echo '<div class="woassistcart-ai-field" data-qa-show="chat_message">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'Chat message', 'woassistcart-ai' ) );
		printf(
			'<textarea class="woassistcart-ai-input woassistcart-ai-textarea" name="%s[message]" rows="2">%s</textarea>',
			esc_attr( $base ),
			esc_textarea( (string) ( $row['message'] ?? '' ) )
		);
		echo '</div>';

		echo '<div class="woassistcart-ai-field" data-qa-show="link contact_form">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'URL', 'woassistcart-ai' ) );
		printf(
			'<input class="woassistcart-ai-input" type="url" name="%s[url]" value="%s" placeholder="https://" />',
			esc_attr( $base ),
			esc_attr( (string) ( $row['url'] ?? '' ) )
		);
		echo '</div>';

		echo '<div class="woassistcart-ai-field" data-qa-show="ai_action">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'AI Action Type', 'woassistcart-ai' ) );
		printf( '<select class="woassistcart-ai-input" name="%s[action_type]" data-woassistcart-ai-qa-action-type>', esc_attr( $base ) );
		$kind = isset( $row['action_type'] ) ? (string) $row['action_type'] : 'custom';
		foreach ( Quick_Actions::action_types() as $key => $name ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $key ),
				selected( $kind, $key, false ),
				esc_html( $name )
			);
		}
		echo '</select></div>';

		echo '<div class="woassistcart-ai-field" data-qa-show="ai_action">';
		printf( '<label class="woassistcart-ai-label">%s</label>', esc_html__( 'AI Instruction', 'woassistcart-ai' ) );
		printf(
			'<textarea class="woassistcart-ai-input woassistcart-ai-textarea" name="%s[instruction]" rows="4">%s</textarea>',
			esc_attr( $base ),
			esc_textarea( (string) ( $row['instruction'] ?? '' ) )
		);
		printf(
			'<p class="woassistcart-ai-help">%s</p>',
			esc_html__( 'Sent to the existing AI agent. Customers never see this text. The agent can only use approved catalog, cart and order tools.', 'woassistcart-ai' )
		);
		echo '</div></fieldset>';
	}

	/**
	 * Renders access and privacy settings.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_privacy_section(): void {
		$values = $this->settings->all();
		$name   = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Access & Privacy', 'woassistcart-ai' ),
			__( 'Rate limits, message size and how long conversation data is kept.', 'woassistcart-ai' ),
			'privacy'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys(
			$name,
			array( 'max_message_length', 'rate_limit_message', 'rate_limit_mutate', 'rate_limit_confirm', 'rate_limit_window', 'conversation_ttl', 'retention_days', 'audit_retention_days', 'chat_consent_enabled', 'chat_consent_text' )
		);

		Ui::field_toggle(
			$name . '[chat_consent_enabled]',
			__( 'Ask for privacy consent on first chat', 'woassistcart-ai' ),
			! empty( $values['chat_consent_enabled'] ),
			__( 'The shopper must accept a privacy notice before the first message is stored. Admin test chat is not blocked.', 'woassistcart-ai' )
		);
		Ui::field_textarea(
			$name . '[chat_consent_text]',
			__( 'Consent notice', 'woassistcart-ai' ),
			(string) ( $values['chat_consent_text'] ?? '' ),
			__( 'Leave blank to use the translated default notice. A privacy policy link is added when WordPress has a privacy page.', 'woassistcart-ai' ),
			3
		);

		Ui::field_number( $name . '[max_message_length]', __( 'Maximum message length', 'woassistcart-ai' ), (int) ( $values['max_message_length'] ?? 1000 ), 50, 4000 );
		Ui::field_number( $name . '[rate_limit_message]', __( 'Messages per window, per visitor', 'woassistcart-ai' ), (int) ( $values['rate_limit_message'] ?? 20 ), 1, 500 );
		Ui::field_number( $name . '[rate_limit_mutate]', __( 'Cart mutations per window', 'woassistcart-ai' ), (int) ( $values['rate_limit_mutate'] ?? 10 ), 1, 200 );
		Ui::field_number( $name . '[rate_limit_confirm]', __( 'Confirmations per window', 'woassistcart-ai' ), (int) ( $values['rate_limit_confirm'] ?? 20 ), 1, 200 );
		Ui::field_number( $name . '[rate_limit_window]', __( 'Rate limit window (seconds)', 'woassistcart-ai' ), (int) ( $values['rate_limit_window'] ?? 300 ), 30, HOUR_IN_SECONDS );
		Ui::field_number( $name . '[conversation_ttl]', __( 'Conversation activity TTL (seconds)', 'woassistcart-ai' ), (int) ( $values['conversation_ttl'] ?? DAY_IN_SECONDS ), 300, 30 * DAY_IN_SECONDS );
		Ui::field_number( $name . '[retention_days]', __( 'Conversation retention (days)', 'woassistcart-ai' ), (int) ( $values['retention_days'] ?? 90 ), 7, 730 );
		Ui::field_number( $name . '[audit_retention_days]', __( 'Audit retention (days)', 'woassistcart-ai' ), (int) ( $values['audit_retention_days'] ?? 365 ), 365, 730 );
		echo '<p class="description">' . esc_html__( 'Conversation retention only deletes this plugin’s chat records, never WooCommerce orders.', 'woassistcart-ai' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Shoppers can export or erase assistant data linked to their account email via WordPress → Tools → Export/Erase Personal Data. Update your store privacy policy using the suggested text registered by this plugin.', 'woassistcart-ai' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'To permanently delete all plugin tables and options when the plugin is removed, enable “Delete all plugin data on uninstall” under Developer & Debug. Deactivation alone never wipes conversation history.', 'woassistcart-ai' ) . '</p>';

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the logs section.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_logs_section(): void {
		$values = $this->settings->all();
		$name   = Settings::OPTION_MAIN;
		$levels = array();

		foreach ( Log_Level::all() as $level ) {
			$levels[ $level ] = $level;
		}

		Ui::card_open(
			__( 'Logs', 'woassistcart-ai' ),
			__( 'Plugin records appear under WooCommerce → Status → Logs with the source “woassistcart-ai”.', 'woassistcart-ai' ),
			'logs'
		);

		printf(
			'<p><a class="woassistcart-ai-btn woassistcart-ai-btn-secondary" href="%1$s">%2$s</a></p>',
			esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ),
			esc_html__( 'Open WooCommerce logs', 'woassistcart-ai' )
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'log_level' ) );
		Ui::field_select(
			$name . '[log_level]',
			__( 'Log level', 'woassistcart-ai' ),
			$levels,
			(string) ( $values['log_level'] ?? 'warning' )
		);
		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders the admin test chat.
	 *
	 * @since 1.0.37
	 *
	 * @return void
	 */
	private function render_test_chat_section(): void {
		Ui::card_open(
			__( 'Test Chat', 'woassistcart-ai' ),
			__( 'Ask the assistant a question from this screen and check that the answer is right. This uses the same live catalog and policy pages as the storefront.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<form class="woassistcart-ai-test-chat" data-woassistcart-ai-test-chat>';
		echo '<label class="woassistcart-ai-label" for="woassistcart-ai-test-chat-message">' . esc_html__( 'Question', 'woassistcart-ai' ) . '</label>';
		echo '<textarea id="woassistcart-ai-test-chat-message" class="woassistcart-ai-input" name="message" rows="3" maxlength="1000" placeholder="' . esc_attr__( 'Polo', 'woassistcart-ai' ) . '"></textarea>';
		echo '<p class="woassistcart-ai-test-chat-actions">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Ask', 'woassistcart-ai' ) . '</button> ';
		echo '<button type="button" class="button" data-woassistcart-ai-test-chat-reset>' . esc_html__( 'Clear test chat', 'woassistcart-ai' ) . '</button>';
		echo '</p>';
		echo '<div class="woassistcart-ai-test-chat-result" data-woassistcart-ai-test-chat-result hidden></div>';
		echo '</form>';

		Ui::card_close();
	}

	/**
	 * Renders the site health checks.
	 *
	 * @since 1.0.38
	 *
	 * @return void
	 */
	private function render_site_health_section(): void {
		Ui::card_open(
			__( 'Site Health', 'woassistcart-ai' ),
			__( 'Checks whether WooCommerce is active, plugin tables exist, and the stored AI API key works. Catalog search still works without an API key.', 'woassistcart-ai' ),
			'developer'
		);

		$this->status->render_health_panel();

		Ui::card_close();
	}

	/**
	 * Renders developer settings and system status.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	private function render_developer_section(): void {
		$values = $this->settings->all();
		$name   = Settings::OPTION_MAIN;

		Ui::card_open(
			__( 'Developer & Debug', 'woassistcart-ai' ),
			__( 'Diagnostics for support. Nothing here changes how shoppers use the storefront.', 'woassistcart-ai' ),
			'developer'
		);

		echo '<div class="woassistcart-ai-status-table">';
		$this->status->render_panel();
		echo '</div>';

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( self::GROUP_GENERAL );
		Ui::field_keys( $name, array( 'verbose_provider_logging', 'remove_all_data_on_uninstall' ) );

		Ui::accordion_open( __( 'Developer Settings', 'woassistcart-ai' ), 'woassistcart-ai-developer' );
		Ui::field_toggle(
			$name . '[verbose_provider_logging]',
			__( 'Verbose provider logging', 'woassistcart-ai' ),
			! empty( $values['verbose_provider_logging'] ),
			__( 'Logs additional transport detail. Secrets are still redacted.', 'woassistcart-ai' )
		);
		Ui::field_toggle(
			$name . '[remove_all_data_on_uninstall]',
			__( 'Delete all plugin data on uninstall', 'woassistcart-ai' ),
			! empty( $values['remove_all_data_on_uninstall'] ),
			__( 'Off by default. Deactivating never destroys conversation history unless this is on.', 'woassistcart-ai' )
		);
		Ui::accordion_close();

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders an honest unavailable section.
	 *
	 * @since 0.6.1
	 *
	 * @param string $icon    Icon name.
	 * @param string $title   Title.
	 * @param string $intro   Description.
	 * @param string $message Empty-state message.
	 * @return void
	 */
	private function render_unavailable( string $icon, string $title, string $intro, string $message ): void {
		Ui::card_open( $title, $intro, $icon );
		Ui::empty_state( __( 'Not available yet', 'woassistcart-ai' ), $message );
		Ui::card_close();
	}

	/**
	 * Returns registered providers and their models for the admin UI.
	 *
	 * @since 0.6.1
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function provider_catalog(): array {
		$out = array();

		foreach ( $this->providers->labels() as $id => $label ) {
			$models = array();

			try {
				foreach ( $this->providers->get( $id )->get_models() as $model ) {
					$models[] = array(
						'id'    => $model->id,
						'label' => $model->label,
					);
				}
			} catch ( \Throwable $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$models = array();
			}

			$out[ $id ] = array(
				'label'         => $label,
				'models'        => $models,
				'has_key'       => $this->credentials->has( $id ),
				'from_constant' => $this->credentials->is_from_constant( $id ),
				'masked'        => $this->credentials->mask( $id ),
				'constant'      => $this->credentials->constant_name( $id ),
			);
		}

		return $out;
	}

	/**
	 * Returns the active tab and section.
	 *
	 * @since 0.6.1
	 *
	 * @return array{tab:string,section:string}
	 */
	private function current_view(): array {
		$legacy = array(
			'general'   => array( 'settings', 'general' ),
			'providers' => array( 'settings', 'provider' ),
			'status'    => array( 'settings', 'developer' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection with an enum whitelist.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'dashboard';

		if ( isset( $legacy[ $tab ] ) ) {
			return array(
				'tab'     => $legacy[ $tab ][0],
				'section' => $legacy[ $tab ][1],
			);
		}

		$sections = array( 'provider', 'general', 'search', 'recommendations', 'qa', 'knowledge', 'handoff', 'offline_hours', 'channels', 'mcp', 'webhooks', 'cart', 'orders', 'quick_actions', 'chatbot', 'language', 'appearance', 'privacy', 'logs', 'test_chat', 'site_health', 'developer' );

		if ( 'dashboard' === $tab ) {
			return array(
				'tab'     => 'dashboard',
				'section' => '',
			);
		}

		if ( 'conversations' === $tab ) {
			return array(
				'tab'     => 'conversations',
				'section' => '',
			);
		}

		if ( 'setup' === $tab ) {
			return array(
				'tab'     => 'setup',
				'section' => '',
			);
		}

		if ( 'analytics' === $tab ) {
			return array(
				'tab'     => 'analytics',
				'section' => '',
			);
		}

		if ( 'recovery' === $tab ) {
			return array(
				'tab'     => 'recovery',
				'section' => '',
			);
		}

		if ( 'stock_alerts' === $tab ) {
			return array(
				'tab'     => 'stock_alerts',
				'section' => '',
			);
		}

		if ( 'voice_image' === $tab ) {
			return array(
				'tab'     => 'voice_image',
				'section' => '',
			);
		}

		if ( 'sales_agent' === $tab ) {
			return array(
				'tab'     => 'sales_agent',
				'section' => '',
			);
		}

		if ( 'support' === $tab ) {
			return array(
				'tab'     => 'support',
				'section' => '',
			);
		}

		if ( 'leads' === $tab ) {
			return array(
				'tab'     => 'leads',
				'section' => '',
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection with an enum whitelist.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';

		if ( in_array( $tab, $sections, true ) ) {
			$section = $tab;
			$tab     = 'settings';
		}

		if ( 'settings' !== $tab ) {
			$tab = 'settings';
		}

		if ( ! in_array( $section, $sections, true ) ) {
			$section = 'general';
		}

		return array(
			'tab'     => $tab,
			'section' => $section,
		);
	}

	/**
	 * Builds an admin URL for this screen.
	 *
	 * @since 0.6.1
	 *
	 * @param string $tab     Tab slug.
	 * @param string $section Section slug.
	 * @return string
	 */
	private function url( string $tab, string $section = '' ): string {
		$args = array(
			'page' => Menu::PAGE_SLUG,
			'tab'  => $tab,
		);

		if ( '' !== $section ) {
			$args['section'] = $section;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Whether a provider is registered and credentialled.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	private function has_usable_provider(): bool {
		$providers = $this->settings->providers();
		$primary   = isset( $providers['primary'] ) ? (string) $providers['primary'] : '';

		if ( '' === $primary || ! $this->providers->has( $primary ) ) {
			return false;
		}

		if ( 'openai_compatible' === $primary && '' === trim( (string) ( $providers['base_url'] ?? '' ) ) ) {
			return false;
		}

		return ! empty( $providers['allow_local_host'] ) || $this->credentials->has( $primary );
	}

	/**
	 * Known tool names that may be toggled in admin.
	 *
	 * @since 0.6.1
	 *
	 * @return string[]
	 */
	private function known_tool_names(): array {
		return Approved_Tool_Catalog::names();
	}

	/**
	 * Restricts a sanitized payload to keys this form declared.
	 *
	 * @since 0.6.1
	 *
	 * @param array<string,mixed> $clean Sanitized values.
	 * @param array<mixed>        $input Raw input.
	 * @param string[]            $allowed Allowed keys.
	 * @return array<string,mixed>
	 */
	private function only_submitted_keys( array $clean, array $input, array $allowed ): array {
		$keys = $this->submitted_key_list( $input, $allowed );

		return array_intersect_key( $clean, array_flip( $keys ) );
	}

	/**
	 * Reads the `_keys` list from a settings payload.
	 *
	 * @since 0.6.1
	 *
	 * @param array<mixed> $input   Raw input.
	 * @param string[]     $allowed Allowed keys.
	 * @return string[]
	 */
	private function submitted_key_list( array $input, array $allowed ): array {
		if ( ! isset( $input['_keys'] ) || ! is_array( $input['_keys'] ) ) {
			return $allowed;
		}

		$keys = array();

		foreach ( $input['_keys'] as $key ) {
			$key = sanitize_key( (string) $key );

			if ( in_array( $key, $allowed, true ) ) {
				$keys[] = $key;
			}
		}

		return array() === $keys ? $allowed : array_values( array_unique( $keys ) );
	}

	/**
	 * Sanitizes abandoned-cart recovery keys from the main option form.
	 *
	 * @since 0.12.0
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function sanitize_recovery_fields( array $input ): array {
		$redirect = isset( $input['cart_recovery_redirect'] ) ? sanitize_key( (string) $input['cart_recovery_redirect'] ) : 'cart';

		return array(
			'cart_recovery_enabled'            => ! empty( $input['cart_recovery_enabled'] ),
			'cart_recovery_threshold_minutes'  => $this->clamp_int( $input['cart_recovery_threshold_minutes'] ?? 60, 5, 10080 ),
			'cart_recovery_min_value'          => (string) max( 0, (float) ( $input['cart_recovery_min_value'] ?? 0 ) ),
			'cart_recovery_campaign_days'      => $this->clamp_int( $input['cart_recovery_campaign_days'] ?? 7, 1, 30 ),
			'cart_recovery_max_emails'         => $this->clamp_int( $input['cart_recovery_max_emails'] ?? 1, 1, 3 ),
			'cart_recovery_require_consent'    => ! empty( $input['cart_recovery_require_consent'] ),
			'cart_recovery_from_name'          => $this->clamp_text( isset( $input['cart_recovery_from_name'] ) ? (string) $input['cart_recovery_from_name'] : '', 80 ),
			'cart_recovery_from_email'         => sanitize_email( isset( $input['cart_recovery_from_email'] ) ? (string) $input['cart_recovery_from_email'] : '' ),
			'cart_recovery_subject'            => $this->clamp_text( isset( $input['cart_recovery_subject'] ) ? (string) $input['cart_recovery_subject'] : '', 120 ),
			'cart_recovery_header'             => $this->clamp_text( isset( $input['cart_recovery_header'] ) ? (string) $input['cart_recovery_header'] : '', 120 ),
			'cart_recovery_body'               => $this->clamp_textarea( isset( $input['cart_recovery_body'] ) ? (string) $input['cart_recovery_body'] : '', 1000 ),
			'cart_recovery_cta'                => $this->clamp_text( isset( $input['cart_recovery_cta'] ) ? (string) $input['cart_recovery_cta'] : '', 40 ),
			'cart_recovery_footer'             => $this->clamp_text( isset( $input['cart_recovery_footer'] ) ? (string) $input['cart_recovery_footer'] : '', 200 ),
			'cart_recovery_redirect'           => in_array( $redirect, array( 'cart', 'checkout', 'custom' ), true ) ? $redirect : 'cart',
			'cart_recovery_custom_url'         => esc_url_raw( isset( $input['cart_recovery_custom_url'] ) ? (string) $input['cart_recovery_custom_url'] : '' ),
			'cart_recovery_step2_enabled'      => ! empty( $input['cart_recovery_step2_enabled'] ),
			'cart_recovery_step2_delay_hours'  => $this->clamp_int( $input['cart_recovery_step2_delay_hours'] ?? 24, 1, 168 ),
			'cart_recovery_step3_enabled'      => ! empty( $input['cart_recovery_step3_enabled'] ),
			'cart_recovery_step3_delay_hours'  => $this->clamp_int( $input['cart_recovery_step3_delay_hours'] ?? 48, 1, 168 ),
			'cart_recovery_retention_days'     => $this->clamp_int( $input['cart_recovery_retention_days'] ?? 90, 7, 365 ),
		);
	}

	/**
	 * Sanitizes back-in-stock alert keys from the main option form.
	 *
	 * @since 1.0.12
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function sanitize_stock_alert_fields( array $input ): array {
		return array(
			'stock_alerts_enabled'        => ! empty( $input['stock_alerts_enabled'] ),
			'stock_alerts_from_name'      => $this->clamp_text( isset( $input['stock_alerts_from_name'] ) ? (string) $input['stock_alerts_from_name'] : '', 80 ),
			'stock_alerts_from_email'     => sanitize_email( isset( $input['stock_alerts_from_email'] ) ? (string) $input['stock_alerts_from_email'] : '' ),
			'stock_alerts_subject'        => $this->clamp_text( isset( $input['stock_alerts_subject'] ) ? (string) $input['stock_alerts_subject'] : '', 120 ),
			'stock_alerts_retention_days' => $this->clamp_int( $input['stock_alerts_retention_days'] ?? 90, 7, 365 ),
		);
	}

	/**
	 * Sanitizes voice and image shopping keys from the main option form.
	 *
	 * @since 1.0.13
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function sanitize_voice_image_fields( array $input ): array {
		return array(
			'voice_enabled'        => ! empty( $input['voice_enabled'] ),
			'image_search_enabled' => ! empty( $input['image_search_enabled'] ),
		);
	}

	/**
	 * Sanitizes lead capture keys from the main option form.
	 *
	 * @since 1.0.10
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	/**
	 * Stores a channel token when the merchant typed a new one.
	 *
	 * @since 1.0.20
	 *
	 * @param string              $credential_id Credential key.
	 * @param array<string,mixed> $input         Raw input.
	 * @param string              $field         Form field name.
	 * @return void
	 */
	private function maybe_store_channel_secret( string $credential_id, array $input, string $field ): void {
		if ( ! isset( $input[ $field ] ) ) {
			return;
		}

		$value = trim( (string) $input[ $field ] );

		if ( '' === $value ) {
			return;
		}

		$this->credentials->set( $credential_id, $value );
	}

	/**
	 * Keeps digits from a WhatsApp number or phone ID.
	 *
	 * @since 1.0.20
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function sanitize_whatsapp_number( mixed $value ): string {
		$digits = preg_replace( '/\D+/', '', (string) $value );

		return is_string( $digits ) ? substr( $digits, 0, 20 ) : '';
	}

	/**
	 * Sanitizes a Telegram bot username.
	 *
	 * @since 1.0.20
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function sanitize_telegram_username( mixed $value ): string {
		$username = ltrim( sanitize_text_field( (string) $value ), '@' );

		return 1 === preg_match( '/^[A-Za-z0-9_]{5,32}$/', $username ) ? $username : '';
	}

	/**
	 * Keeps a channel secret, or the previous value when the field is blank.
	 *
	 * @since 1.0.20
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $current Saved value.
	 * @return string
	 */
	private function sanitize_channel_secret( mixed $value, string $current ): string {
		$clean = sanitize_text_field( (string) $value );

		return '' !== $clean ? substr( $clean, 0, 64 ) : $current;
	}

	/**
	 * Keeps a webhook signing secret, or the previous value when blank.
	 *
	 * @since 1.0.24
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $current Saved value.
	 * @return string
	 */
	private function sanitize_webhook_secret( mixed $value, string $current ): string {
		$clean = sanitize_text_field( (string) $value );

		return '' !== $clean ? substr( $clean, 0, 120 ) : $current;
	}

	/**
	 * Keeps only known webhook event names.
	 *
	 * @since 1.0.24
	 *
	 * @param mixed $value Posted events.
	 * @return string[]
	 */
	private function sanitize_webhook_events( mixed $value ): array {
		$allowed = array_keys( \WoassistcartAi\Webhooks\Webhook_Dispatcher::event_labels() );
		$clean   = array();

		foreach ( is_array( $value ) ? $value : array() as $event ) {
			$event = sanitize_text_field( (string) $event );

			if ( in_array( $event, $allowed, true ) ) {
				$clean[] = $event;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	private function sanitize_lead_fields( array $input ): array {
		return array(
			'lead_capture_enabled'  => ! empty( $input['lead_capture_enabled'] ),
			'lead_capture_required' => ! empty( $input['lead_capture_required'] ),
			'lead_capture_consent'  => ! empty( $input['lead_capture_consent'] ),
		);
	}

	/**
	 * Sanitizes guided selling keys from the main option form.
	 *
	 * @since 1.0.14
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function sanitize_guided_selling_fields( array $input ): array {
		$guided = new \WoassistcartAi\Sales\Guided_Selling( $this->settings, new \WoassistcartAi\Search\Intent_Extractor() );

		return array(
			'guided_selling_enabled' => ! empty( $input['guided_selling_enabled'] ),
			'sales_playbooks'        => $guided->sanitize_playbooks( $input['sales_playbooks'] ?? array() ),
		);
	}

	/**
	 * Sanitizes analytics keys from the main option form.
	 *
	 * @since 1.0.10
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function sanitize_analytics_fields( array $input ): array {
		return array(
			'analytics_enabled'        => ! empty( $input['analytics_enabled'] ),
			'analytics_attribution'    => ! empty( $input['analytics_attribution'] ),
			'analytics_window_days'    => $this->clamp_int( $input['analytics_window_days'] ?? 7, 1, 30 ),
			'analytics_retention_days' => $this->clamp_int( $input['analytics_retention_days'] ?? 90, 7, 365 ),
		);
	}
	/**
	 * Clamps an integer setting.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Minimum.
	 * @param int   $max   Maximum.
	 * @return int
	 */
	private function clamp_int( mixed $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Clamps a float setting.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $value Raw value.
	 * @param float $min   Minimum.
	 * @param float $max   Maximum.
	 * @return float
	 */
	private function clamp_float( mixed $value, float $min, float $max ): float {
		return max( $min, min( $max, (float) $value ) );
	}

	/**
	 * Truncates a sanitized text setting.
	 *
	 * @since 0.9.0
	 *
	 * @param string $value Raw value.
	 * @param int    $max   Maximum characters.
	 * @return string
	 */
	private function clamp_text( string $value, int $max ): string {
		$value = sanitize_text_field( $value );

		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}

		return $value;
	}

	/**
	 * Truncates a sanitized multi-line setting.
	 *
	 * @since 0.11.0
	 *
	 * @param string $value Raw value.
	 * @param int    $max   Maximum characters.
	 * @return string
	 */
	private function clamp_textarea( string $value, int $max ): string {
		$value = sanitize_textarea_field( $value );

		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}

		return $value;
	}

	/**
	 * Image attachment used as the chatbot avatar.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	private function sanitize_widget_avatar( mixed $value ): int {
		$id = absint( $value );

		if ( 1 > $id ) {
			return 0;
		}

		return wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * Widget launcher position.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function sanitize_widget_position( mixed $value ): string {
		$position = sanitize_key( (string) $value );

		return in_array( $position, array( 'bottom-right', 'bottom-left' ), true ) ? $position : 'bottom-right';
	}

	/**
	 * Catalog search mode.
	 *
	 * @since 0.10.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	/**
	 * Example chips, one phrase per line.
	 *
	 * @since 1.0.6
	 *
	 * @param mixed $value Raw textarea.
	 * @return string[]
	 */
	/**
	 * Sanitizes merchant synonym groups.
	 *
	 * @since 1.0.9
	 *
	 * @param mixed $value Raw textarea or list.
	 * @return string[]
	 */
	private function sanitize_synonym_lines( mixed $value ): array {
		if ( is_array( $value ) ) {
			$value = implode( "\n", $value );
		}

		$lines = preg_split( '/\r\n|\r|\n/', is_string( $value ) ? $value : '' );
		$lines = is_array( $lines ) ? $lines : array();
		$out   = array();

		foreach ( $lines as $line ) {
			$line = sanitize_text_field( (string) $line );

			if ( function_exists( 'mb_substr' ) ) {
				$line = mb_substr( $line, 0, 120 );
			} else {
				$line = substr( $line, 0, 120 );
			}

			if ( '' === $line || in_array( $line, $out, true ) ) {
				continue;
			}

			$out[] = $line;

			if ( count( $out ) >= 40 ) {
				break;
			}
		}

		return $out;
	}

	private function sanitize_nl_examples( mixed $value ): array {
		$lines = preg_split( '/\r\n|\r|\n/', is_string( $value ) ? $value : '' );
		$lines = is_array( $lines ) ? $lines : array();
		$out   = array();

		foreach ( $lines as $line ) {
			$line = sanitize_text_field( (string) $line );

			if ( function_exists( 'mb_substr' ) ) {
				$line = mb_substr( $line, 0, 80 );
			} else {
				$line = substr( $line, 0, 80 );
			}

			if ( '' === $line || in_array( $line, $out, true ) ) {
				continue;
			}

			$out[] = $line;

			if ( count( $out ) >= 8 ) {
				break;
			}
		}

		return $out;
	}

	private function sanitize_search_mode( mixed $value ): string {
		$mode = sanitize_key( (string) $value );

		return in_array( $mode, array( 'automatic', 'native', 'ai', 'hybrid' ), true ) ? $mode : 'automatic';
	}

	/**
	 * Widget hex color. Empty keeps the default look.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback hex, or empty to inherit.
	 * @return string
	 */
	private function sanitize_widget_hex( mixed $value, string $fallback ): string {
		$color = sanitize_text_field( (string) $value );

		if ( '' === $color ) {
			return $fallback;
		}

		return Settings::hex_color( $color, $fallback );
	}

	/**
	 * Widget accent hex color.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private function sanitize_widget_accent( mixed $value ): string {
		return $this->sanitize_widget_hex( $value, '#0073ee' );
	}

	/**
	 * One labeled pair of color pickers.
	 *
	 * @since 0.11.0
	 *
	 * @param string                              $option Option array name.
	 * @param string                              $title  Group title.
	 * @param array<string,array{0:string,1:string}> $fields Key => [label, value].
	 * @return void
	 */
	private function render_color_group( string $option, string $title, array $fields ): void {
		echo '<fieldset class="woassistcart-ai-color-group">';
		printf( '<legend>%s</legend>', esc_html( $title ) );
		foreach ( $fields as $key => $field ) {
			Ui::field_color( $option . '[' . $key . ']', $field[0], $field[1] );
		}
		echo '</fieldset>';
	}
}
