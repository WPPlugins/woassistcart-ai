<?php
/**
 * Admin analytics screen.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Analytics\Analytics_Service;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders assistant activity, funnel counts and attributed WooCommerce revenue.
 *
 * @since 1.0.10
 */
final class Analytics_Page {

	/**
	 * Analytics service.
	 *
	 * @since 1.0.10
	 * @var Analytics_Service
	 */
	private Analytics_Service $analytics;

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Analytics_Service $analytics Analytics.
	 * @param Settings          $settings  Settings.
	 */
	public function __construct( Analytics_Service $analytics, Settings $settings ) {
		$this->analytics = $analytics;
		$this->settings  = $settings;
	}

	/**
	 * Renders the analytics tab.
	 *
	 * @since 1.0.10
	 *
	 * @return void
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only range selection.
		$days   = isset( $_GET['days'] ) ? (int) $_GET['days'] : 7;
		$days   = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 7;
		$report = $this->analytics->report( $days );
		$base   = admin_url( 'admin.php?page=' . Menu::PAGE_SLUG . '&tab=analytics' );

		Ui::card_open(
			__( 'Analytics', 'woassistcart-ai' ),
			__( 'Counts come from stored chats and WooCommerce orders. Empty cards mean no matching activity in this window.', 'woassistcart-ai' ),
			'usage',
			'woassistcart-ai-analytics-toolbar-card'
		);

		echo '<div class="woassistcart-ai-analytics-toolbar">';
		echo '<div class="woassistcart-ai-analytics-toolbar-main">';
		echo '<nav class="woassistcart-ai-analytics-range" aria-label="' . esc_attr__( 'Date range', 'woassistcart-ai' ) . '">';

		foreach ( array( 7, 30, 90 ) as $range ) {
			printf(
				'<a href="%1$s" class="%2$s">%3$s</a>',
				esc_url( add_query_arg( 'days', $range, $base ) ),
				$days === $range ? 'is-active' : '',
				esc_html(
					sprintf(
						/* translators: %d: number of days */
						__( 'Last %d days', 'woassistcart-ai' ),
						$range
					)
				)
			);
		}

		echo '</nav></div></div>';
		Ui::card_close();

		if ( ! $report['enabled'] ) {
			echo '<p>' . esc_html__( 'Analytics recording is turned off. Turn it on below to collect new activity.', 'woassistcart-ai' ) . '</p>';
		}

		echo '<div class="woassistcart-ai-stat-grid woassistcart-ai-analytics-kpis">';
		$this->kpi( __( 'Conversations', 'woassistcart-ai' ), (int) $report['conversations'], 'qa' );
		$this->kpi( __( 'Shopper messages', 'woassistcart-ai' ), (int) $report['messages'], 'chatbot' );
		$this->kpi( __( 'Product searches', 'woassistcart-ai' ), (int) $report['searches'], 'search' );
		$this->kpi( __( 'Recommendations', 'woassistcart-ai' ), (int) $report['recommendations'], 'recommendations' );
		$this->kpi( __( 'Cart actions', 'woassistcart-ai' ), (int) $report['cart'], 'cart' );
		$this->kpi( __( 'Order lookups', 'woassistcart-ai' ), (int) $report['orders'], 'orders' );
		$this->kpi( __( 'Policy answers', 'woassistcart-ai' ), (int) $report['policy'], 'qa' );
		$this->kpi( __( 'Knowledge answers', 'woassistcart-ai' ), (int) $report['knowledge'], 'qa' );
		$this->kpi( __( 'Handoffs', 'woassistcart-ai' ), (int) $report['handoffs'], 'chatbot' );
		$this->kpi( __( 'Unanswered', 'woassistcart-ai' ), (int) $report['unanswered'], 'search' );
		$this->kpi( __( 'Attributed orders', 'woassistcart-ai' ), (int) $report['attributed'], 'orders' );
		$this->kpi_text( __( 'Attributed revenue', 'woassistcart-ai' ), (string) $report['revenue_html'], (float) $report['revenue'] > 0, 'cart' );
		echo '</div>';

		Ui::card_open(
			__( 'Assistant turns by day', 'woassistcart-ai' ),
			__( 'Each bar is the number of assistant replies recorded that day.', 'woassistcart-ai' ),
			'usage'
		);

		$max = 1;
		foreach ( $report['daily'] as $day ) {
			$max = max( $max, (int) $day['total'] );
		}

		echo '<div class="woassistcart-ai-analytics-chart">';
		foreach ( $report['daily'] as $day ) {
			$height = (int) round( ( (int) $day['total'] / $max ) * 100 );
			printf(
				'<div class="woassistcart-ai-analytics-bar" title="%1$s"><span style="height:%2$d%%"></span><em>%3$s</em></div>',
				esc_attr( $day['label'] . ': ' . (string) $day['total'] ),
				absint( max( 4, $height ) ),
				esc_html( (string) $day['total'] )
			);
		}
		echo '</div>';
		Ui::card_close();

		Ui::card_open(
			__( 'Shopping funnel', 'woassistcart-ai' ),
			__( 'Logged-in orders count only when the same customer chats and then places a WooCommerce order inside the attribution window.', 'woassistcart-ai' ),
			'orders'
		);

		$funnel = array(
			array( __( 'Conversations', 'woassistcart-ai' ), (int) $report['conversations'] ),
			array( __( 'Product searches', 'woassistcart-ai' ), (int) $report['searches'] ),
			array( __( 'Cart actions', 'woassistcart-ai' ), (int) $report['cart'] ),
			array( __( 'Attributed orders', 'woassistcart-ai' ), (int) $report['attributed'] ),
		);
		$top = max( 1, (int) $report['conversations'] );

		echo '<ul class="woassistcart-ai-analytics-funnel">';
		foreach ( $funnel as $step ) {
			$share = (int) round( ( $step[1] / $top ) * 100 );
			echo '<li>';
			echo '<div class="woassistcart-ai-analytics-funnel-meta">';
			printf( '<strong>%s</strong>', esc_html( $step[0] ) );
			printf( '<span>%s</span>', esc_html( number_format_i18n( $step[1] ) ) );
			echo '</div>';
			printf(
				'<div class="woassistcart-ai-analytics-funnel-track"><span style="width:%d%%"></span></div>',
				absint( max( 0, min( 100, $share ) ) )
			);
			echo '</li>';
		}
		echo '</ul>';
		Ui::card_close();

		$this->render_settings();
	}

	/**
	 * Renders analytics settings.
	 *
	 * @since 1.0.10
	 *
	 * @return void
	 */
	private function render_settings(): void {
		$name   = Settings::OPTION_MAIN;
		$values = $this->settings->all();

		Ui::card_open(
			__( 'Analytics settings', 'woassistcart-ai' ),
			__( 'Recording stores event names and conversation IDs. It does not store shopper emails or message text.', 'woassistcart-ai' ),
			'settings'
		);

		echo '<form method="post" action="options.php" class="woassistcart-ai-form">';
		settings_fields( 'woassistcart_ai_general' );
		Ui::field_keys(
			$name,
			array( 'analytics_enabled', 'analytics_attribution', 'analytics_window_days', 'analytics_retention_days' )
		);

		Ui::field_toggle(
			$name . '[analytics_enabled]',
			__( 'Record assistant analytics', 'woassistcart-ai' ),
			$this->settings->get_bool( 'analytics_enabled', true ),
			__( 'When off, new chats are not added to this report.', 'woassistcart-ai' )
		);

		Ui::field_toggle(
			$name . '[analytics_attribution]',
			__( 'Attribute WooCommerce orders', 'woassistcart-ai' ),
			$this->settings->get_bool( 'analytics_attribution', true ),
			__( 'Counts orders placed by a logged-in shopper after they used the assistant.', 'woassistcart-ai' )
		);

		Ui::field_number(
			$name . '[analytics_window_days]',
			__( 'Attribution window (days)', 'woassistcart-ai' ),
			(int) ( $values['analytics_window_days'] ?? 7 ),
			1,
			30,
			__( 'How long after the last assistant message an order can still be counted.', 'woassistcart-ai' )
		);

		Ui::field_number(
			$name . '[analytics_retention_days]',
			__( 'Keep analytics events (days)', 'woassistcart-ai' ),
			(int) ( $values['analytics_retention_days'] ?? 90 ),
			7,
			365,
			__( 'Older event rows are removed by the daily cleanup job.', 'woassistcart-ai' )
		);

		Ui::save_button();
		echo '</form>';
		Ui::card_close();
	}

	/**
	 * Renders one numeric KPI card.
	 *
	 * @since 1.0.10
	 *
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @param string $icon  Icon.
	 * @return void
	 */
	private function kpi( string $label, int $value, string $icon ): void {
		$this->kpi_text( $label, number_format_i18n( $value ), $value > 0, $icon );
	}

	/**
	 * Renders one KPI card.
	 *
	 * @since 1.0.10
	 *
	 * @param string $label Label.
	 * @param string $value Display value.
	 * @param bool   $has   Whether data exists.
	 * @param string $icon  Icon.
	 * @return void
	 */
	private function kpi_text( string $label, string $value, bool $has, string $icon ): void {
		echo '<article class="woassistcart-ai-stat-card">';
		printf( '<span class="woassistcart-ai-stat-icon">%s</span>', Ui::icon( $icon ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hard-coded SVG.
		printf( '<p class="woassistcart-ai-stat-label">%s</p>', esc_html( $label ) );

		if ( $has ) {
			printf( '<p class="woassistcart-ai-stat-value">%s</p>', esc_html( $value ) );
		} else {
			printf( '<p class="woassistcart-ai-stat-empty">%s</p>', esc_html__( 'No data yet', 'woassistcart-ai' ) );
		}

		echo '</article>';
	}
}
