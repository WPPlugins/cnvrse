<?php
/**
 * Discord Validation Service.
 *
 * @package Cnvrse
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cnvrse_Discord_Validation_Service class
 */
class Cnvrse_Discord_Validation_Service {

	/**
	 * Validate Discord bot token.
	 *
	 * @param string $token Bot token.
	 * @return array Response data.
	 */
	public function validate_bot_token( $token ) {
		if ( empty( $token ) ) {
			return array(
				'success' => false,
				'message' => __( 'Bot token is required', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$url      = Cnvrse_Discord::API_BASE . '/users/@me';
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bot ' . $token ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not connect to Discord API', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['id'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid bot token', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$bot_name     = sanitize_text_field( $body['username'] ?? '' );
		$bot_username = $bot_name;
		$bot_id       = sanitize_text_field( $body['id'] ?? '' );

		$discriminator = $body['discriminator'] ?? '0';
		if ( '0' !== $discriminator ) {
			$bot_username = $bot_name . '#' . $discriminator;
		}

		// Save validation state.
		$discord                     = get_option( 'cnvrse_discord', array() );
		$discord['bot_token']        = sanitize_text_field( $token );
		$discord['bot_validated']    = true;
		$discord['bot_name']         = $bot_name;
		$discord['bot_username']     = $bot_username;
		$discord['bot_user_id']      = $bot_id;
		$discord['bot_validated_at'] = current_time( 'mysql' );
		update_option( 'cnvrse_discord', $discord, false );

		return array(
			'success'      => true,
			'bot_name'     => $bot_name,
			'bot_username' => $bot_username,
			'bot_id'       => $bot_id,
			'status'       => 200,
		);
	}

	/**
	 * Validate Discord channel.
	 *
	 * @param string $channel_id Channel ID.
	 * @return array Response data.
	 */
	public function validate_channel( $channel_id ) {
		if ( empty( $channel_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Channel ID is required', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$discord = Cnvrse_Discord::instance();
		$channel = $discord->validate_channel( $channel_id );

		if ( ! $channel ) {
			return array(
				'success' => false,
				'message' => __( 'Cannot access this channel. Make sure the bot has been added to the server and has Send Messages permission.', 'cnvrse' ),
				'status'  => 200,
			);
		}

		// Send test message and get its ID for last_message_id initialization.
		$test_msg_id = $discord->send_test_message( $channel_id );

		// Save channel info.
		$discord_opts                         = get_option( 'cnvrse_discord', array() );
		$discord_opts['channel_id']           = sanitize_text_field( $channel_id );
		$discord_opts['channel_validated']    = true;
		$discord_opts['channel_name']         = sanitize_text_field( $channel['name'] ?? '' );
		$discord_opts['channel_validated_at'] = current_time( 'mysql' );

		// Initialize last_message_id from test message to prevent first-poll history import.
		if ( $test_msg_id ) {
			$discord_opts['last_message_id'] = sanitize_text_field( $test_msg_id );
		}

		// Fetch guild name if available.
		$guild_id   = $channel['guild_id'] ?? '';
		$guild_name  = '';
		$guild_owner = '';
		if ( ! empty( $guild_id ) ) {
			$guild = $discord->api_request( '/guilds/' . $guild_id );
			if ( ! is_wp_error( $guild ) && ! empty( $guild['name'] ) ) {
				$guild_name = sanitize_text_field( $guild['name'] );
			}
			if ( ! is_wp_error( $guild ) && ! empty( $guild['owner_id'] ) ) {
				$guild_owner = sanitize_text_field( $guild['owner_id'] );
			}
		}
		$discord_opts['guild_name']     = $guild_name;
		$discord_opts['guild_id']       = sanitize_text_field( $guild_id );
		$discord_opts['guild_owner_id'] = $guild_owner;

		update_option( 'cnvrse_discord', $discord_opts, false );

		return array(
			'success'      => true,
			'channel_name' => $discord_opts['channel_name'],
			'guild_name'   => $guild_name,
			'status'       => 200,
		);
	}
}
