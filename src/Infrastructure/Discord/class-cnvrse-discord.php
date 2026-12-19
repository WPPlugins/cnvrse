<?php
/**
 * Discord integration for Cnvrse.
 *
 * @package Cnvrse
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cnvrse_Discord class
 */
class Cnvrse_Discord {

	/**
	 * @var Cnvrse_Discord|null
	 */
	private static $instance = null;

	/**
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	const API_BASE    = 'https://discord.com/api/v10';
	const EMBED_COLOR = 3447003;

	/**
	 * @return Cnvrse_Discord
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->repo = Cnvrse_Conversation_Repository::instance();
		do_action( 'cnvrse_discord_init' );
	}

	/**
	 * @return string
	 */
	private function get_bot_token() {
		$discord = get_option( 'cnvrse_discord', array() );
		return $discord['bot_token'] ?? '';
	}

	/**
	 * @return string
	 */
	private function get_channel_id() {
		$discord = get_option( 'cnvrse_discord', array() );
		return $discord['channel_id'] ?? '';
	}

	/**
	 * Make Discord API request.
	 *
	 * Public because the validation service calls it for guild lookup.
	 *
	 * @param string $endpoint API endpoint (e.g., '/channels/123/messages').
	 * @param array  $body     Request body (for POST/PATCH).
	 * @param string $method   HTTP method.
	 * @return array|WP_Error Parsed response or error.
	 */
	public function api_request( $endpoint, $body = array(), $method = 'GET' ) {
		$bot_token = $this->get_bot_token();

		if ( empty( $bot_token ) ) {
			return new WP_Error( 'missing_token', __( 'Discord bot token not configured', 'cnvrse' ) );
		}

		$url  = self::API_BASE . $endpoint;
		$args = array(
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bot ' . $bot_token,
				'Content-Type'  => 'application/json',
			),
		);

		if ( 'POST' === $method || 'PATCH' === $method ) {
			$args['body']   = wp_json_encode( $body );
			$args['method'] = $method;
			$response       = wp_remote_post( $url, $args );
		} else {
			$response = wp_remote_get( $url, $args );
		}

		return $this->parse_response( $response );
	}

	/**
	 * @param array|WP_Error $response HTTP response.
	 * @return array|WP_Error
	 */
	private function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$error_message = isset( $body['message'] ) ? $body['message'] : "HTTP {$code}";
			return new WP_Error( 'discord_api_error', $error_message, array( 'status' => $code ) );
		}

		return $body;
	}

	/**
	 * Send visitor message notification to Discord channel.
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $message_data    Message data with 'id' and 'message' keys.
	 * @return array|WP_Error
	 */
	public function send_visitor_message( $conversation_id, $message_data ) {
		$channel_id = $this->get_channel_id();

		if ( empty( $channel_id ) ) {
			return new WP_Error( 'missing_channel', __( 'Discord channel not configured', 'cnvrse' ) );
		}

		$manager      = Cnvrse_Conversation_Manager::instance();
		$conversation = $manager->get_conversation( $conversation_id );

		if ( ! $conversation ) {
			return new WP_Error( 'not_found', __( 'Conversation not found', 'cnvrse' ) );
		}

		$visitor_id   = $conversation['visitor_id'] ?? '';
		$visitor_name = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_name' ) ?? '';
		$current_page = $this->repo->get_meta( $conversation_id, '_cnvrse_current_page' ) ?? '';
		$message_text = $message_data['message'];
		$message_id   = $message_data['id'];

		$visitor_city    = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_city' ) ?? '';
		$visitor_region  = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_region' ) ?? '';
		$visitor_country = $this->repo->get_meta( $conversation_id, '_cnvrse_visitor_country' ) ?? '';

		$location_parts = array_filter( array( $visitor_city, $visitor_region, $visitor_country ) );
		$location       = ! empty( $location_parts ) ? implode( ', ', $location_parts ) : '';

		$from_display = $visitor_name;
		if ( empty( $from_display ) && ! empty( $location ) ) {
			$from_display = $location;
		} elseif ( empty( $from_display ) ) {
			$from_display = __( 'Unknown', 'cnvrse' );
		}

		$page_display = ! empty( $current_page ) ? $current_page : get_site_url();
		$page_display = str_replace( array( 'https://', 'http://' ), '', (string) $page_display );
		$admin_url    = admin_url( 'admin.php?page=cnvrse&conversation=' . $conversation_id );

		$embed = array(
			'title'       => __( 'New Message', 'cnvrse' ) . ' — ' . $page_display,
			'description' => $message_text,
			'color'       => self::EMBED_COLOR,
			'url'         => $admin_url,
			'fields'      => array(
				array(
					'name'   => __( 'From', 'cnvrse' ),
					'value'  => $from_display . ' (#' . $message_id . ')',
					'inline' => true,
				),
				array(
					'name'   => __( 'Visitor', 'cnvrse' ),
					'value'  => '`' . $visitor_id . '`',
					'inline' => true,
				),
			),
			'timestamp'   => gmdate( 'c' ),
			'footer'      => array(
				'text' => __( 'Reply here — your message will appear in the chat widget', 'cnvrse' ),
			),
		);

		/**
		 * Filter the Discord target channel for sending a visitor message.
		 * Add-ons (e.g., Discord Threads) can override this to send to a thread instead.
		 *
		 * @param string $target_channel_id The channel ID to send to.
		 * @param int    $conversation_id   The Cnvrse conversation ID.
		 * @param array  $embed             The embed payload.
		 */
		$target_channel_id = apply_filters( 'cnvrse_discord_send_channel', $channel_id, $conversation_id, $embed );

		/**
		 * Filter the Discord message payload before sending.
		 * Default sends an embed. Add-ons can replace with plain text.
		 *
		 * @param array  $payload         Message payload (default: embeds array).
		 * @param array  $embed           The original embed data.
		 * @param int    $conversation_id Cnvrse conversation ID.
		 * @param string $target_channel_id The channel/thread being sent to.
		 */
		$payload = apply_filters(
			'cnvrse_discord_message_payload',
			array( 'embeds' => array( $embed ) ),
			$embed,
			$conversation_id,
			$target_channel_id
		);

		$result = $this->api_request(
			'/channels/' . $target_channel_id . '/messages',
			$payload,
			'POST'
		);

		if ( ! is_wp_error( $result ) ) {
			$discord_msg_id = $result['id'] ?? '';

			// Store mapping: Discord channel -> visitor_id (last-writer-wins, same as Telegram).
			update_option( 'cnvrse_discord_channel_' . $channel_id, $visitor_id );

			// Update last_message_id so polling skips our own embed.
			if ( ! empty( $discord_msg_id ) ) {
				$this->update_last_message_id( $discord_msg_id );
			}

			/**
			 * Fires after a visitor message is successfully sent to Discord.
			 * Add-ons can use this to create threads, store mappings, etc.
			 *
			 * @param array  $result          Discord API response.
			 * @param int    $conversation_id Cnvrse conversation ID.
			 * @param string $visitor_id      Visitor identifier.
			 * @param string $channel_id      The main channel ID.
			 */
			do_action( 'cnvrse_discord_message_sent', $result, $conversation_id, $visitor_id, $channel_id );

			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_discord_send( true );
			}
		} else {
			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_discord_send( false );
			}
		}

		return $result;
	}

	/**
	 * Fetch new messages from Discord channel (for polling).
	 *
	 * @return array Array of message objects, newest-first from Discord API.
	 */
	public function fetch_new_messages() {
		/**
		 * Filter to completely override Discord message fetching.
		 * Add-ons (e.g., Discord Threads) return their own messages array
		 * and set this to non-null to skip default channel polling.
		 *
		 * @param array|null $messages       Null to use default, or array of messages.
		 * @param Cnvrse_Discord $discord    The Discord instance.
		 */
		$override = apply_filters( 'cnvrse_discord_fetch_messages', null, $this );
		if ( null !== $override ) {
			return $override;
		}

		$channel_id = $this->get_channel_id();

		if ( empty( $channel_id ) ) {
			return array();
		}

		$discord         = get_option( 'cnvrse_discord', array() );
		$last_message_id = $discord['last_message_id'] ?? '';

		// If no last_message_id, skip — prevents importing channel history.
		if ( empty( $last_message_id ) ) {
			return array();
		}

		$endpoint = '/channels/' . $channel_id . '/messages?limit=50&after=' . $last_message_id;

		$result = $this->api_request( $endpoint );

		if ( is_wp_error( $result ) || ! is_array( $result ) ) {
			return array();
		}

		return $result;
	}

	/**
	 * Update the last processed message ID.
	 *
	 * @param string $message_id Discord message ID (snowflake).
	 * @return void
	 */
	public function update_last_message_id( $message_id ) {
		$discord                    = get_option( 'cnvrse_discord', array() );
		$discord['last_message_id'] = sanitize_text_field( $message_id );
		update_option( 'cnvrse_discord', $discord, false );
	}

	/**
	 * Test Discord bot connection.
	 *
	 * @return array|WP_Error
	 */
	public function test_connection() {
		return $this->api_request( '/users/@me' );
	}

	/**
	 * Validate bot token.
	 *
	 * @param string $token Bot token to validate.
	 * @return bool
	 */
	public function validate_token( $token = '' ) {
		if ( empty( $token ) ) {
			$token = $this->get_bot_token();
		}

		if ( empty( $token ) ) {
			return false;
		}

		$url      = self::API_BASE . '/users/@me';
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bot ' . $token ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return 200 === wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Validate channel access.
	 *
	 * @param string $channel_id Channel ID to validate.
	 * @return array|false Channel info or false.
	 */
	public function validate_channel( $channel_id = '' ) {
		if ( empty( $channel_id ) ) {
			$channel_id = $this->get_channel_id();
		}

		if ( empty( $channel_id ) ) {
			return false;
		}

		$result = $this->api_request( '/channels/' . $channel_id );

		if ( is_wp_error( $result ) ) {
			return false;
		}

		// Must be a text channel (type 0) or announcement channel (type 5).
		$type = $result['type'] ?? -1;
		if ( ! in_array( $type, array( 0, 5 ), true ) ) {
			return false;
		}

		return $result;
	}

	/**
	 * Send a test message to the channel.
	 *
	 * Returns message ID for last_message_id initialization.
	 *
	 * @param string $channel_id Channel ID.
	 * @return string|false Discord message ID, or false on failure.
	 */
	public function send_test_message( $channel_id ) {
		$result = $this->api_request(
			'/channels/' . $channel_id . '/messages',
			array(
				'embeds' => array(
					array(
						'title'       => '✅ ' . __( 'Cnvrse Connected', 'cnvrse' ),
						'description' => __( 'This channel will receive visitor chat messages. Reply here and your messages will appear in the chat widget.', 'cnvrse' ),
						'color'       => 5763719,
					),
				),
			),
			'POST'
		);

		if ( is_wp_error( $result ) ) {
			return false;
		}

		return $result['id'] ?? false;
	}

	/**
	 * Check if Discord is connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$discord = get_option( 'cnvrse_discord', array() );
		return ! empty( $discord['bot_validated'] )
			&& ! empty( $discord['channel_validated'] )
			&& ! empty( $discord['bot_token'] )
			&& ! empty( $discord['channel_id'] );
	}

	/**
	 * Get the bot's own user ID (to filter our messages during polling).
	 *
	 * @return string Bot user ID or empty string.
	 */
	public function get_bot_user_id() {
		$discord = get_option( 'cnvrse_discord', array() );
		return $discord['bot_user_id'] ?? '';
	}
}
