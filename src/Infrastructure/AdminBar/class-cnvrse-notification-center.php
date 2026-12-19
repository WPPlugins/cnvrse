<?php
/**
 * Cnvrse Notification Center
 *
 * Manages notification storage and display.
 *
 * This file is part of Cnvrse Lite.
 *
 * @package Cnvrse_Lite
 * @since 2.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Notification_Center
 *
 * Singleton that handles notification storage, retrieval, and dismissal.
 *
 * @since 2.7.0
 */
class Cnvrse_Notification_Center {

	/**
	 * Option name for storing notifications.
	 */
	const STORAGE_KEY = 'cnvrse_notifications';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Notifications array.
	 *
	 * @var Cnvrse_Notification[]
	 */
	private $notifications = array();

	/**
	 * Whether notifications have been retrieved from storage.
	 *
	 * @var bool
	 */
	private $notifications_retrieved = false;

	/**
	 * Whether notifications need to be saved.
	 *
	 * @var bool
	 */
	private $notifications_dirty = false;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'setup_notifications' ), 1 );
		add_action( 'shutdown', array( $this, 'save_notifications' ) );
	}

	/**
	 * Setup notifications on init.
	 *
	 * @return void
	 */
	public function setup_notifications(): void {
		$this->retrieve_notifications();
		$this->add_dynamic_notifications();
	}

	/**
	 * Retrieve notifications from storage.
	 *
	 * @return void
	 */
	private function retrieve_notifications(): void {
		if ( $this->notifications_retrieved ) {
			return;
		}

		$this->notifications_retrieved = true;
		$user_id                       = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$stored = get_user_option( self::STORAGE_KEY, $user_id );

		if ( ! is_array( $stored ) ) {
			return;
		}

		foreach ( $stored as $data ) {
			$notification = Cnvrse_Notification::from_array( $data );
			if ( $notification->display_for_current_user() ) {
				$this->notifications[] = $notification;
			}
		}
	}

	/**
	 * Add dynamic notifications based on plugin state.
	 *
	 * Also removes stale notifications when conditions are no longer met.
	 *
	 * @return void
	 */
	private function add_dynamic_notifications(): void {
		// Load from grouped options.
		$telegram = get_option( 'cnvrse_telegram', array() );
		$widget   = get_option( 'cnvrse_widget', array() );
		$discord  = get_option( 'cnvrse_discord', array() );

		// Check if Telegram is connected.
		$bot_validated      = $telegram['bot_validated'] ?? false;
		$chat_validated     = $telegram['chat_validated'] ?? false;
		$telegram_connected = $bot_validated && $chat_validated;

		// Check if Discord is connected.
		$discord_connected = ! empty( $discord['bot_validated'] ) && ! empty( $discord['channel_validated'] );

		// Show warning only if NEITHER channel is connected.
		if ( ! $telegram_connected && ! $discord_connected ) {
			$this->add_notification(
				new Cnvrse_Notification(
					__( 'Connect Telegram or Discord to receive visitor messages on your phone.', 'cnvrse' ),
					array(
						'id'        => 'cnvrse-messaging-not-connected',
						'type'      => Cnvrse_Notification::WARNING,
						'priority'  => 1.0,
						'link'      => admin_url( 'admin.php?page=cnvrse-settings' ),
						'link_text' => __( 'Connect Now', 'cnvrse' ),
					)
				)
			);
		} else {
			$this->remove_notification( 'cnvrse-messaging-not-connected' );
			$this->remove_notification( 'cnvrse-telegram-not-connected' );
		}

		// Check if chat widget is disabled.
		$enable_chat = $widget['enabled'] ?? true;

		$any_connected = $telegram_connected || $discord_connected;

		if ( ! $enable_chat && $any_connected ) {
			$this->add_notification(
				new Cnvrse_Notification(
					__( 'Chat widget is currently disabled. Enable it to start conversations.', 'cnvrse' ),
					array(
						'id'        => 'cnvrse-chat-disabled',
						'type'      => Cnvrse_Notification::INFO,
						'priority'  => 0.5,
						'link'      => admin_url( 'admin.php?page=cnvrse-settings' ),
						'link_text' => __( 'Enable Chat', 'cnvrse' ),
					)
				)
			);
		} else {
			// Widget is enabled or Telegram not connected - remove stale notification.
			$this->remove_notification( 'cnvrse-chat-disabled' );
		}
	}

	/**
	 * Add a notification.
	 *
	 * @param Cnvrse_Notification $notification Notification to add.
	 * @return void
	 */
	public function add_notification( Cnvrse_Notification $notification ): void {
		if ( ! $notification->display_for_current_user() ) {
			return;
		}

		// Check if already dismissed.
		if ( $this->is_notification_dismissed( $notification ) ) {
			return;
		}

		// Don't add duplicates.
		$id = $notification->get_id();
		if ( $id ) {
			foreach ( $this->notifications as $existing ) {
				if ( $existing->get_id() === $id ) {
					return;
				}
			}
		}

		$this->notifications[]     = $notification;
		$this->notifications_dirty = true;
	}

	/**
	 * Remove a notification by ID.
	 *
	 * @param string $notification_id Notification ID to remove.
	 * @return void
	 */
	public function remove_notification( string $notification_id ): void {
		foreach ( $this->notifications as $index => $notification ) {
			if ( $notification->get_id() === $notification_id ) {
				unset( $this->notifications[ $index ] );
				$this->notifications       = array_values( $this->notifications );
				$this->notifications_dirty = true;
				return;
			}
		}
	}

	/**
	 * Get notification by ID.
	 *
	 * @param string $notification_id Notification ID.
	 * @return Cnvrse_Notification|null
	 */
	public function get_notification_by_id( string $notification_id ): ?Cnvrse_Notification {
		foreach ( $this->notifications as $notification ) {
			if ( $notification->get_id() === $notification_id ) {
				return $notification;
			}
		}
		return null;
	}

	/**
	 * Get all notifications.
	 *
	 * @return Cnvrse_Notification[]
	 */
	public function get_notifications(): array {
		return $this->notifications;
	}

	/**
	 * Get notification count.
	 *
	 * @return int
	 */
	public function get_notification_count(): int {
		return count( $this->notifications );
	}

	/**
	 * Get sorted notifications (by type priority, then priority).
	 *
	 * @return Cnvrse_Notification[]
	 */
	public function get_sorted_notifications(): array {
		$notifications = $this->notifications;

		usort(
			$notifications,
			function ( $a, $b ) {
				// Sort by type: error > warning > info > success.
				$type_priority = array(
					Cnvrse_Notification::ERROR   => 4,
					Cnvrse_Notification::WARNING => 3,
					Cnvrse_Notification::INFO    => 2,
					Cnvrse_Notification::SUCCESS => 1,
				);

				$a_type = $type_priority[ $a->get_type() ] ?? 0;
				$b_type = $type_priority[ $b->get_type() ] ?? 0;

				if ( $a_type !== $b_type ) {
					return $b_type - $a_type;
				}

				// Then by priority (higher first).
				return $b->get_priority() <=> $a->get_priority();
			}
		);

		return $notifications;
	}

	/**
	 * Check if a notification is dismissed.
	 *
	 * @param Cnvrse_Notification $notification Notification to check.
	 * @return bool
	 */
	public function is_notification_dismissed( Cnvrse_Notification $notification ): bool {
		$dismissal_key = $notification->get_dismissal_key();

		if ( empty( $dismissal_key ) ) {
			return false;
		}

		$user_id = get_current_user_id();
		$value   = get_user_option( 'cnvrse_dismissed_' . $dismissal_key, $user_id );

		return ! empty( $value );
	}

	/**
	 * Dismiss a notification.
	 *
	 * @param Cnvrse_Notification $notification Notification to dismiss.
	 * @return bool
	 */
	public function dismiss_notification( Cnvrse_Notification $notification ): bool {
		$dismissal_key = $notification->get_dismissal_key();

		if ( empty( $dismissal_key ) ) {
			return false;
		}

		$user_id = get_current_user_id();
		$result  = update_user_option( $user_id, 'cnvrse_dismissed_' . $dismissal_key, time() );

		if ( $result ) {
			$this->remove_notification( $notification->get_id() );
		}

		return $result;
	}

	/**
	 * Save notifications to storage.
	 *
	 * @return void
	 */
	public function save_notifications(): void {
		if ( ! $this->notifications_dirty ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return;
		}

		$to_store = array();

		foreach ( $this->notifications as $notification ) {
			if ( $notification->is_persistent() ) {
				$to_store[] = $notification->to_array();
			}
		}

		if ( empty( $to_store ) ) {
			delete_user_option( $user_id, self::STORAGE_KEY );
		} else {
			update_user_option( $user_id, self::STORAGE_KEY, $to_store );
		}
	}

	/**
	 * Clear all notifications for current user.
	 *
	 * @return void
	 */
	public function clear_notifications(): void {
		$this->notifications       = array();
		$this->notifications_dirty = true;
	}
}
