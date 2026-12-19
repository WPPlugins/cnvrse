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

defined( 'ABSPATH' ) || exit;

/**
 * Storage Provider Interface
 */
interface Cnvrse_Storage_Provider {
	/**
	 * Save a message
	 *
	 * @param array $data Message data.
	 * @return int|string Message ID or false on failure.
	 */
	public function save_message( array $data );

	/**
	 * Get messages for a conversation
	 *
	 * @param string $conversation_id Conversation ID.
	 * @param array  $args Optional arguments (limit, offset, etc.).
	 * @return array Array of messages.
	 */
	public function get_messages( string $conversation_id, array $args = array() ): array;

	/**
	 * Delete a message
	 *
	 * @param int|string $message_id Message ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_message( $message_id ): bool;

	/**
	 * Get or create a conversation
	 *
	 * @param string $visitor_id Visitor ID.
	 * @param array  $meta Optional metadata.
	 * @return string|int Conversation ID.
	 */
	public function get_or_create_conversation( string $visitor_id, array $meta = array() );

	/**
	 * Get conversation by ID
	 *
	 * @param string $conversation_id Conversation ID.
	 * @return array|null Conversation data or null if not found.
	 */
	public function get_conversation( string $conversation_id ): ?array;

	/**
	 * Update conversation metadata
	 *
	 * @param string $conversation_id Conversation ID.
	 * @param array  $meta Metadata to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_conversation_meta( string $conversation_id, array $meta ): bool;

	/**
	 * Get active conversations
	 *
	 * @param array $args Query arguments.
	 * @return array Array of conversations.
	 */
	public function get_active_conversations( array $args = array() ): array;

	/**
	 * Clean up expired data
	 *
	 * @return int Number of items cleaned.
	 */
	public function cleanup(): int;

	/**
	 * Check if storage is permanent
	 *
	 * @return bool True if permanent, false if temporary.
	 */
	public function is_permanent(): bool;

	/**
	 * Get storage expiration time
	 *
	 * @return int Expiration time in seconds (0 for permanent).
	 */
	public function get_expiration(): int;
}
