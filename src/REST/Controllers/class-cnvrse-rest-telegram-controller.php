<?php
/**
 * Telegram REST Controller.
 *
 * Handles all Telegram-related REST endpoints:
 * - POST /telegram              - Telegram webhook handler
 * - POST /telegram/validate-token - Validate bot token
 * - POST /telegram/validate-chat  - Validate chat ID
 * - POST /telegram/detect-chat    - Auto-detect chat ID from getUpdates
 * - POST /telegram/connect        - Save Telegram connection settings
 * - POST /telegram/disconnect     - Clear Telegram connection settings
 *
 * @package Cnvrse
 * @since 1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for Telegram operations.
 *
 * @since 1.4.0
 */
class Cnvrse_REST_Telegram_Controller extends Cnvrse_REST_Base_Controller {

	/**
	 * Resource name.
	 *
	 * @var string
	 */
	protected $rest_base = 'telegram';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// POST /telegram - Telegram webhook handler.
		register_rest_route(
			$this->namespace,
			'/telegram',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'webhook' ),
				'permission_callback' => array( $this, 'public_permission' ),
			)
		);

		// POST /telegram/validate-token - Validate bot token.
		register_rest_route(
			$this->namespace,
			'/telegram/validate-token',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'validate_token' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'bot_token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /telegram/validate-chat - Validate chat ID.
		register_rest_route(
			$this->namespace,
			'/telegram/validate-chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'validate_chat' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'chat_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /telegram/detect-chat - Auto-detect chat ID from getUpdates.
		register_rest_route(
			$this->namespace,
			'/telegram/detect-chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'detect_chat' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /telegram/connect - Save Telegram connection settings.
		register_rest_route(
			$this->namespace,
			'/telegram/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'connect' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'token'        => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'chat_id'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'bot_name'     => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'bot_username' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /telegram/disconnect - Clear Telegram connection settings.
		register_rest_route(
			$this->namespace,
			'/telegram/disconnect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'disconnect' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			)
		);
	}

	/**
	 * Handle Telegram webhook.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function webhook( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Telegram_Validation_Service();
		$result  = $service->handle_webhook( $request->get_json_params() );

		return $this->success( array( 'success' => $result['success'] ), $result['status'] );
	}

	/**
	 * Validate Telegram bot token.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function validate_token( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Telegram_Validation_Service();
		$result  = $service->validate_bot_token( $this->get_string_param( $request, 'bot_token' ) );

		$response = array( 'success' => $result['success'] );
		if ( isset( $result['message'] ) ) {
			$response['message'] = $result['message'];
		}
		if ( isset( $result['bot_name'] ) ) {
			$response['bot_name']     = $result['bot_name'];
			$response['bot_username'] = $result['bot_username'];
		}

		return $this->success( $response, $result['status'] );
	}

	/**
	 * Validate Telegram chat ID.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function validate_chat( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Telegram_Validation_Service();
		$result  = $service->validate_chat_id( $this->get_string_param( $request, 'chat_id' ) );

		$response = array( 'success' => $result['success'] );
		if ( isset( $result['message'] ) ) {
			$response['message'] = $result['message'];
		}
		if ( isset( $result['webhook_active'] ) ) {
			$response['webhook_active'] = $result['webhook_active'];
		}

		return $this->success( $response, $result['status'] );
	}

	/**
	 * Auto-detect Chat ID via Telegram getUpdates API.
	 *
	 * Called repeatedly (polling) while waiting for user to tap START.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function detect_chat( WP_REST_Request $request ) {
		$token = $this->get_string_param( $request, 'token' );

		if ( empty( $token ) ) {
			return $this->error( 'missing_token', __( 'Token is required', 'cnvrse' ), 400 );
		}

		// Get recent messages to find chat ID.
		$url      = "https://api.telegram.org/bot{$token}/getUpdates?limit=10";
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) ) {
			return $this->error( 'connection_failed', __( 'Connection failed', 'cnvrse' ) . ': ' . $response->get_error_message(), 500 );
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		$body      = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $http_code ) {
			$error_msg = isset( $body['description'] ) ? $body['description'] : "HTTP {$http_code}";
			return $this->error( 'telegram_error', __( 'Telegram API error', 'cnvrse' ) . ': ' . $error_msg, $http_code );
		}

		if ( null === $body || empty( $body['ok'] ) ) {
			$error_desc = isset( $body['description'] ) ? $body['description'] : __( 'Unknown error', 'cnvrse' );
			return $this->error( 'invalid_response', $error_desc, 400 );
		}

		// Find most recent chat ID from messages.
		$chat_id = null;
		if ( ! empty( $body['result'] ) ) {
			foreach ( array_reverse( $body['result'] ) as $update ) {
				if ( isset( $update['message']['chat']['id'] ) ) {
					$chat_id = $update['message']['chat']['id'];
					break;
				}
			}
		}

		if ( ! $chat_id ) {
			return $this->error( 'no_chat_found', __( 'No messages found. Please send /start to your bot on Telegram, then click Connect again.', 'cnvrse' ), 404 );
		}

		// Send confirmation message.
		$message = __( 'Cnvrse connected successfully! You will receive visitor messages here.', 'cnvrse' );
		wp_remote_post(
			"https://api.telegram.org/bot{$token}/sendMessage",
			array(
				'timeout' => 15,
				'body'    => array(
					'chat_id' => $chat_id,
					'text'    => $message,
				),
			)
		);

		return $this->success( array( 'chat_id' => $chat_id ) );
	}

	/**
	 * Save Telegram connection settings.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function connect( WP_REST_Request $request ): WP_REST_Response {
		$token        = $this->get_string_param( $request, 'token' );
		$chat_id      = $this->get_string_param( $request, 'chat_id' );
		$bot_name     = $this->get_string_param( $request, 'bot_name' );
		$bot_username = $this->get_string_param( $request, 'bot_username' );

		if ( empty( $token ) || empty( $chat_id ) ) {
			return $this->error( 'missing_params', __( 'Token and Chat ID are required', 'cnvrse' ), 400 );
		}

		// Save all settings to grouped option.
		$telegram                   = get_option( 'cnvrse_telegram', array() );
		$telegram['bot_token']      = $token;
		$telegram['chat_id']        = $chat_id;
		$telegram['bot_validated']  = true;
		$telegram['bot_name']       = $bot_name;
		$telegram['bot_username']   = $bot_username;
		$telegram['chat_validated'] = true;
		update_option( 'cnvrse_telegram', $telegram, false );
		Cnvrse_Signls_Runtime::record_outcome( 'telegram', 'connect', true );

		return $this->success( array( 'connected' => true ) );
	}

	/**
	 * Disconnect Telegram (clear all settings).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function disconnect( WP_REST_Request $request ): WP_REST_Response {
		// Clear all Telegram settings from grouped option.
		delete_option( 'cnvrse_telegram' );
		Cnvrse_Signls_Runtime::record_outcome( 'telegram', 'disconnect', true );

		return $this->success( array( 'disconnected' => true ) );
	}
}
