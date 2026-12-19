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

namespace Cnvrse\Infrastructure\Storage;

use Cnvrse\Shared\Cnvrse_Storage_Provider;
use Cnvrse\Shared\Tanu_Security;

/**
 * Transient Storage Implementation
 */
class Cnvrse_Transient_Storage implements Cnvrse_Storage_Provider {
	/**
	 * Expiration time (24 hours)
	 */
	const EXPIRATION = DAY_IN_SECONDS;

	/**
	 * Transient key prefix
	 */
	const PREFIX = 'cnvrse_conv_';

	/**
	 * Message key prefix
	 */
	const MSG_PREFIX = 'cnvrse_msg_';

	/**
	 * Save a message
	 *
	 * @param array $data Message data.
	 * @return string Message ID.
	 */
	public function save_message( array $data ) {
		// Generate message ID.
		$message_id = 'msg_' . time() . '_' . Tanu_Security::generate_random_string( 8 );

		// Validate required fields.
		if ( empty( $data['visitor_id'] ) || empty( $data['message'] ) ) {
			return false;
		}

		// Get or create conversation.
		$conversation_id = $this->get_or_create_conversation( $data['visitor_id'] );

		// Prepare message data.
		$message = array(
			'id'              => $message_id,
			'conversation_id' => $conversation_id,
			'visitor_id'      => $data['visitor_id'],
			'message'         => Tanu_Security::validate( $data['message'], 'message' ),
			'sender'          => $data['sender'] ?? 'visitor',
			'timestamp'       => time(),
			'visitor_name'    => $data['visitor_name'] ?? '',
			'current_page'    => $data['current_page'] ?? '',
		);

		// Save message as transient.
		set_transient( self::MSG_PREFIX . $message_id, $message, self::EXPIRATION );

		// Add message ID to conversation.
		$conversation                  = $this->get_conversation( $conversation_id ) ? $this->get_conversation( $conversation_id ) : array();
		$conversation['messages']      = $conversation['messages'] ?? array();
		$conversation['messages'][]    = $message_id;
		$conversation['last_activity'] = time();
		$conversation['message_count'] = count( $conversation['messages'] );

		// Update conversation.
		set_transient( self::PREFIX . $conversation_id, $conversation, self::EXPIRATION );

		// Message saved successfully with 24-hour expiry.

		return $message_id;
	}

	/**
	 * Get messages for a conversation
	 *
	 * @param string $conversation_id Conversation ID.
	 * @param array  $args Optional arguments.
	 * @return array Array of messages.
	 */
	public function get_messages( string $conversation_id, array $args = array() ): array {
		$conversation = $this->get_conversation( $conversation_id );
		if ( ! $conversation || empty( $conversation['messages'] ) ) {
			return array();
		}

		$messages = array();
		foreach ( $conversation['messages'] as $message_id ) {
			$message = get_transient( self::MSG_PREFIX . $message_id );
			if ( $message ) {
				$messages[] = $message;
			}
		}

		// Sort by timestamp.
		usort(
			$messages,
			function ( $a, $b ) {
				return $a['timestamp'] - $b['timestamp'];
			}
		);

		// Apply limit if specified.
		if ( ! empty( $args['limit'] ) ) {
			$messages = array_slice( $messages, 0, $args['limit'] );
		}

		return $messages;
	}

	/**
	 * Delete a message
	 *
	 * @param string $message_id Message ID.
	 * @return bool True on success.
	 */
	public function delete_message( $message_id ): bool {
		return delete_transient( self::MSG_PREFIX . $message_id );
	}

	/**
	 * Get or create a conversation
	 *
	 * @param string $visitor_id Visitor ID.
	 * @param array  $meta Optional metadata.
	 * @return string Conversation ID.
	 */
	public function get_or_create_conversation( string $visitor_id, array $meta = array() ) {
		// Look for existing active conversation for this visitor.
		$existing = $this->find_conversation_by_visitor( $visitor_id );
		if ( $existing ) {
			return $existing;
		}

		// Create new conversation.
		$conversation_id = 'conv_' . time() . '_' . Tanu_Security::generate_random_string( 8 );

		$conversation = array(
			'id'              => $conversation_id,
			'visitor_id'      => $visitor_id,
			'created_at'      => time(),
			'last_activity'   => time(),
			'messages'        => array(),
			'message_count'   => 0,
			'status'          => 'active',
			'visitor_name'    => $meta['visitor_name'] ?? '',
			'visitor_email'   => $meta['visitor_email'] ?? '',
			'visitor_city'    => $meta['visitor_city'] ?? '',
			'visitor_region'  => $meta['visitor_region'] ?? '',
			'visitor_country' => $meta['visitor_country'] ?? '',
			'expires_at'      => time() + self::EXPIRATION,
		);

		set_transient( self::PREFIX . $conversation_id, $conversation, self::EXPIRATION );

		// Also store a visitor-to-conversation mapping.
		set_transient( 'cnvrse_visitor_' . $visitor_id, $conversation_id, self::EXPIRATION );

		return $conversation_id;
	}

	/**
	 * Find conversation by visitor ID
	 *
	 * @param string $visitor_id Visitor ID.
	 * @return string|null Conversation ID or null.
	 */
	private function find_conversation_by_visitor( string $visitor_id ): ?string {
		// Check if we have a mapping.
		$conversation_id = get_transient( 'cnvrse_visitor_' . $visitor_id );
		if ( $conversation_id ) {
			// Verify conversation still exists.
			if ( get_transient( self::PREFIX . $conversation_id ) ) {
				return $conversation_id;
			}
		}
		return null;
	}

	/**
	 * Get conversation by ID
	 *
	 * @param string $conversation_id Conversation ID.
	 * @return array|null Conversation data or null.
	 */
	public function get_conversation( string $conversation_id ): ?array {
		$conversation = get_transient( self::PREFIX . $conversation_id );
		return $conversation ? $conversation : null;
	}

	/**
	 * Update conversation metadata
	 *
	 * @param string $conversation_id Conversation ID.
	 * @param array  $meta Metadata to update.
	 * @return bool True on success.
	 */
	public function update_conversation_meta( string $conversation_id, array $meta ): bool {
		$conversation = $this->get_conversation( $conversation_id );
		if ( ! $conversation ) {
			return false;
		}

		// Update metadata.
		foreach ( $meta as $key => $value ) {
			$conversation[ $key ] = $value;
		}
		$conversation['last_activity'] = time();

		// Save back to transient.
		return set_transient( self::PREFIX . $conversation_id, $conversation, self::EXPIRATION );
	}

	/**
	 * Get active conversations
	 *
	 * @param array $args Query arguments.
	 * @return array Array of conversations.
	 */
	public function get_active_conversations( array $args = array() ): array {
		global $wpdb;

		// Query transients that match our pattern.
		$prefix  = $wpdb->esc_like( '_transient_' . self::PREFIX ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transient cleanup requires direct DB access.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value
				FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND option_name NOT LIKE %s
				ORDER BY option_id DESC",
				$prefix,
				$wpdb->esc_like( '_transient_timeout_' ) . '%'
			)
		);

		$conversations = array();
		foreach ( $results as $row ) {
			$conversation = maybe_unserialize( $row->option_value );
			if ( is_array( $conversation ) ) {
				// Add expiration warning if less than 1 hour left.
				$time_left = ( $conversation['expires_at'] ?? 0 ) - time();
				if ( $time_left > 0 && $time_left < HOUR_IN_SECONDS ) {
					$conversation['expiring_soon']      = true;
					$conversation['expires_in_minutes'] = round( $time_left / 60 );
				}
				$conversations[] = $conversation;
			}
		}

		// Sort by last activity.
		usort(
			$conversations,
			function ( $a, $b ) {
				return ( $b['last_activity'] ?? 0 ) - ( $a['last_activity'] ?? 0 );
			}
		);

		// Apply limit.
		if ( ! empty( $args['limit'] ) ) {
			$conversations = array_slice( $conversations, 0, $args['limit'] );
		}

		return $conversations;
	}

	/**
	 * Clean up expired data
	 *
	 * @return int Number of items cleaned.
	 */
	public function cleanup(): int {
		// WordPress automatically cleans expired transients.
		// But we can force cleanup if needed.
		global $wpdb;

						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transient cleanup.
						$count = $wpdb->query(
							$wpdb->prepare(
								"DELETE FROM {$wpdb->options}
		                        WHERE option_name LIKE %s
		                        AND option_value < UNIX_TIMESTAMP()",
								'_transient_timeout_cnvrse_%'
							)
						);
		// Also delete orphaned transients.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transient cleanup.
						$wpdb->query(
							$wpdb->prepare(
								"DELETE o1 FROM {$wpdb->options} o1
		                        LEFT JOIN {$wpdb->options} o2
		                        ON o2.option_name = CONCAT('_transient_timeout_', SUBSTR(o1.option_name, 12))
		                        WHERE o1.option_name LIKE %s
		                        AND o2.option_name IS NULL",
								'_transient_cnvrse_%'
							)
						);
		return $count;
	}

	/**
	 * Check if storage is permanent
	 *
	 * @return bool False for transient storage.
	 */
	public function is_permanent(): bool {
		return false;
	}

	/**
	 * Get storage expiration time
	 *
	 * @return int 86400 seconds (24 hours).
	 */
	public function get_expiration(): int {
		return self::EXPIRATION;
	}

	/**
	 * Show upgrade notice for expiring conversations
	 *
	 * @param string $conversation_id Conversation ID.
	 * @return string HTML notice.
	 */
	public function get_expiration_notice( string $conversation_id ): string {
		$conversation = $this->get_conversation( $conversation_id );
		if ( ! $conversation ) {
			return '';
		}

		$time_left = ( $conversation['expires_at'] ?? 0 ) - time();
		if ( $time_left <= 0 ) {
			return '<div class="notice notice-error"><p>' .
					__( 'This conversation has expired. Upgrade to Pro for permanent storage.', 'cnvrse' ) .
					'</p></div>';
		}

		if ( $time_left < HOUR_IN_SECONDS ) {
			$minutes = round( $time_left / 60 );
			return '<div class="notice notice-warning"><p>' .
					sprintf(
						// translators: %d: number of minutes until conversation expires.
						__( 'This conversation expires in %d minutes. Upgrade to Pro to save it permanently.', 'cnvrse' ),
						$minutes
					) .
					' <a href="#" class="button button-primary">' . __( 'Upgrade to Pro', 'cnvrse' ) . '</a>' .
					'</p></div>';
		}

		$hours = round( $time_left / HOUR_IN_SECONDS );
		return '<div class="notice notice-info"><p>' .
				sprintf(
					// translators: %d: number of hours until conversation is deleted.
					__( 'This conversation will be automatically deleted in %d hours. Upgrade to Pro for permanent storage.', 'cnvrse' ),
					$hours
				) .
				'</p></div>';
	}
}
