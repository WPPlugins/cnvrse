<?php
/**
 * Cnvrse Admin Bar Menu
 *
 * Adds Cnvrse menu to WordPress admin bar with notification counter.
 *
 * This file is part of Cnvrse Lite.
 *
 * @package Cnvrse_Lite
 * @since 2.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Admin_Bar_Menu
 *
 * Manages the admin bar menu item and notification badge.
 *
 * @since 2.7.0
 */
class Cnvrse_Admin_Bar_Menu {

	/**
	 * Menu identifier.
	 */
	const MENU_IDENTIFIER = 'cnvrse-menu';

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->register_hooks();
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		add_action( 'admin_bar_menu', array( $this, 'add_menu' ), 95 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Check if user can see the menu.
	 *
	 * @return bool
	 */
	private function can_show_menu(): bool {
		return current_user_can( 'manage_options' ) && is_admin_bar_showing();
	}

	/**
	 * Check if plugin update is available.
	 *
	 * @return bool
	 */
	private function has_plugin_update(): bool {
		$updates = get_site_transient( 'update_plugins' );
		if ( ! $updates || ! isset( $updates->response ) ) {
			return false;
		}
		return isset( $updates->response['cnvrse/cnvrse-lite.php'] );
	}

	/**
	 * Get the plugins update page URL.
	 *
	 * @return string
	 */
	private function get_update_url(): string {
		return admin_url( 'plugins.php?plugin_status=upgrade' );
	}

	/**
	 * Add menu to admin bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	public function add_menu( WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! $this->can_show_menu() ) {
			return;
		}

		$this->add_root_menu( $wp_admin_bar );
		$this->add_submenu_items( $wp_admin_bar );
	}

	/**
	 * Add root menu item.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	private function add_root_menu( WP_Admin_Bar $wp_admin_bar ): void {
		$notification_center = Cnvrse_Notification_Center::instance();
		$badge_count         = $notification_center->get_notification_count();

		if ( $this->has_plugin_update() ) {
			$badge_count++;
		}

		$icon_svg    = 'data:image/svg+xml;base64,' . $this->get_icon_base64();
		$icon_styles = 'width:26px;height:30px;float:left;background:url(\'' . $icon_svg . '\') center/20px no-repeat;';
		$title       = '<div id="cnvrse-ab-icon" class="ab-item cnvrse-logo svg" style="' . $icon_styles . '"><span class="screen-reader-text">' . __( 'Cnvrse', 'cnvrse' ) . '</span></div>';

		if ( $badge_count > 0 ) {
			$title .= $this->get_notification_counter( $badge_count );
		}

		$wp_admin_bar->add_menu(
			array(
				'id'    => self::MENU_IDENTIFIER,
				'title' => $title,
				'href'  => admin_url( 'admin.php?page=cnvrse' ),
			)
		);
	}

	/**
	 * Add submenu items.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	private function add_submenu_items( WP_Admin_Bar $wp_admin_bar ): void {
		if ( $this->has_plugin_update() ) {
			$updates     = get_site_transient( 'update_plugins' );
			$new_version = $updates->response['cnvrse/cnvrse-lite.php']->new_version ?? '';
			$tooltip     = $new_version
				// translators: %s: New plugin version number.
				? sprintf( __( 'New version available. Updating to %s is recommended.', 'cnvrse' ), $new_version )
				: __( 'New version available. Update recommended.', 'cnvrse' );

			$wp_admin_bar->add_menu(
				array(
					'parent' => self::MENU_IDENTIFIER,
					'id'     => 'cnvrse-update',
					'title'  => __( 'Update Available', 'cnvrse' ) . ' ' . $this->get_notification_counter( 1 ),
					'href'   => $this->get_update_url(),
					'meta'   => array(
						'title' => $tooltip,
					),
				)
			);
		}

		$notification_center = Cnvrse_Notification_Center::instance();
		$notification_count  = $notification_center->get_notification_count();

		if ( $notification_count > 0 ) {
			$notifications = $notification_center->get_sorted_notifications();
			$tooltip_lines = array();
			foreach ( $notifications as $notification ) {
				$tooltip_lines[] = '• ' . wp_strip_all_tags( $notification->get_message() );
			}
			$tooltip = implode( "\n", $tooltip_lines );

			$wp_admin_bar->add_menu(
				array(
					'parent' => self::MENU_IDENTIFIER,
					'id'     => 'cnvrse-notifications',
					'title'  => __( 'Notifications', 'cnvrse' ) . ' ' . $this->get_notification_counter( $notification_count ),
					'href'   => admin_url( 'admin.php?page=cnvrse-settings' ),
					'meta'   => array(
						'title' => $tooltip,
					),
				)
			);
		}
		$wp_admin_bar->add_menu(
			array(
				'parent' => self::MENU_IDENTIFIER,
				'id'     => 'cnvrse-dashboard',
				'title'  => __( 'Dashboard', 'cnvrse' ),
				'href'   => admin_url( 'admin.php?page=cnvrse' ),
			)
		);

		// Settings.
		$wp_admin_bar->add_menu(
			array(
				'parent' => self::MENU_IDENTIFIER,
				'id'     => 'cnvrse-settings',
				'title'  => __( 'Settings', 'cnvrse' ),
				'href'   => admin_url( 'admin.php?page=cnvrse-settings' ),
			)
		);

		// System Status.
		$wp_admin_bar->add_menu(
			array(
				'parent' => self::MENU_IDENTIFIER,
				'id'     => 'cnvrse-system-status',
				'title'  => __( 'System Status', 'cnvrse' ),
				'href'   => admin_url( 'admin.php?page=cnvrse-system-status' ),
			)
		);

		// Upgrade - full width button.
		$wp_admin_bar->add_menu(
			array(
				'parent' => self::MENU_IDENTIFIER,
				'id'     => 'cnvrse-upgrade',
				'title'  => __( 'Upgrade', 'cnvrse' ),
				'href'   => 'https://cnvrse.com/pricing?utm_source=plugin&utm_medium=adminbar&utm_campaign=upgrade',
				'meta'   => array(
					'target' => '_blank',
					'rel'    => 'noopener',
				),
			)
		);
	}

	/**
	 * Get notification counter badge HTML.
	 *
	 * @param int $count Notification count.
	 * @return string
	 */
	private function get_notification_counter( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}

		$screen_reader_text = sprintf(
			/* translators: %s: formatted number of notifications */
			_n( '%s notification', '%s notifications', $count, 'cnvrse' ),
			number_format_i18n( $count )
		);

		return sprintf(
			'<div class="wp-core-ui wp-ui-notification cnvrse-issue-counter"><span aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></div>',
			$count,
			esc_html( $screen_reader_text )
		);
	}

	/**
	 * Enqueue admin bar assets.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->can_show_menu() ) {
			return;
		}

		$css = '
			/* Cnvrse Logo Icon */
			#wpadminbar .cnvrse-logo.svg {
				background-image: url("data:image/svg+xml;base64,' . $this->get_icon_base64() . '");
				background-position: center;
				background-repeat: no-repeat;
				background-size: 20px;
				float: left;
				height: 30px;
				width: 26px;
				margin-top: 2px;
			}

			/* Notification Counter */
			#wpadminbar .cnvrse-issue-counter {
				background-color: #d63638;
				border-radius: 9px;
				color: #fff;
				display: inline;
				padding: 1px 7px 1px 6px !important;
			}

			/* Upgrade Button - full width */
			#wpadminbar .quicklinks #wp-admin-bar-cnvrse-menu #wp-admin-bar-cnvrse-menu-default li#wp-admin-bar-cnvrse-upgrade {
				display: flex;
			}
			#wpadminbar .quicklinks #wp-admin-bar-cnvrse-menu #wp-admin-bar-cnvrse-menu-default li#wp-admin-bar-cnvrse-upgrade .ab-item {
				align-items: center;
				border-color: transparent;
				border-radius: 6px;
				cursor: pointer;
				display: inline-flex;
				justify-content: center;
				margin: 8px 12px;
				background-color: #00be28;
				font-size: 13px;
				font-weight: 500;
				padding: 6px 10px;
				text-align: center;
				text-decoration: none;
				color: #fff !important;
			}
			#wpadminbar .quicklinks #wp-admin-bar-cnvrse-menu #wp-admin-bar-cnvrse-menu-default li#wp-admin-bar-cnvrse-upgrade .ab-item:hover {
				background-color: #00a522;
				color: #fff !important;
			}

			/* Mobile adjustments */
			@media screen and (max-width: 782px) {
				#wpadminbar .cnvrse-logo.svg {
					background-position: center 8px;
					background-size: 30px;
					height: 46px;
					width: 52px;
				}
				#wpadminbar .cnvrse-logo + .cnvrse-issue-counter {
					margin-left: -5px;
					margin-right: 10px;
				}
			}
		';

		wp_add_inline_style( 'admin-bar', $css );
	}

	/**
	 * Get base64 encoded SVG icon.
	 *
	 * @return string
	 */
	private function get_icon_base64(): string {
		// Same logo as admin-header.php - chat bubble with 3 dots.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="%2382878c"><path fill-rule="evenodd" clip-rule="evenodd" d="M3 4h18v12H9l-6 6V4zm5 7.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm4 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zm5.5-1.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0z"/></svg>';
		return base64_encode( $svg );
	}
}
