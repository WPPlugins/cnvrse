<?php
/**
 * Timezone Helper Utility
 *
 * Centralized timezone management for Cnvrse plugins.
 * Handles UTC storage, site timezone display, and visitor timezone detection.
 *
 * Pattern:
 * - Store all timestamps in UTC (database normalization)
 * - Display in site timezone for operators (WordPress timezone setting)
 * - Display in visitor timezone when available (detected via JavaScript)
 * - Use hybrid display: relative time (<24h), absolute time (>48h)
 *
 * @package    Cnvrse_Lite
 * @subpackage Utilities
 * @since      1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Timezone Helper Class
 *
 * @since 1.2.0
 */
class Cnvrse_Timezone_Helper {

	/**
	 * Get current UTC timestamp for database storage
	 *
	 * Replaces all instances of gmdate('Y-m-d H:i:s') throughout codebase.
	 * Uses WordPress core function for consistency.
	 *
	 * @since 1.2.0
	 * @return string MySQL datetime in UTC (Y-m-d H:i:s format)
	 */
	public static function get_utc_timestamp() {
		return current_time( 'mysql', true );
	}

	/**
	 * Format UTC timestamp for display in site timezone
	 *
	 * Converts UTC timestamp to site timezone (WordPress setting).
	 * Used for operator dashboard, admin pages, etc.
	 *
	 * @since 1.2.0
	 * @param string $utc_timestamp MySQL datetime in UTC.
	 * @param string $format        Optional. PHP date format. Default: 'M j, Y \a\t g:i A T'.
	 * @return string Formatted date in site timezone, or empty string if invalid input.
	 */
	public static function format_for_display( $utc_timestamp, $format = 'M j, Y \a\t g:i A T' ) {
		if ( empty( $utc_timestamp ) ) {
			return '';
		}

		// Convert MySQL datetime to Unix timestamp.
		$timestamp = strtotime( $utc_timestamp . ' UTC' );

		if ( false === $timestamp ) {
			return '';
		}

		// wp_date() automatically applies site timezone.
		return wp_date( $format, $timestamp );
	}

	/**
	 * Get relative time string (hybrid approach)
	 *
	 * Industry best practice: Show relative time for recent messages,
	 * absolute time for older messages.
	 *
	 * Thresholds:
	 * - 0-59 seconds: "Just now"
	 * - 1-59 minutes: "X minutes ago"
	 * - 1-23 hours: "X hours ago"
	 * - 24-47 hours: "Yesterday at H:MM AM/PM"
	 * - 48+ hours: "MMM D, YYYY at H:MM AM/PM"
	 *
	 * @since 1.2.0
	 * @param string $utc_timestamp MySQL datetime in UTC.
	 * @return string Relative or absolute time string, or empty string if invalid input.
	 */
	public static function get_relative_time( $utc_timestamp ) {
		if ( empty( $utc_timestamp ) ) {
			return '';
		}

		// Convert UTC timestamp to Unix timestamp.
		$timestamp = strtotime( $utc_timestamp . ' UTC' );

		if ( false === $timestamp ) {
			return '';
		}

		// Get current time in UTC.
		$now  = time();
		$diff = $now - $timestamp;

		// Just now (0-59 seconds).
		if ( $diff < 60 ) {
			return __( 'Just now', 'cnvrse' );
		}

		// Minutes ago (1-59 minutes).
		if ( $diff < 3600 ) {
			$minutes = floor( $diff / 60 );
			return sprintf(
				/* translators: %d: number of minutes */
				_n( '%d minute ago', '%d minutes ago', $minutes, 'cnvrse' ),
				$minutes
			);
		}

		// Hours ago (1-23 hours).
		if ( $diff < 86400 ) {
			$hours = floor( $diff / 3600 );
			return sprintf(
				/* translators: %d: number of hours */
				_n( '%d hour ago', '%d hours ago', $hours, 'cnvrse' ),
				$hours
			);
		}

		// Yesterday at H:MM AM/PM (24-47 hours).
		if ( $diff < 172800 ) {
			return sprintf(
				/* translators: %s: time in format "3:45 PM" */
				__( 'Yesterday at %s', 'cnvrse' ),
				wp_date( 'g:i A', $timestamp )
			);
		}

		// Absolute time for older messages (48+ hours).
		return self::format_for_display( $utc_timestamp, 'M j, Y \a\t g:i A' );
	}

	/**
	 * Save visitor timezone information
	 *
	 * Stores timezone data from JavaScript detection (Intl API).
	 * Used to display timestamps in visitor's local time.
	 *
	 * @since 1.2.0
	 * @param int    $conversation_id  Conversation post ID.
	 * @param string $timezone_name    IANA timezone identifier (e.g., "America/New_York").
	 * @param int    $timezone_offset  Minutes offset from UTC (e.g., -240 for EDT).
	 * @return bool True on success, false on failure.
	 */
	public static function save_visitor_timezone( $conversation_id, $timezone_name, $timezone_offset ) {
		if ( empty( $conversation_id ) || empty( $timezone_name ) ) {
			return false;
		}

		// Sanitize inputs.
		$timezone_name   = sanitize_text_field( $timezone_name );
		$timezone_offset = (int) $timezone_offset;

		// Validate IANA timezone identifier.
		$valid_timezones = timezone_identifiers_list();
		if ( ! in_array( $timezone_name, $valid_timezones, true ) ) {
			return false;
		}

		// Save to repository meta.
		$repo    = Cnvrse_Conversation_Repository::instance();
		$result1 = $repo->update_meta( $conversation_id, '_cnvrse_visitor_timezone', $timezone_name );
		$result2 = $repo->update_meta( $conversation_id, '_cnvrse_visitor_timezone_offset', $timezone_offset );

		return ( $result1 && $result2 );
	}

	/**
	 * Get visitor's local time for a UTC timestamp
	 *
	 * Converts UTC timestamp to visitor's timezone if available.
	 * Falls back to site timezone if visitor timezone not detected.
	 *
	 * @since 1.2.0
	 * @param string $utc_timestamp   MySQL datetime in UTC.
	 * @param int    $conversation_id Conversation post ID.
	 * @return string Formatted time in visitor's timezone, or site timezone if unavailable.
	 */
	public static function get_visitor_local_time( $utc_timestamp, $conversation_id ) {
		// Get visitor timezone from repository meta.
		$repo          = Cnvrse_Conversation_Repository::instance();
		$timezone_name = $repo->get_meta( $conversation_id, '_cnvrse_visitor_timezone' );

		// Fallback to site timezone if visitor timezone not available.
		if ( empty( $timezone_name ) || empty( $utc_timestamp ) ) {
			return self::format_for_display( $utc_timestamp );
		}

		try {
			// Create DateTime object in UTC.
			$dt = new DateTime( $utc_timestamp, new DateTimeZone( 'UTC' ) );

			// Convert to visitor timezone.
			$dt->setTimezone( new DateTimeZone( $timezone_name ) );

			// Format with timezone abbreviation.
			return $dt->format( 'M j, Y \a\t g:i A T' );

		} catch ( Exception $e ) {
			// Fallback to site timezone on error.
			return self::format_for_display( $utc_timestamp );
		}
	}

	/**
	 * Get tooltip timestamp (absolute time for hover state)
	 *
	 * Used with relative time display - shows exact timestamp on hover.
	 * Industry pattern: Display "5 minutes ago" with "Nov 10, 2024 at 3:45 PM EST" tooltip.
	 *
	 * @since 1.2.0
	 * @param string $utc_timestamp   MySQL datetime in UTC.
	 * @param int    $conversation_id Optional. Conversation post ID for visitor timezone.
	 * @return string Formatted absolute timestamp for tooltip.
	 */
	public static function get_tooltip_timestamp( $utc_timestamp, $conversation_id = 0 ) {
		if ( empty( $utc_timestamp ) ) {
			return '';
		}

		// Use visitor timezone if available, otherwise site timezone.
		if ( ! empty( $conversation_id ) ) {
			return self::get_visitor_local_time( $utc_timestamp, $conversation_id );
		}

		return self::format_for_display( $utc_timestamp );
	}
}
