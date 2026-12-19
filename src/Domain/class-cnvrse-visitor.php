<?php
/**
 * Visitor Entity Class
 *
 * Represents a visitor with all their data encapsulated in a single object.
 * This is the core business entity of the Cnvrse plugin.
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Visitor
 *
 * Entity class representing a visitor/conversation with all associated data.
 * Follows Single Responsibility Principle - only holds data and provides accessors.
 */
class Cnvrse_Visitor {

	/**
	 * Conversation ID (WordPress post ID)
	 *
	 * @var int
	 */
	protected $id;

	/**
	 * Unique visitor identifier
	 *
	 * @var string
	 */
	protected $visitor_id;

	/**
	 * Visitor name (if provided)
	 *
	 * @var string
	 */
	protected $name;

	/**
	 * Visitor email (if provided)
	 *
	 * @var string
	 */
	protected $email;

	/**
	 * Geolocated city
	 *
	 * @var string
	 */
	protected $city;

	/**
	 * Geolocated country
	 *
	 * @var string
	 */
	protected $country;

	/**
	 * Current page URL
	 *
	 * @var string
	 */
	protected $current_page;

	/**
	 * First seen timestamp
	 *
	 * @var string
	 */
	protected $first_seen;

	/**
	 * Last activity timestamp (Unix timestamp)
	 *
	 * @var int
	 */
	protected $last_activity;

	/**
	 * Whether visitor has previous conversations
	 *
	 * @var bool
	 */
	protected $is_returning;

	/**
	 * Visitor tier: visitor|conversation|user
	 *
	 * @var string
	 */
	protected $tier;

	/**
	 * Unread message count
	 *
	 * @var int
	 */
	protected $unread_count;

	/**
	 * Chat number (#YYMMDD.001 format)
	 *
	 * @var string
	 */
	protected $chat_number;

	/**
	 * Total message count
	 *
	 * @var int
	 */
	protected $message_count;

	/**
	 * Extended data for Pro plugin
	 *
	 * @var array
	 */
	protected $extended_data = array();

	/**
	 * Constructor
	 *
	 * @param array $data Visitor data array.
	 */
	public function __construct( $data ) {
		// Hydrate core properties.
		$this->id            = isset( $data['id'] ) ? (int) $data['id'] : 0;
		$this->visitor_id    = isset( $data['visitor_id'] ) ? $data['visitor_id'] : '';
		$this->name          = isset( $data['name'] ) ? $data['name'] : '';
		$this->email         = isset( $data['email'] ) ? $data['email'] : '';
		$this->city          = isset( $data['city'] ) ? $data['city'] : '';
		$this->country       = isset( $data['country'] ) ? $data['country'] : '';
		$this->current_page  = isset( $data['current_page'] ) ? $data['current_page'] : '';
		$this->first_seen    = isset( $data['first_seen'] ) ? $data['first_seen'] : '';
		$this->last_activity = isset( $data['last_activity'] ) ? (int) $data['last_activity'] : 0;
		$this->is_returning  = isset( $data['is_returning'] ) ? (bool) $data['is_returning'] : false;
		$this->tier          = isset( $data['tier'] ) ? $data['tier'] : 'visitor';
		$this->unread_count  = isset( $data['unread_count'] ) ? (int) $data['unread_count'] : 0;
		$this->chat_number   = isset( $data['chat_number'] ) ? $data['chat_number'] : '';
		$this->message_count = isset( $data['message_count'] ) ? (int) $data['message_count'] : 0;

		// Hook for Pro to add extended data.
		$this->extended_data = apply_filters( 'cnvrse_visitor_extended_data', array(), $this->id );
	}

	/**
	 * Get conversation ID
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get unique visitor ID
	 *
	 * @return string
	 */
	public function get_visitor_id() {
		return $this->visitor_id;
	}

	/**
	 * Get visitor name
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Get visitor email
	 *
	 * @return string
	 */
	public function get_email() {
		return $this->email;
	}

	/**
	 * Get city
	 *
	 * @return string
	 */
	public function get_city() {
		return $this->city;
	}

	/**
	 * Get country
	 *
	 * @return string
	 */
	public function get_country() {
		return $this->country;
	}

	/**
	 * Get current page URL
	 *
	 * @return string
	 */
	public function get_current_page() {
		return $this->current_page;
	}

	/**
	 * Get first seen timestamp
	 *
	 * @return string MySQL datetime format
	 */
	public function get_first_seen() {
		return $this->first_seen;
	}

	/**
	 * Get last activity timestamp
	 *
	 * @return int Unix timestamp
	 */
	public function get_last_activity() {
		return $this->last_activity;
	}

	/**
	 * Get minutes since last activity
	 *
	 * @return int Minutes inactive
	 */
	public function get_minutes_inactive() {
		if ( empty( $this->last_activity ) ) {
			return 0;
		}

		$now = time();
		return (int) floor( ( $now - $this->last_activity ) / 60 );
	}

	/**
	 * Get visitor tier
	 *
	 * @return string visitor|conversation|user
	 */
	public function get_tier() {
		return $this->tier;
	}

	/**
	 * Get unread message count
	 *
	 * @return int
	 */
	public function get_unread_count() {
		return $this->unread_count;
	}

	/**
	 * Get chat number
	 *
	 * @return string #YYMMDD.001 format
	 */
	public function get_chat_number() {
		return $this->chat_number;
	}

	/**
	 * Get message count
	 *
	 * @return int
	 */
	public function get_message_count() {
		return $this->message_count;
	}

	/**
	 * Check if visitor is returning
	 *
	 * @return bool
	 */
	public function is_returning() {
		return $this->is_returning;
	}

	/**
	 * Check if visitor is browsing (no messages yet)
	 *
	 * @return bool
	 */
	public function is_browsing() {
		return 0 === $this->message_count;
	}

	/**
	 * Check if visitor is chatting (has messages)
	 *
	 * @return bool
	 */
	public function is_chatting() {
		return $this->message_count > 0;
	}

	/**
	 * Check if visitor is identified (has email or name)
	 *
	 * @return bool
	 */
	public function is_identified() {
		return ! empty( $this->email ) || ! empty( $this->name );
	}

	/**
	 * Check if visitor has unread messages
	 *
	 * @return bool
	 */
	public function has_unread() {
		return $this->unread_count > 0;
	}

	/**
	 * Get display name for visitor
	 *
	 * Format: "Returning Visitor | US (New York) #251108.001"
	 * or: "US (New York) #251108.001" for first-time visitors
	 *
	 * @return string
	 */
	public function get_display_name() {
		$parts = array();

		// Add "Returning Visitor" prefix for returning visitors.
		if ( $this->is_returning ) {
			$parts[] = __( 'Returning Visitor', 'cnvrse' );
		}

		// Add location display.
		$parts[] = $this->get_location_display();

		// Add chat number.
		$display = implode( ' | ', $parts ) . ' ' . $this->chat_number;

		return $display;
	}

	/**
	 * Get location display string
	 *
	 * Priority: Country (City) > Email > Name > "Unknown Location"
	 *
	 * @return string
	 */
	public function get_location_display() {
		if ( $this->city && $this->country ) {
			return $this->country . ' (' . $this->city . ')';
		}

		if ( $this->email ) {
			return $this->email;
		}

		if ( $this->name ) {
			return $this->name;
		}

		if ( $this->country ) {
			return $this->country;
		}

		return __( 'Unknown Location', 'cnvrse' );
	}

	/**
	 * Get extended data value (for Pro plugin)
	 *
	 * @param string $key Extended data key.
	 * @return mixed|null Value or null if not found.
	 */
	public function get_extended_data( $key ) {
		return isset( $this->extended_data[ $key ] ) ? $this->extended_data[ $key ] : null;
	}
}
