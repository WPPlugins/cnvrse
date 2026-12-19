<?php
/**
 * Cnvrse Stats Helper.
 *
 * Tracks feature usage via unified 'cnvrse' option (stats key).
 * NO new options - uses Cnvrse_Options infrastructure.
 *
 * @package Cnvrse
 * @subpackage Shared
 * @since 1.6.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stats tracking helper class.
 *
 * @since 1.6.0
 */
class Cnvrse_Stats {

	/**
	 * Get a stats value.
	 *
	 * @param string $key     Dot-notation key (e.g., 'telegram.sent').
	 * @param mixed  $default Default value if not found.
	 * @return mixed
	 */
	public static function get( string $key, $default = 0 ) {
		return Cnvrse_Options::get( 'stats.' . $key, $default );
	}

	/**
	 * Set a stats value.
	 *
	 * @param string $key   Dot-notation key (e.g., 'telegram.sent').
	 * @param mixed  $value Value to set.
	 * @return bool
	 */
	public static function set( string $key, $value ): bool {
		return Cnvrse_Options::set( 'stats.' . $key, $value );
	}

	/**
	 * Increment a stats counter.
	 *
	 * @param string $key    Dot-notation key (e.g., 'messages.visitor').
	 * @param int    $amount Amount to increment by.
	 * @return bool
	 */
	public static function increment( string $key, int $amount = 1 ): bool {
		$current = (int) self::get( $key, 0 );
		return self::set( $key, $current + $amount );
	}

	/**
	 * Track a message by sender type.
	 * Called from Cnvrse_Database::insert_message().
	 *
	 * @param string $sender Sender type: 'visitor', 'admin', or 'system'.
	 * @return void
	 */
	public static function track_message( string $sender ): void {
		if ( in_array( $sender, array( 'visitor', 'admin', 'system' ), true ) ) {
			self::increment( 'messages.' . $sender );
			self::increment( 'messages.total' );
		}
	}

	/**
	 * Track Telegram send attempt.
	 * Called from Cnvrse_Telegram::send_visitor_message().
	 *
	 * @param bool   $success     Whether send succeeded.
	 * @param int    $telegram_id Telegram message ID (0 if not received).
	 * @param string $error       Error message if failed.
	 * @return void
	 */
	public static function track_telegram_send( bool $success, int $telegram_id = 0, string $error = '' ): void {
		unset( $error );
		if ( $success ) {
			self::increment( 'telegram.sent' );
			if ( $telegram_id > 0 ) {
				self::increment( 'telegram.delivered' );
			}
			self::set( 'telegram.last_sent', time() );
		} else {
			self::increment( 'telegram.failed' );
		}
		if ( class_exists( 'Cnvrse_Signls_Runtime' ) ) {
			Cnvrse_Signls_Runtime::record_outcome( 'telegram', 'delivery', $success, $success ? 'unknown' : 'remote_rejected' );
		}
	}

	/**
	 * Track Telegram webhook reply received.
	 * Called from Cnvrse_Telegram::handle_webhook().
	 *
	 * @return void
	 */
	public static function track_telegram_reply(): void {
		self::increment( 'telegram.replies' );
		if ( class_exists( 'Cnvrse_Signls_Runtime' ) ) {
			Cnvrse_Signls_Runtime::record_outcome( 'telegram', 'reply', true );
		}
	}

	/**
	 * Track Discord send attempt.
	 *
	 * @param bool   $success Whether send succeeded.
	 * @param string $error   Error message if failed.
	 * @return void
	 */
	public static function track_discord_send( bool $success, string $error = '' ): void {
		unset( $error );
		if ( $success ) {
			self::increment( 'discord.sent' );
			self::set( 'discord.last_sent', time() );
		} else {
			self::increment( 'discord.failed' );
		}
		if ( class_exists( 'Cnvrse_Signls_Runtime' ) ) {
			Cnvrse_Signls_Runtime::record_outcome( 'discord', 'delivery', $success, $success ? 'unknown' : 'remote_rejected' );
		}
	}

	/**
	 * Track Discord poll reply received.
	 *
	 * @return void
	 */
	public static function track_discord_reply(): void {
		self::increment( 'discord.replies' );
		if ( class_exists( 'Cnvrse_Signls_Runtime' ) ) {
			Cnvrse_Signls_Runtime::record_outcome( 'discord', 'reply', true );
		}
	}

	/**
	 * Track conversation creation.
	 *
	 * @return void
	 */
	public static function track_conversation(): void {
		self::increment( 'conversations.created' );
	}

	/**
	 * Get all stats.
	 *
	 * @return array
	 */
	public static function get_all(): array {
		return Cnvrse_Options::get( 'stats', array() );
	}
}
