<?php
/**
 * Environment pre-flight checks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the plugin may register anything at all.
 *
 * On failure the plugin renders an admin notice and returns without registering
 * hooks, routes or cron. Half-booting a commerce plugin is worse than not
 * booting it.
 *
 * @since 0.2.0
 */
final class Requirements {

	/**
	 * Minimum PHP version.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $min_php;

	/**
	 * Minimum WordPress version.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $min_wp;

	/**
	 * Minimum WooCommerce version.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $min_wc;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $min_php Minimum PHP version.
	 * @param string $min_wp  Minimum WordPress version.
	 * @param string $min_wc  Minimum WooCommerce version.
	 */
	public function __construct( string $min_php, string $min_wp, string $min_wc ) {
		$this->min_php = $min_php;
		$this->min_wp  = $min_wp;
		$this->min_wc  = $min_wc;
	}

	/**
	 * Whether every hard requirement is met.
	 *
	 * Deliberately does not build any message. This runs on `plugins_loaded`,
	 * before `init`, and calling a translation function that early triggers
	 * just-in-time text-domain loading — which WordPress 6.7 and newer flag as
	 * a mistake. Messages are therefore produced only by
	 * {@see self::get_failures()}, which is called from admin render paths.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_satisfied(): bool {
		if ( version_compare( PHP_VERSION, $this->min_php, '<' ) ) {
			return false;
		}

		$wp_version = $this->get_wp_version();

		if ( '' !== $wp_version && version_compare( $wp_version, $this->min_wp, '<' ) ) {
			return false;
		}

		if ( ! $this->is_woocommerce_active() ) {
			return false;
		}

		return version_compare( $this->get_woocommerce_version(), $this->min_wc, '>=' );
	}

	/**
	 * Returns translated descriptions of every unmet hard requirement.
	 *
	 * Only safe to call once `init` has run, because it translates.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function get_failures(): array {
		$failures = array();

		if ( version_compare( PHP_VERSION, $this->min_php, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'PHP %1$s or newer is required. This site runs PHP %2$s.', 'woassistcart-ai' ),
				$this->min_php,
				PHP_VERSION
			);
		}

		$wp_version = $this->get_wp_version();

		if ( '' !== $wp_version && version_compare( $wp_version, $this->min_wp, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'WordPress %1$s or newer is required. This site runs WordPress %2$s.', 'woassistcart-ai' ),
				$this->min_wp,
				$wp_version
			);
		}

		if ( ! $this->is_woocommerce_active() ) {
			$failures[] = __( 'WooCommerce must be installed and active.', 'woassistcart-ai' );

			return $failures;
		}

		$wc_version = $this->get_woocommerce_version();

		if ( version_compare( $wc_version, $this->min_wc, '<' ) ) {
			$failures[] = sprintf(
				/* translators: 1: required WooCommerce version, 2: current WooCommerce version. */
				__( 'WooCommerce %1$s or newer is required. This site runs WooCommerce %2$s.', 'woassistcart-ai' ),
				$this->min_wc,
				$wc_version
			);
		}

		return $failures;
	}

	/**
	 * Returns soft warnings: things that reduce functionality but do not stop the plugin.
	 *
	 * Only safe to call once `init` has run, because it translates.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function get_warnings(): array {
		$warnings = array();

		if ( ! Security\Encryption::is_available() ) {
			$warnings[] = __( 'The OpenSSL extension with AES-256-GCM support is unavailable, so API keys cannot be stored securely. Define your provider keys as constants in wp-config.php instead.', 'woassistcart-ai' );
		}

		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			$warnings[] = __( 'This site blocks external HTTP requests (WP_HTTP_BLOCK_EXTERNAL). Add your AI provider host to WP_ACCESSIBLE_HOSTS or provider requests will fail.', 'woassistcart-ai' );
		}

		return $warnings;
	}

	/**
	 * Whether WooCommerce is loaded in this request.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_woocommerce_active(): bool {
		return defined( 'WC_VERSION' ) || class_exists( 'WooCommerce', false );
	}

	/**
	 * Returns the active WooCommerce version, or an empty string.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_woocommerce_version(): string {
		if ( defined( 'WC_VERSION' ) ) {
			return (string) WC_VERSION;
		}

		return '';
	}

	/**
	 * Returns the WordPress version.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_wp_version(): string {
		return isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
	}

	/**
	 * Whether High-Performance Order Storage is enabled on this store.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_hpos_enabled(): bool {
		return Compatibility\Hpos_Compat::is_enabled();
	}

	/**
	 * Returns the minimum supported PHP version.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_min_php(): string {
		return $this->min_php;
	}

	/**
	 * Returns the minimum supported WordPress version.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_min_wp(): string {
		return $this->min_wp;
	}

	/**
	 * Returns the minimum supported WooCommerce version.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_min_wc(): string {
		return $this->min_wc;
	}
}
