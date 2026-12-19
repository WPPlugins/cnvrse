<?php
/**
 * Conversations REST Controller.
 *
 * Handles all conversation-related REST endpoints:
 * - POST /send-message     - Send visitor message
 * - GET  /messages         - Get messages for conversation
 * - POST /session-end      - Mark session as ended
 * - POST /chat-started     - Mark chat as started
 *
 * @package Cnvrse
 * @since 1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for conversation operations.
 *
 * @since 1.4.0
 */
class Cnvrse_REST_Conversations_Controller extends Cnvrse_REST_Base_Controller {

	/**
	 * Resource name.
	 *
	 * @var string
	 */
	protected $rest_base = 'conversations';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// POST /send-message - Send visitor message.
		register_rest_route(
			$this->namespace,
			'/send-message',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_message' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => $this->get_send_message_args(),
			)
		);

		// GET /messages - Get messages for conversation.
		register_rest_route(
			$this->namespace,
			'/messages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_messages' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => $this->get_messages_args(),
			)
		);

		// POST /session-end - Mark session as ended.
		register_rest_route(
			$this->namespace,
			'/session-end',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'session_end' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'visitor_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /chat-started - Mark chat as started.
		register_rest_route(
			$this->namespace,
			'/chat-started',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat_started' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'visitor_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Send visitor message.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_message( WP_REST_Request $request ) {
		// Smart routing: Check if this is from a satellite site (Pro Hub feature).
		$site_key = $request->get_header( 'X-Cnvrse-Site-Key' );
		if ( $site_key && defined( 'CNVRSE_PRO_VERSION' ) && class_exists( 'CNVRSE_HUB_API' ) ) {
			$hub_api    = CNVRSE_HUB_API::instance();
			$validation = $hub_api->validate_site_key( $request );
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}
			return $hub_api->receive_message( $request );
		}

		$api = Cnvrse_Rest_Api_Manager::instance();

		$data = array(
			'visitor_id'    => $this->get_string_param( $request, 'visitor_id' ),
			'message'       => wp_kses_post( $request->get_param( 'message' ) ),
			'visitor_name'  => $this->get_string_param( $request, 'visitor_name' ),
			'visitor_email' => $this->get_email_param( $request, 'visitor_email' ),
			'current_page'  => $this->get_url_param( $request, 'current_page' ),
		);

		$result = $api->send_visitor_message( $data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}

	/**
	 * Get messages for conversation.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_messages( WP_REST_Request $request ) {
		$api             = Cnvrse_Rest_Api_Manager::instance();
		$conversation_id = $this->get_int_param( $request, 'conversation_id' );
		$visitor_id      = $this->get_string_param( $request, 'visitor_id' );
		$limit           = $this->get_int_param( $request, 'limit', 50 );

		// Smart routing: Check if this is from a satellite site (Pro Hub feature).
		$site_key = $request->get_header( 'X-Cnvrse-Site-Key' );
		if ( $site_key && defined( 'CNVRSE_PRO_VERSION' ) && class_exists( 'CNVRSE_HUB_API' ) ) {
			$hub_api    = CNVRSE_HUB_API::instance();
			$validation = $hub_api->validate_site_key( $request );
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}
			return $hub_api->get_messages( $request );
		}

		// If visitor_id is provided, find their conversation using repository.
		if ( empty( $conversation_id ) && ! empty( $visitor_id ) ) {
			$repo          = \Cnvrse_Conversation_Repository::instance();
			$conversations = $repo->get_by_visitor_id( $visitor_id, 1 );

			if ( ! empty( $conversations ) ) {
				$conversation_id = $conversations[0]['conversation_id'];
			}
		}

		// If still no conversation, return empty messages.
		if ( empty( $conversation_id ) ) {
			return $this->success(
				array(
					'success'  => true,
					'messages' => array(),
				)
			);
		}

		$result = $api->get_messages( $conversation_id, $limit );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}

	/**
	 * Mark session as ended.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function session_end( WP_REST_Request $request ): WP_REST_Response {
		$body       = $request->get_body();
		$data       = json_decode( $body, true );
		$visitor_id = isset( $data['visitor_id'] ) ? sanitize_text_field( $data['visitor_id'] ) : $this->get_string_param( $request, 'visitor_id' );

		$service = new Cnvrse_Session_Service();
		$result  = $service->end_session( $visitor_id );

		return $this->success(
			array(
				'success' => $result['success'],
				'message' => $result['message'],
			),
			$result['status']
		);
	}

	/**
	 * Mark chat as started.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function chat_started( WP_REST_Request $request ): WP_REST_Response {
		$visitor_id = $this->get_string_param( $request, 'visitor_id' );

		$service = new Cnvrse_Session_Service();
		$result  = $service->chat_started( $visitor_id );

		$response = array( 'success' => $result['success'] );
		if ( isset( $result['message'] ) ) {
			$response['message'] = $result['message'];
		}
		if ( isset( $result['conversation_id'] ) ) {
			$response['conversation_id'] = $result['conversation_id'];
			$response['status']          = $result['status'];
		}

		$http_status = isset( $result['http_status'] ) ? $result['http_status'] : ( isset( $result['status'] ) ? $result['status'] : 200 );
		return $this->success( $response, $http_status );
	}

	/**
	 * Get arguments for send_message endpoint.
	 *
	 * @return array
	 */
	private function get_send_message_args(): array {
		return array(
			'visitor_id'    => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'message'       => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
			),
			'visitor_name'  => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'visitor_email' => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
			'current_page'  => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			),
		);
	}

	/**
	 * Get arguments for get_messages endpoint.
	 *
	 * @return array
	 */
	private function get_messages_args(): array {
		return array(
			'conversation_id' => array(
				'required'          => false,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			),
			'visitor_id'      => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'limit'           => array(
				'required'          => false,
				'type'              => 'integer',
				'default'           => 50,
				'sanitize_callback' => 'absint',
			),
		);
	}
}
