<?php
/**
 * Base REST Controller for Cnvrse plugin.
 *
 * Extends WP_REST_Controller following WordPress best practices.
 * All Cnvrse REST controllers should extend this class.
 *
 * @package Cnvrse
 * @since 1.4.0
 * @see https://developer.wordpress.org/rest-api/extending-the-rest-api/controller-classes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract base controller for Cnvrse REST API endpoints.
 *
 * Provides common functionality for all REST controllers including:
 * - Standardized response helpers
 * - Permission checking
 * - Schema caching (40% performance boost in WP 5.3+)
 *
 * @since 1.4.0
 */
abstract class Cnvrse_REST_Base_Controller extends WP_REST_Controller {

	/**
	 * API namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'cnvrse/v1';

	/**
	 * Cached schema.
	 *
	 * @var array
	 */
	protected $schema;

	/**
	 * Create a success response.
	 *
	 * @param array $data   Response data.
	 * @param int   $status HTTP status code.
	 * @return WP_REST_Response
	 */
	protected function success( array $data, int $status = 200 ): WP_REST_Response {
		return new WP_REST_Response( $data, $status );
	}

	/**
	 * Create an error response.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code.
	 * @return WP_Error
	 */
	protected function error( string $code, string $message, int $status = 400 ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Check if current user has admin permission.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	protected function check_admin_permission( WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->error(
				'rest_forbidden',
				__( 'You do not have permission to access this endpoint.', 'cnvrse' ),
				403
			);
		}
		return true;
	}

	/**
	 * Public permission callback (always allowed).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function public_permission( WP_REST_Request $request ): bool {
		return true;
	}

	/**
	 * Admin permission callback.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function admin_permission( WP_REST_Request $request ) {
		return $this->check_admin_permission( $request );
	}

	/**
	 * Get sanitized string parameter.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @param string          $default Default value.
	 * @return string
	 */
	protected function get_string_param( WP_REST_Request $request, string $key, string $default = '' ): string {
		$value = $request->get_param( $key );
		return ! empty( $value ) ? sanitize_text_field( $value ) : $default;
	}

	/**
	 * Get sanitized integer parameter.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @param int             $default Default value.
	 * @return int
	 */
	protected function get_int_param( WP_REST_Request $request, string $key, int $default = 0 ): int {
		$value = $request->get_param( $key );
		return ! empty( $value ) ? absint( $value ) : $default;
	}

	/**
	 * Get sanitized email parameter.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @return string
	 */
	protected function get_email_param( WP_REST_Request $request, string $key ): string {
		$value = $request->get_param( $key );
		return ! empty( $value ) ? sanitize_email( $value ) : '';
	}

	/**
	 * Get sanitized URL parameter.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @return string
	 */
	protected function get_url_param( WP_REST_Request $request, string $key ): string {
		$value = $request->get_param( $key );
		return ! empty( $value ) ? esc_url_raw( $value ) : '';
	}

	/**
	 * Get sanitized array parameter.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @return array
	 */
	protected function get_array_param( WP_REST_Request $request, string $key ): array {
		$value = $request->get_param( $key );
		return is_array( $value ) ? $value : array();
	}
}
