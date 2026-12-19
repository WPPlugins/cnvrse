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

namespace Cnvrse\Shared;

/**
 * Security and Validation class
 */
final class Tanu_Security {

	/**
	 * Validation types
	 */
	const VALIDATE_EMAIL        = 'email';
	const VALIDATE_URL          = 'url';
	const VALIDATE_VISITOR_ID   = 'visitor_id';
	const VALIDATE_BOT_TOKEN    = 'bot_token';
	const VALIDATE_CHAT_ID      = 'chat_id';
	const VALIDATE_MESSAGE      = 'message';
	const VALIDATE_ALPHANUMERIC = 'alphanumeric';

	/**
	 * Validate input based on type
	 *
	 * @param mixed  $input Input to validate.
	 * @param string $type  Validation type.
	 * @param array  $options Additional options.
	 * @return mixed Validated input or false if invalid.
	 */
	public static function validate( $input, string $type, array $options = array() ) {
		switch ( $type ) {
			case self::VALIDATE_EMAIL:
				$email = sanitize_email( $input );
				return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;

			case self::VALIDATE_URL:
				$url = esc_url_raw( $input );
				// Optionally validate against allowed domains.
				if ( ! empty( $options['allowed_domains'] ) ) {
					$domain = wp_parse_url( $url, PHP_URL_HOST );
					if ( ! in_array( $domain, $options['allowed_domains'], true ) ) {
						return false;
					}
				}
				return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : false;

			case self::VALIDATE_VISITOR_ID:
				// Format: cnvrse_lite_1234567890_abc123xyz or cnvrse_pro_...
				$pattern = '/^cnvrse_(lite|pro)_\d{10,13}_[a-z0-9]{9}$/';
				return preg_match( $pattern, $input ) === 1 ? sanitize_text_field( $input ) : false;

			case self::VALIDATE_BOT_TOKEN:
				// Telegram bot token format: 123456789:ABCdefGHIjklMNOpqrsTUVwxyz.
				$pattern = '/^\d{8,10}:[A-Za-z0-9_-]{35}$/';
				return preg_match( $pattern, $input ) === 1 ? sanitize_text_field( $input ) : false;

			case self::VALIDATE_CHAT_ID:
				// Can be positive (user) or negative (group/channel).
				return is_numeric( $input ) ? intval( $input ) : false;

			case self::VALIDATE_MESSAGE:
				// Sanitize message content.
				$message = wp_kses_post( $input );
				// Check length.
				$max_length = $options['max_length'] ?? 5000;
				if ( strlen( $message ) > $max_length ) {
					$message = substr( $message, 0, $max_length );
				}
				return $message;

			case self::VALIDATE_ALPHANUMERIC:
				return preg_match( '/^[a-zA-Z0-9]+$/', $input ) === 1 ? sanitize_text_field( $input ) : false;

			default:
				return sanitize_text_field( $input );
		}
	}

	/**
	 * Check rate limit
	 *
	 * @param string $key    Rate limit key.
	 * @param int    $max    Maximum attempts.
	 * @param int    $window Time window in seconds.
	 * @return bool True if within limit, false if exceeded.
	 */
	public static function check_rate_limit( string $key, int $max = 30, int $window = 60 ): bool {
		$transient_key = 'cnvrse_rate_' . md5( $key );
		$attempts      = get_transient( $transient_key );

		if ( false === $attempts ) {
			// First attempt.
			set_transient( $transient_key, 1, $window );
			return true;
		}

		if ( $attempts >= $max ) {
			// Rate limit exceeded.
			return false;
		}

		// Increment attempts.
		set_transient( $transient_key, $attempts + 1, $window );
		return true;
	}

	/**
	 * Redact sensitive information from text
	 *
	 * @param string $text    Text to redact.
	 * @param array  $patterns Patterns to redact.
	 * @return string Redacted text.
	 */
	public static function redact( string $text, array $patterns = array() ): string {
		if ( empty( $patterns ) ) {
			$patterns = array( 'email', 'api_key', 'ip', 'credit_card' );
		}

		foreach ( $patterns as $pattern ) {
			switch ( $pattern ) {
				case 'email':
					// Redact email addresses.
					$text = preg_replace(
						'/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/',
						'[EMAIL_REDACTED]',
						$text
					);
					break;

				case 'api_key':
					// Redact API keys (various formats).
					$text = preg_replace(
						'/\b[A-Za-z0-9]{32,}\b/',
						'[API_KEY_REDACTED]',
						$text
					);
					// Telegram bot tokens.
					$text = preg_replace(
						'/\d{8,10}:[A-Za-z0-9_-]{35}/',
						'[BOT_TOKEN_REDACTED]',
						$text
					);
					break;

				case 'ip':
					// Redact IPv4 addresses.
					$text = preg_replace(
						'/\b(?:\d{1,3}\.){3}\d{1,3}\b/',
						'[IP_REDACTED]',
						$text
					);
					// Redact IPv6 addresses.
					$text = preg_replace(
						'/\b(?:[A-Fa-f0-9]{1,4}:){7}[A-Fa-f0-9]{1,4}\b/',
						'[IPv6_REDACTED]',
						$text
					);
					break;

				case 'credit_card':
					// Redact credit card numbers.
					$text = preg_replace(
						'/\b(?:\d[ -]*?){13,16}\b/',
						'[CC_REDACTED]',
						$text
					);
					break;
			}
		}

		return $text;
	}

	/**
	 * Sanitize array recursively
	 *
	 * @param array $array Array to sanitize.
	 * @return array Sanitized array.
	 */
	public static function sanitize_array( array $array ): array {
		$sanitized = array();

		foreach ( $array as $key => $value ) {
			$clean_key = sanitize_key( $key );

			if ( is_array( $value ) ) {
				$sanitized[ $clean_key ] = self::sanitize_array( $value );
			} elseif ( is_string( $value ) ) {
				$sanitized[ $clean_key ] = sanitize_text_field( $value );
			} else {
				$sanitized[ $clean_key ] = $value;
			}
		}

		return $sanitized;
	}

	/**
	 * Generate secure random string
	 *
	 * @param int $length String length.
	 * @return string Random string.
	 */
	public static function generate_random_string( int $length = 32 ): string {
		$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		$str   = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$str .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}

		return $str;
	}

	/**
	 * Check if request is from valid origin
	 *
	 * @return bool
	 */
	public static function is_valid_origin(): bool {
		// Check if request is from same origin.
		if ( ! isset( $_SERVER['HTTP_ORIGIN'] ) ) {
			return true; // No origin header, likely same-origin.
		}

		$origin   = esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		$site_url = get_site_url();

		// Fix: Ensure origin and site_url are never null.
		$origin   = $origin ?? '';
		$site_url = $site_url ?? '';

		// Check if origin matches site URL.
		return strpos( $origin, $site_url ) === 0;
	}

	/**
	 * Verify nonce with additional checks
	 *
	 * @param string $nonce Nonce to verify.
	 * @param string $action Action name.
	 * @return bool
	 */
	public static function verify_nonce( string $nonce, string $action ): bool {
		// Standard WordPress nonce verification.
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return false;
		}

		// Additional rate limiting on nonce verification.
		$user_id  = get_current_user_id();
		$rate_key = 'nonce_verify_' . $action . '_' . $user_id;

		// Allow max 100 verifications per minute.
		return self::check_rate_limit( $rate_key, 100, 60 );
	}

	/**
	 * Check if user can perform action
	 *
	 * @param string $capability Capability to check.
	 * @param int    $user_id Optional user ID.
	 * @return bool
	 */
	public static function user_can( string $capability, int $user_id = 0 ): bool {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Check capability.
		if ( ! user_can( $user_id, $capability ) ) {
			return false;
		}

		// Additional rate limiting for sensitive capabilities.
		if ( in_array( $capability, array( 'manage_options', 'delete_users', 'export' ), true ) ) {
			$rate_key = 'capability_' . $capability . '_' . $user_id;
			// Limit sensitive operations to 10 per minute.
			return self::check_rate_limit( $rate_key, 10, 60 );
		}

		return true;
	}

	/**
	 * Log security event
	 *
	 * @param string $event Event type.
	 * @param array  $data Event data.
	 * @return void
	 */
	public static function log_security_event( string $event, array $data = array() ): void {
		// Security event logging disabled for production.
		// Enable WP_DEBUG and WP_DEBUG_LOG to debug security events.
	}
}
