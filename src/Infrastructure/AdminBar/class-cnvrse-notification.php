<?php
/**
 * Cnvrse Notification
 *
 * Individual notification object.
 *
 * This file is part of Cnvrse Lite.
 *
 * @package Cnvrse_Lite
 * @since 2.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Notification
 *
 * Represents a single notification in the system.
 *
 * @since 2.7.0
 */
class Cnvrse_Notification {

	/**
	 * Notification type constants.
	 */
	const ERROR   = 'error';
	const WARNING = 'warning';
	const INFO    = 'info';
	const SUCCESS = 'success';

	/**
	 * The notification message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Notification options.
	 *
	 * @var array
	 */
	private $options = array();

	/**
	 * Default options.
	 *
	 * @var array
	 */
	private $defaults = array(
		'type'          => self::INFO,
		'id'            => '',
		'user_id'       => null,
		'priority'      => 0.5,
		'dismissal_key' => null,
		'capabilities'  => array( 'manage_options' ),
		'link'          => '',
		'link_text'     => '',
	);

	/**
	 * Constructor.
	 *
	 * @param string $message Notification message.
	 * @param array  $options Notification options.
	 */
	public function __construct( string $message, array $options = array() ) {
		$this->message = $message;
		$this->options = wp_parse_args( $options, $this->defaults );

		// Default user_id to current user.
		if ( null === $this->options['user_id'] ) {
			$this->options['user_id'] = get_current_user_id();
		}

		// Clamp priority between 0 and 1.
		$this->options['priority'] = min( 1, max( 0, $this->options['priority'] ) );
	}

	/**
	 * Get notification ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return $this->options['id'];
	}

	/**
	 * Get notification message.
	 *
	 * @return string
	 */
	public function get_message(): string {
		return $this->message;
	}

	/**
	 * Get notification type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->options['type'];
	}

	/**
	 * Get notification priority.
	 *
	 * @return float
	 */
	public function get_priority(): float {
		return $this->options['priority'];
	}

	/**
	 * Get user ID.
	 *
	 * @return int
	 */
	public function get_user_id(): int {
		return (int) $this->options['user_id'];
	}

	/**
	 * Get dismissal key.
	 *
	 * @return string
	 */
	public function get_dismissal_key(): string {
		if ( empty( $this->options['dismissal_key'] ) ) {
			return $this->options['id'];
		}
		return $this->options['dismissal_key'];
	}

	/**
	 * Get link URL.
	 *
	 * @return string
	 */
	public function get_link(): string {
		return $this->options['link'];
	}

	/**
	 * Get link text.
	 *
	 * @return string
	 */
	public function get_link_text(): string {
		return $this->options['link_text'];
	}

	/**
	 * Check if notification is persistent (has an ID).
	 *
	 * @return bool
	 */
	public function is_persistent(): bool {
		return ! empty( $this->options['id'] );
	}

	/**
	 * Check if the notification should display for current user.
	 *
	 * @return bool
	 */
	public function display_for_current_user(): bool {
		if ( ! $this->is_persistent() ) {
			return true;
		}

		return $this->user_has_capabilities();
	}

	/**
	 * Check if current user has required capabilities.
	 *
	 * @return bool
	 */
	private function user_has_capabilities(): bool {
		$capabilities = $this->options['capabilities'];

		if ( empty( $capabilities ) ) {
			return true;
		}

		foreach ( $capabilities as $capability ) {
			if ( ! current_user_can( $capability ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Convert to array for storage.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'message' => $this->message,
			'options' => $this->options,
		);
	}

	/**
	 * Create from array (from storage).
	 *
	 * @param array $data Stored notification data.
	 * @return self
	 */
	public static function from_array( array $data ): self {
		return new self(
			$data['message'] ?? '',
			$data['options'] ?? array()
		);
	}
}
