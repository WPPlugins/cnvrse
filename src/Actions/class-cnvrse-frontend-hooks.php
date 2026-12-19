<?php
/**
 * Frontend Hooks Class
 *
 * Handles frontend asset enqueuing and widget display.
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
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Frontend_Hooks
 *
 * Registers frontend hooks for chat widget.
 */
final class Cnvrse_Frontend_Hooks {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Frontend_Hooks|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_Frontend_Hooks
	 */
	public static function instance(): Cnvrse_Frontend_Hooks {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 */
	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	/**
	 * Enqueue frontend assets.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {
		// Always-on: Scripts always load, JS decides whether to render widget.
		// based on widgetEnabled flag (checked on init and every heartbeat).

		// Enqueue chat widget CSS.
		wp_enqueue_style(
			'cnvrse-chat-widget',
			CNVRSE_URL . 'assets/css/cnvrse-widget.css',
			array(),
			CNVRSE_VERSION
		);

		// Enqueue core utilities.
		wp_enqueue_script(
			'cnvrse-core',
			CNVRSE_URL . 'assets/js/cnvrse-core.js',
			array(),
			CNVRSE_VERSION,
			true
		);

		// Enqueue visitor tracking (cookie management built-in).
		wp_enqueue_script(
			'cnvrse-visitor',
			CNVRSE_URL . 'assets/js/cnvrse-visitor.js',
			array( 'cnvrse-core' ),
			CNVRSE_VERSION,
			true
		);

		// Localize visitor tracking.
		wp_localize_script(
			'cnvrse-visitor',
			'cnvrseProTracking',
			apply_filters(
				'cnvrse_pro_tracking_data',
				array(
					'apiUrl' => rest_url( 'cnvrse/v1/' ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
				)
			)
		);

		// Enqueue widget (unified + adapter + init merged).
		wp_enqueue_script(
			'cnvrse-widget',
			CNVRSE_URL . 'assets/js/cnvrse-widget.js',
			array( 'cnvrse-core', 'cnvrse-visitor' ),
			CNVRSE_VERSION,
			true
		);

		wp_localize_script(
			'cnvrse-widget',
			'cnvrseChat',
			$this->get_widget_config()
		);
	}

	/**
	 * Check if widget is enabled.
	 *
	 * @return bool
	 */
	public function is_widget_enabled(): bool {
		$widget  = get_option( 'cnvrse_widget', array() );
		$enabled = $widget['enabled'] ?? true;
		return (bool) apply_filters( 'cnvrse_widget_enabled', $enabled );
	}

	/**
	 * Get widget configuration.
	 *
	 * @return array
	 */
	private function get_widget_config(): array {
		// Load from grouped options.
		$widget = get_option( 'cnvrse_widget', array() );
		$teaser = get_option( 'cnvrse_teaser', array() );

		$config = array(
			'restUrl'        => rest_url( 'cnvrse/v1' ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'widgetEnabled'  => $this->is_widget_enabled(),
			'title'          => $widget['title'] ?? __( 'Chat with us', 'cnvrse' ),
			'subtitle'       => $widget['subtitle'] ?? __( 'We typically reply within minutes', 'cnvrse' ),
			'welcomeMessage' => $widget['welcome'] ?? __( 'Hi! How can we help you today?', 'cnvrse' ),
			'primaryColor'   => $widget['widget_color'] ?? '#1a212b',
			'agentPicture'   => cnvrse_get_agent_picture_url(),
			'teaserTop'      => $teaser['suggestion_top'] ?? __( 'Chat with Sales', 'cnvrse' ),
			'teaserBottom'   => $teaser['suggestion_bottom'] ?? __( "I'm a Paying Customer & Need Help", 'cnvrse' ),
			'teaserGreeting' => $teaser['greeting'] ?? __( 'Hi there', 'cnvrse' ),
			'teaserMessage'  => $teaser['message'] ?? __( 'Let us know if you have any questions, we are here to help.', 'cnvrse' ),
			'features'       => array(
				'sse'          => false,
				'retry'        => false,
				'typing'       => false,
				'smartPolling' => false,
				'sessionInit'  => false,
				'optimisticUI' => false,
			),
		);

		// Add logged-in user data for automatic identification (local Hub mode).
		if ( is_user_logged_in() ) {
			$user                   = wp_get_current_user();
			$config['loggedInUser'] = array(
				'email'   => $user->user_email,
				'name'    => $user->display_name,
				'user_id' => $user->ID,
			);
		}

		return $config;
	}
}

/**
 * Check if widget is enabled (global function for backward compatibility).
 *
 * @return bool
 */
function cnvrse_is_widget_enabled() {
	return Cnvrse_Frontend_Hooks::instance()->is_widget_enabled();
}

/**
 * Get agent picture URL from attachment ID.
 *
 * Returns the thumbnail URL for the agent picture, or the default image if not set.
 * Uses cnvrse_agent_thumb size (96x96px) if available, falls back to thumbnail.
 *
 * @since 2.6.0
 *
 * @return string Agent picture URL.
 */
function cnvrse_get_agent_picture_url() {
	$widget        = get_option( 'cnvrse_widget', array() );
	$attachment_id = $widget['agent_picture_id'] ?? 0;

	if ( $attachment_id ) {
		// Try cnvrse_agent_thumb first (96x96px), fallback to thumbnail.
		$url = wp_get_attachment_image_url( $attachment_id, 'cnvrse_agent_thumb' );

		if ( ! $url ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		}

		if ( $url ) {
			return $url;
		}
	}

	// Default fallback.
	return CNVRSE_URL . 'assets/images/cnvrse-icon.jpg';
}
