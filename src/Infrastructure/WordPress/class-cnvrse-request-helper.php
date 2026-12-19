<?php
/**
 * This file is part of Cnvrse Lite .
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
 * Request Helper Class
 *
 * Centralized methods for safely accessing request data from $_SERVER.
 *
 * @since 1.1.0
 */
class Cnvrse_Request_Helper {

	/**
	 * Get user agent string
	 *
	 * Returns sanitized HTTP_USER_AGENT from $_SERVER.
	 *
	 * @return string User agent string or empty string if not available.
	 */
	public static function get_user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
	}

	/**
	 * Get user agent with length limit
	 *
	 * Useful for database columns with length restrictions.
	 *
	 * @param int $max_length Maximum length (default: 255).
	 * @return string Truncated user agent string.
	 */
	public static function get_user_agent_limited( $max_length = 255 ) {
		$user_agent = self::get_user_agent();
		return substr( $user_agent, 0, $max_length );
	}

	/**
	 * Get referer URL
	 *
	 * Returns sanitized HTTP_REFERER from $_SERVER.
	 *
	 * @return string Referer URL or empty string if not available.
	 */
	public static function get_referer() {
		return isset( $_SERVER['HTTP_REFERER'] )
			? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) )
			: '';
	}

	/**
	 * Get request method
	 *
	 * Returns the HTTP request method (GET, POST, etc.).
	 *
	 * @return string Request method in uppercase.
	 */
	public static function get_request_method() {
		return isset( $_SERVER['REQUEST_METHOD'] )
			? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			: 'GET';
	}

	/**
	 * Get request URI
	 *
	 * Returns the current request URI.
	 *
	 * @return string Request URI.
	 */
	public static function get_request_uri() {
		return isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
	}

	/**
	 * Check if request is AJAX
	 *
	 * @return bool True if AJAX request.
	 */
	public static function is_ajax() {
		return defined( 'DOING_AJAX' ) && DOING_AJAX;
	}

	/**
	 * Check if request is from REST API
	 *
	 * @return bool True if REST API request.
	 */
	public static function is_rest_api() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Get all request headers
	 *
	 * Returns an array of all HTTP headers from the request.
	 *
	 * @return array Associative array of headers.
	 */
	public static function get_all_headers() {
		if ( function_exists( 'getallheaders' ) ) {
			return getallheaders();
		}

		// Fallback for servers without getallheaders().
		$headers = array();
		foreach ( $_SERVER as $key => $value ) {
			if ( strpos( $key, 'HTTP_' ) === 0 ) {
				$header_key             = str_replace( ' ', '-', ucwords( strtolower( str_replace( '_', ' ', substr( $key, 5 ) ) ) ) );
				$headers[ $header_key ] = sanitize_text_field( wp_unslash( $value ) );
			}
		}

		return $headers;
	}

	/**
	 * Get specific header value
	 *
	 * @param string $header_name Header name (case-insensitive).
	 * @return string|null Header value or null if not found.
	 */
	public static function get_header( $header_name ) {
		$headers           = self::get_all_headers();
		$header_name_lower = strtolower( $header_name );

		foreach ( $headers as $key => $value ) {
			if ( strtolower( $key ) === $header_name_lower ) {
				return $value;
			}
		}

		return null;
	}
}
