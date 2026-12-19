<?php
/**
 * Admin REST Controller.
 *
 * Handles all admin-only REST endpoints:
 * - POST /admin-reply              - Send admin reply
 * - POST /dashboard/live           - Live dashboard polling
 * - POST /dashboard/cards          - Get updated cards
 * - GET  /conversation/{id}        - Get conversation details
 * - POST /conversations/{id}/status - Update conversation status
 * - POST /notifications/{id}/dismiss - Dismiss notification
 * - POST /signals/toggle           - Toggle telemetry signals
 *
 * @package Cnvrse
 * @since 1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for admin operations.
 *
 * @since 1.4.0
 */
class Cnvrse_REST_Admin_Controller extends Cnvrse_REST_Base_Controller {

	/**
	 * Resource name.
	 *
	 * @var string
	 */
	protected $rest_base = 'admin';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// POST /admin-reply - Send admin reply.
		register_rest_route(
			$this->namespace,
			'/admin-reply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'admin_reply' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'conversation_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'message'         => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'wp_kses_post',
					),
				),
			)
		);

		// POST /dashboard/live - Live dashboard polling.
		register_rest_route(
			$this->namespace,
			'/dashboard/live',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dashboard_live' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'last_check' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// POST /dashboard/cards - Get updated conversation cards.
		register_rest_route(
			$this->namespace,
			'/dashboard/cards',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dashboard_cards' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'last_check'    => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'status_filter' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'existing_ids'  => array(
						'required' => false,
						'type'     => 'array',
						'default'  => array(),
					),
				),
			)
		);

		// GET /conversation/{id} - Get conversation details.
		register_rest_route(
			$this->namespace,
			'/conversation/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_conversation' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'integer',
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// POST /conversations/{id}/status - Update conversation status.
		register_rest_route(
			$this->namespace,
			'/conversations/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_conversation_status' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'id'     => array(
						'required'          => true,
						'type'              => 'integer',
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
						'sanitize_callback' => 'absint',
					),
					'status' => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'open', 'pending', 'closed' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /notifications/{id}/dismiss - Dismiss notification.
		register_rest_route(
			$this->namespace,
			'/notifications/(?P<id>[a-zA-Z0-9_-]+)/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss_notification' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// POST /signals/toggle - Toggle telemetry signals.
		register_rest_route(
			$this->namespace,
			'/signals/toggle',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'toggle_signals' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'enabled' => array(
						'required' => true,
						'type'     => 'boolean',
					),
				),
			)
		);
	}

	/**
	 * Send admin reply.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function admin_reply( WP_REST_Request $request ) {
		$api = Cnvrse_Rest_Api_Manager::instance();

		$data = array(
			'conversation_id' => $this->get_int_param( $request, 'conversation_id' ),
			'message'         => wp_kses_post( $request->get_param( 'message' ) ),
		);

		$result = $api->send_admin_reply( $data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->success( $result );
	}

	/**
	 * Live dashboard polling.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function dashboard_live( WP_REST_Request $request ): WP_REST_Response {
		$service    = new Cnvrse_Dashboard_Polling_Service();
		$last_check = $this->get_int_param( $request, 'last_check' );
		$result     = $service->check_live_updates( $last_check );

		return $this->success( $result );
	}

	/**
	 * Get updated conversation cards.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function dashboard_cards( WP_REST_Request $request ): WP_REST_Response {
		$service       = new Cnvrse_Dashboard_Polling_Service();
		$last_check    = $this->get_int_param( $request, 'last_check' );
		$status_filter = $this->get_string_param( $request, 'status_filter', 'all' );
		$existing_ids  = $this->get_array_param( $request, 'existing_ids' );

		$result = $service->get_updated_cards( $last_check, $status_filter, $existing_ids );

		return $this->success( $result );
	}

	/**
	 * Get conversation details.
	 *
	 * @since 2.0.0 Uses Cnvrse_Conversation_Repository for data access.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_conversation( WP_REST_Request $request ) {
		$conversation_id = (int) $request['id'];

		// Verify conversation exists in repository.
		$repo      = Cnvrse_Conversation_Repository::instance();
		$conv_data = $repo->get_by_id( $conversation_id );

		if ( ! $conv_data ) {
			return $this->error(
				'invalid_conversation',
				__( 'Invalid conversation ID.', 'cnvrse' ),
				404
			);
		}

		// Get messages using existing Database class.
		$db       = Cnvrse_Database::instance();
		$messages = $db->get_messages_by_conversation( $conversation_id, 50 );

		// Mark conversation as read when admin views it.
		$db->mark_as_read( $conversation_id );

		// Sanitize message output.
		$sanitized_messages = array_map(
			function ( $msg ) {
				$created_utc = sanitize_text_field( $msg['created_at'] ) . 'Z';

				return array(
					'id'      => (int) $msg['id'],
					'message' => wp_kses_post( $msg['message'] ),
					'sender'  => sanitize_key( $msg['sender'] ),
					'created' => $created_utc,
				);
			},
			$messages
		);

		// Get conversation metadata from repository (core fields from conversation table).
		$visitor_id    = $conv_data['visitor_id'] ?? '';
		$first_seen    = $conv_data['first_seen'] ?? '';
		$last_activity = $conv_data['last_activity'] ?? '';
		$referrer      = $conv_data['referrer'] ?? '';
		$ip_address    = $conv_data['ip'] ?? '';
		$current_page  = $conv_data['source_url'] ?? '';
		$user_agent    = $conv_data['user_agent'] ?? '';

		// Get conversation metadata from repository meta table.
		$visitor_name      = $repo->get_meta( $conversation_id, 'visitor_name' ) ? $repo->get_meta( $conversation_id, 'visitor_name' ) : '';
		$visitor_email     = $repo->get_meta( $conversation_id, 'visitor_email' ) ? $repo->get_meta( $conversation_id, 'visitor_email' ) : '';
		$visitor_city      = $repo->get_meta( $conversation_id, 'visitor_city' ) ? $repo->get_meta( $conversation_id, 'visitor_city' ) : '';
		$browser           = $repo->get_meta( $conversation_id, 'browser' ) ? $repo->get_meta( $conversation_id, 'browser' ) : '';
		$os                = $repo->get_meta( $conversation_id, 'os' ) ? $repo->get_meta( $conversation_id, 'os' ) : '';
		$region            = $repo->get_meta( $conversation_id, 'visitor_region' ) ? $repo->get_meta( $conversation_id, 'visitor_region' ) : '';
		$phone             = $repo->get_meta( $conversation_id, 'visitor_phone' ) ? $repo->get_meta( $conversation_id, 'visitor_phone' ) : '';
		$page_journey      = $repo->get_meta( $conversation_id, 'page_journey' ) ? $repo->get_meta( $conversation_id, 'page_journey' ) : array();
		$wp_user_id        = $repo->get_meta( $conversation_id, 'wp_user_id' ) ? $repo->get_meta( $conversation_id, 'wp_user_id' ) : '';
		$satellite_user_id = $repo->get_meta( $conversation_id, 'satellite_user_id' ) ? $repo->get_meta( $conversation_id, 'satellite_user_id' ) : '';

		// Additional technical info fields.
		$device_type       = $repo->get_meta( $conversation_id, 'device_type' ) ? $repo->get_meta( $conversation_id, 'device_type' ) : '';
		$is_bot            = $repo->get_meta( $conversation_id, 'is_bot' ) ? $repo->get_meta( $conversation_id, 'is_bot' ) : '';
		$accept_language   = $repo->get_meta( $conversation_id, 'accept_language' ) ? $repo->get_meta( $conversation_id, 'accept_language' ) : '';
		$js_enabled        = $repo->get_meta( $conversation_id, 'js_enabled' ) ? $repo->get_meta( $conversation_id, 'js_enabled' ) : '';
		$screen_resolution = $repo->get_meta( $conversation_id, 'screen_resolution' ) ? $repo->get_meta( $conversation_id, 'screen_resolution' ) : '';
		$connection_type   = $repo->get_meta( $conversation_id, 'connection_type' ) ? $repo->get_meta( $conversation_id, 'connection_type' ) : '';
		$scroll_depth      = $repo->get_meta( $conversation_id, 'scroll_depth' ) ? $repo->get_meta( $conversation_id, 'scroll_depth' ) : '';
		$landing_page      = $repo->get_meta( $conversation_id, 'landing_page' ) ? $repo->get_meta( $conversation_id, 'landing_page' ) : '';
		$utm_source        = $repo->get_meta( $conversation_id, 'utm_source' ) ? $repo->get_meta( $conversation_id, 'utm_source' ) : '';
		$utm_medium        = $repo->get_meta( $conversation_id, 'utm_medium' ) ? $repo->get_meta( $conversation_id, 'utm_medium' ) : '';
		$utm_campaign      = $repo->get_meta( $conversation_id, 'utm_campaign' ) ? $repo->get_meta( $conversation_id, 'utm_campaign' ) : '';

		// Hardware info fields.
		$cpu_cores        = $repo->get_meta( $conversation_id, 'cpu_cores' );
		$device_memory    = $repo->get_meta( $conversation_id, 'device_memory' );
		$touch_points     = $repo->get_meta( $conversation_id, 'touch_points' );
		$has_battery      = $repo->get_meta( $conversation_id, 'has_battery' ) ? $repo->get_meta( $conversation_id, 'has_battery' ) : '';
		$battery_level    = $repo->get_meta( $conversation_id, 'battery_level' );
		$battery_charging = $repo->get_meta( $conversation_id, 'battery_charging' ) ? $repo->get_meta( $conversation_id, 'battery_charging' ) : '';

		// UA Client Hints (accurate OS version).
		$ua_platform         = $repo->get_meta( $conversation_id, 'ua_platform' ) ? $repo->get_meta( $conversation_id, 'ua_platform' ) : '';
		$ua_platform_version = $repo->get_meta( $conversation_id, 'ua_platform_version' ) ? $repo->get_meta( $conversation_id, 'ua_platform_version' ) : '';
		$ua_architecture     = $repo->get_meta( $conversation_id, 'ua_architecture' ) ? $repo->get_meta( $conversation_id, 'ua_architecture' ) : '';

		// Pre-compute Gravatar URL (eliminates 105-line MD5 function in JS).
		$gravatar_url = '';
		if ( ! empty( $visitor_email ) ) {
			$email_hash   = md5( strtolower( trim( $visitor_email ) ) );
			$gravatar_url = 'https://www.gravatar.com/avatar' . '/' . $email_hash . '?d=404&s=80';
		}

		// Pre-compute placeholder index (1-10) based on visitor ID.
		$placeholder_index = 1;
		if ( ! empty( $visitor_id ) ) {
			// Extract numeric portion from visitor_id (e.g., "vis_1234567890_abc" -> 1234567890)
			$numeric = preg_replace( '/[^0-9]/', '', $visitor_id );
			if ( ! empty( $numeric ) ) {
				$placeholder_index = ( absint( substr( $numeric, 0, 10 ) ) % 10 ) + 1;
			}
		}

		$conversation = array(
			'visitor_id'          => sanitize_text_field( $visitor_id ?? '' ),
			'visitor_name'        => sanitize_text_field( $visitor_name ?? '' ),
			'visitor_email'       => sanitize_email( $visitor_email ?? '' ),
			'location'            => sanitize_text_field( $visitor_city ?? '' ),
			'first_seen'          => sanitize_text_field( $first_seen ?? '' ),
			'last_activity'       => ! empty( $last_activity ) ? (int) $last_activity : 0,
			'browser'             => sanitize_text_field( $browser ?? '' ),
			'os'                  => sanitize_text_field( $os ?? '' ),
			'referrer'            => esc_url_raw( $referrer ?? '' ),
			'ip_address'          => sanitize_text_field( $ip_address ?? '' ),
			'region'              => sanitize_text_field( $region ?? '' ),
			'phone'               => sanitize_text_field( $phone ?? '' ),
			'page_journey'        => is_array( $page_journey ) ? $page_journey : array(),
			'wp_user_id'          => ! empty( $wp_user_id ) ? (int) $wp_user_id : 0,
			'satellite_user_id'   => ! empty( $satellite_user_id ) ? (int) $satellite_user_id : 0,
			'current_page'        => esc_url_raw( $current_page ?? '' ),
			'gravatar_url'        => esc_url( $gravatar_url ),
			'placeholder_index'   => $placeholder_index,
			// NEW: Technical info fields.
			'device_type'         => sanitize_text_field( $device_type ?? '' ),
			'is_bot'              => sanitize_text_field( $is_bot ?? '' ),
			'accept_language'     => sanitize_text_field( $accept_language ?? '' ),
			'js_enabled'          => sanitize_text_field( $js_enabled ?? '' ),
			'screen_resolution'   => sanitize_text_field( $screen_resolution ?? '' ),
			'connection_type'     => sanitize_text_field( $connection_type ?? '' ),
			'scroll_depth'        => ! empty( $scroll_depth ) ? (int) $scroll_depth : 0,
			'landing_page'        => esc_url_raw( $landing_page ?? '' ),
			'utm_source'          => sanitize_text_field( $utm_source ?? '' ),
			'utm_medium'          => sanitize_text_field( $utm_medium ?? '' ),
			'utm_campaign'        => sanitize_text_field( $utm_campaign ?? '' ),
			'user_agent'          => sanitize_text_field( $user_agent ?? '' ),
			// NEW: Hardware info fields.
			'cpu_cores'           => ! empty( $cpu_cores ) ? (int) $cpu_cores : 0,
			'device_memory'       => ! empty( $device_memory ) ? (float) $device_memory : 0,
			'touch_points'        => isset( $touch_points ) && '' !== $touch_points ? (int) $touch_points : null,
			'has_battery'         => sanitize_text_field( $has_battery ?? '' ),
			'battery_level'       => ! empty( $battery_level ) ? (int) $battery_level : 0,
			'battery_charging'    => sanitize_text_field( $battery_charging ?? '' ),
			// UA Client Hints (accurate OS version).
			'ua_platform'         => sanitize_text_field( $ua_platform ?? '' ),
			'ua_platform_version' => sanitize_text_field( $ua_platform_version ?? '' ),
			'ua_architecture'     => sanitize_text_field( $ua_architecture ?? '' ),
		);

		/**
		 * Filter conversation data before returning to API.
		 *
		 * @param array $conversation    Conversation data array.
		 * @param int   $conversation_id Conversation post ID.
		 */
		$conversation = apply_filters( 'cnvrse_rest_conversation_data', $conversation, $conversation_id );

		return $this->success(
			array(
				'success'      => true,
				'messages'     => $sanitized_messages,
				'conversation' => $conversation,
			)
		);
	}

	/**
	 * Update conversation status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function update_conversation_status( WP_REST_Request $request ): WP_REST_Response {
		$conversation_id = (int) $request['id'];
		$new_status      = $this->get_string_param( $request, 'status' );

		if ( ! $conversation_id || ! in_array( $new_status, array( 'open', 'pending', 'closed' ), true ) ) {
			return $this->success(
				array(
					'success' => false,
					'message' => __( 'Invalid parameters', 'cnvrse' ),
				),
				400
			);
		}

		// Delegate to Core.
		$manager = Cnvrse_Conversation_Manager::instance();
		$success = $manager->update_status( $conversation_id, $new_status );

		if ( ! $success ) {
			return $this->success(
				array(
					'success' => false,
					'message' => __( 'Failed to update status', 'cnvrse' ),
				),
				500
			);
		}

		// If closing, save closed time.
		if ( 'closed' === $new_status ) {
			$repo = Cnvrse_Conversation_Repository::instance();
			$repo->update_meta( $conversation_id, '_cnvrse_closed_at', Cnvrse_Timezone_Helper::get_utc_timestamp() );
		}

		return $this->success(
			array(
				'success' => true,
				'message' => __( 'Status updated', 'cnvrse' ),
			)
		);
	}

	/**
	 * Dismiss notification.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function dismiss_notification( WP_REST_Request $request ): WP_REST_Response {
		$notification_id = (string) $request['id'];

		$center       = Cnvrse_Notification_Center::instance();
		$notification = $center->get_notification_by_id( $notification_id );

		if ( ! $notification ) {
			// Still dismiss by key even if not in current list.
			$user_id = get_current_user_id();
			update_user_option( $user_id, 'cnvrse_dismissed_' . $notification_id, time() );

			return $this->success(
				array(
					'success'   => true,
					'dismissed' => true,
				)
			);
		}

		if ( $center->dismiss_notification( $notification ) ) {
			return $this->success(
				array(
					'success'   => true,
					'dismissed' => true,
				)
			);
		}

		return $this->success(
			array(
				'success' => false,
				'message' => __( 'Could not dismiss notification', 'cnvrse' ),
			),
			500
		);
	}

	/**
	 * Toggle telemetry signals.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function toggle_signals( WP_REST_Request $request ): WP_REST_Response {
		$enabled = (bool) $request->get_param( 'enabled' );

		if ( ! $enabled && Cnvrse_Signals_Storage::is_enabled() ) {
			Cnvrse_Signals_Tracker::on_opt_out();
		}

		if ( $enabled && ! Cnvrse_Signals_Storage::is_enabled() ) {
			Cnvrse_Signals_Tracker::on_re_enable();
		}

		Cnvrse_Signals_Storage::set( 'enabled', $enabled );

		return $this->success(
			array(
				'success' => true,
				'enabled' => $enabled,
				'message' => $enabled ? __( 'Signals enabled', 'cnvrse' ) : __( 'Signals disabled', 'cnvrse' ),
			)
		);
	}
}
