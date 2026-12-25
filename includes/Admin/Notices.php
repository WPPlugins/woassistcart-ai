<?php
/**
 * Admin notices.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the plugin's admin notices.
 *
 * A silently broken assistant is worse for a paid product than a loud one, so
 * unmet requirements and persistent configuration failures are surfaced rather
 * than logged and forgotten.
 *
 * @since 0.2.0
 */
final class Notices {

	/**
	 * Transient set on activation to trigger the welcome notice.
	 *
	 * Kept in sync with {@see \WoassistcartAi\Activator::WELCOME_TRANSIENT}.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const ACTIVATION_TRANSIENT = \WoassistcartAi\Activator::WELCOME_TRANSIENT;

	/**
	 * Blocking messages.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private array $errors = array();

	/**
	 * Non-blocking messages.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private array $warnings = array();

	/**
	 * Adds a blocking message.
	 *
	 * @since 0.2.0
	 *
	 * @param string $message Translated message.
	 * @return void
	 */
	public function add_error( string $message ): void {
		$this->errors[] = $message;
	}

	/**
	 * Adds a non-blocking message.
	 *
	 * @since 0.2.0
	 *
	 * @param string $message Translated message.
	 * @return void
	 */
	public function add_warning( string $message ): void {
		$this->warnings[] = $message;
	}

	/**
	 * Registers the renderer.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Renders queued notices.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$error = get_option( \WoassistcartAi\Activator::SCHEMA_ERROR_OPTION, '' );

		if ( is_string( $error ) && '' !== $error ) {
			$this->output(
				'error',
				__( 'The plugin database tables could not be created. Reload this screen to retry, or check the PHP error log.', 'woassistcart-ai' )
			);
		}

		foreach ( $this->errors as $message ) {
			$this->output( 'error', $message );
		}

		foreach ( $this->warnings as $message ) {
			$this->output( 'warning', $message );
		}

		$this->maybe_render_welcome();
	}

	/**
	 * Renders the post-activation prompt, once.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	private function maybe_render_welcome(): void {
		if ( ! get_transient( self::ACTIVATION_TRANSIENT ) ) {
			return;
		}

		delete_transient( self::ACTIVATION_TRANSIENT );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'WoAssistCart AI', 'woassistcart-ai' ),
			esc_html__( 'is installed. Enable it to search your WooCommerce catalog. An AI API key is optional.', 'woassistcart-ai' ),
			esc_url( admin_url( 'admin.php?page=' . Menu::PAGE_SLUG . '&tab=setup' ) ),
			esc_html__( 'Open setup', 'woassistcart-ai' )
		);
	}

	/**
	 * Prints one notice.
	 *
	 * @since 0.2.0
	 *
	 * @param string $type    Notice type: `error` or `warning`.
	 * @param string $message Translated message.
	 * @return void
	 */
	private function output( string $type, string $message ): void {
		printf(
			'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p></div>',
			esc_attr( $type ),
			esc_html__( 'WoAssistCart AI:', 'woassistcart-ai' ),
			esc_html( $message )
		);
	}
}
