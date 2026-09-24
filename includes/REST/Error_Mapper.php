<?php
/**
 * Exception to WP_Error conversion.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Exceptions\WoassistcartAi_Exception;
use WoassistcartAi\Exceptions\Rate_Limit_Exception;
use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * The one place internal exceptions become HTTP responses.
 *
 * Customers get a short, translated message plus a trace ID. They never see
 * provider names, model names, HTTP statuses from a vendor, stack traces, SQL or
 * file paths — all of that goes to the log against the same trace ID, which is
 * how a support ticket becomes answerable.
 *
 * @since 0.2.0
 */
final class Error_Mapper {

	/**
	 * Converts an exception into a REST error.
	 *
	 * @since 0.2.0
	 *
	 * @param \Throwable  $exception Failure to convert.
	 * @param string|null $trace_id  Trace ID, or null for the current one.
	 * @return \WP_Error
	 */
	public function to_wp_error( \Throwable $exception, ?string $trace_id = null ): \WP_Error {
		$trace_id = $trace_id ?? Trace::id();

		if ( $exception instanceof WoassistcartAi_Exception ) {
			$data = array(
				'status'   => $exception->get_status(),
				'trace_id' => $trace_id,
			);

			if ( $exception instanceof Rate_Limit_Exception ) {
				$data['retry_after'] = $exception->get_retry_after();
			}

			return new \WP_Error(
				$exception->get_error_code(),
				$exception->get_user_message(),
				$data
			);
		}

		return new \WP_Error(
			'woassistcart_ai_unexpected_error',
			__( 'Something went wrong. Please try again.', 'woassistcart-ai' ),
			array(
				'status'   => 500,
				'trace_id' => $trace_id,
			)
		);
	}
}
