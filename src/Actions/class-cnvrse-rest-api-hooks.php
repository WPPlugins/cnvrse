<?php
/**
 * REST API Hooks Class
 *
 * Registers REST API controllers following WordPress patterns.
 *
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cnvrse_Lite
 * @since 2.5.0
 * @see https://developer.wordpress.org/rest-api/extending-the-rest-api/controller-classes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_REST_API_Hooks
 *
 * Registers REST API controllers and CORS handler.
 */
final class Cnvrse_REST_API_Hooks {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_REST_API_Hooks|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_REST_API_Hooks
	 */
	public static function instance(): Cnvrse_REST_API_Hooks {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 */
	private function __construct() {
		// Register CORS handler.
		$cors_handler = new Cnvrse_Cors_Handler();
		$cors_handler->register();

		// Load controller classes.
		$this->load_controllers();

		// Register REST routes.
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Load REST API controller classes.
	 *
	 * @return void
	 */
	private function load_controllers(): void {
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-base-controller.php';
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-conversations-controller.php';
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-admin-controller.php';
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-visitors-controller.php';
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-telegram-controller.php';
		require_once CNVRSE_DIR . 'src/REST/Controllers/class-cnvrse-rest-discord-controller.php';
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Conversations controller (send-message, messages, session-end, chat-started).
		$conversations = new Cnvrse_REST_Conversations_Controller();
		$conversations->register_routes();

		// Admin controller (admin-reply, dashboard/live, dashboard/cards, conversation/{id}).
		$admin = new Cnvrse_REST_Admin_Controller();
		$admin->register_routes();

		// Visitors controller (page-view, visitor-timezone, typing, upload-image).
		$visitors = new Cnvrse_REST_Visitors_Controller();
		$visitors->register_routes();

		// Telegram controller (webhook, validate-token, validate-chat).
		$telegram = new Cnvrse_REST_Telegram_Controller();
		$telegram->register_routes();

		// Discord controller.
		$discord = new Cnvrse_REST_Discord_Controller();
		$discord->register_routes();
	}
}
