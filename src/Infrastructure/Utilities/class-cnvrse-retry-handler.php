<?php
/**
 * Retry Handler Utility
 *
 * Reusable retry logic with exponential backoff for API calls.
 * Can be used for geolocation, Telegram, webhooks, or any external service.
 *
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retry Handler Class
 *
 * Implements exponential backoff retry logic for API calls.
 *
 * Example usage:
 * ```php
 * $retry = new Cnvrse_Retry_Handler();
 *
 * $result = $retry->execute( function() use ( $api ) {
 *     return $api->make_request();
 * }, 3, 2 );
 * ```
 *
 * Retry schedule with default settings (3 attempts, 2s base delay):
 * - Attempt 1: Immediate
 * - Wait 2 seconds (2^0 * 2)
 * - Attempt 2: After 2s
 * - Wait 4 seconds (2^1 * 2)
 * - Attempt 3: After 4s more
 * - Wait 8 seconds (2^2 * 2)
 * - If all fail: throw exception
 *
 * @since 1.2.0
 */
class Cnvrse_Retry_Handler {

	/**
	 * Execute a callable with retry logic and exponential backoff
	 *
	 * The callable should return a value on success or throw an exception on failure.
	 * If the callable returns a WP_Error object, it will be treated as a failure
	 * and converted to an exception.
	 *
	 * @since 1.2.0
	 *
	 * @param callable $callback The function to execute (must return value or throw exception).
	 * @param int      $max_attempts Maximum number of attempts (default: 3).
	 * @param int      $base_delay Base delay in seconds for exponential backoff (default: 2).
	 * @return mixed The result from the successful callback execution.
	 * @throws Exception If all retry attempts fail.
	 */
	public function execute( callable $callback, $max_attempts = 3, $base_delay = 2 ) {
		$attempt    = 0;
		$last_error = null;
		$errors_log = array();

		while ( $attempt < $max_attempts ) {
			++$attempt;

			try {
				// Execute the callback.
				$result = call_user_func( $callback );

				// WordPress-specific: Handle WP_Error as failure.
				if ( is_wp_error( $result ) ) {
					throw new Exception( esc_html( $result->get_error_message() ) );
				}

				// Success - return immediately.
				return $result;

			} catch ( Exception $e ) {
				// Log this attempt's error.
				$last_error   = $e;
				$errors_log[] = sprintf(
					'Attempt %d/%d failed: %s',
					$attempt,
					$max_attempts,
					$e->getMessage()
				);

				// If we haven't exhausted attempts, wait before retrying.
				if ( $attempt < $max_attempts ) {
					// Exponential backoff: 2^(attempt-1) * base_delay.
					// Attempt 1 → 2^0 * 2 = 2s.
					// Attempt 2 → 2^1 * 2 = 4s.
					// Attempt 3 → 2^2 * 2 = 8s.
					$delay = pow( 2, $attempt - 1 ) * $base_delay;

					// Sleep for the calculated delay.
					sleep( $delay );
				}
			}
		}

		// All attempts failed - throw exception with full error log.
		$error_message = sprintf(
			'All %d retry attempts failed. Errors: %s',
			$max_attempts,
			implode( '; ', $errors_log )
		);

		throw new Exception( esc_html( $error_message ) );
	}

	/**
	 * Execute with custom retry strategy
	 *
	 * Allows specifying custom delays for each retry attempt instead of
	 * exponential backoff. Useful for APIs with specific retry requirements.
	 *
	 * Example:
	 * ```php
	 * $retry = new Cnvrse_Retry_Handler();
	 *
	 * // Custom delays: 1s, 5s, 30s.
	 * $result = $retry->execute_with_delays( function() {
	 *     return $api->call();
	 * }, [1, 5, 30] );
	 * ```
	 *
	 * @since 1.2.0
	 *
	 * @param callable $callback The function to execute.
	 * @param array    $delays Array of delays in seconds for each retry (e.g., [1, 5, 30]).
	 * @return mixed The result from the successful callback execution.
	 * @throws Exception If all retry attempts fail.
	 */
	public function execute_with_delays( callable $callback, array $delays ) {
		$max_attempts = count( $delays ) + 1; // +1 for initial attempt.
		$attempt      = 0;
		$last_error   = null;
		$errors_log   = array();

		while ( $attempt < $max_attempts ) {
			++$attempt;

			try {
				// Execute the callback.
				$result = call_user_func( $callback );

				// WordPress-specific: Handle WP_Error as failure.
				if ( is_wp_error( $result ) ) {
					throw new Exception( esc_html( $result->get_error_message() ) );
				}

				// Success.
				return $result;

			} catch ( Exception $e ) {
				$last_error   = $e;
				$errors_log[] = sprintf(
					'Attempt %d/%d failed: %s',
					$attempt,
					$max_attempts,
					$e->getMessage()
				);

				// If we have more attempts, use the delay for this retry.
				if ( $attempt < $max_attempts ) {
					$delay_index = $attempt - 1; // Array is 0-indexed.
					$delay       = $delays[ $delay_index ];

					sleep( $delay );
				}
			}
		}

		// All attempts failed.
		throw new Exception(
			esc_html(
				sprintf(
					'All %d retry attempts failed. Errors: %s',
					$max_attempts,
					implode( '; ', $errors_log )
				)
			)
		);
	}
}
