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
 * Cnvrse_Rest_Api_Manager class
 *
 * Pure business logic for REST API operations
 * No route registration - that's in actions
 */
class Cnvrse_Rest_Api_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Rest_Api_Manager|null
	 */
	private static $instance = null;

	/**
	 * Database instance.
	 *
	 * @var Cnvrse_Database
	 */
	private $db;

	/**
	 * Conversation manager.
	 *
	 * @var Cnvrse_Conversation_Manager
	 */
	private $conversations;

	/**
	 * Repository instance.
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	/**
	 * Get singleton instance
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
		$this->db            = Cnvrse_Database::instance();
		$this->conversations = Cnvrse_Conversation_Manager::instance();
		$this->repo          = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * Send a visitor message.
	 *
	 * @param array $data Message data.
	 * @return array|WP_Error Response.
	 */
	public function send_visitor_message( $data ) {
		// Validate required fields.
		if ( empty( $data['visitor_id'] ) || empty( $data['message'] ) ) {
			return new WP_Error( 'missing_fields', 'Visitor ID and message are required', array( 'status' => 400 ) );
		}

		// Get or create conversation.
		$conversation_id = $this->get_or_create_conversation( $data['visitor_id'], $data );

		if ( is_wp_error( $conversation_id ) ) {
			return $conversation_id;
		}

		// Update metadata for existing conversations (browser/OS may have changed).
		$this->update_conversation_metadata( $conversation_id, $data['current_page'] ?? null );

		// Save message.
		$message_id = $this->db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $data['visitor_id'],
				'message'         => $data['message'],
				'sender'          => 'visitor',
			)
		);

		if ( ! $message_id ) {
			return new WP_Error( 'save_failed', 'Failed to save message', array( 'status' => 500 ) );
		}

		// Update last activity timestamp (2025-11-11).
		cnvrse_update_last_activity( $conversation_id );

		// Send Telegram notification if enabled.
		if ( class_exists( 'Cnvrse_Telegram' ) ) {
			$message_data = array(
				'id'      => $message_id,
				'message' => $data['message'],
			);
			Cnvrse_Telegram::instance()->send_visitor_message( $conversation_id, $message_data );
		}

		// Send Discord notification if enabled.
		if ( class_exists( 'Cnvrse_Discord' ) && Cnvrse_Discord::is_connected() ) {
			$discord_data = array(
				'id'      => $message_id,
				'message' => $data['message'],
			);
			Cnvrse_Discord::instance()->send_visitor_message( $conversation_id, $discord_data );
		}

		return array(
			'success'         => true,
			'message_id'      => $message_id,
			'conversation_id' => $conversation_id,
		);
	}

	/**
	 * Send an admin reply.
	 *
	 * @param array $data Reply data.
	 * @return array|WP_Error Response.
	 */
	public function send_admin_reply( $data ) {
		// Validate.
		if ( empty( $data['conversation_id'] ) || empty( $data['message'] ) ) {
			return new WP_Error( 'missing_fields', 'Conversation ID and message are required', array( 'status' => 400 ) );
		}

		$conversation_id = intval( $data['conversation_id'] );

		// Verify conversation exists.
		$conversation = $this->conversations->get_conversation( $conversation_id );
		if ( ! $conversation ) {
			return new WP_Error( 'not_found', 'Conversation not found', array( 'status' => 404 ) );
		}

		// Save admin message.
		$visitor_id = $conversation['visitor_id'] ?? '';
		$message_id = $this->db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $visitor_id,
				'message'         => $data['message'],
				'sender'          => 'admin',
			)
		);

		if ( ! $message_id ) {
			return new WP_Error( 'save_failed', 'Failed to save message', array( 'status' => 500 ) );
		}

		// Update last activity timestamp (2025-11-11).
		cnvrse_update_last_activity( $conversation_id );

		return array(
			'success'    => true,
			'message_id' => $message_id,
		);
	}

	/**
	 * Get messages for a conversation.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @param int $limit Message limit.
	 * @return array|WP_Error Messages.
	 */
	public function get_messages( $conversation_id, $limit = 50 ) {
		$conversation = $this->conversations->get_conversation( $conversation_id );

		if ( ! $conversation ) {
			return new WP_Error( 'not_found', 'Conversation not found', array( 'status' => 404 ) );
		}

		$messages = $this->db->get_messages_by_conversation( $conversation_id, $limit );

		return array(
			'success'  => true,
			'messages' => $messages,
		);
	}

	/**
	 * Check for admin updates.
	 *
	 * @param string $visitor_id Visitor ID.
	 * @param int    $after_id Only get messages after this ID.
	 * @return array Response.
	 */
	public function check_admin_updates( $visitor_id, $after_id = 0 ) {
		// Find conversation.
		$conversation = $this->find_conversation_by_visitor( $visitor_id );

		if ( ! $conversation ) {
			return array(
				'success'  => true,
				'messages' => array(),
			);
		}

		// Get new admin messages.
		$messages = $this->db->get_new_admin_messages( $conversation['id'], $after_id );

		return array(
			'success'  => true,
			'messages' => $messages,
		);
	}

	/**
	 * Get or create conversation for visitor.
	 *
	 * @param string $visitor_id Visitor ID.
	 * @param array  $meta Additional metadata.
	 * @return int|WP_Error Conversation ID.
	 */
	private function get_or_create_conversation( $visitor_id, $meta = array() ) {
		// RACE CONDITION FIX v2: Two-layer locking to prevent duplicate conversations.
		// Problem: Multiple parallel requests with DIFFERENT visitor_ids (generated before cookie set).
		// Solution: Lock on IP+UA hash FIRST, then check for recent conversation from same browser.
		global $wpdb;

		// Layer 1: IP + User-Agent lock (catches parallel requests from same browser with different visitor_ids).
		$ip                = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$user_agent        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'unknown';
		$browser_hash      = md5( $ip . '|' . $user_agent );
		$browser_lock_name = 'cnvrse_browser_' . $browser_hash;
		$lock_timeout      = 5; // seconds to wait for lock.

		// Try to acquire browser-level lock first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$got_browser_lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $browser_lock_name, $lock_timeout ) );

		if ( '1' === $got_browser_lock ) {
			// We have the browser lock - check if a conversation was JUST created for this browser.
			// This catches the case where parallel requests had different visitor_ids.
			$meta_table = $wpdb->prefix . 'cnvrse_conversation_meta';
			$conv_table = $wpdb->prefix . 'cnvrse_conversations';

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$recent_conv = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT c.conversation_id FROM {$conv_table} c
					INNER JOIN {$meta_table} m ON c.conversation_id = m.conversation_id
					WHERE m.meta_key = '_cnvrse_user_agent'
					AND m.meta_value = %s
					AND c.first_seen > DATE_SUB(NOW(), INTERVAL 10 SECOND)
					ORDER BY c.conversation_id DESC
					LIMIT 1",
					$user_agent
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			if ( $recent_conv ) {
				// Found a recent conversation from same browser - update visitor_id and return it.
				$this->repo->update_core( $recent_conv, array( 'visitor_id' => sanitize_key( $visitor_id ) ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $browser_lock_name ) );
				return (int) $recent_conv;
			}
		}

		// Layer 2: Visitor ID lock (original logic for returning visitors).
		$lock_name = 'cnvrse_' . md5( $visitor_id );

		// Try to acquire MySQL lock (returns 1 if acquired, 0 if timeout, NULL on error).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$got_lock = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, $lock_timeout ) );

		if ( '1' !== $got_lock ) {
			// Could not acquire lock - check if conversation was created while we waited.
			$existing = $this->find_conversation_by_visitor( $visitor_id );
			if ( $existing ) {
				// Release browser lock if we have it.
				if ( '1' === $got_browser_lock ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $browser_lock_name ) );
				}
				return $existing['id'];
			}
			return new \WP_Error( 'lock_timeout', 'Conversation creation in progress', array( 'status' => 503 ) );
		}

		// We have the lock - now safe to query and create.
		// Step 1: Try to find existing conversation by visitor_id.
		$existing = $this->find_conversation_by_visitor( $visitor_id );

		// Step 2: If not found and email provided, try email lookup (cross-device).
		if ( ! $existing && ! empty( $meta['visitor_email'] ) ) {
			$existing = $this->find_conversation_by_email( $meta['visitor_email'] );

			// Update visitor_id to link this device to existing conversation.
			if ( $existing ) {
				$this->repo->update_core( $existing['id'], array( 'visitor_id' => sanitize_key( $visitor_id ) ) );
			}
		}

		if ( $existing ) {
			// Release both locks - no creation needed.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
			if ( '1' === $got_browser_lock ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $browser_lock_name ) );
			}
			// Check conversation status.
			$status = $this->conversations->get_status( $existing['id'] );

			// Auto-reopen if visitor left and came back (no time limit).
			if ( 'visitor_left' === $status ) {
				$this->reopen_conversation( $existing['id'] );
				return $existing['id'];
			}

			// Handle closed conversations (48-hour window for reopening).
			if ( 'closed' === $status ) {
				// Get when it was closed.
				$closed_at = $this->repo->get_meta( $existing['id'], '_cnvrse_closed_at' );

				if ( $closed_at ) {
					$hours_since_close = ( time() - strtotime( $closed_at ) ) / 3600;

					// Reopen if within 48 hours (returning visitor).
					if ( $hours_since_close < 48 ) {
						$this->reopen_conversation( $existing['id'] );
						return $existing['id'];
					}

					// Create new conversation after 48+ hours (fresh start).
					// Fall through to create new conversation.
				} else {
					// No close timestamp, reopen anyway.
					$this->reopen_conversation( $existing['id'] );
					return $existing['id'];
				}
			} else {
				// Conversation is open or pending, continue using it.
				return $existing['id'];
			}
		}

		// Create new conversation.
		// ARCHITECTURE FIX: Removed custom title generation.
		// Cnvrse_Conversation_Manager now auto-generates titles from chat numbers.

		// Get visitor IP address.
		$ip_detector = new \Cnvrse_IP_Detector();
		$ip          = $ip_detector->get_visitor_ip();

		// Prepare base meta.
		$conversation_meta = array(
			'_cnvrse_visitor_id'    => $visitor_id,
			'_cnvrse_visitor_name'  => $meta['visitor_name'] ?? '',
			'_cnvrse_visitor_email' => $meta['visitor_email'] ?? '',
			'_cnvrse_visitor_ip'    => $ip,
			'_cnvrse_first_seen'    => Cnvrse_Timezone_Helper::get_utc_timestamp(), // Use UTC.
		);

		// Capture user agent and current page from HTTP headers.
		$request_helper = new \Cnvrse_Request_Helper();
		$user_agent     = $request_helper->get_user_agent();

		if ( $user_agent ) {
			$conversation_meta['_cnvrse_user_agent'] = $user_agent;

			// Parse browser and OS from user agent.
			$parser = new \Cnvrse_User_Agent_Parser();
			$parsed = $parser->parse( $user_agent );

			if ( ! empty( $parsed['browser'] ) ) {
				$conversation_meta['_cnvrse_browser'] = $parsed['browser'];
			}

			if ( ! empty( $parsed['os'] ) ) {
				$conversation_meta['_cnvrse_os'] = $parsed['os'];
			}
		}

		// Referrer: Use client-side document.referrer from request body.
		// $_SERVER['HTTP_REFERER'] is the current page (same-origin), not the external referrer.
		if ( ! empty( $meta['referrer'] ) ) {
			$conversation_meta['_cnvrse_referrer'] = esc_url_raw( $meta['referrer'] );
		}

		// Capture current page if provided.
		if ( ! empty( $meta['current_page'] ) ) {
			$conversation_meta['_cnvrse_current_page'] = esc_url_raw( $meta['current_page'] );
		}

		// Server-side geolocation lookup.
		if ( ! empty( $ip ) ) {
			// Check if local IP.
			if ( $ip_detector->is_local_ip( $ip ) ) {
				$conversation_meta['_cnvrse_visitor_city'] = 'Local';
			} else {
				// Use geolocation service.
				$geolocation = new \Cnvrse_Geolocation();
				$location    = $geolocation->lookup( $ip, true );

				if ( $location['success'] ) {
					$conversation_meta['_cnvrse_visitor_city']    = $location['city'];
					$conversation_meta['_cnvrse_visitor_region']  = $location['region'];
					$conversation_meta['_cnvrse_visitor_country'] = $location['country'];
				}
			}
		}

		// ARCHITECTURE FIX: Pass only meta, no title.
		// Cnvrse_Conversation_Manager generates title automatically.
		$data = array(
			'meta' => $conversation_meta,
		);

		$conversation_id = $this->conversations->create_conversation( $data );

		// Release both locks after creation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		if ( '1' === $got_browser_lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $browser_lock_name ) );
		}

		return $conversation_id;
	}

	/**
	 * Find conversation by visitor ID.
	 *
	 * @param string $visitor_id Visitor ID.
	 * @return array|null Conversation data.
	 */
	private function find_conversation_by_visitor( $visitor_id ) {
		$conversations = $this->repo->get_by_visitor_id( sanitize_key( $visitor_id ), 1 );

		if ( empty( $conversations ) ) {
			return null;
		}

		return $this->conversations->get_conversation( $conversations[0]['conversation_id'] );
	}

	/**
	 * Find conversation by email address (cross-device lookup).
	 *
	 * @param string $email Visitor email.
	 * @return array|null Conversation data.
	 */
	private function find_conversation_by_email( $email ) {
		if ( empty( $email ) || ! is_email( $email ) ) {
			return null;
		}

		global $wpdb;
		$meta_table = $wpdb->prefix . 'cnvrse_conversation_meta';
		$conv_table = $wpdb->prefix . 'cnvrse_conversations';

		// Find conversation by email in meta table.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$conversation_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$meta_table}
				WHERE meta_key = '_cnvrse_visitor_email'
				AND meta_value = %s
				ORDER BY conversation_id DESC
				LIMIT 1",
				sanitize_email( $email )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! $conversation_id ) {
			return null;
		}

		return $this->conversations->get_conversation( $conversation_id );
	}

	/**
	 * Reopen a closed conversation.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @return bool Success.
	 */
	private function reopen_conversation( $conversation_id ) {
		// Change status to open.
		$this->conversations->update_status( $conversation_id, 'open' );

		// Add system message indicating visitor returned.
		$conversation = $this->repo->get_by_id( $conversation_id );
		$visitor_id   = $conversation['visitor_id'] ?? '';
		$this->db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $visitor_id,
				'message'         => '— Visitor returned —',
				'sender'          => 'system',
			)
		);

		return true;
	}

	/**
	 * Update conversation metadata (browser, OS).
	 *
	 * Called when visitor sends a message to update metadata for existing conversations.
	 * Browser/OS may have changed if visitor switched devices.
	 * Note: Referrer is NOT updated - it's only captured at conversation creation.
	 *
	 * @param int         $conversation_id Conversation ID.
	 * @param string|null $current_page    Current page URL.
	 * @return void
	 */
	private function update_conversation_metadata( $conversation_id, $current_page = null ) {
		$request_helper = new \Cnvrse_Request_Helper();
		$user_agent     = $request_helper->get_user_agent();

		if ( $user_agent ) {
			$this->repo->update_meta( $conversation_id, '_cnvrse_user_agent', $user_agent );

			// Parse browser and OS from user agent.
			$parser = new \Cnvrse_User_Agent_Parser();
			$parsed = $parser->parse( $user_agent );

			if ( ! empty( $parsed['browser'] ) ) {
				$this->repo->update_meta( $conversation_id, '_cnvrse_browser', $parsed['browser'] );
			}

			if ( ! empty( $parsed['os'] ) ) {
				$this->repo->update_meta( $conversation_id, '_cnvrse_os', $parsed['os'] );
			}
		}

		// Update current page if provided (Lite/Pro page tracking).
		if ( ! empty( $current_page ) ) {
			$this->repo->update_meta( $conversation_id, '_cnvrse_current_page', esc_url_raw( $current_page ) );
		}
	}

	/**
	 * Verify admin permission
	 *
	 * @return bool Has permission
	 */
	public function check_admin_permission() {
		return current_user_can( 'manage_options' );
	}
}
