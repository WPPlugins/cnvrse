<?php
/**
 * Admin Menu Class
 *
 * Registers admin menu pages for Cnvrse.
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
 * Class Cnvrse_Admin_Menu
 *
 * Registers admin menu and submenu pages.
 */
final class Cnvrse_Admin_Menu {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Admin_Menu|null
	 */
	private static $instance = null;

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private $settings_hook = '';

	/**
	 * System status page hook suffix.
	 *
	 * @var string
	 */
	private $system_status_hook = '';

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_Admin_Menu
	 */
	public static function instance(): Cnvrse_Admin_Menu {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu_pages' ) );
		// System Status at priority 90 (before Settings).
		add_action( 'admin_menu', array( $this, 'register_system_status_page' ), 90 );
		// Settings at priority 100 (always last).
		add_action( 'admin_menu', array( $this, 'register_settings_page' ), 100 );
		add_action( 'load-toplevel_page_cnvrse', array( $this, 'add_dashboard_help_tabs' ) );
		add_action( 'load-cnvrse_page_cnvrse-settings', array( $this, 'add_settings_help_tabs' ) );
	}

	/**
	 * Register admin menu pages.
	 *
	 * @return void
	 */
	public function register_menu_pages(): void {
		// Main dashboard page.
		add_menu_page(
			__( 'Cnvrse Chat', 'cnvrse' ),
			__( 'Cnvrse', 'cnvrse' ),
			'manage_options',
			'cnvrse',
			'cnvrse_render_admin_dashboard',
			'dashicons-format-chat',
			30
		);

		// Dashboard submenu (same as main).
		add_submenu_page(
			'cnvrse',
			__( 'Dashboard', 'cnvrse' ),
			__( 'Dashboard', 'cnvrse' ),
			'manage_options',
			'cnvrse',
			'cnvrse_render_admin_dashboard'
		);
	}

	/**
	 * Register Settings page (at priority 100 to appear last).
	 *
	 * @return void
	 */
	public function register_settings_page(): void {
		$this->settings_hook = add_submenu_page(
			'cnvrse',
			__( 'Settings', 'cnvrse' ),
			__( 'Settings', 'cnvrse' ),
			'manage_options',
			'cnvrse-settings',
			'cnvrse_render_admin_settings'
		);
	}

	/**
	 * Register System Status page (at priority 90, before Settings).
	 *
	 * @return void
	 */
	public function register_system_status_page(): void {
		$this->system_status_hook = add_submenu_page(
			'cnvrse',
			__( 'System Status', 'cnvrse' ),
			__( 'System Status', 'cnvrse' ),
			'manage_options',
			'cnvrse-system-status',
			'cnvrse_render_system_status'
		);
	}

	/**
	 * Add help tabs to Dashboard page.
	 *
	 * @return void
	 */
	public function add_dashboard_help_tabs(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'cnvrse-dashboard-overview',
				'title'   => __( 'Overview', 'cnvrse' ),
				'content' => '<p>' . __( 'Manage your live chat conversations from this dashboard.', 'cnvrse' ) . '</p>',
			)
		);

		$screen->add_help_tab(
			array(
				'id'      => 'cnvrse-dashboard-shortcuts',
				'title'   => __( 'Shortcuts', 'cnvrse' ),
				'content' => '<p>' . __( 'Click a conversation to view messages. Use the input field to reply.', 'cnvrse' ) . '</p>',
			)
		);

		$screen->set_help_sidebar(
			'<p><strong>' . __( 'For more information:', 'cnvrse' ) . '</strong></p>' .
			'<p><a href="https://cnvrse.com/docs" target="_blank">' . __( 'Documentation', 'cnvrse' ) . '</a></p>' .
			'<p><a href="https://cnvrse.com/support" target="_blank">' . __( 'Support', 'cnvrse' ) . '</a></p>'
		);
	}

	/**
	 * Add help tabs to Settings page.
	 *
	 * @return void
	 */
	public function add_settings_help_tabs(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'cnvrse-settings-overview',
				'title'   => __( 'Overview', 'cnvrse' ),
				'content' => '<p>' . __( 'Configure your Cnvrse live chat settings here.', 'cnvrse' ) . '</p>',
			)
		);

		$screen->add_help_tab(
			array(
				'id'      => 'cnvrse-settings-support',
				'title'   => __( 'Support', 'cnvrse' ),
				'content' => '<p>' . __( 'Need help? Visit our documentation or contact support.', 'cnvrse' ) . '</p>',
			)
		);

		$screen->set_help_sidebar(
			'<p><strong>' . __( 'For more information:', 'cnvrse' ) . '</strong></p>' .
			'<p><a href="https://cnvrse.com/docs" target="_blank">' . __( 'Documentation', 'cnvrse' ) . '</a></p>' .
			'<p><a href="https://cnvrse.com/support" target="_blank">' . __( 'Support', 'cnvrse' ) . '</a></p>'
		);
	}
}
