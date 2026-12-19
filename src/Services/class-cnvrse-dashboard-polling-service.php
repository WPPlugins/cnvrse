<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DashboardPollingService Class
 *
 * Handles live dashboard polling for admin updates.
 * Extracted from rest-api-hooks.php to reduce complexity.
 *
 * @since 1.3.0
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository for data access.
 */
class Cnvrse_Dashboard_Polling_Service {

	/**
	 * Default number of posts to query per page.
	 *
	 * @var int
	 */
	const DEFAULT_POSTS_PER_PAGE = 50;

	/**
	 * Conversation repository instance.
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * Check for live updates (lightweight check)
	 *
	 * @param int $last_check Unix timestamp of last check.
	 * @return array Update status data.
	 */
	public function check_live_updates( $last_check ) {
		global $wpdb;

		// Get all conversations modified after last check from custom table.
		$conv_table          = $wpdb->prefix . 'cnvrse_conversations';
		$last_check_datetime = gmdate( 'Y-m-d H:i:s', $last_check );

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$conv_table} WHERE last_activity_gmt > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$last_check_datetime
			)
		);

		// Check for new messages.
		$msg_table = $wpdb->prefix . 'cnvrse_messages';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$new_messages = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$msg_table} WHERE created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$last_check_datetime
			)
		);

		$has_updates = ( (int) $recent_count > 0 || (int) $new_messages > 0 );

		return array(
			'has_updates'          => $has_updates,
			'new_conversations'    => (int) $recent_count,
			'new_messages'         => (int) $new_messages,
			'last_check_timestamp' => time(),
		);
	}

	/**
	 * Get updated conversation cards for dashboard
	 *
	 * @param int    $last_check     Unix timestamp of last check.
	 * @param string $status_filter  Status filter (all, active, etc).
	 * @param array  $existing_ids   IDs already displayed in dashboard.
	 * @return array Cards data with new and updated conversations.
	 */
	public function get_updated_cards( $last_check, $status_filter, $existing_ids ) {
		// Load Dashboard template for rendering
		require_once CNVRSE_DIR . 'src/Presentation/admin-dashboard-view.php';

		// Find all updated conversation IDs
		$all_updated_ids = $this->find_all_updated_conversation_ids( $last_check );

		// If no updates, return empty
		if ( empty( $all_updated_ids ) ) {
			return array(
				'new_cards'            => array(),
				'updated_cards'        => array(),
				'timestamp'            => time(),
				'debug_message_count'  => 0,
				'debug_existing_count' => count( $existing_ids ),
			);
		}

		// Get conversation data
		$conversations = $this->get_conversations_by_ids( $all_updated_ids, $status_filter );

		// Build response cards
		return $this->build_card_response( $conversations, $existing_ids, $all_updated_ids );
	}

	/**
	 * Find all conversation IDs that have been updated
	 *
	 * @param int $last_check Unix timestamp.
	 * @return array Array of conversation IDs.
	 */
	private function find_all_updated_conversation_ids( $last_check ) {
		global $wpdb;

		$msg_table           = $wpdb->prefix . 'cnvrse_messages';
		$conv_table          = $wpdb->prefix . 'cnvrse_conversations';
		$last_check_datetime = gmdate( 'Y-m-d H:i:s', $last_check );

		// 1. Conversations with new messages.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$with_messages = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT conversation_id FROM {$msg_table} WHERE created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$last_check_datetime
			)
		);

		// 2. Conversations with modified timestamps (active statuses only).
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$with_updates = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$conv_table} WHERE status NOT IN ('closed', 'visitor_left') AND last_activity_gmt > %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$last_check_datetime,
				self::DEFAULT_POSTS_PER_PAGE
			)
		);

		// 3. Active browsing sessions (last 30 mins).
		$thirty_mins_ago = gmdate( 'Y-m-d H:i:s', strtotime( '-30 minutes' ) );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$browsing_sessions = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$conv_table} WHERE status NOT IN ('closed', 'visitor_left') AND first_seen_gmt > %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$thirty_mins_ago,
				self::DEFAULT_POSTS_PER_PAGE
			)
		);

		// Merge all sources.
		return array_unique(
			array_merge(
				$with_messages ? $with_messages : array(),
				$with_updates ? $with_updates : array(),
				$browsing_sessions ? $browsing_sessions : array()
			)
		);
	}

	/**
	 * Get conversations by IDs with optional status filter
	 *
	 * @param array  $ids           Conversation IDs.
	 * @param string $status_filter Status filter.
	 * @return array Conversations data.
	 */
	private function get_conversations_by_ids( $ids, $status_filter ) {
		if ( empty( $ids ) ) {
			return array();
		}

		$manager       = Cnvrse_Conversation_Manager::instance();
		$conversations = array();

		foreach ( $ids as $conv_id ) {
			$conversation = $manager->get_conversation( (int) $conv_id, false );

			if ( ! $conversation ) {
				continue;
			}

			// Apply status filter if not 'all'.
			if ( $status_filter && 'all' !== $status_filter ) {
				if ( $conversation['status'] !== $status_filter ) {
					continue;
				}
			}

			$conversations[] = $conversation;
		}

		// Sort by modified (last_activity) descending.
		usort(
			$conversations,
			function ( $a, $b ) {
				return strtotime( $b['modified'] ) - strtotime( $a['modified'] );
			}
		);

		return array_slice( $conversations, 0, self::DEFAULT_POSTS_PER_PAGE );
	}

	/**
	 * Build response with new and updated cards
	 *
	 * @param array $conversations   Conversations data.
	 * @param array $existing_ids    IDs already in dashboard.
	 * @param array $all_updated_ids All updated IDs for debug.
	 * @return array Response data.
	 */
	private function build_card_response( $conversations, $existing_ids, $all_updated_ids ) {
		$new_cards     = array();
		$updated_cards = array();
		$db            = Cnvrse_Database::instance();

		foreach ( $conversations as $conversation ) {
			$conv_id      = (int) $conversation['id'];
			$unread_count = $db->get_unread_count( $conv_id );

			if ( in_array( $conv_id, $existing_ids, true ) ) {
				// Update existing conversation - use data from conversation array (already from repository).
				$updated_cards[] = array(
					'id'           => $conv_id,
					'unread_count' => $unread_count,
					'current_page' => $conversation['source_url'] ?? '',
					'first_seen'   => $conversation['created'] ?? '',
					'tier'         => cnvrse_detect_visitor_tier( $conv_id ),
				);
			} else {
				// New conversation.
				$new_cards[] = array(
					'id'   => $conv_id,
					'html' => cnvrse_render_inbox_item( $conversation ),
					'tier' => cnvrse_detect_visitor_tier( $conv_id ),
				);
			}
		}

		return array(
			'new_cards'            => $new_cards,
			'updated_cards'        => $updated_cards,
			'timestamp'            => time(),
			'debug_total_count'    => count( $all_updated_ids ),
			'debug_existing_count' => count( $existing_ids ),
			'debug_found_count'    => count( $conversations ),
		);
	}
}
