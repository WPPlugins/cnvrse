<?php
/**
 * @package Cnvrse_Lite
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository for conversation entities.
 *
 * All queries use custom tables (cnvrse_conversations, cnvrse_conversation_meta).
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_value
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
class Cnvrse_Conversation_Repository {

	/**
	 * @var Cnvrse_Conversation_Repository|null
	 */
	private static $instance = null;

	/**
	 * @var array
	 */
	private $cache = array();

	/**
	 * @var string
	 */
	private $conv_table;

	/**
	 * @var string
	 */
	private $meta_table;

	/**
	 * @return Cnvrse_Conversation_Repository
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		global $wpdb;
		$this->conv_table = $wpdb->prefix . 'cnvrse_conversations';
		$this->meta_table = $wpdb->prefix . 'cnvrse_conversation_meta';
	}

	/**
	 * @param int $conversation_id Conversation ID.
	 * @return array|null Conversation data or null.
	 */
	public function get_by_id( $conversation_id ) {
		if ( isset( $this->cache[ $conversation_id ] ) ) {
			return $this->cache[ $conversation_id ];
		}

		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$core = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} WHERE conversation_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$conversation_id
			),
			ARRAY_A
		);

		if ( ! $core ) {
			return null;
		}

		// Get meta data.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, meta_value FROM {$this->meta_table} WHERE conversation_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$conversation_id
			),
			ARRAY_A
		);

		// Merge meta into core array.
		foreach ( $meta_rows as $row ) {
			$core[ $row['meta_key'] ] = maybe_unserialize( $row['meta_value'] );
		}

		// Decode JSON meta column if present.
		if ( ! empty( $core['meta'] ) ) {
			$meta_data = json_decode( $core['meta'], true );
			if ( is_array( $meta_data ) ) {
				$core = array_merge( $core, $meta_data );
			}
			unset( $core['meta'] );
		}

		// Cache for this request.
		$this->cache[ $conversation_id ] = $core;

		return $core;
	}

	/**
	 * Get multiple conversations (bulk load).
	 *
	 * @param array $conversation_ids Conversation IDs.
	 * @return array Array of conversation data arrays.
	 */
	public function get_by_ids( $conversation_ids ) {
		if ( empty( $conversation_ids ) ) {
			return array();
		}

		// Sanitize IDs.
		$conversation_ids = array_map( 'absint', $conversation_ids );
		$conversation_ids = array_filter( $conversation_ids );

		if ( empty( $conversation_ids ) ) {
			return array();
		}

		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $conversation_ids ), '%d' ) );

		// Get core data.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$core_data = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} WHERE conversation_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				...$conversation_ids
			),
			ARRAY_A
		);

		// Get meta data.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta_data = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT conversation_id, meta_key, meta_value FROM {$this->meta_table} WHERE conversation_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				...$conversation_ids
			),
			ARRAY_A
		);

		// Index core data by conversation_id.
		$conversations = array();
		foreach ( $core_data as $core ) {
			$conversations[ $core['conversation_id'] ] = $core;
		}

		// Merge meta.
		foreach ( $meta_data as $meta ) {
			$conv_id = $meta['conversation_id'];
			if ( isset( $conversations[ $conv_id ] ) ) {
				$conversations[ $conv_id ][ $meta['meta_key'] ] = maybe_unserialize( $meta['meta_value'] );
			}
		}

		// Decode JSON meta columns.
		foreach ( $conversations as $conv_id => $conv ) {
			if ( ! empty( $conv['meta'] ) ) {
				$meta_data = json_decode( $conv['meta'], true );
				if ( is_array( $meta_data ) ) {
					$conversations[ $conv_id ] = array_merge( $conv, $meta_data );
				}
				unset( $conversations[ $conv_id ]['meta'] );
			}

			// Cache for this request.
			$this->cache[ $conv_id ] = $conversations[ $conv_id ];
		}

		return array_values( $conversations );
	}

	/**
	 * Insert or update conversation core data.
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $data            Core data to insert/update.
	 * @return bool True on success, false on failure.
	 */
	public function save( $conversation_id, $data ) {
		global $wpdb;

		$data['conversation_id'] = $conversation_id;

		// Clear cache.
		unset( $this->cache[ $conversation_id ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->replace( $this->conv_table, $data );

		return false !== $result;
	}

	/**
	 * Update conversation core data.
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $data            Core data to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_core( $conversation_id, $data ) {
		global $wpdb;

		// Clear cache.
		unset( $this->cache[ $conversation_id ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$this->conv_table,
			$data,
			array( 'conversation_id' => $conversation_id ),
			null,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get conversation meta value.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $meta_key        Meta key.
	 * @return mixed|null Meta value or null if not found.
	 */
	public function get_meta( $conversation_id, $meta_key ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_value FROM {$this->meta_table} WHERE conversation_id = %d AND meta_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$conversation_id,
				$meta_key
			)
		);

		return $value ? maybe_unserialize( $value ) : null;
	}

	/**
	 * Update conversation meta.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $meta_key        Meta key.
	 * @param mixed  $meta_value      Meta value.
	 * @return bool True on success, false on failure.
	 */
	public function update_meta( $conversation_id, $meta_key, $meta_value ) {
		global $wpdb;

		// Clear cache.
		unset( $this->cache[ $conversation_id ] );

		// Check if exists.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$this->meta_table} WHERE conversation_id = %d AND meta_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$conversation_id,
				$meta_key
			)
		);

		$data = array(
			'conversation_id' => $conversation_id,
			'meta_key'        => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Custom meta table, indexed.
			'meta_value'      => maybe_serialize( $meta_value ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Custom meta table, indexed.
		);

		if ( $exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$this->meta_table,
				$data,
				array( 'id' => $exists ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->insert(
				$this->meta_table,
				$data,
				array( '%d', '%s', '%s' )
			);
		}

		return false !== $result;
	}

	/**
	 * Delete conversation meta.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $meta_key        Meta key.
	 * @return bool True on success, false on failure.
	 */
	public function delete_meta( $conversation_id, $meta_key ) {
		global $wpdb;

		// Clear cache.
		unset( $this->cache[ $conversation_id ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$this->meta_table,
			array(
				'conversation_id' => $conversation_id,
				'meta_key'        => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Custom meta table, indexed.
			),
			array( '%d', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Delete conversation and all associated data.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_conversation( $conversation_id ) {
		global $wpdb;

		// Clear cache.
		unset( $this->cache[ $conversation_id ] );

		// Delete meta first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			$this->meta_table,
			array( 'conversation_id' => $conversation_id ),
			array( '%d' )
		);

		// Delete core.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->delete(
			$this->conv_table,
			array( 'conversation_id' => $conversation_id ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Get conversations by status.
	 *
	 * @param string $status Status (open, closed, etc.).
	 * @param int    $limit  Maximum number of results.
	 * @param int    $offset Offset for pagination.
	 * @return array Array of conversation data arrays.
	 */
	public function get_by_status( $status, $limit = 50, $offset = 0 ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} WHERE status = %s ORDER BY last_activity DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status,
				$limit,
				$offset
			),
			ARRAY_A
		);

		// Cache results.
		foreach ( $results as $conv ) {
			$this->cache[ $conv['conversation_id'] ] = $conv;
		}

		return $results;
	}

	/**
	 * Get all conversations ordered by last activity.
	 *
	 * @param int $limit  Maximum number of results.
	 * @param int $offset Offset for pagination.
	 * @return array Array of conversation data arrays.
	 */
	public function get_all( $limit = 50, $offset = 0 ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} ORDER BY last_activity DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit,
				$offset
			),
			ARRAY_A
		);

		// Cache results.
		foreach ( $results as $conv ) {
			$this->cache[ $conv['conversation_id'] ] = $conv;
		}

		return $results;
	}

	/**
	 * Get active conversations (excludes closed and visitor_left).
	 *
	 * Used by dashboard to show only active conversations.
	 *
	 * @param int $limit  Maximum number of results.
	 * @param int $offset Offset for pagination.
	 * @return array Array of conversation data arrays.
	 */
	public function get_active( $limit = 50, $offset = 0 ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} WHERE status NOT IN ('closed', 'visitor_left') ORDER BY last_activity DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit,
				$offset
			),
			ARRAY_A
		);

		// Cache results.
		foreach ( $results as $conv ) {
			$this->cache[ $conv['conversation_id'] ] = $conv;
		}

		return $results ? $results : array();
	}

	/**
	 * Count conversations by status.
	 *
	 * @param string|null $status Optional status filter.
	 * @return int Count of conversations.
	 */
	public function count( $status = null ) {
		global $wpdb;

		if ( $status ) {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->conv_table} WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$status
				)
			);
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->conv_table}" );
	}

	/**
	 * Get conversations by visitor ID.
	 *
	 * @param string $visitor_id Visitor identifier.
	 * @param int    $limit      Maximum number of results.
	 * @return array Array of conversation data arrays.
	 */
	public function get_by_visitor_id( $visitor_id, $limit = 50 ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} WHERE visitor_id = %s ORDER BY last_activity DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$visitor_id,
				$limit
			),
			ARRAY_A
		);

		// Cache results.
		foreach ( $results as $conv ) {
			$this->cache[ $conv['conversation_id'] ] = $conv;
		}

		return $results;
	}

	/**
	 * Get recent conversations (for dashboard).
	 *
	 * @param int      $limit  Maximum number of results.
	 * @param int|null $since  Unix timestamp to filter by last_activity.
	 * @return array Array of conversation data arrays.
	 */
	public function get_recent( $limit = 50, $since = null ) {
		global $wpdb;

		if ( $since ) {
			$since_date = gmdate( 'Y-m-d H:i:s', $since );

			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->conv_table} WHERE last_activity_gmt > %s ORDER BY last_activity_gmt DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$since_date,
					$limit
				),
				ARRAY_A
			);
		}

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->conv_table} ORDER BY last_activity_gmt DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Update conversation status.
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $status          New status.
	 * @return bool True on success, false on failure.
	 */
	public function update_status( $conversation_id, $status ) {
		return $this->update_core( $conversation_id, array( 'status' => $status ) );
	}

	/**
	 * Update last activity timestamp.
	 *
	 * @param int         $conversation_id Conversation ID.
	 * @param string|null $datetime        Optional datetime, defaults to current time.
	 * @return bool True on success, false on failure.
	 */
	public function update_last_activity( $conversation_id, $datetime = null ) {
		if ( ! $datetime ) {
			$datetime = current_time( 'mysql' );
		}

		$data = array(
			'last_activity'     => $datetime,
			'last_activity_gmt' => get_gmt_from_date( $datetime ),
		);

		return $this->update_core( $conversation_id, $data );
	}

	/**
	 * Check if conversation exists.
	 *
	 * @param int $conversation_id Conversation ID.
	 * @return bool True if exists, false otherwise.
	 */
	public function exists( $conversation_id ) {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$this->conv_table} WHERE conversation_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$conversation_id
			)
		);

		return (bool) $exists;
	}

	/**
	 * Clear cache (for testing purposes).
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->cache = array();
	}
}
