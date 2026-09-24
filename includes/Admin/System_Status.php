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
}
