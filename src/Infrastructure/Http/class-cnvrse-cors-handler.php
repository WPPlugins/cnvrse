<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cnvrse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CorsHandler Class
 *
 * Handles CORS headers for Multi-Site Hub (satellite sites).
 * Allows cross-origin requests from registered satellite domains.
 * Extracted from rest-api-hooks.php.
 *
 * @since 1.3.0
 */
class Cnvrse_Cors_Handler {

	/**
	 * Register CORS hooks
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'add_cors_headers' ), 5 );
		add_action( 'init', array( $this, 'handle_preflight' ), 1 );
	}

	/**
	 * Add CORS headers for REST API requests
	 */
	public function add_cors_headers() {
		$origin = $this->get_origin();

		// Only add CORS for cnvrse endpoints with site key header.
		if ( isset( $_SERVER['HTTP_X_CNVRSE_SITE_KEY'] ) && $origin ) {
			$this->send_cors_headers( $origin, 'GET, POST, OPTIONS', 'Content-Type, X-Cnvrse-Site-Key, X-WP-Nonce' );
		}

		// Also allow CORS for upload-image endpoint (file uploads can't use custom headers easily).
		// The actual site_key validation happens in the endpoint callback.
		if ( $origin && $this->is_upload_image_request() ) {
			$this->send_cors_headers( $origin, 'POST, OPTIONS', 'Content-Type' );
		}
	}

	/**
	 * Handle OPTIONS preflight requests
	 */
	public function handle_preflight() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'OPTIONS' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$origin = $this->get_origin();

		// Handle preflight for site key authenticated requests.
		if ( isset( $_SERVER['HTTP_X_CNVRSE_SITE_KEY'] ) && $origin ) {
			$this->send_cors_headers( $origin, 'GET, POST, OPTIONS', 'Content-Type, X-Cnvrse-Site-Key, X-WP-Nonce', true );
			exit;
		}

		// Handle preflight for upload-image endpoint (no custom headers needed).
		if ( $origin && $this->is_upload_image_request() ) {
			$this->send_cors_headers( $origin, 'POST, OPTIONS', 'Content-Type', true );
			exit;
		}
	}

	/**
	 * Get the HTTP Origin header
	 *
	 * @return string Origin or empty string.
	 */
	private function get_origin() {
		return isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_url( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
	}

	/**
	 * Check if this is an upload-image endpoint request
	 *
	 * @return bool True if upload-image request.
	 */
	private function is_upload_image_request() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return strpos( $request_uri, '/cnvrse/v1/upload-image' ) !== false;
	}

	/**
	 * Send CORS headers
	 *
	 * @param string $origin         The allowed origin.
	 * @param string $methods        Allowed methods.
	 * @param string $headers        Allowed headers.
	 * @param bool   $include_max_age Whether to include max-age header.
	 */
	private function send_cors_headers( $origin, $methods, $headers, $include_max_age = false ) {
		header( 'Access-Control-Allow-Origin: ' . $origin );
		header( 'Access-Control-Allow-Methods: ' . $methods );
		header( 'Access-Control-Allow-Headers: ' . $headers );
		header( 'Access-Control-Allow-Credentials: true' );

		if ( $include_max_age ) {
			header( 'Access-Control-Max-Age: 86400' );
		}
	}
}
