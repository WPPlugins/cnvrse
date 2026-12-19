<?php
/**
 * Visitor Repository Class
 *
 * Data Access Layer for visitor entities.
 * Handles all database operations and visitor object hydration.
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Visitor_Repository
 *
 * Repository pattern for Visitor entities.
 * Provides data access methods and hydration logic.
 *
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository for data access.
 */
class Cnvrse_Visitor_Repository {

	/**
	 * Singleton instance
	 *
	 * @var Cnvrse_Visitor_Repository
	 */
	private static $instance = null;

	/**
	 * Cache for visitor objects (within single request)
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Conversation repository instance
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $conv_repo;

	/**
	 * Get singleton instance
	 *
	 * @return Cnvrse_Visitor_Repository
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor (singleton pattern)
	 */
	private function __construct() {
		$this->conv_repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * Find visitor by conversation ID
	 *
	 * @param int $conversation_id Conversation ID.
	 * @return Cnvrse_Visitor|null Visitor object or null if not found.
	 */
	public function find_by_id( $conversation_id ) {
		// Check cache first.
		if ( isset( $this->cache[ $conversation_id ] ) ) {
			return $this->cache[ $conversation_id ];
		}

		// Get conversation data from repository.
		$conv = $this->conv_repo->get_by_id( $conversation_id );

		if ( ! $conv ) {
			return null;
		}

		// Hydrate visitor from repository data.
		$visitor = $this->hydrate_visitor_from_repository( $conversation_id, $conv );

		// Cache for this request.
		if ( $visitor ) {
			$this->cache[ $conversation_id ] = $visitor;
		}

		return $visitor;
	}

	/**
	 * Find all visitors
	 *
	 * @param int $limit Maximum number of visitors to retrieve.
	 * @return array Array of Cnvrse_Visitor objects.
	 */
	public function find_all( $limit = 50 ) {
		$conversations = $this->conv_repo->get_all( $limit );

		$visitors = array();
		foreach ( $conversations as $conv ) {
			$visitor = $this->find_by_id( $conv['conversation_id'] );
			if ( $visitor ) {
				$visitors[] = $visitor;
			}
		}

		return $visitors;
	}

	/**
	 * Find visitors by tier
	 *
	 * @param string $tier Tier: visitor|conversation|user.
	 * @return array Array of Cnvrse_Visitor objects.
	 */
	public function find_by_tier( $tier ) {
		$all_visitors = $this->find_all();
		$filtered     = array();

		foreach ( $all_visitors as $visitor ) {
			if ( $visitor->get_tier() === $tier ) {
				$filtered[] = $visitor;
			}
		}

		return $filtered;
	}

	/**
	 * Find visitors with unread messages
	 *
	 * @return array Array of Cnvrse_Visitor objects.
	 */
	public function find_with_unread() {
		$all_visitors = $this->find_all();
		$filtered     = array();

		foreach ( $all_visitors as $visitor ) {
			if ( $visitor->has_unread() ) {
				$filtered[] = $visitor;
			}
		}

		return $filtered;
	}

	/**
	 * Hydrate visitor object from repository data
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $conv_data       Conversation data from repository.
	 * @return Cnvrse_Visitor|null Visitor object or null on failure.
	 */
	private function hydrate_visitor_from_repository( $conversation_id, $conv_data ) {
		$data = array(
			'id'            => $conversation_id,
			'visitor_id'    => $conv_data['visitor_id'],
			'name'          => $this->conv_repo->get_meta( $conversation_id, 'visitor_name' ) ? $this->conv_repo->get_meta( $conversation_id, 'visitor_name' ) : '',
			'email'         => $this->conv_repo->get_meta( $conversation_id, 'visitor_email' ) ? $this->conv_repo->get_meta( $conversation_id, 'visitor_email' ) : '',
			'city'          => $this->conv_repo->get_meta( $conversation_id, 'visitor_city' ) ? $this->conv_repo->get_meta( $conversation_id, 'visitor_city' ) : '',
			'country'       => $this->conv_repo->get_meta( $conversation_id, 'visitor_country' ) ? $this->conv_repo->get_meta( $conversation_id, 'visitor_country' ) : '',
			'current_page'  => $conv_data['source_url'] ? $conv_data['source_url'] : '',
			'first_seen'    => $conv_data['first_seen'],
			'last_activity' => $conv_data['last_activity'],
			'chat_number'   => cnvrse_get_conversation_number( $conversation_id ),
			'tier'          => cnvrse_detect_visitor_tier( $conversation_id ),
			'unread_count'  => cnvrse_get_unread_count( $conversation_id ),
			'is_returning'  => $this->check_if_returning( $conv_data['visitor_id'] ),
			'message_count' => $this->get_message_count( $conversation_id ),
		);

		// Hook for Pro to add additional data.
		$data = apply_filters( 'cnvrse_visitor_hydrate_data', $data, $conversation_id );

		// Hook for Pro to return extended class.
		$class_name = apply_filters( 'cnvrse_visitor_class', 'Cnvrse_Visitor' );

		// Instantiate visitor object.
		if ( class_exists( $class_name ) ) {
			return new $class_name( $data );
		}

		return null;
	}

	/**
	 * Check if visitor is returning (has previous conversations)
	 *
	 * @param string $visitor_id Unique visitor identifier.
	 * @return bool True if returning visitor.
	 */
	private function check_if_returning( $visitor_id ) {
		if ( empty( $visitor_id ) ) {
			return false;
		}

		$previous = $this->conv_repo->get_by_visitor_id( $visitor_id, 2 );

		return count( $previous ) > 1;
	}

	/**
	 * Get message count for conversation
	 *
	 * @param int $conversation_id Conversation post ID.
	 * @return int Message count.
	 */
	private function get_message_count( $conversation_id ) {
		$db = Cnvrse_Database::instance();
		return (int) $db->get_message_count( $conversation_id );
	}

	/**
	 * Clear cache (for testing purposes)
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->cache = array();
	}
}
