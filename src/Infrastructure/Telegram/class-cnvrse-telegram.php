<?php
/**
 * This file is part of Cnvrse Lite .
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
 * Cnvrse_Telegram class
 */
class Cnvrse_Telegram {

	/**
	 * Singleton instance
	 *
	 * @var Cnvrse_Telegram
	 */
	private static $instance = null;

	/**
	 * Repository instance
	 *
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	/**
	 * Telegram API base URL
	 *
	 * @var string
	 */
	const API_BASE = 'https://api.telegram.org/bot';

	/**
	 * Get singleton instance
	 *
	 * @return Cnvrse_Telegram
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
		// Hook can be used by Pro version.
		do_action( 'cnvrse_telegram_init' );
	}

	/**
	 * Get bot token from settings
	 *
	 * @return string
	 */
	private function get_bot_token() {
		$telegram = get_option( 'cnvrse_telegram', array() );
		return $telegram['bot_token'] ?? '';
	}

	/**
	 * Get chat ID from settings
	 *
	 * @return string
	 */
	private function get_chat_id() {
		$telegram = get_option( 'cnvrse_telegram', array() );
		return $telegram['chat_id'] ?? '';
	}

	/**
	 * Make API request and parse response
	 *
	 * @param string $endpoint API endpoint (e.g., 'sendMessage', 'getMe').
	 * @param array  $params   Request parameters.
	 * @param string $method   HTTP method ('GET' or 'POST').
	 * @return array|WP_Error Parsed response or error.
	 */
	private function api_request( $endpoint, $params = array(), $method = 'POST' ) {
		$bot_token = $this->get_bot_token();

		if ( empty( $bot_token ) ) {
			return new WP_Error( 'missing_token', __( 'Bot token not configured', 'cnvrse' ) );
		}

		$url = self::API_BASE . $bot_token . '/' . $endpoint;

		$args = array( 'timeout' => 15 );

		if ( 'POST' === $method ) {
			$args['body'] = $params;
			$response     = wp_remote_post( $url, $args );
		} else {
			if ( ! empty( $params ) ) {
				$url = add_query_arg( $params, $url );
			}
			$response = wp_remote_get( $url, $args );
		}

		return $this->parse_response( $response );
	}

	/**
	 * Parse Telegram API response
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @return array|WP_Error Parsed body or error.
	 */
	private function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid response from Telegram', 'cnvrse' ) );
		}

		if ( empty( $body['ok'] ) ) {
			$error_message = $body['description'] ?? __( 'Unknown error', 'cnvrse' );
			return new WP_Error( 'telegram_api_error', $error_message );
		}

		return $body;
	}

	/**
	 * Send message to Telegram
	 *
	 * @param string $message Message text.
	 * @param array  $options Additional options.
	 * @return array|WP_Error
	 */
	public function send_message( $message, $options = array() ) {
		$chat_id = $this->get_chat_id();

		if ( empty( $chat_id ) ) {
			return new WP_Error( 'missing_chat_id', __( 'Telegram chat ID not configured', 'cnvrse' ) );
		}

		$defaults = array(
			'parse_mode' => 'HTML',
			'chat_id'    => $chat_id,
			'text'       => $message,
		);

		$params = wp_parse_args( $options, $defaults );

		return $this->api_request( 'sendMessage', $params, 'POST' );
	}

	/**
	 * Send new visitor message notification to Telegram
	 *
	 * @param int   $conversation_id Conversation post ID.
	 * @param array $message_data    Message data.
	 * @return array|WP_Error
	 */
	public function send_visitor_message( $conversation_id, $message_data ) {
		$manager      = Cnvrse_Conversation_Manager::instance();
		$conversation = $manager->get_conversation( $conversation_id );

		if ( ! $conversation ) {
			return new WP_Error( 'not_found', __( 'Conversation not found', 'cnvrse' ) );
		}

		// Get metadata from repository.
		// Fix: Ensure null values are converted to empty strings.
		$visitor_id   = $conversation['visitor_id'] ?? '';
		$visitor_name = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_name' ) ?? '';
		$current_page = $this->repo->get_meta( $conversation_id, '_cnvrse_current_page' ) ?? '';

		$message_text = $message_data['message'];
		$message_id   = $message_data['id'];

		// Get location data (city, region/state, country).
		// Fix: Ensure null values are converted to empty strings.
		$visitor_city    = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_city' ) ?? '';
		$visitor_region  = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_region' ) ?? '';
		$visitor_country = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_country' ) ?? '';

		// Build full location string (City, State, Country).
		$location_parts = array_filter( array( $visitor_city, $visitor_region, $visitor_country ) );
		$location       = ! empty( $location_parts ) ? implode( ', ', $location_parts ) : '';

		// Determine "From" display: use name if available, otherwise use location, otherwise "Unknown".
		$from_display = $visitor_name;
		if ( empty( $from_display ) && ! empty( $location ) ) {
			$from_display = $location;
		} elseif ( empty( $from_display ) ) {
			$from_display = __( 'Unknown', 'cnvrse' );
		}

		// Format message header with page URL (remove https://).
		// Fix: Ensure page_display is never null.
		$page_display     = ! empty( $current_page ) ? $current_page : get_site_url();
		$page_display     = ( null !== $page_display && false !== $page_display ) ? (string) $page_display : '';
		$page_display     = str_replace( array( 'https://', 'http://' ), '', $page_display );
		$telegram_message = '<b>' . __( 'Message', 'cnvrse' ) . ' ' . esc_html( $page_display ) . "</b>\n\n";

		// Message at the top.
		$telegram_message .= '<b>' . esc_html( $message_text ) . "</b>\n\n";

		// Line 1: Location/Name with Message ID in parentheses.
		$telegram_message .= esc_html( $from_display ) . ' (#' . $message_id . ")\n";

		// Line 2: Visitor ID only (easy to copy for debugging).
		$telegram_message .= '<code>' . esc_html( $visitor_id ) . "</code>\n\n";

		// View in WordPress link.
		$telegram_message .= '<a href="' . esc_url( admin_url( 'admin.php?page=cnvrse&conversation=' . $conversation_id ) ) . '">' . __( 'View in WordPress', 'cnvrse' ) . '</a>';

		$result = $this->send_message( $telegram_message );

		// Track stats and store chat_id to visitor_id mapping for webhook replies.
		if ( ! is_wp_error( $result ) ) {
			$chat_id     = $this->get_chat_id();
			$telegram_id = $result['result']['message_id'] ?? 0;
			update_option( 'cnvrse_telegram_chat_' . $chat_id, $visitor_id );

			// Track successful send.
			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_telegram_send( true, (int) $telegram_id );
			}
		} else {
			// Track failed send.
			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_telegram_send( false );
			}
		}

		return $result;
	}

	/**
	 * Test Telegram connection
	 *
	 * @return array|WP_Error
	 */
	public function test_connection() {
		return $this->api_request( 'getMe', array(), 'GET' );
	}

	/**
	 * Set webhook
	 *
	 * @param string $webhook_url Webhook URL.
	 * @return array|WP_Error
	 */
	public function set_webhook( $webhook_url ) {
		return $this->api_request( 'setWebhook', array( 'url' => $webhook_url ), 'POST' );
	}

	/**
	 * Get webhook info
	 *
	 * @return array|WP_Error
	 */
	public function get_webhook_info() {
		return $this->api_request( 'getWebhookInfo', array(), 'GET' );
	}

	/**
	 * Validate bot token
	 *
	 * @param string $token Bot token to validate (optional, uses saved token if not provided).
	 * @return bool Whether the token is valid.
	 */
	public function validate_token( $token = '' ) {
		if ( empty( $token ) ) {
			$token = $this->get_bot_token();
		}

		if ( empty( $token ) ) {
			return false;
		}

		$url = self::API_BASE . $token . '/getMe';

		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $body['ok'] ) && $body['ok'];
	}

	/**
	 * Validate chat ID
	 *
	 * @param string $chat_id Chat ID to validate (optional, uses saved chat ID if not provided).
	 * @return bool Whether the chat ID is valid and accessible.
	 */
	public function validate_chat_id( $chat_id = '' ) {
		$bot_token = $this->get_bot_token();

		if ( empty( $bot_token ) ) {
			return false;
		}

		if ( empty( $chat_id ) ) {
			$chat_id = $this->get_chat_id();
		}

		if ( empty( $chat_id ) ) {
			return false;
		}

		// Test by sending a message.
		$test_message = '✅ ' . __( 'Chat verified! Cnvrse is connected.', 'cnvrse' );

		$url = self::API_BASE . $bot_token . '/sendMessage';

		$response = wp_remote_post(
			$url,
			array(
				'body'    => array(
					'chat_id'    => $chat_id,
					'text'       => $test_message,
					'parse_mode' => 'HTML',
				),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $body['ok'] ) && $body['ok'];
	}

	/**
	 * Get webhook status
	 *
	 * @return array Webhook status information.
	 */
	public function get_webhook_status() {
		$info = $this->get_webhook_info();

		if ( is_wp_error( $info ) ) {
			return array(
				'active'               => false,
				'configured'           => false,
				'url'                  => '',
				'pending_update_count' => 0,
			);
		}

		$webhook_data = isset( $info['result'] ) ? $info['result'] : array();
		$webhook_url  = isset( $webhook_data['url'] ) ? $webhook_data['url'] : '';

		return array(
			'active'               => ! empty( $webhook_url ),
			'configured'           => ! empty( $webhook_url ),
			'url'                  => $webhook_url,
			'pending_update_count' => isset( $webhook_data['pending_update_count'] ) ? (int) $webhook_data['pending_update_count'] : 0,
		);
	}

	/**
	 * Handle incoming Telegram webhook
	 *
	 * @param array $data Webhook payload from Telegram.
	 * @return bool Success.
	 */
	public function handle_webhook( $data ) {
		// Check if this is a message update.
		if ( ! isset( $data['message'] ) || ! isset( $data['message']['text'] ) ) {
			return false;
		}

		$message = $data['message'];
		$text    = sanitize_text_field( $message['text'] );
		$from_id = isset( $message['from']['id'] ) ? $message['from']['id'] : 0;
		$chat_id = isset( $message['chat']['id'] ) ? $message['chat']['id'] : 0;

		// Get the most recent visitor_id for this chat.
		// When we send a notification, we store: cnvrse_telegram_chat_{chat_id} = visitor_id.
		$visitor_id = get_option( 'cnvrse_telegram_chat_' . $chat_id, '' );

		if ( empty( $visitor_id ) ) {
			// No conversation context - this might be a command or first message.
			return false;
		}

		// Find the conversation for this visitor.
		$conversations = $this->repo->get_by_visitor_id( $visitor_id, 1 );

		if ( empty( $conversations ) ) {
			return false;
		}

		$conversation_id = $conversations[0]['conversation_id'];

		// Insert the message as admin reply.
		$db         = Cnvrse_Database::instance();
		$message_id = $db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $visitor_id,
				'message'         => $text,
				'sender'          => 'admin',
				'created_at'      => Cnvrse_Timezone_Helper::get_utc_timestamp(),
			)
		);

		// Update last activity (triggers dashboard refresh).
		$this->repo->update_last_activity( $conversation_id );

		// Track Telegram reply received.
		if ( class_exists( 'Cnvrse_Stats' ) ) {
			Cnvrse_Stats::track_telegram_reply();
		}

		return true;
	}
}
