<?php
/**
 * Admin test chat.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Agent\Turn_Handler;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a store owner run one assistant question from settings and read the live answer.
 *
 * Uses the same turn handler as the storefront. Test conversations stay out of the inbox.
 *
 * @since 1.0.37
 */
final class Test_Chat {

	public const CHANNEL  = 'admin_test';
	public const META_KEY = 'woassistcart_ai_admin_test_conversation';
	public const ACTION   = 'woassistcart_ai_test_chat';
	public const RESET    = 'woassistcart_ai_test_chat_reset';

	/**
	 * Turns.
	 *
	 * @since 1.0.37
	 * @var Turn_Handler
	 */
	private Turn_Handler $turns;

	/**
	 * Sessions.
	 *
	 * @since 1.0.37
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.37
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.37
	 *
	 * @param Turn_Handler      $turns     Turn handler.
	 * @param Session_Manager   $sessions  Sessions.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct(
		Turn_Handler $turns,
		Session_Manager $sessions,
		Content_Sanitizer $sanitizer
	) {
		$this->turns     = $turns;
		$this->sessions  = $sessions;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Registers AJAX handlers.
	 *
	 * @since 1.0.37
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax_ask' ) );
		add_action( 'wp_ajax_' . self::RESET, array( $this, 'ajax_reset' ) );
	}

	/**
	 * Runs one test question.
	 *
	 * @since 1.0.37
	 *
	 * @return void
	 */
	public function ajax_ask(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		$message = isset( $_POST['message'] ) ? $this->sanitizer->strip_controls( sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().

		if ( '' === trim( $message ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Type a question to test.', 'woassistcart-ai' ),
				),
				400
			);
		}

		try {
			$actor        = $this->actor();
			$conversation = $this->conversation( $actor );
			$turn         = $this->turns->handle( $conversation, $actor, $message );
		} catch ( \Throwable $exception ) {
			wp_send_json_error(
				array(
					'message' => __( 'The test question could not be answered. Please try again.', 'woassistcart-ai' ),
				),
				500
			);
		}

		wp_send_json_success(
			array(
				'status'   => $turn->status,
				'text'     => $turn->text,
				'products' => $this->product_rows( $turn->products ),
			)
		);
	}

	/**
	 * Starts a fresh test conversation.
	 *
	 * @since 1.0.37
	 *
	 * @return void
	 */
	public function ajax_reset(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		delete_user_meta( get_current_user_id(), self::META_KEY );
		$this->conversation( $this->actor() );

		wp_send_json_success(
			array(
				'message' => __( 'Test chat cleared.', 'woassistcart-ai' ),
			)
		);
	}

	/**
	 * Current or new admin test conversation.
	 *
	 * @since 1.0.37
	 *
	 * @param Actor $actor Admin actor.
	 * @return Conversation
	 */
	public function conversation( Actor $actor ): Conversation {
		$user_id = $actor->user_id;
		$uuid    = $user_id > 0 ? (string) get_user_meta( $user_id, self::META_KEY, true ) : '';

		if ( '' !== $uuid ) {
			try {
				$existing = $this->sessions->get_owned( $uuid, $actor );

				if ( self::CHANNEL === $existing->channel ) {
					return $existing;
				}
			} catch ( \Throwable $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Start a fresh test conversation.
				unset( $exception );
			}
		}

		$conversation = $this->sessions->start(
			$actor,
			self::CHANNEL,
			array( 'admin_test' => true ),
			false
		);

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, self::META_KEY, $conversation->uuid );
		}

		return $conversation;
	}

	/**
	 * Capability and nonce.
	 *
	 * @since 1.0.37
	 *
	 * @return bool
	 */
	private function authorize(): bool {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to run a test chat.', 'woassistcart-ai' ),
				),
				403
			);

			return false;
		}

		check_ajax_referer( Ajax::NONCE, 'nonce' );

		return true;
	}

	/**
	 * Logged-in store owner.
	 *
	 * @since 1.0.37
	 *
	 * @return Actor
	 */
	private function actor(): Actor {
		return Actor::customer( get_current_user_id() );
	}

	/**
	 * Compact product rows for the admin result.
	 *
	 * @since 1.0.37
	 *
	 * @param array<int,array<string,mixed>> $products Turn products.
	 * @return array<int,array<string,string>>
	 */
	private function product_rows( array $products ): array {
		$out = array();

		foreach ( $products as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$name = isset( $product['name'] ) ? $this->sanitizer->sanitize( (string) $product['name'], 180 ) : '';

			if ( '' === $name ) {
				continue;
			}

			$price = '';

			if ( isset( $product['price'] ) && is_scalar( $product['price'] ) ) {
				$price = html_entity_decode( wp_strip_all_tags( (string) $product['price'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}

			$stock = isset( $product['stock_status'] ) ? sanitize_key( (string) $product['stock_status'] ) : '';

			$out[] = array(
				'name'  => $name,
				'price' => $price,
				'stock' => $stock,
			);
		}

		return $out;
	}
}
