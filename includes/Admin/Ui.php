<?php
/**
 * Namespaced admin markup primitives.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Shared HTML for the plugin admin shell.
 *
 * Every class and data attribute is prefixed so these styles cannot leak into
 * the rest of wp-admin.
 *
 * @since 0.6.1
 */
final class Ui {

	/**
	 * Renders an inline SVG icon.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name Icon name.
	 * @return string
	 */
	public static function icon( string $name ): string {
		$paths = self::icon_paths();

		if ( ! isset( $paths[ $name ] ) ) {
			$name = 'settings';
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Opens a settings card.
	 *
	 * @since 0.6.1
	 *
	 * @param string $title       Card title.
	 * @param string $description Optional description.
	 * @param string $icon        Optional icon name.
	 * @param string $extra_class Extra CSS class.
	 * @return void
	 */
	public static function card_open( string $title = '', string $description = '', string $icon = '', string $extra_class = '' ): void {
		printf(
			'<section class="woassistcart-ai-card %s">',
			esc_attr( $extra_class )
		);

		if ( '' === $title ) {
			echo '<div class="woassistcart-ai-card-body">';

			return;
		}

		echo '<header class="woassistcart-ai-card-header">';

		if ( '' !== $icon ) {
			printf(
				'<span class="woassistcart-ai-card-icon">%s</span>',
				self::icon( $icon ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
			);
		}

		echo '<div class="woassistcart-ai-card-heading">';
		printf( '<h2>%s</h2>', esc_html( $title ) );

		if ( '' !== $description ) {
			printf( '<p>%s</p>', esc_html( $description ) );
		}

		echo '</div></header><div class="woassistcart-ai-card-body">';
	}

	/**
	 * Closes a settings card.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	public static function card_close(): void {
		echo '</div></section>';
	}

	/**
	 * Renders a typed notice.
	 *
	 * @since 0.6.1
	 *
	 * @param string $type    One of info, success, warning, error.
	 * @param string $message Message text.
	 * @param string $label   Visible type label for screen readers and color-independent meaning.
	 * @return void
	 */
	public static function notice( string $type, string $message, string $label = '' ): void {
		$type = in_array( $type, array( 'info', 'success', 'warning', 'error' ), true ) ? $type : 'info';

		if ( '' === $label ) {
			$labels = array(
				'info'    => __( 'Information', 'woassistcart-ai' ),
				'success' => __( 'Success', 'woassistcart-ai' ),
				'warning' => __( 'Warning', 'woassistcart-ai' ),
				'error'   => __( 'Error', 'woassistcart-ai' ),
			);
			$label  = $labels[ $type ];
		}

		printf(
			'<div class="woassistcart-ai-notice woassistcart-ai-notice-%1$s" role="%2$s"><span class="woassistcart-ai-notice-label">%3$s</span><p>%4$s</p></div>',
			esc_attr( $type ),
			'error' === $type ? 'alert' : 'status',
			esc_html( $label ),
			esc_html( $message )
		);
	}

	/**
	 * Opens a collapsible section.
	 *
	 * @since 0.6.1
	 *
	 * @param string $title   Toggle title.
	 * @param string $id      Unique id.
	 * @param bool   $open    Whether the section starts expanded.
	 * @return void
	 */
	public static function accordion_open( string $title, string $id, bool $open = false ): void {
		printf(
			'<div class="woassistcart-ai-accordion%1$s"><button type="button" class="woassistcart-ai-accordion-toggle" id="%2$s-toggle" aria-expanded="%3$s" aria-controls="%2$s-panel"><span>%4$s</span><span class="woassistcart-ai-accordion-chevron" aria-hidden="true"></span></button><div class="woassistcart-ai-accordion-panel" id="%2$s-panel" role="region" aria-labelledby="%2$s-toggle"%5$s>',
			$open ? ' is-open' : '',
			esc_attr( $id ),
			$open ? 'true' : 'false',
			esc_html( $title ),
			$open ? '' : ' hidden'
		);
	}

	/**
	 * Closes a collapsible section.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	public static function accordion_close(): void {
		echo '</div></div>';
	}

	/**
	 * Renders a labelled text input.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param string $value       Value.
	 * @param string $description Help text.
	 * @param string $type        Input type.
	 * @return void
	 */
	public static function field_text( string $name, string $label, string $value, string $description = '', string $type = 'text' ): void {
		$id = self::id_from_name( $name );

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		printf(
			'<input class="woassistcart-ai-input" type="%1$s" id="%2$s" name="%3$s" value="%4$s" />',
			esc_attr( $type ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $value )
		);
		self::help( $description );
		echo '</div>';
	}

	/**
	 * Compact hex color picker.
	 *
	 * @since 0.11.0
	 *
	 * @param string $name  Field name.
	 * @param string $label Label.
	 * @param string $value Hex color.
	 * @return void
	 */
	public static function field_color( string $name, string $label, string $value ): void {
		$id    = self::id_from_name( $name );
		$color = \WoassistcartAi\Settings::hex_color( $value, '#0073ee' );

		echo '<div class="woassistcart-ai-field woassistcart-ai-field-color">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		echo '<div class="woassistcart-ai-color-input">';
		printf(
			'<input class="woassistcart-ai-input woassistcart-ai-input-color" type="color" id="%1$s" name="%2$s" value="%3$s" />',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $color )
		);
		printf(
			'<input class="woassistcart-ai-input woassistcart-ai-input-hex" type="text" value="%1$s" maxlength="7" spellcheck="false" data-woassistcart-ai-hex-for="%2$s" />',
			esc_attr( $color ),
			esc_attr( $id )
		);
		echo '</div></div>';
	}

	/**
	 * Renders a masked credential field that never echoes a stored secret.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param string $masked      Masked placeholder.
	 * @param string $description Help text.
	 * @return void
	 */
	public static function field_password( string $name, string $label, string $masked, string $description = '' ): void {
		$id = self::id_from_name( $name );

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		printf(
			'<input class="woassistcart-ai-input" type="password" id="%1$s" name="%2$s" value="" autocomplete="new-password" placeholder="%3$s" />',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( '' === $masked ? __( 'Not set', 'woassistcart-ai' ) : $masked )
		);
		self::help( $description );
		echo '</div>';
	}

	/**
	 * Renders a number input.
	 *
	 * @since 0.6.1
	 *
	 * @param string     $name        Field name.
	 * @param string     $label       Label.
	 * @param int|float  $value       Value.
	 * @param int|float  $min         Minimum.
	 * @param int|float  $max         Maximum.
	 * @param string     $description Help text.
	 * @param string     $step        Step attribute.
	 * @return void
	 */
	public static function field_number( string $name, string $label, $value, $min, $max, string $description = '', string $step = '1' ): void {
		$id = self::id_from_name( $name );

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		printf(
			'<input class="woassistcart-ai-input woassistcart-ai-input-narrow" type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s" max="%5$s" step="%6$s" />',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( (string) $value ),
			esc_attr( (string) $min ),
			esc_attr( (string) $max ),
			esc_attr( $step )
		);
		self::help( $description );
		echo '</div>';
	}

	/**
	 * Renders a select field.
	 *
	 * @since 0.6.1
	 *
	 * @param string               $name        Field name.
	 * @param string               $label       Label.
	 * @param array<string,string> $choices     Value => label.
	 * @param string               $selected    Current value.
	 * @param string               $description Help text.
	 * @param array<string,string> $attrs       Extra attributes.
	 * @return void
	 */
	public static function field_select( string $name, string $label, array $choices, string $selected, string $description = '', array $attrs = array() ): void {
		$id          = self::id_from_name( $name );
		$extra_attrs = '';

		foreach ( $attrs as $attr => $attr_value ) {
			$extra_attrs .= sprintf( ' %s="%s"', esc_attr( $attr ), esc_attr( $attr_value ) );
		}

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		printf( '<select class="woassistcart-ai-input" id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $name ), $extra_attrs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes escaped above.

		foreach ( $choices as $value => $choice_label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( (string) $value, $selected, false ),
				esc_html( (string) $choice_label )
			);
		}

		echo '</select>';
		self::help( $description );
		echo '</div>';
	}

	/**
	 * Renders a textarea.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param string $value        Value.
	 * @param string $description  Help text.
	 * @param int    $rows         Rows.
	 * @param bool   $emoji_picker Whether to show an emoji inserter.
	 * @return void
	 */
	public static function field_textarea( string $name, string $label, string $value, string $description = '', int $rows = 5, bool $emoji_picker = false ): void {
		$id        = self::id_from_name( $name );
		$picker_id = $id . '-emoji-picker';

		echo '<div class="woassistcart-ai-field">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );

		if ( $emoji_picker ) {
			echo '<div class="woassistcart-ai-textarea-wrap" data-woassistcart-ai-emoji>';
		}

		printf(
			'<textarea class="woassistcart-ai-input woassistcart-ai-textarea" id="%1$s" name="%2$s" rows="%3$d"%5$s>%4$s</textarea>',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $rows,
			esc_textarea( $value ),
			$emoji_picker ? ' maxlength="400"' : ''
		);

		if ( $emoji_picker ) {
			printf(
				'<button type="button" class="woassistcart-ai-emoji-toggle" data-woassistcart-ai-emoji-toggle aria-expanded="false" aria-controls="%1$s" aria-haspopup="true" aria-label="%2$s">%3$s</button>',
				esc_attr( $picker_id ),
				esc_attr__( 'Insert emoji', 'woassistcart-ai' ),
				self::icon( 'smile' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
			);
			printf(
				'<div class="woassistcart-ai-emoji-picker" id="%1$s" hidden data-woassistcart-ai-emoji-picker role="listbox" aria-label="%2$s">',
				esc_attr( $picker_id ),
				esc_attr__( 'Emoji', 'woassistcart-ai' )
			);
			foreach ( self::welcome_emojis() as $emoji ) {
				printf(
					'<button type="button" class="woassistcart-ai-emoji-opt" data-woassistcart-ai-emoji-insert="%1$s" role="option" aria-label="%1$s">%2$s</button>',
					esc_attr( $emoji ),
					esc_html( $emoji )
				);
			}
			echo '</div></div>';
		}

		self::help( $description );
		echo '</div>';
	}

	/**
	 * Renders an image attachment picker with preview.
	 *
	 * @since 0.11.0
	 *
	 * @param string $name          Field name.
	 * @param string $label         Label.
	 * @param int    $attachment_id Attachment ID.
	 * @param string $description   Help text.
	 * @return void
	 */
	public static function field_media( string $name, string $label, int $attachment_id, string $description = '' ): void {
		$id  = self::id_from_name( $name );
		$url = $attachment_id > 0 ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
		$url = is_string( $url ) ? $url : '';

		echo '<div class="woassistcart-ai-field woassistcart-ai-field-media" data-woassistcart-ai-media>';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		echo '<div class="woassistcart-ai-media-preview" data-woassistcart-ai-media-preview>';
		if ( '' !== $url ) {
			printf( '<img src="%s" alt="" />', esc_url( $url ) );
		}
		echo '</div>';
		printf(
			'<input type="hidden" id="%1$s" name="%2$s" value="%3$d" />',
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $attachment_id
		);
		echo '<div class="woassistcart-ai-btn-row">';
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-outline" data-woassistcart-ai-media-upload>%s</button>',
			esc_html__( 'Upload', 'woassistcart-ai' )
		);
		printf(
			'<button type="button" class="woassistcart-ai-btn woassistcart-ai-btn-ghost" data-woassistcart-ai-media-remove%s>%s</button>',
			'' === $url ? ' hidden' : '',
			esc_html__( 'Remove', 'woassistcart-ai' )
		);
		echo '</div>';
		self::help( $description );
		echo '</div>';
	}

	/**
	 * Renders an accessible toggle.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name        Field name.
	 * @param string $label       Label.
	 * @param bool   $checked     Current value.
	 * @param string $description Help text.
	 * @return void
	 */
	public static function field_toggle( string $name, string $label, bool $checked, string $description = '' ): void {
		$id = self::id_from_name( $name );

		echo '<div class="woassistcart-ai-field woassistcart-ai-field-toggle">';
		echo '<div class="woassistcart-ai-field-copy">';
		printf( '<label class="woassistcart-ai-label" for="%s">%s</label>', esc_attr( $id ), esc_html( $label ) );
		self::help( $description );
		echo '</div>';
		printf(
			'<label class="woassistcart-ai-switch"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /><span class="woassistcart-ai-switch-ui" aria-hidden="true"></span></label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false )
		);
		echo '</div>';
	}

	/**
	 * Records which option keys this form is allowed to update.
	 *
	 * @since 0.6.1
	 *
	 * @param string   $option_name Option array name.
	 * @param string[] $keys        Keys present on this form.
	 * @return void
	 */
	public static function field_keys( string $option_name, array $keys ): void {
		foreach ( $keys as $key ) {
			printf(
				'<input type="hidden" name="%1$s[_keys][]" value="%2$s" />',
				esc_attr( $option_name ),
				esc_attr( $key )
			);
		}
	}

	/**
	 * Renders the primary save button.
	 *
	 * @since 0.6.1
	 *
	 * @param string $label Button label.
	 * @return void
	 */
	public static function save_button( string $label = '' ): void {
		if ( '' === $label ) {
			$label = __( 'Save Settings', 'woassistcart-ai' );
		}

		echo '<div class="woassistcart-ai-form-actions">';
		printf(
			'<button type="submit" class="woassistcart-ai-btn woassistcart-ai-btn-primary" data-woassistcart-ai-save><span class="woassistcart-ai-btn-label">%1$s</span><span class="woassistcart-ai-btn-busy" hidden>%2$s</span></button>',
			esc_html( $label ),
			esc_html__( 'Saving…', 'woassistcart-ai' )
		);
		echo '</div>';
	}

	/**
	 * Renders a coming-soon / empty state.
	 *
	 * @since 0.6.1
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @return void
	 */
	public static function empty_state( string $title, string $message ): void {
		printf(
			'<div class="woassistcart-ai-empty"><p class="woassistcart-ai-empty-title">%1$s</p><p>%2$s</p></div>',
			esc_html( $title ),
			esc_html( $message )
		);
	}

	/**
	 * Renders help text.
	 *
	 * @since 0.6.1
	 *
	 * @param string $description Help text.
	 * @return void
	 */
	private static function help( string $description ): void {
		if ( '' === $description ) {
			return;
		}

		printf( '<p class="woassistcart-ai-help">%s</p>', esc_html( $description ) );
	}

	/**
	 * Builds a DOM id from a field name.
	 *
	 * @since 0.6.1
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function id_from_name( string $name ): string {
		$id = strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $name ) ?? '' );

		return 'woassistcart-ai-' . trim( $id, '-' );
	}

	/**
	 * Emojis offered in the welcome-message picker.
	 *
	 * @since 0.11.0
	 *
	 * @return string[]
	 */
	private static function welcome_emojis(): array {
		return array(
			'😀',
			'😃',
			'😄',
			'😁',
			'😊',
			'🙂',
			'😉',
			'😍',
			'😘',
			'🤗',
			'👍',
			'👋',
			'🙏',
			'❤️',
			'⭐',
			'✨',
			'🎉',
			'🚀',
			'📞',
			'💬',
			'🛍️',
			'🎁',
			'🔥',
			'🙌',
		);
	}

	/**
	 * Returns SVG path markup keyed by icon name.
	 *
	 * @since 0.6.1
	 *
	 * @return array<string,string>
	 */
	private static function icon_paths(): array {
		return array(
			'dashboard'       => '<rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect>',
			'provider'        => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path>',
			'search'          => '<circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line>',
			'recommendations' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>',
			'qa'              => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>',
			'cart'            => '<circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>',
			'orders'          => '<path d="M16.5 9.4 7.55 4.24"></path><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.29 7 12 12 20.71 7"></polyline><line x1="12" y1="22" x2="12" y2="12"></line>',
			'sales'           => '<path d="M12 20V10"></path><path d="M18 20V4"></path><path d="M6 20v-4"></path>',
			'quick_actions'   => '<rect x="3" y="7" width="7" height="4" rx="2"></rect><rect x="12" y="7" width="9" height="4" rx="2"></rect><rect x="3" y="13" width="11" height="4" rx="2"></rect>',
			'settings'        => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>',
			'chatbot'         => '<rect x="3" y="11" width="18" height="10" rx="2"></rect><circle cx="12" cy="5" r="2"></circle><path d="M12 7v4"></path><line x1="8" y1="16" x2="8" y2="16"></line><line x1="16" y1="16" x2="16" y2="16"></line>',
			'language'        => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
			'user'            => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
			'smile'           => '<circle cx="12" cy="12" r="10"></circle><path d="M8 14s1.5 2 4 2 4-2 4-2"></path><line x1="9" y1="9" x2="9.01" y2="9"></line><line x1="15" y1="9" x2="15.01" y2="9"></line>',
			'appearance'      => '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"></circle><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"></circle><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"></circle><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"></circle><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.555C21.965 6.012 17.461 2 12 2z"></path>',
			'privacy'         => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
			'usage'           => '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
			'logs'            => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line>',
			'developer'       => '<polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline>',
			'plugin'          => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path>',
			'general'         => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>',
		);
	}
}
