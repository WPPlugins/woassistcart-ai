<?php
/**
 * First-chat privacy consent.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Privacy;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Requires a shopper to accept a privacy notice before the first storefront chat.
 *
 * @since 1.0.41
 */
final class Chat_Consent {

	public const META_KEY = 'privacy_consent_at';

	/**
	 * Settings.
	 *
	 * @since 1.0.41
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Conversations.
	 *
	 * @since 1.0.41
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Constructor.
	 *
	 * @since 1.0.41
	 *
	 * @param Settings                          $settings      Settings.
	 * @param Conversation_Repository_Interface $conversations Conversations.
	 */
	public function __construct( Settings $settings, Conversation_Repository_Interface $conversations ) {
		$this->settings      = $settings;
		$this->conversations = $conversations;
	}

	/**
	 * Whether the storefront chat must collect consent.
	 *
	 * @since 1.0.41
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'chat_consent_enabled', false );
	}

	/**
	 * Widget payload.
	 *
	 * @since 1.0.41
	 *
	 * @param string $code Language code.
	 * @return array{enabled:bool,text:string,policyUrl:string,policyLabel:string}
	 */
	public function widget_payload( string $code ): array {
		$custom = trim( $this->settings->get_string( 'chat_consent_text', '' ) );
		$text   = '' !== $custom ? $custom : Shopper_Copy::get( $code, 'chat_consent' );
		$url    = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';

		return array(
			'enabled'     => $this->enabled(),
			'text'        => $text,
			'policyUrl'   => $url,
			'policyLabel' => Shopper_Copy::get( $code, 'chat_consent_policy' ),
		);
	}

	/**
	 * Whether the request includes an accepted consent flag.
	 *
	 * @since 1.0.41
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function accepted_request( \WP_REST_Request $request ): bool {
		$raw = $request->get_param( 'privacy_consent' );

		return true === $raw || 1 === $raw || '1' === $raw || 'true' === $raw;
	}

	/**
	 * Whether this conversation already recorded consent.
	 *
	 * @since 1.0.41
	 *
	 * @param Conversation $conversation Conversation.
	 * @return bool
	 */
	public function stamped( Conversation $conversation ): bool {
		return ! empty( $conversation->meta[ self::META_KEY ] );
	}

	/**
	 * Records consent on the conversation.
	 *
	 * @since 1.0.41
	 *
	 * @param Conversation $conversation Conversation.
	 * @return void
	 */
	public function stamp( Conversation $conversation ): void {
		if ( $this->stamped( $conversation ) ) {
			return;
		}

		$this->conversations->merge_meta(
			$conversation->uuid,
			array( self::META_KEY => time() )
		);
	}

	/**
	 * Error returned when consent is required and missing.
	 *
	 * @since 1.0.41
	 *
	 * @return \WP_Error
	 */
	public function missing_error(): \WP_Error {
		return new \WP_Error(
			'woassistcart_ai_consent_required',
			__( 'Please accept the chat privacy notice before sending a message.', 'woassistcart-ai' ),
			array( 'status' => 403 )
		);
	}
}
