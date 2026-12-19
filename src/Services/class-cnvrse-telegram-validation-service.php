<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * TelegramValidationService Class
 *
 * Handles Telegram bot validation, chat ID validation, and webhook setup.
 * Extracted from rest-api-hooks.php.
 *
 * @since 1.3.0
 */
class Cnvrse_Telegram_Validation_Service {

	/**
	 * Handle incoming Telegram webhook
	 *
	 * @param array $params JSON params from webhook.
	 * @return array Response data.
	 */
	public function handle_webhook( $params ) {
		if ( ! class_exists( 'Cnvrse_Telegram' ) ) {
			return array(
				'success' => false,
				'error'   => 'Telegram not enabled',
				'status'  => 400,
			);
		}

		$telegram = Cnvrse_Telegram::instance();
		$telegram->handle_webhook( $params );

		return array(
			'success' => true,
			'status'  => 200,
		);
	}

	/**
	 * Validate Telegram bot token
	 *
	 * @param string $token Bot token to validate.
	 * @return array Response data.
	 */
	public function validate_bot_token( $token ) {
		if ( ! class_exists( 'Cnvrse_Telegram' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Telegram integration not available', 'cnvrse' ),
				'status'  => 200,
			);
		}

		if ( empty( $token ) ) {
			return array(
				'success' => false,
				'message' => __( 'Bot token is required', 'cnvrse' ),
				'status'  => 200,
			);
		}

		// Get bot info from Telegram.
		$url      = 'https://api.telegram.org/bot' . $token . '/getMe';
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not connect to Telegram API', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $body['ok'] ) || ! $body['ok'] ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid bot token', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$bot_data = isset( $body['result'] ) ? $body['result'] : array();

		// Save validation metadata to grouped option.
		$bot_name     = isset( $bot_data['first_name'] ) ? sanitize_text_field( $bot_data['first_name'] ) : '';
		$bot_username = isset( $bot_data['username'] ) ? sanitize_text_field( $bot_data['username'] ) : '';

		$telegram                     = get_option( 'cnvrse_telegram', array() );
		$telegram['bot_token']        = sanitize_text_field( $token );
		$telegram['bot_validated']    = true;
		$telegram['bot_name']         = $bot_name;
		$telegram['bot_username']     = $bot_username;
		$telegram['bot_validated_at'] = current_time( 'mysql' );
		update_option( 'cnvrse_telegram', $telegram, false );

		return array(
			'success'      => true,
			'bot_name'     => $bot_name,
			'bot_username' => $bot_username,
			'status'       => 200,
		);
	}

	/**
	 * Validate Telegram chat ID
	 *
	 * @param string $chat_id Chat ID to validate.
	 * @return array Response data.
	 */
	public function validate_chat_id( $chat_id ) {
		if ( ! class_exists( 'Cnvrse_Telegram' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Telegram integration not available', 'cnvrse' ),
				'status'  => 200,
			);
		}

		if ( empty( $chat_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Chat ID is required', 'cnvrse' ),
				'status'  => 200,
			);
		}

		$telegram = Cnvrse_Telegram::instance();
		$valid    = $telegram->validate_chat_id( $chat_id );

		if ( ! $valid ) {
			return array(
				'success' => false,
				'message' => __( 'Cannot access this chat. Make sure the bot has been added to the chat.', 'cnvrse' ),
				'status'  => 200,
			);
		}

		// Save the validated chat ID to grouped option.
		$telegram_opts                      = get_option( 'cnvrse_telegram', array() );
		$telegram_opts['chat_id']           = sanitize_text_field( $chat_id );
		$telegram_opts['chat_validated']    = true;
		$telegram_opts['chat_validated_at'] = current_time( 'mysql' );
		update_option( 'cnvrse_telegram', $telegram_opts, false );

		// Automatically set webhook.
		$webhook_url = home_url( '/wp-json/cnvrse/v1/telegram' );
		$telegram->set_webhook( $webhook_url );

		// Get updated webhook status.
		$webhook_status = $telegram->get_webhook_status();

		return array(
			'success'        => true,
			'webhook_active' => isset( $webhook_status['active'] ) ? $webhook_status['active'] : false,
			'status'         => 200,
		);
	}
}
