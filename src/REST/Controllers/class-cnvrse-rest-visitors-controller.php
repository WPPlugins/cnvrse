<?php
/**
 * Visitors REST Controller.
 *
 * Handles all visitor-related REST endpoints:
 * - POST /page-view          - Track page navigation
 * - POST /visitor-timezone   - Save visitor timezone
 * - POST /typing             - Broadcast typing status
 * - GET  /typing             - Check typing status
 * - POST /upload-image       - Upload image for chat
 *
 * @package Cnvrse
 * @since 1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for visitor operations.
 *
 * @since 1.4.0
 */
class Cnvrse_REST_Visitors_Controller extends Cnvrse_REST_Base_Controller {

	/**
	 * Resource name.
	 *
	 * @var string
	 */
	protected $rest_base = 'visitors';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// POST /page-view - Track page navigation.
		register_rest_route(
			$this->namespace,
			'/page-view',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'track_page_view' ),
				'permission_callback' => array( $this, 'public_permission' ),
			)
		);

		// POST /visitor-timezone - Save visitor timezone.
		register_rest_route(
			$this->namespace,
			'/visitor-timezone',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_timezone' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'conversation_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'timezone_name'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'timezone_offset' => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'intval',
					),
				),
			)
		);

		// POST /typing - Broadcast typing status.
		register_rest_route(
			$this->namespace,
			'/typing',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_typing_status' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'conversation_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'sender'          => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'visitor', 'admin' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
					'is_typing'       => array(
						'required' => true,
						'type'     => 'boolean',
					),
				),
			)
		);

		// GET /typing - Check typing status.
		register_rest_route(
			$this->namespace,
			'/typing',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_typing_status' ),
				'permission_callback' => array( $this, 'public_permission' ),
				'args'                => array(
					'conversation_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'check_sender'    => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'visitor', 'admin' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /upload-image - Upload image for chat.
		register_rest_route(
			$this->namespace,
			'/upload-image',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload_image' ),
				'permission_callback' => array( $this, 'public_permission' ),
			)
		);
	}

	/**
	 * Track page view.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function track_page_view( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Page_View_Service();
		return $service->track( $request );
	}

	/**
	 * Save visitor timezone.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_timezone( WP_REST_Request $request ) {
		$conversation_id = $this->get_int_param( $request, 'conversation_id' );
		$timezone_name   = $this->get_string_param( $request, 'timezone_name' );
		$timezone_offset = (int) $request->get_param( 'timezone_offset' );

		// Validate conversation exists.
		$conversation = get_post( $conversation_id );
		if ( ! $conversation || 'cnvrsation' !== $conversation->post_type ) {
			return $this->error( 'invalid_conversation', 'Invalid conversation ID', 404 );
		}

		// Rate limiting (1 minute cooldown).
		$cache_key = 'cnvrse_tz_rate_limit_' . $conversation_id;
		if ( get_transient( $cache_key ) ) {
			return $this->error( 'rate_limit', 'Too many timezone updates. Please wait.', 429 );
		}

		// Save timezone using helper class.
		$success = Cnvrse_Timezone_Helper::save_visitor_timezone(
			$conversation_id,
			$timezone_name,
			$timezone_offset
		);

		if ( ! $success ) {
			return $this->error( 'save_failed', 'Failed to save timezone', 500 );
		}

		// Set rate limit transient (60 seconds).
		set_transient( $cache_key, true, 60 );

		return $this->success(
			array(
				'success' => true,
				'message' => 'Timezone saved',
			)
		);
	}

	/**
	 * Set typing status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function set_typing_status( WP_REST_Request $request ): WP_REST_Response {
		$conversation_id = $this->get_int_param( $request, 'conversation_id' );
		$sender          = $this->get_string_param( $request, 'sender' );
		$is_typing       = (bool) $request->get_param( 'is_typing' );

		if ( ! $conversation_id || ! in_array( $sender, array( 'visitor', 'admin' ), true ) ) {
			return $this->success(
				array(
					'success' => false,
					'message' => 'Invalid parameters',
				),
				400
			);
		}

		// Admin sender requires authentication.
		if ( 'admin' === $sender && ! current_user_can( 'manage_options' ) ) {
			return $this->success(
				array(
					'success' => false,
					'message' => 'Unauthorized',
				),
				403
			);
		}

		// Store typing status in transient (expires in 5 seconds).
		$transient_key = 'cnvrse_typing_' . $conversation_id . '_' . $sender;

		if ( $is_typing ) {
			set_transient( $transient_key, time(), 5 );
		} else {
			delete_transient( $transient_key );
		}

		return $this->success( array( 'success' => true ) );
	}

	/**
	 * Get typing status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_typing_status( WP_REST_Request $request ): WP_REST_Response {
		$conversation_id = $this->get_int_param( $request, 'conversation_id' );
		$check_sender    = $this->get_string_param( $request, 'check_sender' );

		if ( ! $conversation_id || ! in_array( $check_sender, array( 'visitor', 'admin' ), true ) ) {
			return $this->success(
				array(
					'success'   => false,
					'is_typing' => false,
				)
			);
		}

		// Check if the other party is typing.
		$transient_key = 'cnvrse_typing_' . $conversation_id . '_' . $check_sender;
		$typing_time   = get_transient( $transient_key );

		// Consider typing active if within last 5 seconds.
		$is_typing = $typing_time && ( time() - $typing_time ) < 5;

		return $this->success(
			array(
				'success'   => true,
				'is_typing' => $is_typing,
				'sender'    => $check_sender,
			)
		);
	}

	/**
	 * Upload image for chat.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_image( WP_REST_Request $request ) {
		$service = new Cnvrse_Image_Upload_Service();
		$result  = $service->upload( $request );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}
}
