<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SessionService Class
 *
 * Handles session lifecycle (end, chat started).
 * Extracted from rest-api-hooks.php.
 *
 * @since 1.3.0
 */
class Cnvrse_Session_Service {

	/**
	 * Repository instance
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * End a visitor session
	 *
	 * @param string $visitor_id Visitor ID.
	 * @return array Response data.
	 */
	public function end_session( $visitor_id ) {
		if ( empty( $visitor_id ) ) {
			return array(
				'success' => false,
				'message' => 'Visitor ID is required',
				'status'  => 400,
			);
		}

		$conversation_id = $this->find_conversation( $visitor_id );

		if ( ! $conversation_id ) {
			return array(
				'success' => true,
				'message' => 'No conversation found',
				'status'  => 200,
			);
		}

		// Check for recent session-end message.
		if ( $this->has_recent_session_end( $conversation_id ) ) {
			return array(
				'success' => true,
				'message' => 'Session end already recorded',
				'status'  => 200,
			);
		}

		// Insert system message.
		$db = Cnvrse_Database::instance();
		$db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $visitor_id,
				'message'         => 'Session has ended, the visitor has left the page.',
				'sender'          => 'system',
				'created_at'      => Cnvrse_Timezone_Helper::get_utc_timestamp(),
			)
		);

		// Update last activity (handles both last_activity and last_activity_gmt).
		cnvrse_update_last_activity( $conversation_id );

		return array(
			'success' => true,
			'message' => 'Session end recorded',
			'status'  => 200,
		);
	}

	/**
	 * Mark chat as started
	 *
	 * @param string $visitor_id Visitor ID.
	 * @return array Response data.
	 */
	public function chat_started( $visitor_id ) {
		if ( empty( $visitor_id ) ) {
			return array(
				'success' => false,
				'message' => 'visitor_id required',
				'status'  => 400,
			);
		}

		// Rate limiting.
		if ( ! $this->check_rate_limit( $visitor_id ) ) {
			return array(
				'success' => false,
				'message' => 'Rate limit exceeded. Try again later.',
				'status'  => 429,
			);
		}

		$conversation_id = $this->find_conversation( $visitor_id );

		if ( ! $conversation_id ) {
			return array(
				'success' => false,
				'message' => 'Conversation not found',
				'status'  => 404,
			);
		}

		// Update status using repository.
		$manager = Cnvrse_Conversation_Manager::instance();
		$manager->update_status( $conversation_id, 'active' );

		cnvrse_update_last_activity( $conversation_id );

		return array(
			'success'         => true,
			'conversation_id' => $conversation_id,
			'status'          => 'active',
			'http_status'     => 200,
		);
	}

	/**
	 * Find conversation by visitor ID
	 */
	private function find_conversation( $visitor_id ) {
		$conversations = $this->repo->get_by_visitor_id( $visitor_id, 1 );
		return ! empty( $conversations ) ? $conversations[0]['conversation_id'] : null;
	}

	/**
	 * Check for recent session-end message
	 */
	private function has_recent_session_end( $conversation_id ) {
		global $wpdb;
		$table_name = esc_sql( $wpdb->prefix . 'cnvrse_messages' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM `{$table_name}`
				WHERE conversation_id = %d
				AND sender = 'system'
				AND message LIKE %s
				AND created_at > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
				LIMIT 1",
				$conversation_id,
				'%Session has ended%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Rate limiting (60 req/min)
	 */
	private function check_rate_limit( $visitor_id ) {
		$key      = 'cnvrse_chat_started_' . md5( $visitor_id );
		$requests = get_transient( $key );

		if ( false === $requests ) {
			set_transient( $key, 1, 60 );
			return true;
		}

		if ( (int) $requests >= 60 ) {
			return false;
		}

		set_transient( $key, (int) $requests + 1, 60 );
		return true;
	}
}
