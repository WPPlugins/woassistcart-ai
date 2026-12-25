<?php
/**
 * First-run setup wizard.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Walks a store owner through WooCommerce, catalog, API, widget and a test search.
 *
 * An AI key is optional. Catalog search still works without one.
 *
 * @since 1.0.8
 */
final class Setup_Wizard {

	/**
	 * Settings.
	 *
	 * @since 1.0.8
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Provider factory.
	 *
	 * @since 1.0.8
	 * @var Provider_Factory
	 */
	private Provider_Factory $providers;

	/**
	 * Guided demo builder.
	 *
	 * @since 1.0.16
	 * @var Guided_Demo
	 */
	private Guided_Demo $demo;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Settings         $settings  Settings.
	 * @param Provider_Factory $providers Provider factory.
	 * @param Guided_Demo      $demo      Guided demo builder.
	 */
	public function __construct( Settings $settings, Provider_Factory $providers, Guided_Demo $demo ) {
		$this->settings  = $settings;
		$this->providers = $providers;
		$this->demo      = $demo;
	}

	/**
	 * Whether the store owner has finished setup.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return $this->settings->get_bool( 'setup_complete', false );
	}

	/**
	 * Handles wizard actions before the screen renders.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		if ( empty( $_POST['woassistcart_ai_setup_action'] ) ) {
			return;
		}

		check_admin_referer( 'woassistcart_ai_setup' );

		$action = sanitize_key( wp_unslash( (string) $_POST['woassistcart_ai_setup_action'] ) );

		if ( 'enable_widget' === $action ) {
			$this->settings->update(
				Settings::OPTION_MAIN,
				array(
					'enabled'         => true,
					'widget_floating' => true,
				)
			);
			$this->redirect( 'widget' );
		}

		if ( 'run_test' === $action ) {
			$result = $this->run_test();
			set_transient( $this->test_key(), $result, 10 * MINUTE_IN_SECONDS );
			$this->redirect( ! empty( $result['ok'] ) ? 'tested' : 'test_failed' );
		}

		if ( 'refresh_demo' === $action ) {
			$this->demo->refresh();
			$this->redirect( 'demo_refreshed' );
		}

		if ( 'run_demo' === $action ) {
			$question = isset( $_POST['woassistcart_ai_demo_question'] )
				? sanitize_text_field( wp_unslash( (string) $_POST['woassistcart_ai_demo_question'] ) )
				: '';
			$result   = $this->run_demo( $question );
			set_transient( $this->demo_key(), $result, 10 * MINUTE_IN_SECONDS );
			$this->redirect( ! empty( $result['ok'] ) ? 'demo_ran' : 'demo_failed' );
		}

		if ( 'complete' === $action ) {
			$this->settings->update(
				Settings::OPTION_MAIN,
				array( 'setup_complete' => true )
			);
			$this->redirect( 'complete' );
		}

		$this->redirect( 'invalid' );
	}

	/**
	 * Renders the wizard.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function render(): void {
		$this->render_notice();

		$checks = $this->checks();

		Ui::card_open(
			__( 'Setup', 'woassistcart-ai' ),
			__( 'Confirm WooCommerce, the catalog, the optional AI key, the storefront widget, then try questions built from this store.', 'woassistcart-ai' ),
			'settings'
		);

		echo '<ol class="woassistcart-ai-setup-steps">';
		$this->step(
			__( 'WooCommerce', 'woassistcart-ai' ),
			$checks['woocommerce']['ok'],
			$checks['woocommerce']['text']
		);
		$this->step(
			__( 'Catalog', 'woassistcart-ai' ),
			$checks['catalog']['ok'],
			$checks['catalog']['text'],
			$checks['catalog']['ok'] ? '' : admin_url( 'edit.php?post_type=product' ),
			__( 'Add a product', 'woassistcart-ai' )
		);
		$this->step(
			__( 'AI API key', 'woassistcart-ai' ),
			true,
			$checks['api']['text'],
			admin_url( 'admin.php?page=' . Menu::PAGE_SLUG . '&tab=settings&section=provider' ),
			__( 'Open AI Provider', 'woassistcart-ai' )
		);
		$this->step(
			__( 'Storefront widget', 'woassistcart-ai' ),
			$checks['widget']['ok'],
			$checks['widget']['text']
		);
		$this->step(
			__( 'Guided demo', 'woassistcart-ai' ),
			$checks['test']['ok'] || $checks['demo']['ok'],
			$checks['demo']['ok'] ? $checks['demo']['text'] : $checks['test']['text']
		);
		echo '</ol>';

		if ( ! $checks['widget']['ok'] ) {
			$this->action_form( 'enable_widget', __( 'Turn on the assistant and floating widget', 'woassistcart-ai' ) );
		}

		$this->action_form( 'run_test', __( 'Run a test search', 'woassistcart-ai' ) );

		if ( $checks['woocommerce']['ok'] && $checks['catalog']['ok'] && $checks['widget']['ok'] ) {
			$this->action_form( 'complete', __( 'Finish setup', 'woassistcart-ai' ), true );
		}

		Ui::card_close();

		$this->render_demo();
	}

	/**
	 * Renders example shopper questions from this store.
	 *
	 * @since 1.0.16
	 *
	 * @return void
	 */
	private function render_demo(): void {
		$examples = $this->demo->examples();
		$result   = get_transient( $this->demo_key() );
		$result   = is_array( $result ) ? $result : array();

		Ui::card_open(
			__( 'Guided demo', 'woassistcart-ai' ),
			__( 'These questions come from published products and approved policy pages. Copy one, run a catalog search, or try it on the storefront. No AI call is required.', 'woassistcart-ai' ),
			'settings'
		);

		if ( array() === $examples ) {
			echo '<p>' . esc_html__( 'Publish at least one visible product to build demo questions.', 'woassistcart-ai' ) . '</p>';
			Ui::card_close();

			return;
		}

		if ( ! empty( $result['text'] ) ) {
			printf(
				'<p class="woassistcart-ai-demo-result%1$s">%2$s</p>',
				! empty( $result['ok'] ) ? ' is-ok' : '',
				esc_html( (string) $result['text'] )
			);
		}

		echo '<ul class="woassistcart-ai-demo-list">';

		foreach ( $examples as $example ) {
			$question = (string) $example['question'];
			$kind     = (string) $example['kind'];

			echo '<li class="woassistcart-ai-demo-item">';
			printf( '<p class="woassistcart-ai-demo-group">%s</p>', esc_html( (string) $example['group'] ) );
			printf( '<p class="woassistcart-ai-demo-question">%s</p>', esc_html( $question ) );
			printf(
				'<p class="woassistcart-ai-demo-source">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: product, category or page the question came from */
						__( 'From %s', 'woassistcart-ai' ),
						(string) $example['source']
					)
				)
			);
			echo '<div class="woassistcart-ai-demo-actions">';
			printf(
				'<button type="button" class="button" data-woassistcart-ai-copy-demo data-question="%1$s">%2$s</button>',
				esc_attr( $question ),
				esc_html__( 'Copy', 'woassistcart-ai' )
			);
			printf(
				'<a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $this->demo->storefront_url( $question ) ),
				esc_html__( 'Try on storefront', 'woassistcart-ai' )
			);

			if ( 'search' === $kind ) {
				echo '<form method="post" class="woassistcart-ai-setup-action">';
				wp_nonce_field( 'woassistcart_ai_setup' );
				echo '<input type="hidden" name="woassistcart_ai_setup_action" value="run_demo" />';
				printf( '<input type="hidden" name="woassistcart_ai_demo_question" value="%s" />', esc_attr( $question ) );
				printf( '<button type="submit" class="button">%s</button>', esc_html__( 'Run catalog search', 'woassistcart-ai' ) );
				echo '</form>';
			} else {
				echo '<p class="woassistcart-ai-demo-note">' . esc_html__( 'Policy questions are answered in the storefront chat.', 'woassistcart-ai' ) . '</p>';
			}

			echo '</div>';
			echo '</li>';
		}

		echo '</ul>';
		echo '<p class="woassistcart-ai-demo-copy-status" data-woassistcart-ai-demo-copy-status aria-live="polite"></p>';
		$this->action_form( 'refresh_demo', __( 'Refresh examples', 'woassistcart-ai' ) );
		Ui::card_close();
	}

	/**
	 * Current setup checks.
	 *
	 * @since 1.0.8
	 *
	 * @return array<string,array{ok:bool,text:string}>
	 */
	public function checks(): array {
		$woo_ok = class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' );
		$count  = $this->published_product_count();
		$widget = $this->settings->is_enabled( 'widget' ) && $this->settings->get_bool( 'widget_floating', true );
		$test   = get_transient( $this->test_key() );
		$test   = is_array( $test ) ? $test : array();

		return array(
			'woocommerce' => array(
				'ok'   => $woo_ok,
				'text' => $woo_ok
					? sprintf(
						/* translators: %s: WooCommerce version */
						__( 'WooCommerce %s is active.', 'woassistcart-ai' ),
						defined( 'WC_VERSION' ) ? (string) WC_VERSION : ''
					)
					: __( 'WooCommerce is not active. The assistant stays off until it is.', 'woassistcart-ai' ),
			),
			'catalog'     => array(
				'ok'   => $count > 0,
				'text' => $count > 0
					? sprintf(
						/* translators: %d: published product count */
						_n( '%d published product is ready to search.', '%d published products are ready to search.', $count, 'woassistcart-ai' ),
						$count
					)
					: __( 'Publish at least one product so the assistant has a catalog to search.', 'woassistcart-ai' ),
			),
			'api'         => array(
				'ok'   => $this->providers->is_configured(),
				'text' => $this->providers->is_configured()
					? __( 'An AI provider is connected. Product search still works if you skip this.', 'woassistcart-ai' )
					: __( 'No AI API key is connected. Catalog search still works. Connect a key later for AI answers.', 'woassistcart-ai' ),
			),
			'widget'      => array(
				'ok'   => $widget,
				'text' => $widget
					? __( 'The assistant and floating widget are on.', 'woassistcart-ai' )
					: __( 'Turn the assistant on so shoppers can open the chat.', 'woassistcart-ai' ),
			),
			'test'        => array(
				'ok'   => ! empty( $test['ok'] ),
				'text' => ! empty( $test['text'] )
					? (string) $test['text']
					: __( 'Run a test search against one published product name.', 'woassistcart-ai' ),
			),
			'demo'        => array(
				'ok'   => $this->demo->is_ready(),
				'text' => $this->demo->is_ready()
					? __( 'Demo questions are ready from this store’s products and policy pages.', 'woassistcart-ai' )
					: __( 'Publish visible products so the demo can build shopper questions.', 'woassistcart-ai' ),
			),
		);
	}

	/**
	 * Runs one guided demo catalog question.
	 *
	 * @since 1.0.16
	 *
	 * @param string $question Shopper question.
	 * @return array{ok:bool,text:string,products:string[]}
	 */
	private function run_demo( string $question ): array {
		foreach ( $this->demo->examples() as $example ) {
			if ( 'search' === $example['kind'] && $question === $example['question'] ) {
				return $this->demo->run_search( $question );
			}
		}

		return array(
			'ok'       => false,
			'text'     => __( 'Choose a current demo question, then run the catalog search.', 'woassistcart-ai' ),
			'products' => array(),
		);
	}

	/**
	 * Runs a catalog search for one published product name.
	 *
	 * @since 1.0.8
	 *
	 * @return array{ok:bool,text:string}
	 */
	private function run_test(): array {
		$product = $this->sample_product();

		if ( null === $product ) {
			return array(
				'ok'   => false,
				'text' => __( 'No published product was available for the test search.', 'woassistcart-ai' ),
			);
		}

		$query = $product->get_name();
		$found = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 5,
				's'      => $query,
				'return' => 'objects',
			)
		);

		$ids = array();

		foreach ( (array) $found as $row ) {
			if ( $row instanceof \WC_Product ) {
				$ids[] = $row->get_id();
			}
		}

		if ( in_array( $product->get_id(), $ids, true ) ) {
			return array(
				'ok'   => true,
				/* translators: %s: product name */
				'text' => sprintf( __( 'Test search found “%s” in the catalog.', 'woassistcart-ai' ), $query ),
			);
		}

		return array(
			'ok'   => false,
			/* translators: %s: product name */
			'text' => sprintf( __( 'Test search did not find “%s”. Check that the product is published and searchable.', 'woassistcart-ai' ), $query ),
		);
	}

	/**
	 * One published product for the test search.
	 *
	 * @since 1.0.8
	 *
	 * @return \WC_Product|null
	 */
	private function sample_product(): ?\WC_Product {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return null;
		}

		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 1,
				'return' => 'objects',
			)
		);

		$product = is_array( $products ) && isset( $products[0] ) ? $products[0] : null;

		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Published product count.
	 *
	 * @since 1.0.8
	 *
	 * @return int
	 */
	private function published_product_count(): int {
		$counts = wp_count_posts( 'product' );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}

	/**
	 * One wizard step.
	 *
	 * @since 1.0.8
	 *
	 * @param string $title Step title.
	 * @param bool   $ok    Whether the step passed.
	 * @param string $text  Status text.
	 * @param string $url   Optional action URL.
	 * @param string $label Optional action label.
	 * @return void
	 */
	private function step( string $title, bool $ok, string $text, string $url = '', string $label = '' ): void {
		printf( '<li class="woassistcart-ai-setup-step%1$s">', $ok ? ' is-ok' : '' );
		printf( '<strong>%s</strong>', esc_html( $title ) );
		printf( '<p>%s</p>', esc_html( $text ) );

		if ( '' !== $url && '' !== $label ) {
			printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html( $label ) );
		}

		echo '</li>';
	}

	/**
	 * POST form for one wizard action.
	 *
	 * @since 1.0.8
	 *
	 * @param string $action  Action key.
	 * @param string $label   Button label.
	 * @param bool   $primary Primary button.
	 * @return void
	 */
	private function action_form( string $action, string $label, bool $primary = false ): void {
		echo '<form method="post" class="woassistcart-ai-setup-action">';
		wp_nonce_field( 'woassistcart_ai_setup' );
		printf( '<input type="hidden" name="woassistcart_ai_setup_action" value="%s" />', esc_attr( $action ) );
		printf(
			'<button type="submit" class="button%1$s">%2$s</button>',
			$primary ? ' button-primary' : '',
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Shows the last wizard notice.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	private function render_notice(): void {
		$code = isset( $_GET['setup_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['setup_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.

		$messages = array(
			'widget'         => __( 'Assistant and floating widget are on.', 'woassistcart-ai' ),
			'tested'         => __( 'Test search succeeded.', 'woassistcart-ai' ),
			'test_failed'    => __( 'Test search did not find the sample product.', 'woassistcart-ai' ),
			'demo_refreshed' => __( 'Demo questions were refreshed from the catalog.', 'woassistcart-ai' ),
			'demo_ran'       => __( 'Catalog search ran for that demo question.', 'woassistcart-ai' ),
			'demo_failed'    => __( 'Catalog search did not return products for that demo question.', 'woassistcart-ai' ),
			'complete'       => __( 'Setup is complete.', 'woassistcart-ai' ),
			'invalid'        => __( 'That setup action could not be completed.', 'woassistcart-ai' ),
		);

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		$class = in_array( $code, array( 'widget', 'tested', 'demo_refreshed', 'demo_ran', 'complete' ), true ) ? 'notice-success' : 'notice-error';

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $messages[ $code ] )
		);
	}

	/**
	 * Redirects after a wizard action.
	 *
	 * @since 1.0.8
	 *
	 * @param string $code Notice code.
	 * @return never
	 */
	private function redirect( string $code ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => Menu::PAGE_SLUG,
					'tab'          => 'setup',
					'setup_notice' => $code,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Transient key for the last test result.
	 *
	 * @since 1.0.8
	 *
	 * @return string
	 */
	private function test_key(): string {
		return 'woassistcart_ai_setup_test_' . get_current_user_id();
	}

	/**
	 * Transient key for the last guided demo result.
	 *
	 * @since 1.0.16
	 *
	 * @return string
	 */
	private function demo_key(): string {
		return 'woassistcart_ai_setup_demo_' . get_current_user_id();
	}
}
