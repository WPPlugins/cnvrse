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
 * Cnvrse_Database class
 *
 * Uses custom tables (cnvrse_messages, cnvrse_conversations, cnvrse_conversation_meta)
 * with direct $wpdb queries. This is intentional — chat messages require custom tables
 * for performance and cannot use WordPress post/meta tables.
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
class Cnvrse_Database {

	/**
	 * Singleton instance
	 *
	 * @var Cnvrse_Database
	 */
	private static $instance = null;

	/**
	 * Repository instance
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	/**
	 * Get singleton instance
	 *
	 * @return Cnvrse_Database
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * Get the messages table name (escaped)
	 *
	 * @return string Escaped table name.
	 */
	private function get_table_name() {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'cnvrse_messages' );
	}

	/**
	 * Create all database tables.
	 *
	 * Creates:
	 * - wp_cnvrse_messages (chat messages)
	 * - wp_cnvrse_conversations (normalized conversation data, v2.0+)
	 * - wp_cnvrse_conversation_meta (extended metadata, v2.0+)
	 *
	 * @return void
	 */
	public function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate  = $wpdb->get_charset_collate();
		$max_index_length = 191;

		// ─────────────────────────────────────────────────────────
		// 1. Messages table.
		// ─────────────────────────────────────────────────────────
		$messages_table = $this->get_table_name();

		$sql_messages = "CREATE TABLE {$messages_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			visitor_id varchar(255) NOT NULL,
			message text NOT NULL,
			sender enum('visitor','admin','system','bot') NOT NULL DEFAULT 'visitor',
			telegram_message_id bigint(20) DEFAULT NULL,
			meta json DEFAULT NULL,
			created_at datetime NOT NULL,
			created_at_gmt datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY visitor_id (visitor_id({$max_index_length})),
			KEY created_at (created_at),
			KEY created_at_gmt (created_at_gmt),
			KEY conversation_created (conversation_id, created_at),
			KEY conversation_created_gmt (conversation_id, created_at_gmt),
			KEY sender_created (sender, created_at),
			KEY sender_created_gmt (sender, created_at_gmt)
		) {$charset_collate};";

		dbDelta( $sql_messages );

		// ─────────────────────────────────────────────────────────
		// 2. Conversations table (normalized, v2.0+).
		// ─────────────────────────────────────────────────────────
		$conv_table = $wpdb->prefix . 'cnvrse_conversations';

		$sql_conversations = "CREATE TABLE {$conv_table} (
			conversation_id bigint(20) unsigned NOT NULL,
			visitor_id varchar(255) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			ip varchar(45) DEFAULT NULL,
			user_agent varchar(250) DEFAULT NULL,
			source_url varchar(200) DEFAULT '',
			referrer text,
			first_seen datetime NOT NULL,
			last_activity datetime NOT NULL,
			first_seen_gmt datetime NOT NULL,
			last_activity_gmt datetime NOT NULL,
			closed_at datetime DEFAULT NULL,
			closed_by bigint(20) unsigned DEFAULT NULL,
			created_by bigint(20) unsigned DEFAULT NULL,
			meta json DEFAULT NULL,
			PRIMARY KEY  (conversation_id),
			KEY visitor_id (visitor_id({$max_index_length})),
			KEY status (status),
			KEY last_activity (last_activity),
			KEY last_activity_gmt (last_activity_gmt),
			KEY first_seen (first_seen),
			KEY first_seen_gmt (first_seen_gmt),
			KEY status_last_activity (status, last_activity),
			KEY status_last_activity_gmt (status, last_activity_gmt)
		) {$charset_collate};";

		dbDelta( $sql_conversations );

		// ─────────────────────────────────────────────────────────
		// 3. Conversation meta table (EAV, v2.0+).
		// ─────────────────────────────────────────────────────────
		$meta_table = $wpdb->prefix . 'cnvrse_conversation_meta';

		$sql_meta = "CREATE TABLE {$meta_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			meta_key varchar(255) NOT NULL,
			meta_value longtext,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY meta_key (meta_key({$max_index_length})),
			KEY conv_meta_key (conversation_id,meta_key({$max_index_length}))
		) {$charset_collate};";

		dbDelta( $sql_meta );
	}

	/**
	 * Insert message
	 *
	 * @param array $data Message data.
	 * @return int|false Message ID or false on failure.
	 */
	public function insert_message( $data ) {
		global $wpdb;

		$defaults = array(
			'conversation_id'     => 0,
			'visitor_id'          => '',
			'message'             => '',
			'sender'              => 'visitor',
			'telegram_message_id' => null,
			'created_at'          => Cnvrse_Timezone_Helper::get_utc_timestamp(), // Use UTC
		);

		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$this->get_table_name(),
			array(
				'conversation_id'     => absint( $data['conversation_id'] ),
				'visitor_id'          => sanitize_text_field( $data['visitor_id'] ),
				'message'             => wp_kses_post( $data['message'] ),
				'sender'              => sanitize_text_field( $data['sender'] ),
				'telegram_message_id' => $data['telegram_message_id'] ? absint( $data['telegram_message_id'] ) : null,
				'created_at'          => $data['created_at'],
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( $result ) {
			// Track message stats.
			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_message( $data['sender'] );
			}
			return $wpdb->insert_id;
		}

		return false;
	}

	/**
	 * Get messages by conversation ID
	 *
	 * Uses subquery to get latest N messages, then orders ASC for display.
	 * This avoids loading all messages into PHP and reversing the array.
	 * Uses composite index (conversation_id, created_at) for optimal performance.
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @param int $limit           Number of messages to retrieve.
	 * @return array
	 */
	public function get_messages_by_conversation( $conversation_id, $limit = 50 ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		// Subquery gets latest N messages, outer query orders ASC for chat display.
		// This is more efficient than fetching DESC and reversing in PHP.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, safe.
		$messages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM (
					SELECT * FROM `{$table_name}`
					WHERE conversation_id = %d
					ORDER BY created_at DESC
					LIMIT %d
				) AS latest_messages
				ORDER BY created_at ASC",
				$conversation_id,
				$limit
			),
			ARRAY_A
		);

		return $messages ? $messages : array();
	}

	/**
	 * Get older messages for pagination (cursor-based)
	 *
	 * Fetches messages older than the given message ID for "load more" functionality.
	 * Uses composite index (conversation_id, created_at) for optimal performance.
	 *
	 * @since 1.4.0
	 * @param int $conversation_id Conversation post ID.
	 * @param int $before_id       Get messages with ID less than this (cursor).
	 * @param int $limit           Number of messages to retrieve.
	 * @return array Messages ordered oldest-to-newest for display.
	 */
	public function get_older_messages( $conversation_id, $before_id, $limit = 20 ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		// Get N messages older than cursor, then order ASC for display
		$messages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM (
					SELECT * FROM `{$table_name}`
					WHERE conversation_id = %d
					AND id < %d
					ORDER BY id DESC
					LIMIT %d
				) AS older_messages
				ORDER BY id ASC",
				$conversation_id,
				$before_id,
				$limit
			),
			ARRAY_A
		);

		return $messages ? $messages : array();
	}

	/**
	 * Get messages by visitor ID
	 *
	 * @param string $visitor_id Visitor ID.
	 * @param int    $limit      Number of messages to retrieve.
	 * @return array
	 */
	public function get_messages_by_visitor( $visitor_id, $limit = 50 ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		$messages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table_name}`
				WHERE visitor_id = %s
				ORDER BY created_at ASC
				LIMIT %d",
				$visitor_id,
				$limit
			),
			ARRAY_A
		);

		return $messages ? $messages : array();
	}

	/**
	 * Get unread message count for conversation
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return int
	 */
	public function get_unread_count( $conversation_id ) {
		global $wpdb;

		$last_admin_read = $this->repo->get_meta( $conversation_id, '_cnvrse_last_admin_read' );

		if ( ! $last_admin_read ) {
			$last_admin_read = '1970-01-01 00:00:00';
		}

		$table_name = $this->get_table_name();

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table_name}`
				WHERE conversation_id = %d
				AND sender = 'visitor'
				AND created_at > %s",
				$conversation_id,
				$last_admin_read
			)
		);

		return absint( $count );
	}

	/**
	 * Mark conversation as read
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return bool
	 */
	public function mark_as_read( $conversation_id ) {
		return $this->repo->update_meta( $conversation_id, '_cnvrse_last_admin_read', Cnvrse_Timezone_Helper::get_utc_timestamp() );
	}

	/**
	 * Get latest message timestamp for conversation
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return string|null
	 */
	public function get_latest_message_time( $conversation_id ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		$result = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT created_at FROM `{$table_name}`
				WHERE conversation_id = %d
				ORDER BY created_at DESC
				LIMIT 1",
				$conversation_id
			)
		);

		return $result;
	}

	/**
	 * Get total message count for conversation
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return int
	 */
	public function get_message_count( $conversation_id ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table_name}`
				WHERE conversation_id = %d",
				$conversation_id
			)
		);

		return absint( $count );
	}

	/**
	 * Get real message count for conversation (excludes system messages)
	 *
	 * Used for tier detection - system messages like "Visitor returned" should
	 * not count toward engagement level.
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return int Count of visitor + admin messages only.
	 */
	public function get_real_message_count( $conversation_id ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table_name}`
				WHERE conversation_id = %d
				AND sender != 'system'",
				$conversation_id
			)
		);

		return absint( $count );
	}

	/**
	 * Delete messages by conversation ID
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return bool
	 */
	public function delete_messages( $conversation_id ) {
		global $wpdb;

		return $wpdb->delete(
			$this->get_table_name(),
			array( 'conversation_id' => absint( $conversation_id ) ),
			array( '%d' )
		);
	}

	/**
	 * Update telegram_message_id for a message
	 *
	 * Called after successful Telegram send to track delivery.
	 *
	 * @since 1.5.0
	 * @param int $message_id         Local message ID.
	 * @param int $telegram_message_id Telegram API message ID.
	 * @return bool Success.
	 */
	public function update_telegram_message_id( $message_id, $telegram_message_id ) {
		global $wpdb;

		$result = $wpdb->update(
			$this->get_table_name(),
			array( 'telegram_message_id' => absint( $telegram_message_id ) ),
			array( 'id' => absint( $message_id ) ),
			array( '%d' ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get message by ID
	 *
	 * @since 1.5.0
	 * @param int $message_id Message ID.
	 * @return array|null Message data or null.
	 */
	public function get_message( $message_id ) {
		global $wpdb;

		$table_name = $this->get_table_name();

		$message = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table_name}` WHERE id = %d",
				$message_id
			),
			ARRAY_A
		);

		return $message;
	}
}
