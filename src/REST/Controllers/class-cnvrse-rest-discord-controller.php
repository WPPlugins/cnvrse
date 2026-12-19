<?php
/**
 * Discord REST Controller.
 *
 * @package Cnvrse
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller for Discord operations.
 */
class Cnvrse_REST_Discord_Controller extends Cnvrse_REST_Base_Controller {

	protected $rest_base = 'discord';

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/discord/validate-token',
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

		register_rest_route(
			$this->namespace,
			'/discord/validate-channel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'validate_channel' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'channel_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/discord/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'connect' ),
				'permission_callback' => array( $this, 'admin_permission' ),
				'args'                => array(
					'token'        => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'channel_id'   => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'bot_name'     => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'bot_username' => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'bot_id'       => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'channel_name' => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'guild_name'   => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/discord/disconnect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'disconnect' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/discord/poll',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'manual_poll' ),
				'permission_callback' => array( $this, 'admin_permission' ),
			)
		);
	}

	public function validate_token( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Discord_Validation_Service();
		$result  = $service->validate_bot_token( $this->get_string_param( $request, 'bot_token' ) );

		$response = array( 'success' => $result['success'] );
		if ( isset( $result['message'] ) ) {
			$response['message'] = $result['message'];
		}
		if ( isset( $result['bot_name'] ) ) {
			$response['bot_name']     = $result['bot_name'];
			$response['bot_username'] = $result['bot_username'];
			$response['bot_id']       = $result['bot_id'];
		}

		return $this->success( $response, $result['status'] );
	}

	public function validate_channel( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Discord_Validation_Service();
		$result  = $service->validate_channel( $this->get_string_param( $request, 'channel_id' ) );

		$response = array( 'success' => $result['success'] );
		if ( isset( $result['message'] ) ) {
			$response['message'] = $result['message'];
		}
		if ( isset( $result['channel_name'] ) ) {
			$response['channel_name'] = $result['channel_name'];
			$response['guild_name']   = $result['guild_name'];
		}

		return $this->success( $response, $result['status'] );
	}

	public function connect( WP_REST_Request $request ): WP_REST_Response {
		$token      = $this->get_string_param( $request, 'token' );
		$channel_id = $this->get_string_param( $request, 'channel_id' );

		if ( empty( $token ) || empty( $channel_id ) ) {
			return $this->error( 'missing_params', __( 'Token and Channel ID are required', 'cnvrse' ), 400 );
		}

		$discord                      = get_option( 'cnvrse_discord', array() );
		$discord['bot_token']         = $token;
		$discord['channel_id']        = $channel_id;
		$discord['bot_validated']     = true;
		$discord['bot_name']          = $this->get_string_param( $request, 'bot_name' );
		$discord['bot_username']      = $this->get_string_param( $request, 'bot_username' );
		$discord['bot_user_id']       = $this->get_string_param( $request, 'bot_id' );
		$discord['channel_validated'] = true;
		$discord['channel_name']      = $this->get_string_param( $request, 'channel_name' );
		$discord['guild_name']        = $this->get_string_param( $request, 'guild_name' );
		$discord['connected_at']      = current_time( 'mysql' );
		update_option( 'cnvrse_discord', $discord, false );
		Cnvrse_Signls_Runtime::record_outcome( 'discord', 'connect', true );

		// Schedule Discord polling cron.
		if ( ! wp_next_scheduled( 'cnvrse_discord_poll' ) ) {
			wp_schedule_event( time(), 'cnvrse_thirty_seconds', 'cnvrse_discord_poll' );
		}

		return $this->success( array( 'connected' => true ) );
	}

	public function disconnect( WP_REST_Request $request ): WP_REST_Response {
		// Get channel_id before deleting options (needed for mapping cleanup).
		$discord    = get_option( 'cnvrse_discord', array() );
		$channel_id = $discord['channel_id'] ?? '';

		// Clear cron.
		wp_clear_scheduled_hook( 'cnvrse_discord_poll' );

		// Delete grouped option.
		delete_option( 'cnvrse_discord' );
		Cnvrse_Signls_Runtime::record_outcome( 'discord', 'disconnect', true );

		// Delete per-channel visitor mapping.
		if ( ! empty( $channel_id ) ) {
			delete_option( 'cnvrse_discord_channel_' . $channel_id );
		}

		return $this->success( array( 'disconnected' => true ) );
	}

	public function manual_poll( WP_REST_Request $request ): WP_REST_Response {
		$service = new Cnvrse_Discord_Poll_Service();
		$result  = $service->poll();

		return $this->success(
			array(
				'success'   => true,
				'processed' => $result['processed'],
			)
		);
	}
}
