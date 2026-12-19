<?php
/**
 * Admin Hooks Class
 *
 * Handles all admin-related WordPress hooks.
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
 * Class Cnvrse_Admin_Hooks
 *
 * Registers and handles all admin hooks.
 */
final class Cnvrse_Admin_Hooks {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Admin_Hooks|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_Admin_Hooks
	 */
	public static function instance(): Cnvrse_Admin_Hooks {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 */
	private function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_form_submissions' ) );
		add_filter( 'admin_body_class', array( $this, 'add_admin_body_class' ) );
		add_filter( 'plugin_action_links_' . CNVRSE_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * Add Settings link to plugin action links.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified plugin action links.
	 */
	public function add_settings_link( array $links ): array {
		$settings_link = '<a href="' . admin_url( 'admin.php?page=cnvrse-settings' ) . '">' . __( 'Settings', 'cnvrse' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Add custom body class to Cnvrse admin pages.
	 *
	 * @param string $classes Existing body classes.
	 * @return string Modified body classes.
	 */
	public function add_admin_body_class( string $classes ): string {
		$screen = get_current_screen();

		if ( ! $screen ) {
			return $classes;
		}

		// Check if we're on a Cnvrse admin page.
		$cnvrse_pages = array(
			'toplevel_page_cnvrse',
			'cnvrse_page_cnvrse-settings',
			'cnvrse_page_cnvrse-hub',
			'cnvrse_page_cnvrse-system-status',
		);

		if ( in_array( $screen->id, $cnvrse_pages, true ) ) {
			$classes .= ' cnvrse-admin-page';
		}

		return $classes;
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ): void {
		// Enqueue on Cnvrse pages and conversation edit page.
		if ( strpos( $hook, 'cnvrse' ) === false && 'edit.php' !== $hook ) {
			return;
		}

		// Check if we're on the conversation post type edit page.
		$screen = get_current_screen();
		if ( 'edit.php' === $hook && ( ! $screen || 'cnvrsation' !== $screen->post_type ) ) {
			return;
		}

		// Get cache buster instance for admin assets.
		$buster = Cnvrse_Cache_Buster::instance();

		// Enqueue Dashboard + Settings assets (all admin pages).
		if ( strpos( $hook, 'cnvrse' ) !== false ) {
			$this->enqueue_dashboard_assets( $buster );

			// Enqueue media library for settings page (Agent Picture picker).
			if ( 'cnvrse_page_cnvrse-settings' === $hook ) {
				wp_enqueue_media();
			}
		}
	}

	/**
	 * Enqueue dashboard-specific assets.
	 *
	 * @param Cnvrse_Cache_Buster $buster Cache buster instance.
	 * @return void
	 */
	private function enqueue_dashboard_assets( Cnvrse_Cache_Buster $buster ): void {
		// Enqueue Dashboard CSS.
		wp_enqueue_style(
			'cnvrse-admin',
			CNVRSE_URL . 'assets/css/cnvrse-admin.css',
			array(),
			$buster->get_version( CNVRSE_DIR . 'assets/css/cnvrse-admin.css' )
		);

		// Enqueue Telegram Settings JS (only on settings page).
		if ( 'cnvrse_page_cnvrse-settings' === get_current_screen()->id ) {
			wp_enqueue_script(
				'cnvrse-admin-telegram',
				CNVRSE_URL . 'assets/js/cnvrse-admin-telegram.js',
				array(),
				$buster->get_version( CNVRSE_DIR . 'assets/js/cnvrse-admin-telegram.js' ),
				true
			);

			// Load options to determine connection state.
			$telegram     = get_option( 'cnvrse_telegram', array() );
			$is_connected = ! empty( $telegram['bot_validated'] ) && ! empty( $telegram['chat_validated'] ) && ! empty( $telegram['bot_token'] ) && ! empty( $telegram['chat_id'] );

			wp_localize_script(
				'cnvrse-admin-telegram',
				'cnvrseAdminParams',
				array(
					'isConnected' => $is_connected,
					'i18n'        => array(
						'enterToken'        => __( 'Please enter your Telegram Bot Token', 'cnvrse' ),
						'connecting'        => __( 'Connecting...', 'cnvrse' ),
						'validating'        => __( 'Validating your bot token...', 'cnvrse' ),
						'lookingForChatId'  => __( 'Looking for your Chat ID...', 'cnvrse' ),
						'connectionError'   => __( 'Connection error', 'cnvrse' ),
						'invalidToken'      => __( 'Invalid bot token', 'cnvrse' ),
						'scanToConnect'     => __( 'Scan with your phone to connect', 'cnvrse' ),
						'orOpenDevice'      => __( 'Or open on this device:', 'cnvrse' ),
						'openTelegram'      => __( 'Open in Telegram', 'cnvrse' ),
						'waitingForStart'   => __( 'Waiting for you to tap START in Telegram...', 'cnvrse' ),
						'timedOut'          => __( 'Timed out. Click "Open in Telegram" to try again.', 'cnvrse' ),
						'connectedSaving'   => __( 'Connected! Saving...', 'cnvrse' ),
						'confirmDisconnect' => __( 'Are you sure you want to disconnect from Telegram?', 'cnvrse' ),
						'connect'           => __( 'Connect', 'cnvrse' ),
						'getToken'          => __( 'Get your bot token from @BotFather on Telegram', 'cnvrse' ),
						'resetToDefault'    => __( 'Reset to Default', 'cnvrse' ),
						'choosePicture'     => __( 'Choose Agent Picture', 'cnvrse' ),
						'usePicture'        => __( 'Use This Picture', 'cnvrse' ),
						'agentPicture'      => __( 'Agent Picture', 'cnvrse' ),
						'changePicture'     => __( 'Change Picture', 'cnvrse' ),
						'removePicture'     => __( 'Remove Picture', 'cnvrse' ),
						'uploadPicture'     => __( 'Upload Picture', 'cnvrse' ),
						'noImage'           => __( 'No image', 'cnvrse' ),
						'failedInput'       => __( 'Failed to update setting', 'cnvrse' ),
					),
				)
			);

			// Enqueue Discord Settings JS.
			wp_enqueue_script(
				'cnvrse-admin-discord',
				CNVRSE_URL . 'assets/js/cnvrse-admin-discord.js',
				array(),
				$buster->get_version( CNVRSE_DIR . 'assets/js/cnvrse-admin-discord.js' ),
				true
			);

			wp_localize_script(
				'cnvrse-admin-discord',
				'cnvrseDiscordParams',
				array(
					'apiUrl' => rest_url( 'cnvrse/v1/' ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'i18n'   => array(
						'enterToken'        => __( 'Please enter your Discord bot token', 'cnvrse' ),
						'enterChannel'      => __( 'Please enter the Discord channel ID', 'cnvrse' ),
						'validating'        => __( 'Validating...', 'cnvrse' ),
						'validatingToken'   => __( 'Validating bot token...', 'cnvrse' ),
						'validatingChannel' => __( 'Validating channel access...', 'cnvrse' ),
						'invalidToken'      => __( 'Invalid bot token', 'cnvrse' ),
						'invalidChannel'    => __( 'Cannot access this channel', 'cnvrse' ),
						'saving'            => __( 'Saving connection...', 'cnvrse' ),
						'connectionError'   => __( 'Connection error', 'cnvrse' ),
						'connect'           => __( 'Connect', 'cnvrse' ),
						'confirmDisconnect' => __( 'Are you sure you want to disconnect Discord?', 'cnvrse' ),
					),
				)
			);
		}

		// Enqueue core utilities (utils + cookies merged).
		wp_enqueue_script(
			'cnvrse-core',
			CNVRSE_URL . 'assets/js/cnvrse-core.js',
			array(),
			$buster->get_version( CNVRSE_DIR . 'assets/js/cnvrse-core.js' ),
			true
		);

		// Enqueue consolidated admin JS (Dashboard + Pro + Settings).
		wp_enqueue_script(
			'cnvrse-admin',
			CNVRSE_URL . 'assets/js/cnvrse-admin.js',
			array( 'cnvrse-core' ),
			$buster->get_version( CNVRSE_DIR . 'assets/js/cnvrse-admin.js' ),
			true
		);

		// Localize Dashboard script.
		wp_localize_script(
			'cnvrse-admin',
			'cnvrseDashboardV2',
			array(
				'restUrl'  => rest_url(),
				'adminUrl' => admin_url(),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => $this->get_i18n_strings(),
			)
		);

		// Localize Settings script.
		wp_localize_script(
			'cnvrse-admin',
			'cnvrseSettings',
			array(
				'apiUrl' => rest_url( 'cnvrse/v1/' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Get translatable i18n strings.
	 *
	 * @return array<string, string>
	 */
	private function get_i18n_strings(): array {
		return array(
			'loading'         => __( 'Loading conversation...', 'cnvrse' ),
			'loadError'       => __( 'Failed to load conversation. Please try again.', 'cnvrse' ),
			'noMessages'      => __( 'No messages yet', 'cnvrse' ),
			'profileError'    => __( 'Unable to load visitor profile', 'cnvrse' ),
			'anonymous'       => __( 'Anonymous', 'cnvrse' ),
			'noEmail'         => __( 'No email provided', 'cnvrse' ),
			'unknownLocation' => __( 'Unknown', 'cnvrse' ),
			'name'            => __( 'Name', 'cnvrse' ),
			'email'           => __( 'Email', 'cnvrse' ),
			'location'        => __( 'Location', 'cnvrse' ),
			'emptyMessage'    => __( 'Please enter a message', 'cnvrse' ),
			'messageTooLong'  => __( 'Message is too long (max 5000 characters)', 'cnvrse' ),
			'noConversation'  => __( 'No conversation selected', 'cnvrse' ),
			'sending'         => __( 'Sending...', 'cnvrse' ),
			'send'            => __( 'Send Reply', 'cnvrse' ),
			'sendError'       => __( 'Failed to send reply', 'cnvrse' ),
		);
	}

	/**
	 * Handle admin form submissions.
	 *
	 * @return void
	 */
	public function handle_form_submissions(): void {
		// Handle settings save.
		if ( isset( $_POST['cnvrse_save_settings'] ) && check_admin_referer( 'cnvrse_settings', 'cnvrse_settings_nonce' ) ) {
			$this->save_settings();
		}
	}

	/**
	 * Save admin settings.
	 *
	 * @return void
	 */
	private function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Verify nonce again for defense in depth.
		if ( ! isset( $_POST['cnvrse_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cnvrse_settings_nonce'] ) ), 'cnvrse_settings' ) ) {
			return;
		}

		// Load existing grouped options.
		$widget   = get_option( 'cnvrse_widget', array() );
		$teaser   = get_option( 'cnvrse_teaser', array() );
		$telegram = get_option( 'cnvrse_telegram', array() );

		// Telegram settings (into grouped option).
		if ( isset( $_POST['cnvrse_telegram_bot_token'] ) ) {
			$telegram['bot_token'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_telegram_bot_token'] ) );
		}

		if ( isset( $_POST['cnvrse_telegram_chat_id'] ) ) {
			$telegram['chat_id'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_telegram_chat_id'] ) );
		}

		// Widget settings (into grouped option).
		$widget['enabled'] = isset( $_POST['cnvrse_enable_chat'] );

		if ( isset( $_POST['cnvrse_chat_title'] ) ) {
			$widget['title'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_chat_title'] ) );
		}

		if ( isset( $_POST['cnvrse_chat_subtitle'] ) ) {
			$widget['subtitle'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_chat_subtitle'] ) );
		}

		if ( isset( $_POST['cnvrse_welcome_message'] ) ) {
			$widget['welcome'] = sanitize_textarea_field( wp_unslash( $_POST['cnvrse_welcome_message'] ) );
		}

		if ( isset( $_POST['cnvrse_widget_color'] ) ) {
			$widget['widget_color'] = sanitize_hex_color( wp_unslash( $_POST['cnvrse_widget_color'] ) );
		}

		// Agent Picture ID (attachment ID).
		if ( isset( $_POST['cnvrse_agent_picture_id'] ) ) {
			$widget['agent_picture_id'] = absint( wp_unslash( $_POST['cnvrse_agent_picture_id'] ) );
		}

		// Teaser settings (into grouped option).
		if ( isset( $_POST['cnvrse_teaser_top'] ) ) {
			$teaser['suggestion_top'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_teaser_top'] ) );
		}

		if ( isset( $_POST['cnvrse_teaser_bottom'] ) ) {
			$teaser['suggestion_bottom'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_teaser_bottom'] ) );
		}

		if ( isset( $_POST['cnvrse_teaser_greeting'] ) ) {
			$teaser['greeting'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_teaser_greeting'] ) );
		}

		if ( isset( $_POST['cnvrse_teaser_message'] ) ) {
			$teaser['message'] = sanitize_text_field( wp_unslash( $_POST['cnvrse_teaser_message'] ) );
		}

		// Save grouped options.
		update_option( 'cnvrse_widget', $widget, false );
		update_option( 'cnvrse_teaser', $teaser, false );
		update_option( 'cnvrse_telegram', $telegram, false );
		Cnvrse_Signls_Runtime::save_consent( isset( $_POST['cnvrse_signals_enabled'] ) );

		// Set transient for success message.
		set_transient( 'cnvrse_settings_saved', true, 30 );

		// Redirect back to settings page.
		$redirect_url = wp_get_referer();
		if ( ! $redirect_url ) {
			$redirect_url = admin_url( 'admin.php?page=cnvrse-settings' );
		}
		wp_safe_redirect( $redirect_url );
		exit;
	}
}
