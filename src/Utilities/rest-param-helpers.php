<?php
/**
 * REST Parameter Helper
 *
 * Provides type-safe parameter extraction from WP_REST_Request objects.
 * Eliminates PHPStan errors about mixed types passed to sanitization functions.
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
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get string parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param string          $default Default value if not found or not string.
 * @return string Sanitized string value.
 */
function cnvrse_get_string_param( WP_REST_Request $request, string $key, string $default = '' ): string {
	$value = $request->get_param( $key );
	return is_string( $value ) ? sanitize_text_field( $value ) : $default;
}

/**
 * Get integer parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param int             $default Default value if not found or not numeric.
 * @return int Integer value.
 */
function cnvrse_get_int_param( WP_REST_Request $request, string $key, int $default = 0 ): int {
	$value = $request->get_param( $key );
	return is_numeric( $value ) ? absint( $value ) : $default;
}

/**
 * Get URL parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param string          $default Default value if not found or not string.
 * @return string Sanitized URL.
 */
function cnvrse_get_url_param( WP_REST_Request $request, string $key, string $default = '' ): string {
	$value = $request->get_param( $key );
	return is_string( $value ) ? esc_url_raw( $value ) : $default;
}

/**
 * Get email parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param string          $default Default value if not found or invalid.
 * @return string Sanitized email or default.
 */
function cnvrse_get_email_param( WP_REST_Request $request, string $key, string $default = '' ): string {
	$value = $request->get_param( $key );
	if ( ! is_string( $value ) ) {
		return $default;
	}
	$email = sanitize_email( $value );
	return is_email( $email ) ? $email : $default;
}

/**
 * Get textarea parameter from REST request (type-safe)
 *
 * Allows multiline content, preserves line breaks.
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param string          $default Default value if not found or not string.
 * @return string Sanitized textarea content.
 */
function cnvrse_get_textarea_param( WP_REST_Request $request, string $key, string $default = '' ): string {
	$value = $request->get_param( $key );
	return is_string( $value ) ? sanitize_textarea_field( $value ) : $default;
}

/**
 * Get message parameter from REST request (type-safe)
 *
 * Allows safe HTML content (links, basic formatting).
 *
 * @param WP_REST_Request $request   REST request object.
 * @param string          $key       Parameter key.
 * @param string          $default   Default value if not found or not string.
 * @param int             $max_length Maximum allowed length (0 = no limit).
 * @return string Sanitized message content.
 */
function cnvrse_get_message_param( WP_REST_Request $request, string $key, string $default = '', int $max_length = 5000 ): string {
	$value = $request->get_param( $key );
	if ( ! is_string( $value ) ) {
		return $default;
	}
	$message = wp_kses_post( $value );
	if ( $max_length > 0 && strlen( $message ) > $max_length ) {
		$message = substr( $message, 0, $max_length );
	}
	return $message;
}

/**
 * Get boolean parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param bool            $default Default value if not found.
 * @return bool Boolean value.
 */
function cnvrse_get_bool_param( WP_REST_Request $request, string $key, bool $default = false ): bool {
	$value = $request->get_param( $key );
	if ( null === $value ) {
		return $default;
	}
	return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
}

/**
 * Get array parameter from REST request (type-safe)
 *
 * @param WP_REST_Request $request REST request object.
 * @param string          $key     Parameter key.
 * @param array           $default Default value if not found or not array.
 * @return array Array value (keys sanitized).
 */
function cnvrse_get_array_param( WP_REST_Request $request, string $key, array $default = array() ): array {
	$value = $request->get_param( $key );
	if ( ! is_array( $value ) ) {
		return $default;
	}
	// Recursively sanitize array.
	return cnvrse_sanitize_array_recursive( $value );
}

/**
 * Recursively sanitize array values
 *
 * @param array $array Array to sanitize.
 * @return array Sanitized array.
 */
function cnvrse_sanitize_array_recursive( array $array ): array {
	$sanitized = array();
	foreach ( $array as $key => $value ) {
		$clean_key = sanitize_key( $key );
		if ( is_array( $value ) ) {
			$sanitized[ $clean_key ] = cnvrse_sanitize_array_recursive( $value );
		} elseif ( is_string( $value ) ) {
			$sanitized[ $clean_key ] = sanitize_text_field( $value );
		} elseif ( is_numeric( $value ) ) {
			$sanitized[ $clean_key ] = $value;
		} elseif ( is_bool( $value ) ) {
			$sanitized[ $clean_key ] = $value;
		}
		// Skip null and other types.
	}
	return $sanitized;
}
