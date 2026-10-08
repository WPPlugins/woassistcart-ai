<?php
/**
 * Typed settings access.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

defined( 'ABSPATH' ) || exit;

/**
 * Typed read/write access to the plugin's options.
 *
 * Few options, each a structured array. Only the small, hot option is
 * autoloaded; anything holding secrets or bulk configuration is not, so a
 * store's every page load does not carry provider config it will not use.
 *
 * @since 0.2.0
 */
final class Settings {

	/**
	 * Hot, autoloaded option: feature switches and limits.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_MAIN = 'woassistcart_ai_settings';

	/**
	 * Per-provider configuration. Not autoloaded.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_PROVIDERS = 'woassistcart_ai_provider_settings';

	/**
	 * Encrypted provider credentials. Not autoloaded, never exposed via REST.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_CREDENTIALS = 'woassistcart_ai_credentials';

	/**
	 * Prompt persona and owner-supplied text. Not autoloaded.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_PROMPTS = 'woassistcart_ai_prompts';

	/**
	 * Per-tool enablement and overrides. Not autoloaded.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_TOOLS = 'woassistcart_ai_tool_settings';

	/**
	 * Installed schema version. Autoloaded (read on every admin request).
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_DB_VERSION = 'woassistcart_ai_db_version';

	/**
	 * Cache namespace version, bumped to invalidate everything atomically.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_CACHE_VERSION = 'woassistcart_ai_cache_version';

	/**
	 * Site-specific salt used for guest identity hashing and token signing.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const OPTION_IDENTITY_SALT = 'woassistcart_ai_identity_salt';

	/**
	 * Default chat header name when the merchant leaves Chatbot Name blank.
	 *
	 * @since 0.11.0
	 * @var string
	 */
	public const DEFAULT_WIDGET_TITLE = 'WoAssistCart AI';

	/**
	 * Default first assistant message when Welcome Message is blank.
	 *
	 * @since 0.11.0
	 * @var string
	 */
	public const DEFAULT_WIDGET_GREETING = 'Hello! How can I help you today?';

	/**
	 * In-request memo of option values.
	 *
	 * @since 0.2.0
	 * @var array<string,array<string,mixed>>
	 */
	private array $memo = array();

	/**
	 * Returns the defaults for the main option.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public static function main_defaults(): array {
		return array(
			'enabled'                      => true,
			'transport'                    => 'post',
			'log_level'                    => 'warning',
			'verbose_provider_logging'     => false,
			'conversation_ttl'             => DAY_IN_SECONDS,
			'retention_days'               => 90,
			'audit_retention_days'         => 365,
			'max_message_length'           => 1000,
			'rate_limit_window'            => 5 * MINUTE_IN_SECONDS,
			'rate_limit_message'           => 20,
			'rate_limit_mutate'            => 10,
			'rate_limit_confirm'           => 20,
			'daily_token_budget'           => 200000,
			'remove_all_data_on_uninstall' => false,
			'sales_agent_enabled'          => true,
			'sales_ask_clarifying'         => true,
			'ai_language'                  => 'auto',
			'ai_language_remember'         => true,
			'ai_fallback_messages'         => array(),
			'widget_floating'              => true,
			'widget_position'              => 'bottom-right',
			'widget_title'                 => '',
			'widget_greeting'              => '',
			'widget_avatar'                => 0,
			'widget_accent'                => '#0073ee',
			'widget_color_user'            => '',
			'widget_color_user_text'       => '',
			'widget_color_assistant'       => '',
			'widget_color_assistant_text'  => '',
			'widget_color_send'            => '',
			'widget_color_send_text'       => '',
			'widget_color_launcher'        => '',
			'widget_color_launcher_icon'   => '',
			'quick_actions'                => \WoassistcartAi\Frontend\Quick_Actions::defaults(),
			'search_mode'                  => 'automatic',
			'nl_search_enabled'            => true,
			'nl_search_icon'               => true,
			'nl_search_heading'            => '',
			'nl_search_description'        => '',
			'nl_search_examples'           => array(),
			'nl_search_per_page'           => 8,
			'nl_search_explain'            => true,
		) + self::search_defaults() + self::recommendation_defaults() + self::recovery_defaults() + self::analytics_defaults();
	}

	/**
	 * Hybrid search defaults.
	 *
	 * @since 0.13.0
	 *
	 * @return array<string,mixed>
	 */
	public static function search_defaults(): array {
		return array(
			'search_ai_intent'            => true,
			'search_ai_complex_only'      => true,
			'search_min_query_length'     => 4,
			'search_max_results'          => 8,
			'search_include_out_of_stock' => false,
			'search_match_explanation'    => true,
			'search_intent_cache_hours'   => 6,
			'search_fallback_enabled'     => true,
			'search_ai_timeout'           => 0,
			'dynamic_search_examples'     => true,
		);
	}

	/**
	 * Upsell and cross-sell defaults.
	 *
	 * @since 0.14.0
	 *
	 * @return array<string,mixed>
	 */
	public static function recommendation_defaults(): array {
		return array(
			'rec_enabled'      => true,
			'rec_max_results'  => 3,
			'rec_product_page' => true,
			'rec_cart'         => true,
			'rec_chat'         => true,
			'rec_ai_intent'    => true,
		);
	}

	/**
	 * Abandoned-cart recovery defaults. Kept separate so the main option stays readable.
	 *
	 * @since 0.12.0
	 *
	 * @return array<string,mixed>
	 */
	public static function recovery_defaults(): array {
		return array(
			'cart_recovery_enabled'            => false,
			'cart_recovery_threshold_minutes'  => 60,
			'cart_recovery_min_value'          => '0',
			'cart_recovery_campaign_days'      => 7,
			'cart_recovery_max_emails'         => 1,
			'cart_recovery_ai_enabled'         => false,
			'cart_recovery_tone'               => 'friendly',
			'cart_recovery_instructions'       => '',
			'cart_recovery_from_name'          => '',
			'cart_recovery_from_email'         => '',
			'cart_recovery_subject'            => '',
			'cart_recovery_header'             => '',
			'cart_recovery_body'               => '',
			'cart_recovery_cta'                => '',
			'cart_recovery_footer'             => '',
			'cart_recovery_logo'               => 0,
			'cart_recovery_brand_color'        => '',
			'cart_recovery_redirect'           => 'cart',
			'cart_recovery_custom_url'         => '',
			'cart_recovery_require_consent'    => true,
			'cart_recovery_retention_days'     => 90,
			'cart_recovery_batch_size'         => 25,
			'cart_recovery_cron_minutes'       => 15,
			'cart_recovery_debug'              => false,
			'cart_recovery_ai_log'             => false,
			'cart_recovery_step2_enabled'      => false,
			'cart_recovery_step2_delay_hours'  => 24,
			'cart_recovery_step2_ai'           => true,
			'cart_recovery_step2_instructions' => '',
			'cart_recovery_step3_enabled'      => false,
			'cart_recovery_step3_delay_hours'  => 48,
			'cart_recovery_step3_ai'           => true,
			'cart_recovery_step3_instructions' => '',
		);
	}

	/**
	 * Commerce analytics defaults.
	 *
	 * @since 0.15.0
	 *
	 * @return array<string,mixed>
	 */
	public static function analytics_defaults(): array {
		return array(
			'analytics_enabled'        => true,
			'analytics_attribution'    => true,
			'analytics_window_days'    => 7,
			'analytics_retention_days' => 90,
		);
	}

	/**
	 * Returns the defaults for the provider option.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public static function provider_defaults(): array {
		return array(
			'primary'           => '',
			'fallback'          => '',
			'model'             => '',
			'temperature'       => 0.2,
			'max_output_tokens' => 1024,
			'timeout'           => 30,
			'base_url'          => '',
			'allow_local_host'  => false,
		);
	}

	/**
	 * Creates any missing option with its default value.
	 *
	 * Uses `add_option()` rather than `update_option()` so re-activating never
	 * overwrites a store's configuration. The identity salt is created here so
	 * the first conversation token is not signed with a salt generated inside a
	 * concurrent request.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function install_defaults(): void {
		add_option( self::OPTION_MAIN, self::main_defaults(), '', true );
		add_option( self::OPTION_PROVIDERS, self::provider_defaults(), '', false );
		add_option( self::OPTION_CREDENTIALS, array(), '', false );
		add_option( self::OPTION_PROMPTS, array(), '', false );
		add_option( self::OPTION_TOOLS, array(), '', false );
		add_option( self::OPTION_CACHE_VERSION, 1, '', true );

		$salt = get_option( self::OPTION_IDENTITY_SALT, '' );

		if ( ! is_string( $salt ) || 32 > strlen( $salt ) ) {
			update_option( self::OPTION_IDENTITY_SALT, self::generate_salt(), false );
		}

		\WoassistcartAi\Frontend\Quick_Actions::maybe_seed();
	}

	/**
	 * Reads one value from the main option.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Returned when the key is absent.
	 * @return mixed
	 */
	public function get( string $key, mixed $default_value = null ): mixed {
		$all = $this->all();

		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}

		return $default_value;
	}

	/**
	 * Reads a boolean setting.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key           Setting key.
	 * @param bool   $default_value Fallback value.
	 * @return bool
	 */
	public function get_bool( string $key, bool $default_value = false ): bool {
		return (bool) $this->get( $key, $default_value );
	}

	/**
	 * Reads an integer setting.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key           Setting key.
	 * @param int    $default_value Fallback value.
	 * @return int
	 */
	public function get_int( string $key, int $default_value = 0 ): int {
		return (int) $this->get( $key, $default_value );
	}

	/**
	 * Reads a string setting.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key           Setting key.
	 * @param string $default_value Fallback value.
	 * @return string
	 */
	public function get_string( string $key, string $default_value = '' ): string {
		return (string) $this->get( $key, $default_value );
	}

	/**
	 * Returns the whole main option merged over its defaults.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		return $this->read( self::OPTION_MAIN, self::main_defaults() );
	}

	/**
	 * Returns the provider option merged over its defaults.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function providers(): array {
		return $this->read( self::OPTION_PROVIDERS, self::provider_defaults() );
	}

	/**
	 * Returns the prompt option.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function prompts(): array {
		return $this->read(
			self::OPTION_PROMPTS,
			array(
				'persona'    => '',
				'tone'       => 'friendly',
				'custom'     => '',
				'store_note' => '',
			)
		);
	}

	/**
	 * Returns per-tool settings.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function tools(): array {
		return $this->read( self::OPTION_TOOLS, array() );
	}

	/**
	 * Writes values into an option, merging over what is already stored.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $option Option name; must be one of this class's constants.
	 * @param array<string,mixed> $values Values to merge.
	 * @return bool
	 */
	public function update( string $option, array $values ): bool {
		if ( ! in_array( $option, $this->writable_options(), true ) ) {
			return false;
		}

		$merged = array_merge( $this->read( $option, array() ), $values );

		unset( $this->memo[ $option ] );

		return update_option( $option, $merged, self::OPTION_MAIN === $option );
	}

	/**
	 * Whether a named tool is enabled. Tools default to enabled when unset.
	 *
	 * @since 0.3.0
	 *
	 * @param string $name Tool name.
	 * @return bool
	 */
	public function is_tool_enabled( string $name ): bool {
		$tools = $this->tools();
		$name  = sanitize_key( $name );

		if ( '' === $name ) {
			return false;
		}

		if ( ! isset( $tools[ $name ] ) || ! is_array( $tools[ $name ] ) ) {
			return true;
		}

		if ( ! array_key_exists( 'enabled', $tools[ $name ] ) ) {
			return true;
		}

		return (bool) $tools[ $name ]['enabled'];
	}

	/**
	 * Whether the assistant is enabled for a given context.
	 *
	 * @since 0.2.0
	 *
	 * @param string $context Context label, e.g. `rest`, `widget`, `admin`.
	 * @return bool
	 */
	public function is_enabled( string $context = 'rest' ): bool {
		$enabled = $this->get_bool( 'enabled', true );

		/**
		 * Filters whether the assistant is enabled.
		 *
		 * @since 0.2.0
		 *
		 * @param bool   $enabled Whether the assistant is enabled.
		 * @param string $context Context label.
		 */
		return (bool) apply_filters( 'woassistcart_ai_is_enabled', $enabled, $context );
	}

	/**
	 * Whether the sales-agent playbook is active.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function is_sales_agent_enabled(): bool {
		return $this->get_bool( 'sales_agent_enabled', true );
	}

	/**
	 * Whether catalog browse waits for budget and priority on a broad need.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public function sales_ask_clarifying(): bool {
		return $this->is_sales_agent_enabled() && $this->get_bool( 'sales_ask_clarifying', true );
	}

	/**
	 * Merchant AI response language: `auto` or an allow-listed ISO code.
	 *
	 * @since 0.16.0
	 *
	 * @return string
	 */
	public function ai_language(): string {
		return \WoassistcartAi\Language\Language_Catalog::sanitize_setting( $this->get_string( 'ai_language', 'auto' ) );
	}

	/**
	 * Whether the detected shopper language is stored on the conversation.
	 *
	 * @since 0.16.0
	 *
	 * @return bool
	 */
	public function remembers_ai_language(): bool {
		return $this->get_bool( 'ai_language_remember', true );
	}

	/**
	 * Merchant fallback-message overrides. Empty means built-in defaults.
	 *
	 * @since 0.16.1
	 *
	 * @return array<string,array<string,string>>
	 */
	public function fallback_message_overrides(): array {
		$raw = $this->get( 'ai_fallback_messages', array() );

		return \WoassistcartAi\Language\Fallback_Messages::sanitize_overrides( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Catalog search strategy.
	 *
	 * @since 0.10.0
	 *
	 * @return string automatic|native|ai|hybrid
	 */
	public function search_mode(): string {
		$mode    = sanitize_key( $this->get_string( 'search_mode', 'automatic' ) );
		$allowed = array( 'automatic', 'native', 'ai', 'hybrid' );

		return in_array( $mode, $allowed, true ) ? $mode : 'automatic';
	}

	/**
	 * Public appearance values for the storefront widget.
	 *
	 * Empty per-section colors fall back to the current default look: user,
	 * send and launcher follow the accent; assistant uses a white bubble.
	 *
	 * @since 0.9.0
	 *
	 * @return array<string,mixed>
	 */
	public function widget_appearance(): array {
		$position = $this->get_string( 'widget_position', 'bottom-right' );
		$accent   = self::hex_color( $this->get_string( 'widget_accent', '#0073ee' ), '#0073ee' );

		if ( ! in_array( $position, array( 'bottom-right', 'bottom-left' ), true ) ) {
			$position = 'bottom-right';
		}

		$user      = self::hex_color( $this->get_string( 'widget_color_user', '' ), '' );
		$send      = self::hex_color( $this->get_string( 'widget_color_send', '' ), '' );
		$launcher  = self::hex_color( $this->get_string( 'widget_color_launcher', '' ), '' );
		$assistant = self::hex_color( $this->get_string( 'widget_color_assistant', '' ), '' );

		$title    = $this->get_string( 'widget_title', '' );
		$greeting = $this->get_string( 'widget_greeting', '' );

		return array(
			'floating'      => $this->get_bool( 'widget_floating', true ),
			'position'      => $position,
			'title'         => '' !== $title ? $title : self::default_widget_title(),
			'greeting'      => '' !== $greeting ? $greeting : self::default_widget_greeting(),
			'avatar'        => $this->widget_avatar_url(),
			'accent'        => $accent,
			'user'          => '' !== $user ? $user : $accent,
			'userText'      => self::hex_color( $this->get_string( 'widget_color_user_text', '' ), '#ffffff' ),
			'assistant'     => '' !== $assistant ? $assistant : '#ffffff',
			'assistantText' => self::hex_color( $this->get_string( 'widget_color_assistant_text', '' ), '#111111' ),
			'send'          => '' !== $send ? $send : $accent,
			'sendText'      => self::hex_color( $this->get_string( 'widget_color_send_text', '' ), '#ffffff' ),
			'launcher'      => '' !== $launcher ? $launcher : $accent,
			'launcherIcon'  => self::hex_color( $this->get_string( 'widget_color_launcher_icon', '' ), '#ffffff' ),
		);
	}

	/**
	 * Translated default chatbot name.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public static function default_widget_title(): string {
		return __( 'WoAssistCart AI', 'woassistcart-ai' );
	}

	/**
	 * Translated default welcome message.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public static function default_widget_greeting(): string {
		return __( 'Hello! How can I help you today?', 'woassistcart-ai' );
	}

	/**
	 * Factory hex values for the widget color sections.
	 *
	 * Reset persists these, rather than leaving fields empty.
	 *
	 * @since 0.11.1
	 *
	 * @return array<string,string>
	 */
	public static function default_widget_colors(): array {
		return array(
			'widget_color_user'           => '#0073ee',
			'widget_color_user_text'      => '#ffffff',
			'widget_color_assistant'      => '#ffffff',
			'widget_color_assistant_text' => '#111111',
			'widget_color_send'           => '#0073ee',
			'widget_color_send_text'      => '#ffffff',
			'widget_color_launcher'       => '#0073ee',
			'widget_color_launcher_icon'  => '#ffffff',
		);
	}

	/**
	 * Accepts a 6-digit hex color, otherwise returns the fallback.
	 *
	 * @since 0.11.0
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback hex, or empty.
	 * @return string
	 */
	public static function hex_color( mixed $value, string $fallback ): string {
		$color = is_string( $value ) ? trim( $value ) : '';

		if ( 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
			return strtolower( $color );
		}

		if ( '' !== $fallback && 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $fallback ) ) {
			return strtolower( $fallback );
		}

		return $fallback;
	}

	/**
	 * Public URL for the chatbot avatar, if one is set.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	private function widget_avatar_url(): string {
		$id = $this->get_int( 'widget_avatar', 0 );

		if ( 1 > $id || ! function_exists( 'wp_get_attachment_image_url' ) ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, 'thumbnail' );

		return is_string( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Returns the conversation activity TTL in seconds.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function conversation_ttl(): int {
		$ttl = $this->get_int( 'conversation_ttl', DAY_IN_SECONDS );

		/**
		 * Filters the conversation activity TTL.
		 *
		 * @since 0.2.0
		 *
		 * @param int $ttl Seconds of inactivity before a conversation expires.
		 */
		$ttl = (int) apply_filters( 'woassistcart_ai_conversation_ttl', $ttl );

		return max( 5 * MINUTE_IN_SECONDS, min( 30 * DAY_IN_SECONDS, $ttl ) );
	}

	/**
	 * Returns the retention window in days for a data type.
	 *
	 * @since 0.2.0
	 *
	 * @param string $data_type One of `conversations`, `usage`, `audit`.
	 * @return int
	 */
	public function retention_days( string $data_type = 'conversations' ): int {
		if ( 'audit' === $data_type ) {
			$days = $this->get_int( 'audit_retention_days', 365 );
		} else {
			$days = $this->get_int( 'retention_days', 90 );
		}

		/**
		 * Filters the retention window for a data type.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $days      Retention window in days.
		 * @param string $data_type Data type being purged.
		 */
		$days = (int) apply_filters( 'woassistcart_ai_retention_days', $days, $data_type );

		// Audit retention is the compliance artifact, so it may be raised but never lowered below a year.
		$floor = 'audit' === $data_type ? 365 : 7;

		return max( $floor, min( 730, $days ) );
	}

	/**
	 * Returns the site-specific identity salt, creating it if absent.
	 *
	 * Used to hash guest identifiers and to sign conversation tokens. Raw IP
	 * addresses are never stored anywhere in this plugin; only salted hashes
	 * derived with this value are.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function identity_salt(): string {
		$salt = get_option( self::OPTION_IDENTITY_SALT, '' );

		if ( is_string( $salt ) && 32 <= strlen( $salt ) ) {
			return $salt;
		}

		$salt = self::generate_salt();

		update_option( self::OPTION_IDENTITY_SALT, $salt, false );

		return $salt;
	}

	/**
	 * Generates a new random salt.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function generate_salt(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Returns the cache namespace version.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function cache_version(): int {
		return max( 1, (int) get_option( self::OPTION_CACHE_VERSION, 1 ) );
	}

	/**
	 * Bumps the cache namespace version, invalidating every cached key at once.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function bump_cache_version(): void {
		update_option( self::OPTION_CACHE_VERSION, $this->cache_version() + 1, true );
	}

	/**
	 * Returns every option name this plugin owns.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public static function all_option_names(): array {
		return array(
			self::OPTION_MAIN,
			self::OPTION_PROVIDERS,
			self::OPTION_CREDENTIALS,
			self::OPTION_PROMPTS,
			self::OPTION_TOOLS,
			self::OPTION_DB_VERSION,
			self::OPTION_CACHE_VERSION,
			self::OPTION_IDENTITY_SALT,
		);
	}

	/**
	 * Clears the in-request memo.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function flush_memo(): void {
		$this->memo = array();
	}

	/**
	 * Options this class is allowed to write.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	private function writable_options(): array {
		return array(
			self::OPTION_MAIN,
			self::OPTION_PROVIDERS,
			self::OPTION_PROMPTS,
			self::OPTION_TOOLS,
		);
	}

	/**
	 * Reads and memoizes an option, merged over defaults.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $option   Option name.
	 * @param array<string,mixed> $defaults Default values.
	 * @return array<string,mixed>
	 */
	private function read( string $option, array $defaults ): array {
		if ( isset( $this->memo[ $option ] ) ) {
			return $this->memo[ $option ];
		}

		$stored = get_option( $option, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$this->memo[ $option ] = array_merge( $defaults, $stored );

		if ( self::OPTION_MAIN === $option ) {
			$actions = $this->memo[ $option ]['quick_actions'] ?? null;
			if ( ! is_array( $actions ) || array() === $actions ) {
				$this->memo[ $option ]['quick_actions'] = \WoassistcartAi\Frontend\Quick_Actions::defaults();
			}
		}

		return $this->memo[ $option ];
	}
}
