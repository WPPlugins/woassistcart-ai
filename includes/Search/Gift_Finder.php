<?php
/**
 * Three-question gift finder.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Asks who the gift is for, the budget, and the occasion, then searches WooCommerce.
 *
 * This does not use sales playbooks. Product cards still come from the live catalog.
 *
 * @since 1.0.32
 */
final class Gift_Finder {

	private const META_KEY = 'gift_finder';

	/**
	 * Settings.
	 *
	 * @since 1.0.32
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Conversations.
	 *
	 * @since 1.0.32
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Constructor.
	 *
	 * @since 1.0.32
	 *
	 * @param Settings                           $settings      Settings.
	 * @param Conversation_Repository_Interface  $conversations Conversations.
	 */
	public function __construct( Settings $settings, Conversation_Repository_Interface $conversations ) {
		$this->settings      = $settings;
		$this->conversations = $conversations;
	}

	/**
	 * Whether gift finder is on.
	 *
	 * @since 1.0.32
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'gift_finder_enabled', false );
	}

	/**
	 * Whether this conversation is waiting for a gift-finder answer.
	 *
	 * @since 1.0.32
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return bool
	 */
	public function is_active( string $conversation_uuid ): bool {
		$state = $this->state( $conversation_uuid );

		return isset( $state['step'] ) && (int) $state['step'] > 0;
	}

	/**
	 * Whether the shopper asked to start gift finder.
	 *
	 * @since 1.0.32
	 *
	 * @param string $message Shopper message.
	 * @return bool
	 */
	public function looks_like_start( string $message ): bool {
		$text = mb_strtolower( trim( $message ) );

		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:gift finder|find (?:a |me a )?gift|gift ideas?|help me (?:find|choose) a gift)\b/i',
			$text
		) || (bool) preg_match( '/(?:গিফট ফাইন্ডার|উপহার খুঁজ|উপহার খুঁজে)/u', $text );
	}

	/**
	 * Next gift-finder action for this message.
	 *
	 * @since 1.0.32
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param string $message           Shopper message.
	 * @param string $language          Response language.
	 * @return array{action:string,text?:string,query?:string,max_price?:float|null}|null
	 */
	public function next( string $conversation_uuid, string $message, string $language ): ?array {
		$start  = $this->looks_like_start( $message );
		$active = $this->is_active( $conversation_uuid );

		if ( ! $start && ! $active ) {
			return null;
		}

		if ( ! $this->is_enabled() ) {
			return array(
				'action' => 'ask',
				'text'   => Shopper_Copy::get( $language, 'gift_finder_off' ),
			);
		}

		if ( $active && ! $start && $this->looks_like_new_search( $message ) ) {
			$this->clear( $conversation_uuid );
			return null;
		}

		if ( $start ) {
			$this->save(
				$conversation_uuid,
				array(
					'step'      => 1,
					'recipient' => '',
					'budget'    => '',
					'occasion'  => '',
				)
			);

			return array(
				'action' => 'ask',
				'text'   => Shopper_Copy::get( $language, 'gift_finder_who' ),
			);
		}

		$state  = $this->state( $conversation_uuid );
		$step   = isset( $state['step'] ) ? (int) $state['step'] : 0;
		$answer = trim( $message );

		if ( 1 === $step ) {
			$state['recipient'] = $answer;
			$state['step']      = 2;
			$this->save( $conversation_uuid, $state );

			return array(
				'action' => 'ask',
				'text'   => Shopper_Copy::get( $language, 'gift_finder_budget' ),
			);
		}

		if ( 2 === $step ) {
			$state['budget'] = $answer;
			$state['step']   = 3;
			$this->save( $conversation_uuid, $state );

			return array(
				'action' => 'ask',
				'text'   => Shopper_Copy::get( $language, 'gift_finder_occasion' ),
			);
		}

		$state['occasion'] = $answer;
		$query             = $this->search_query( $state );
		$max_price         = $this->budget_amount( (string) ( $state['budget'] ?? '' ) );
		$this->clear( $conversation_uuid );

		return array(
			'action'    => 'search',
			'query'     => $query,
			'max_price' => $max_price,
			'text'      => Shopper_Copy::get( $language, 'gift_finder_results' ),
		);
	}

	/**
	 * Current gift-finder state.
	 *
	 * @since 1.0.32
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return array<string,mixed>
	 */
	private function state( string $conversation_uuid ): array {
		if ( '' === $conversation_uuid ) {
			return array();
		}

		$conversation = $this->conversations->find( $conversation_uuid );

		if ( ! $conversation || ! isset( $conversation->meta[ self::META_KEY ] ) || ! is_array( $conversation->meta[ self::META_KEY ] ) ) {
			return array();
		}

		return $conversation->meta[ self::META_KEY ];
	}

	/**
	 * Stores gift-finder state.
	 *
	 * @since 1.0.32
	 *
	 * @param string              $conversation_uuid Conversation UUID.
	 * @param array<string,mixed> $state             State.
	 * @return void
	 */
	private function save( string $conversation_uuid, array $state ): void {
		if ( '' === $conversation_uuid ) {
			return;
		}

		$this->conversations->merge_meta(
			$conversation_uuid,
			array( self::META_KEY => $state )
		);
	}

	/**
	 * Clears gift-finder state.
	 *
	 * @since 1.0.32
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return void
	 */
	private function clear( string $conversation_uuid ): void {
		$this->save(
			$conversation_uuid,
			array(
				'step'      => 0,
				'recipient' => '',
				'budget'    => '',
				'occasion'  => '',
			)
		);
	}

	/**
	 * Named product searches should leave gift finder.
	 *
	 * @since 1.0.32
	 *
	 * @param string $message Shopper message.
	 * @return bool
	 */
	private function looks_like_new_search( string $message ): bool {
		$text = mb_strtolower( trim( $message ) );

		if ( preg_match( '/\bpolo\b/i', $text ) ) {
			return true;
		}

		return (bool) preg_match( '/\b(?:search|find|show me|do you have)\b/i', $text )
			&& ! $this->looks_like_start( $message );
	}

	/**
	 * Catalog query from the three answers.
	 *
	 * @since 1.0.32
	 *
	 * @param array<string,mixed> $state Answers.
	 * @return string
	 */
	private function search_query( array $state ): string {
		$parts = array();

		foreach ( array( 'recipient', 'occasion' ) as $key ) {
			$value = isset( $state[ $key ] ) ? trim( (string) $state[ $key ] ) : '';
			$value = preg_replace( '/\b(?:a|an|the|for|my|gift|present|someone|anyone)\b/i', ' ', $value ) ?? $value;
			$value = trim( preg_replace( '/\s+/u', ' ', $value ) ?? $value );

			if ( '' !== $value && ! preg_match( '/^(?:friend|him|her|them|anyone|someone|birthday|holiday|occasion)$/i', $value ) ) {
				$parts[] = $value;
			}
		}

		return trim( implode( ' ', $parts ) );
	}

	/**
	 * Budget amount from the shopper answer.
	 *
	 * @since 1.0.32
	 *
	 * @param string $answer Budget answer.
	 * @return float|null
	 */
	private function budget_amount( string $answer ): ?float {
		if ( preg_match( '/([0-9]+(?:[.,][0-9]{1,2})?)/', $answer, $match ) ) {
			return (float) str_replace( ',', '.', $match[1] );
		}

		return null;
	}
}
