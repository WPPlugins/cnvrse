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
 * @since 2.0.0
 */
class Cnvrse_Conversation_Manager {

	/**
	 * @var Cnvrse_Conversation_Manager|null
	 */
	private static $instance = null;

	/**
	 * @var Cnvrse_Database
	 */
	private $db;

	/**
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->db   = Cnvrse_Database::instance();
		$this->repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * @param int  $conversation_id Conversation ID.
	 * @param bool $load_full       Load full data. Default true.
	 * @return array|null Conversation data.
	 */
	public function get_conversation( $conversation_id, $load_full = true ) {
		$data = $this->repo->get_by_id( $conversation_id );

		if ( ! $data ) {
			return null;
		}

		$conversation = array(
			'id'            => $data['conversation_id'],
			'title'         => $this->repo->get_meta( $conversation_id, 'chat_number' ) ? $this->repo->get_meta( $conversation_id, 'chat_number' ) : '',
			'status'        => $data['status'],
			'created'       => $data['first_seen'],
			'modified'      => $data['last_activity'],
			'visitor_id'    => $data['visitor_id'],
			'visitor_name'  => $this->repo->get_meta( $conversation_id, 'visitor_name' ) ? $this->repo->get_meta( $conversation_id, 'visitor_name' ) : '',
			'visitor_email' => $this->repo->get_meta( $conversation_id, 'visitor_email' ) ? $this->repo->get_meta( $conversation_id, 'visitor_email' ) : '',
			'user_id'       => $this->repo->get_meta( $conversation_id, 'wp_user_id' ) ? $this->repo->get_meta( $conversation_id, 'wp_user_id' ) : '',
			'authenticated' => (bool) $this->repo->get_meta( $conversation_id, 'authenticated' ),
			'ip'            => $data['ip'] ?? '',
			'user_agent'    => $data['user_agent'] ?? '',
			'source_url'    => $data['source_url'] ?? '',
			'referrer'      => $data['referrer'] ?? '',
		);

		if ( $load_full ) {
			$conversation['messages'] = $this->db->get_messages_by_conversation( $conversation_id );
			$conversation['meta'] = array();
		} else {
			$conversation['messages'] = array();
		}

		return $conversation;
	}

	/**
	 * @param array $args Query arguments.
	 * @return array Conversations.
	 */
	public function get_conversations( $args = array() ) {
		$defaults = array(
			'posts_per_page' => 50,
			'orderby'        => 'last_activity',
			'order'          => 'DESC',
			'load_full'      => false,
			'status'         => null,
			'offset'         => 0,
		);

		$args   = wp_parse_args( $args, $defaults );
		$limit  = (int) $args['posts_per_page'];
		$offset = (int) $args['offset'];

		if ( ! empty( $args['status'] ) ) {
			$conversations_data = $this->repo->get_by_status( $args['status'], $limit, $offset );
		} else {
			$conversations_data = $this->repo->get_all( $limit, $offset );
		}

		$results = array();
		foreach ( $conversations_data as $data ) {
			$results[] = $this->get_conversation( $data['conversation_id'], $args['load_full'] );
		}

		return $results;
	}

	/**
	 * @param array $data Conversation data.
	 * @return int|WP_Error Conversation ID or error.
	 */
	public function create_conversation( $data ) {
		$conversation_id = $this->generate_conversation_id();

		$now     = current_time( 'mysql' );
		$now_gmt = current_time( 'mysql', 1 );

		$core_data = array(
			'conversation_id'   => $conversation_id,
			'visitor_id'        => $data['meta']['_cnvrse_visitor_id'] ?? '',
			'status'            => 'open',
			'ip'                => $data['meta']['_cnvrse_visitor_ip'] ?? null,
			'user_agent'        => $data['meta']['_cnvrse_user_agent'] ?? null,
			'source_url'        => $data['meta']['_cnvrse_current_page'] ?? '',
			'referrer'          => $data['meta']['_cnvrse_referrer'] ?? null,
			'first_seen'        => $now,
			'last_activity'     => $now,
			'first_seen_gmt'    => $now_gmt,
			'last_activity_gmt' => $now_gmt,
		);

		$result = $this->repo->save( $conversation_id, $core_data );

		if ( ! $result ) {
			return new WP_Error( 'create_failed', 'Failed to create conversation in repository' );
		}

		$core_keys = array(
			'_cnvrse_visitor_id',
			'_cnvrse_visitor_ip',
			'_cnvrse_user_agent',
			'_cnvrse_current_page',
			'_cnvrse_referrer',
		);

		if ( ! empty( $data['meta'] ) ) {
			foreach ( $data['meta'] as $key => $value ) {
				if ( in_array( $key, $core_keys, true ) ) {
					continue;
				}
				$meta_key = str_replace( '_cnvrse_', '', $key );
				$this->repo->update_meta( $conversation_id, $meta_key, $value );
			}
		}

		$chat_number = cnvrse_generate_chat_number( $conversation_id, $now );
		$this->repo->update_meta( $conversation_id, 'chat_number', $chat_number );

		return $conversation_id;
	}

	/**
	 * @return int Conversation ID.
	 */
	private function generate_conversation_id() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$max_id = (int) $wpdb->get_var(
			"SELECT MAX(conversation_id) FROM {$wpdb->prefix}cnvrse_conversations" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		return $max_id + 1;
	}

	/**
	 * @param int    $conversation_id Conversation ID.
	 * @param string $status          New status.
	 * @return bool Success.
	 */
	public function update_status( $conversation_id, $status ) {
		$valid_statuses = array( 'open', 'pending', 'closed', 'visitor_left' );

		if ( ! in_array( $status, $valid_statuses, true ) ) {
			return false;
		}

		$old_data   = $this->repo->get_by_id( $conversation_id );
		$old_status = $old_data ? $old_data['status'] : null;

		$result = $this->repo->update_status( $conversation_id, $status );

		if ( ! $result ) {
			return false;
		}

		if ( 'closed' === $status && 'closed' !== $old_status ) {
			$this->repo->update_meta( $conversation_id, 'closed_at', Cnvrse_Timezone_Helper::get_utc_timestamp() );
			$this->repo->update_meta( $conversation_id, 'closed_by', get_current_user_id() ? get_current_user_id() : 'auto' );
		}

		if ( 'closed' === $old_status && 'open' === $status ) {
			$this->repo->update_meta( $conversation_id, 'reopened_at', Cnvrse_Timezone_Helper::get_utc_timestamp() );
			$this->repo->delete_meta( $conversation_id, 'closed_at' );
			$this->repo->delete_meta( $conversation_id, 'closed_by' );
		}

		return true;
	}

	/**
	 * @param int $conversation_id Conversation ID.
	 * @return string|null Status or null.
	 */
	public function get_status( $conversation_id ) {
		$data = $this->repo->get_by_id( $conversation_id );

		return $data ? $data['status'] : null;
	}

	/**
	 * @param int $conversation_id Conversation ID.
	 * @return bool Success.
	 */
	public function delete_conversation( $conversation_id ) {
		$this->db->delete_messages( $conversation_id );
		$result = $this->repo->delete_conversation( $conversation_id );

		return false !== $result;
	}

	/**
	 * @param int $hours_inactive Hours of inactivity before closing.
	 * @return int Number of conversations closed.
	 */
	public function auto_close_inactive( $hours_inactive = 24 ) {
		global $wpdb;

		$cutoff     = gmdate( 'Y-m-d H:i:s', strtotime( "-{$hours_inactive} hours" ) );
		$conv_table = $wpdb->prefix . 'cnvrse_conversations';

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$inactive = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$conv_table} WHERE status IN ('open', 'pending') AND last_activity_gmt < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		$closed = 0;
		foreach ( $inactive as $conv_id ) {
			if ( $this->update_status( $conv_id, 'closed' ) ) {
				++$closed;
			}
		}

		return $closed;
	}

	/**
	 * @return array Stats.
	 */
	public function get_stats() {
		$stats = array(
			'open'         => $this->repo->count( 'open' ),
			'pending'      => $this->repo->count( 'pending' ),
			'closed'       => $this->repo->count( 'closed' ),
			'visitor_left' => $this->repo->count( 'visitor_left' ),
			'total'        => $this->repo->count(),
		);

		return $stats;
	}
}
