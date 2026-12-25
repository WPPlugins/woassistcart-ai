<?php
/**
 * System status reporting.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Compatibility\Hpos_Compat;
use WoassistcartAi\Cron\Scheduler;
use WoassistcartAi\Data\Migrator;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Requirements;
use WoassistcartAi\Security\Encryption;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reports the plugin's environment, both on its own screen and inside
 * WooCommerce → Status.
 *
 * Support for a paid plugin lives or dies on this screen: nearly every ticket
 * starts with a question this table already answers.
 *
 * @since 0.2.0
 */
final class System_Status {

	/**
	 * Requirements checker.
	 *
	 * @since 0.2.0
	 * @var Requirements
	 */
	private Requirements $requirements;

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Table name resolver.
	 *
	 * @since 0.2.0
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Migrator.
	 *
	 * @since 0.2.0
	 * @var Migrator
	 */
	private Migrator $migrator;

	/**
	 * Provider factory.
	 *
	 * @since 0.2.0
	 * @var Provider_Factory
	 */
	private Provider_Factory $providers;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Requirements     $requirements Requirements checker.
	 * @param Settings         $settings     Settings.
	 * @param Table_Names      $tables       Table name resolver.
	 * @param Migrator         $migrator     Migrator.
	 * @param Provider_Factory $providers    Provider factory.
	 */
	public function __construct(
		Requirements $requirements,
		Settings $settings,
		Table_Names $tables,
		Migrator $migrator,
		Provider_Factory $providers
	) {
		$this->requirements = $requirements;
		$this->settings     = $settings;
		$this->tables       = $tables;
		$this->migrator     = $migrator;
		$this->providers    = $providers;
	}

	/**
	 * Registers the WooCommerce status report section.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_system_status_report', array( $this, 'render_wc_section' ) );
		add_filter( 'site_status_tests', array( $this, 'site_health_tests' ) );
		add_filter( 'debug_information', array( $this, 'debug_information' ) );
		add_action( 'wp_ajax_woassistcart_ai_site_health', array( $this, 'ajax_health' ) );
		add_action( 'wp_ajax_health-check-woassistcart-ai-api-key', array( $this, 'ajax_site_health_api' ) );
	}

	/**
	 * Renders the section inside WooCommerce → Status.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function render_wc_section(): void {
		echo '<table class="wc_status_table widefat" cellspacing="0"><thead><tr><th colspan="3" data-export-label="WoAssistCart AI">';
		echo esc_html__( 'WoAssistCart AI', 'woassistcart-ai' );
		echo '</th></tr></thead><tbody>';

		foreach ( $this->collect() as $label => $value ) {
			printf(
				'<tr><td data-export-label="%1$s">%1$s</td><td class="help">&nbsp;</td><td>%2$s</td></tr>',
				esc_html( $label ),
				esc_html( $value )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * Renders the status panel on the plugin's own screen.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function render_panel(): void {
		echo '<table class="widefat striped" style="margin-top:1em;max-width:60em;"><tbody>';

		foreach ( $this->collect() as $label => $value ) {
			printf(
				'<tr><th scope="row" style="width:16em;">%1$s</th><td>%2$s</td></tr>',
				esc_html( $label ),
				esc_html( $value )
			);
		}

		echo '</tbody></table>';

		$warnings = $this->requirements->get_warnings();

		foreach ( $warnings as $warning ) {
			printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $warning ) );
		}
	}

	/**
	 * Collects the status rows.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string>
	 */
	public function collect(): array {
		$yes = __( 'Yes', 'woassistcart-ai' );
		$no  = __( 'No', 'woassistcart-ai' );

		$missing_tables = array();

		foreach ( $this->tables->all() as $table ) {
			if ( ! $this->tables->exists( $table ) ) {
				$missing_tables[] = $table;
			}
		}

		return array(
			__( 'Plugin version', 'woassistcart-ai' )      => defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '',
			__( 'Schema version', 'woassistcart-ai' )      => sprintf(
				/* translators: 1: installed schema version, 2: expected schema version. */
				__( '%1$d (expects %2$d)', 'woassistcart-ai' ),
				$this->migrator->installed_version(),
				$this->migrator->target_version()
			),
			__( 'Tables installed', 'woassistcart-ai' )    => array() === $missing_tables
				? $yes
				: sprintf(
					/* translators: %s: comma-separated list of table names. */
					__( 'Missing: %s', 'woassistcart-ai' ),
					implode( ', ', $missing_tables )
				),
			__( 'Assistant enabled', 'woassistcart-ai' )   => $this->settings->is_enabled( 'admin' ) ? $yes : $no,
			__( 'Provider configured', 'woassistcart-ai' ) => $this->providers->is_configured()
				? sprintf(
					/* translators: %s: provider ID. */
					__( 'Yes (%s)', 'woassistcart-ai' ),
					$this->providers->primary_id()
				)
				: $no,
			__( 'Providers registered', 'woassistcart-ai' ) => (string) count( $this->providers->registry()->ids() ),
			__( 'WooCommerce active', 'woassistcart-ai' )   => $this->requirements->is_woocommerce_active() ? $yes : $no,
			__( 'WooCommerce version', 'woassistcart-ai' ) => $this->requirements->get_woocommerce_version(),
			__( 'Order storage', 'woassistcart-ai' )       => Hpos_Compat::get_storage_label(),
			__( 'HPOS declaration API', 'woassistcart-ai' ) => Hpos_Compat::can_declare() ? $yes : $no,
			__( 'Credential encryption', 'woassistcart-ai' ) => Encryption::is_available()
				? __( 'AES-256-GCM available', 'woassistcart-ai' )
				: __( 'Unavailable — use wp-config.php constants', 'woassistcart-ai' ),
			__( 'External requests blocked', 'woassistcart-ai' ) => defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ? $yes : $no,
			__( 'Persistent object cache', 'woassistcart-ai' ) => wp_using_ext_object_cache() ? $yes : $no,
			__( 'Daily cleanup scheduled', 'woassistcart-ai' ) => Scheduler::is_scheduled()
				? gmdate( 'Y-m-d H:i:s', Scheduler::next_run() ) . ' UTC'
				: $no,
			__( 'Log level', 'woassistcart-ai' )           => $this->settings->get_string( 'log_level', 'warning' ),
			__( 'Conversation retention', 'woassistcart-ai' ) => sprintf(
				/* translators: %d: number of days. */
				__( '%d days', 'woassistcart-ai' ),
				$this->settings->retention_days( 'conversations' )
			),
		);
	}

	/**
	 * Pass/fail checks for WooCommerce, tables, and the AI API key.
	 *
	 * @since 1.0.38
	 *
	 * @param bool $probe_api Whether to call the configured provider.
	 * @return array<int,array{id:string,ok:bool,status:string,label:string,text:string}>
	 */
	public function health_checks( bool $probe_api = false ): array {
		$woo_ok = $this->requirements->is_woocommerce_active();
		$checks = array(
			array(
				'id'     => 'woocommerce',
				'ok'     => $woo_ok,
				'status' => $woo_ok ? 'good' : 'critical',
				'label'  => __( 'WooCommerce', 'woassistcart-ai' ),
				'text'   => $woo_ok
					? sprintf(
						/* translators: %s: WooCommerce version. */
						__( 'WooCommerce %s is active.', 'woassistcart-ai' ),
						$this->requirements->get_woocommerce_version()
					)
					: __( 'WooCommerce is not active. The assistant stays off until it is.', 'woassistcart-ai' ),
			),
		);

		$missing = array();

		foreach ( $this->tables->all() as $table ) {
			if ( ! $this->tables->exists( $table ) ) {
				$missing[] = $table;
			}
		}

		$tables_ok = array() === $missing;
		$checks[]  = array(
			'id'     => 'tables',
			'ok'     => $tables_ok,
			'status' => $tables_ok ? 'good' : 'critical',
			'label'  => __( 'Plugin tables', 'woassistcart-ai' ),
			'text'   => $tables_ok
				? __( 'All plugin tables are installed.', 'woassistcart-ai' )
				: sprintf(
					/* translators: %s: comma-separated list of table names. */
					__( 'Missing tables: %s', 'woassistcart-ai' ),
					implode( ', ', $missing )
				),
		);

		$checks[] = $this->api_check( $probe_api );

		return $checks;
	}

	/**
	 * Renders the Site Health panel.
	 *
	 * @since 1.0.38
	 *
	 * @return void
	 */
	public function render_health_panel(): void {
		echo '<ul class="woassistcart-ai-health-list" data-woassistcart-ai-health-list>';

		foreach ( $this->health_checks( false ) as $check ) {
			$this->render_health_row( $check );
		}

		echo '</ul>';
		echo '<p><button type="button" class="button button-primary" data-woassistcart-ai-health-run>' . esc_html__( 'Run health check', 'woassistcart-ai' ) . '</button></p>';
		echo '<p class="woassistcart-ai-health-status" data-woassistcart-ai-health-status aria-live="polite"></p>';
	}

	/**
	 * AJAX health check, including a live API probe when a key is stored.
	 *
	 * @since 1.0.38
	 *
	 * @return void
	 */
	public function ajax_health(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to run the health check.', 'woassistcart-ai' ),
				),
				403
			);
		}

		check_ajax_referer( Ajax::NONCE, 'nonce' );

		wp_send_json_success(
			array(
				'checks' => $this->health_checks( true ),
			)
		);
	}

	/**
	 * WordPress Site Health async API probe.
	 *
	 * @since 1.0.38
	 *
	 * @return void
	 */
	public function ajax_site_health_api(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_send_json_success(
				$this->site_health_result(
					'woassistcart-ai-api-key',
					'critical',
					__( 'You are not allowed to run this check.', 'woassistcart-ai' ),
					__( 'WoAssistCart AI API key', 'woassistcart-ai' )
				)
			);
		}

		check_ajax_referer( 'health-check-site-status' );

		$check = $this->api_check( true );

		wp_send_json_success(
			$this->site_health_result(
				'woassistcart-ai-api-key',
				(string) $check['status'],
				(string) $check['text'],
				__( 'WoAssistCart AI API key', 'woassistcart-ai' )
			)
		);
	}

	/**
	 * Registers WordPress Site Health tests.
	 *
	 * @since 1.0.38
	 *
	 * @param array<string,mixed> $tests Existing tests.
	 * @return array<string,mixed>
	 */
	public function site_health_tests( array $tests ): array {
		$tests['direct']['woassistcart_ai_woocommerce'] = array(
			'label' => __( 'WoAssistCart AI WooCommerce', 'woassistcart-ai' ),
			'test'  => array( $this, 'test_woocommerce' ),
		);
		$tests['direct']['woassistcart_ai_tables']      = array(
			'label' => __( 'WoAssistCart AI tables', 'woassistcart-ai' ),
			'test'  => array( $this, 'test_tables' ),
		);
		$tests['async']['woassistcart-ai-api-key']      = array(
			'label' => __( 'WoAssistCart AI API key', 'woassistcart-ai' ),
			'test'  => 'woassistcart-ai-api-key',
		);

		return $tests;
	}

	/**
	 * Adds plugin rows to Site Health info.
	 *
	 * @since 1.0.38
	 *
	 * @param array<string,mixed> $info Debug info.
	 * @return array<string,mixed>
	 */
	public function debug_information( array $info ): array {
		$fields = array();

		foreach ( $this->collect() as $label => $value ) {
			$fields[ sanitize_title( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}

		$info['woassistcart-ai'] = array(
			'label'  => __( 'WoAssistCart AI', 'woassistcart-ai' ),
			'fields' => $fields,
		);

		return $info;
	}

	/**
	 * Site Health test: WooCommerce is active.
	 *
	 * @since 1.0.38
	 *
	 * @return array<string,mixed>
	 */
	public function test_woocommerce(): array {
		$check = $this->health_checks( false )[0];

		return $this->site_health_result(
			'woassistcart_ai_woocommerce',
			(string) $check['status'],
			(string) $check['text'],
			__( 'WoAssistCart AI WooCommerce', 'woassistcart-ai' )
		);
	}

	/**
	 * Site Health test: plugin tables exist.
	 *
	 * @since 1.0.38
	 *
	 * @return array<string,mixed>
	 */
	public function test_tables(): array {
		$check = $this->health_checks( false )[1];

		return $this->site_health_result(
			'woassistcart_ai_tables',
			(string) $check['status'],
			(string) $check['text'],
			__( 'WoAssistCart AI tables', 'woassistcart-ai' )
		);
	}

	/**
	 * API key check. Catalog search still works without a key.
	 *
	 * @since 1.0.38
	 *
	 * @param bool $probe_api Whether to call the provider.
	 * @return array{id:string,ok:bool,status:string,label:string,text:string}
	 */
	private function api_check( bool $probe_api ): array {
		$label = __( 'AI API key', 'woassistcart-ai' );

		if ( ! $this->providers->is_configured() ) {
			return array(
				'id'     => 'api',
				'ok'     => true,
				'status' => 'recommended',
				'label'  => $label,
				'text'   => __( 'No AI API is configured. Catalog search still works.', 'woassistcart-ai' ),
			);
		}

		if ( ! $probe_api ) {
			return array(
				'id'     => 'api',
				'ok'     => true,
				'status' => 'recommended',
				'label'  => $label,
				'text'   => __( 'An API key is stored. Run the health check to confirm it works.', 'woassistcart-ai' ),
			);
		}

		try {
			$result = $this->providers->create()->health_check();
		} catch ( \Throwable $exception ) {
			return array(
				'id'     => 'api',
				'ok'     => false,
				'status' => 'critical',
				'label'  => $label,
				'text'   => __( 'The API key could not be verified.', 'woassistcart-ai' ),
			);
		}

		if ( $result->ok ) {
			return array(
				'id'     => 'api',
				'ok'     => true,
				'status' => 'good',
				'label'  => $label,
				'text'   => sprintf(
					/* translators: 1: provider ID, 2: latency in milliseconds. */
					__( 'The %1$s API key works (%2$d ms).', 'woassistcart-ai' ),
					$this->providers->primary_id(),
					$result->latency_ms
				),
			);
		}

		return array(
			'id'     => 'api',
			'ok'     => false,
			'status' => 'critical',
			'label'  => $label,
			'text'   => '' !== $result->message ? $result->message : __( 'The API key could not be verified.', 'woassistcart-ai' ),
		);
	}

	/**
	 * One health row.
	 *
	 * @since 1.0.38
	 *
	 * @param array{id:string,ok:bool,status:string,label:string,text:string} $check Check.
	 * @return void
	 */
	private function render_health_row( array $check ): void {
		printf(
			'<li class="woassistcart-ai-health-item is-%1$s" data-health-id="%2$s"><strong>%3$s</strong><span>%4$s</span></li>',
			esc_attr( (string) $check['status'] ),
			esc_attr( (string) $check['id'] ),
			esc_html( (string) $check['label'] ),
			esc_html( (string) $check['text'] )
		);
	}

	/**
	 * WordPress Site Health result shape.
	 *
	 * @since 1.0.38
	 *
	 * @param string $test        Test ID.
	 * @param string $status      good, recommended, or critical.
	 * @param string $description Result text.
	 * @param string $label       Result label.
	 * @return array<string,mixed>
	 */
	private function site_health_result( string $test, string $status, string $description, string $label ): array {
		if ( ! in_array( $status, array( 'good', 'recommended', 'critical' ), true ) ) {
			$status = 'recommended';
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'WoAssistCart AI', 'woassistcart-ai' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '',
			'test'        => $test,
		);
	}
}
