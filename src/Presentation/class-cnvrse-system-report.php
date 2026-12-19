<?php
/**
 * Cnvrse System Report Class
 *
 * Handles the System Report display for troubleshooting.
 * Based on Gravity Forms' battle-tested system status implementation.
 *
 * @package Cnvrse_Lite
 * @since 2.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Class Cnvrse_System_Report
 *
 * Generates system status information for troubleshooting.
 *
 * @since 2.6.0
 */
class Cnvrse_System_Report {

	/**
	 * Safe array access helper - prevents errors when array key doesn't exist.
	 *
	 * Based on Gravity Forms' rgar() function which is battle-tested
	 * across millions of sites.
	 *
	 * @since 2.6.0
	 *
	 * @param array  $array   The array to search.
	 * @param string $prop    The property/key to get.
	 * @param mixed  $default Default value if not found.
	 *
	 * @return mixed The value or default.
	 */
	public static function cnvrse_rgar( $array, $prop, $default = null ) {
		if ( ! is_array( $array ) && ! ( is_object( $array ) && $array instanceof ArrayAccess ) ) {
			return $default;
		}

		if ( isset( $array[ $prop ] ) ) {
			$value = $array[ $prop ];
		} else {
			$value = $default;
		}

		return $value;
	}

	/**
	 * Check if array value is empty - safe version.
	 *
	 * @since 2.6.0
	 *
	 * @param string $prop  The property to check.
	 * @param array  $array The array to check in.
	 *
	 * @return bool True if empty.
	 */
	public static function cnvrse_rgempty( $prop, $array ) {
		$value = self::cnvrse_rgar( $array, $prop );
		return empty( $value );
	}

	/**
	 * Get complete system report.
	 *
	 * @since 2.6.0
	 *
	 * @return array System report sections.
	 */
	public static function get_system_report() {
		global $wpdb, $wp_version;

		// Prepare system report - following GF's structure exactly.
		$system_report = array(
			array(
				'title'        => esc_html__( 'Cnvrse Environment', 'cnvrse' ),
				'title_export' => 'Cnvrse Environment',
				'tables'       => array(
					array(
						'title'        => esc_html__( 'Cnvrse', 'cnvrse' ),
						'title_export' => 'Cnvrse',
						'items'        => self::get_cnvrse_info(),
					),
					array(
						'title'        => esc_html__( 'Telegram Integration', 'cnvrse' ),
						'title_export' => 'Telegram Integration',
						'items'        => self::get_telegram_info(),
					),
				),
			),
			array(
				'title'        => esc_html__( 'WordPress Environment', 'cnvrse' ),
				'title_export' => 'WordPress Environment',
				'tables'       => array(
					array(
						'title'        => esc_html__( 'WordPress', 'cnvrse' ),
						'title_export' => 'WordPress',
						'items'        => self::get_wordpress_info(),
					),
					array(
						'title'        => esc_html__( 'Active Theme', 'cnvrse' ),
						'title_export' => 'Active Theme',
						'items'        => self::get_active_theme_info(),
					),
					array(
						'title'        => esc_html__( 'Active Plugins', 'cnvrse' ),
						'title_export' => 'Active Plugins',
						'items'        => self::get_active_plugins_info(),
					),
				),
			),
			array(
				'title'        => esc_html__( 'Server Environment', 'cnvrse' ),
				'title_export' => 'Server Environment',
				'tables'       => array(
					array(
						'title'        => esc_html__( 'Web Server', 'cnvrse' ),
						'title_export' => 'Web Server',
						'items'        => self::get_webserver_info(),
					),
					array(
						'title'        => esc_html__( 'PHP', 'cnvrse' ),
						'title_export' => 'PHP',
						'items'        => self::get_php_info(),
					),
					array(
						'title'        => esc_html__( 'Database Server', 'cnvrse' ),
						'title_export' => 'Database Server',
						'items'        => self::get_database_server_info(),
					),
					array(
						'title'        => esc_html__( 'Date and Time', 'cnvrse' ),
						'title_export' => 'Date and Time',
						'items'        => self::get_datetime_info(),
					),
				),
			),
		);

		/**
		 * Modify sections displayed on the System Report.
		 *
		 * @since 2.6.0
		 *
		 * @param array $system_report An array of default sections.
		 */
		$system_report = apply_filters( 'cnvrse_system_report', $system_report );

		return $system_report;
	}

	/**
	 * Get Cnvrse plugin information.
	 *
	 * @since 2.6.0
	 *
	 * @return array Plugin info items.
	 */
	public static function get_cnvrse_info() {
		// Safe constants check - don't crash if not defined.
		$version     = defined( 'CNVRSE_VERSION' ) ? CNVRSE_VERSION : __( 'Unknown', 'cnvrse' );
		$plugin_path = defined( 'CNVRSE_PATH' ) ? CNVRSE_PATH : __( 'Unknown', 'cnvrse' );
		$plugin_url  = defined( 'CNVRSE_URL' ) ? CNVRSE_URL : __( 'Unknown', 'cnvrse' );

		// Load from grouped option.
		$widget = get_option( 'cnvrse_widget', array() );

		// Safe option retrieval - always provide defaults.
		$enable_chat     = $widget['enabled'] ?? true;
		$primary_color   = $widget['widget_color'] ?? '#1a212b';
		$chat_title      = $widget['title'] ?? '';
		$welcome_message = $widget['welcome'] ?? '';

		// Determine widget status.
		$widget_status = $enable_chat
			? __( 'Enabled', 'cnvrse' )
			: __( 'Disabled', 'cnvrse' );

		$cnvrse = array(
			array(
				'label'        => esc_html__( 'Version', 'cnvrse' ),
				'label_export' => 'Version',
				'value'        => esc_html( $version ),
			),
			array(
				'label'        => esc_html__( 'Plugin Path', 'cnvrse' ),
				'label_export' => 'Plugin Path',
				'value'        => esc_html( $plugin_path ),
			),
			array(
				'label'        => esc_html__( 'Plugin URL', 'cnvrse' ),
				'label_export' => 'Plugin URL',
				'value'        => esc_html( $plugin_url ),
			),
			array(
				'label'        => esc_html__( 'Chat Widget', 'cnvrse' ),
				'label_export' => 'Chat Widget',
				'value'        => $widget_status,
				'value_export' => $enable_chat ? 'Enabled' : 'Disabled',
				'is_valid'     => (bool) $enable_chat,
			),
			array(
				'label'        => esc_html__( 'Primary Color', 'cnvrse' ),
				'label_export' => 'Primary Color',
				'value'        => esc_html( $primary_color ),
			),
			array(
				'label'        => esc_html__( 'Chat Title', 'cnvrse' ),
				'label_export' => 'Chat Title',
				'value'        => ! empty( $chat_title ) ? esc_html( $chat_title ) : __( '(not set)', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'Welcome Message', 'cnvrse' ),
				'label_export' => 'Welcome Message',
				'value'        => ! empty( $welcome_message ) ? esc_html( wp_trim_words( $welcome_message, 10 ) ) : __( '(not set)', 'cnvrse' ),
			),
		);

		return $cnvrse;
	}

	/**
	 * Get Telegram integration information.
	 *
	 * @since 2.6.0
	 *
	 * @return array Telegram info items.
	 */
	public static function get_telegram_info() {
		// Load from grouped option.
		$telegram = get_option( 'cnvrse_telegram', array() );

		// Safe option retrieval.
		$bot_token   = $telegram['bot_token'] ?? '';
		$bot_name    = $telegram['bot_name'] ?? '';
		$chat_id     = $telegram['chat_id'] ?? '';
		$webhook_url = $telegram['webhook_url'] ?? '';

		// Mask sensitive data for display.
		$masked_token = '';
		if ( ! empty( $bot_token ) ) {
			$masked_token = substr( $bot_token, 0, 8 ) . '...' . substr( $bot_token, -4 );
		}

		// Determine if Telegram is configured.
		$is_configured = ! empty( $bot_token ) && ! empty( $chat_id );

		$telegram = array(
			array(
				'label'              => esc_html__( 'Configuration Status', 'cnvrse' ),
				'label_export'       => 'Configuration Status',
				'value'              => $is_configured ? __( 'Configured', 'cnvrse' ) : __( 'Not Configured', 'cnvrse' ),
				'value_export'       => $is_configured ? 'Configured' : 'Not Configured',
				'is_valid'           => $is_configured,
				'validation_message' => $is_configured ? '' : __( 'Bot Token and Chat ID are required for Telegram integration.', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'Bot Token', 'cnvrse' ),
				'label_export' => 'Bot Token',
				'value'        => ! empty( $masked_token ) ? esc_html( $masked_token ) : __( '(not set)', 'cnvrse' ),
				'value_export' => ! empty( $bot_token ) ? 'Set' : 'Not Set',
			),
			array(
				'label'        => esc_html__( 'Bot Name', 'cnvrse' ),
				'label_export' => 'Bot Name',
				'value'        => ! empty( $bot_name ) ? esc_html( $bot_name ) : __( '(not set)', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'Chat ID', 'cnvrse' ),
				'label_export' => 'Chat ID',
				'value'        => ! empty( $chat_id ) ? esc_html( $chat_id ) : __( '(not set)', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'Webhook URL', 'cnvrse' ),
				'label_export' => 'Webhook URL',
				'value'        => ! empty( $webhook_url ) ? esc_html( $webhook_url ) : __( '(not set)', 'cnvrse' ),
			),
		);

		return $telegram;
	}

	/**
	 * Get web server information.
	 *
	 * Based on GF's Web Server section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array Web server info items.
	 */
	public static function get_webserver_info() {
		return array(
			array(
				'label'        => esc_html__( 'Software', 'cnvrse' ),
				'label_export' => 'Software',
				'value'        => esc_html( $_SERVER['SERVER_SOFTWARE'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			),
			array(
				'label'        => esc_html__( 'Port', 'cnvrse' ),
				'label_export' => 'Port',
				'value'        => esc_html( $_SERVER['SERVER_PORT'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			),
			array(
				'label'        => esc_html__( 'Document Root', 'cnvrse' ),
				'label_export' => 'Document Root',
				'value'        => esc_html( $_SERVER['DOCUMENT_ROOT'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			),
		);
	}

	/**
	 * Get database server information.
	 *
	 * Based on GF's Database Server section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array Database server info items.
	 */
	public static function get_database_server_info() {
		global $wpdb;

		// Detect database type - based on GF's GFCommon::get_dbms_type() pattern.
		$db_type = 'MySQL';
		if ( method_exists( $wpdb, 'db_server_info' ) ) {
			$server_info = $wpdb->db_server_info();
			if ( stripos( $server_info, 'mariadb' ) !== false ) {
				$db_type = 'MariaDB';
			}
		}

		return array(
			array(
				'label'        => esc_html__( 'Database Management System', 'cnvrse' ),
				'label_export' => 'Database Management System',
				'value'        => esc_html( $db_type ),
			),
			array(
				'label'              => esc_html__( 'Version', 'cnvrse' ),
				'label_export'       => 'Version',
				'value'              => esc_html( $wpdb->db_version() ),
				'type'               => 'version_check',
				'version_compare'    => '>',
				'minimum_version'    => '5.0.0',
				'validation_message' => esc_html__( 'Cnvrse requires MySQL 5 or above.', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'Database Character Set', 'cnvrse' ),
				'label_export' => 'Database Character Set',
				'value'        => esc_html( $wpdb->get_var( 'SELECT @@character_set_database' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			),
			array(
				'label'        => esc_html__( 'Database Collation', 'cnvrse' ),
				'label_export' => 'Database Collation',
				'value'        => esc_html( $wpdb->get_var( 'SELECT @@collation_database' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			),
		);
	}

	/**
	 * Get timezone string.
	 *
	 * Based on GF's get_timezone() - battle-tested across millions of sites.
	 *
	 * @since 2.6.0
	 *
	 * @return string Timezone string.
	 */
	public static function get_timezone() {
		$tzstring = get_option( 'timezone_string' );

		// Remove old Etc mappings. Fallback to gmt_offset.
		if ( false !== strpos( $tzstring, 'Etc/GMT' ) ) {
			$tzstring = '';
		}

		if ( empty( $tzstring ) ) {
			$current_offset = get_option( 'gmt_offset' );
			if ( 0 == $current_offset ) {
				$tzstring = 'UTC+0';
			} elseif ( $current_offset < 0 ) {
				$tzstring = 'UTC' . $current_offset;
			} else {
				$tzstring = 'UTC+' . $current_offset;
			}
		}

		return $tzstring;
	}

	/**
	 * Format date for display.
	 *
	 * Based on GF's format_date() - uses WordPress date/time settings.
	 *
	 * @since 2.6.0
	 *
	 * @param string $gmt_datetime GMT datetime string.
	 * @param bool   $is_human     Whether to use human time diff.
	 * @param string $date_format  Date format (empty = WP default).
	 * @param bool   $include_time Whether to include time.
	 *
	 * @return string Formatted date.
	 */
	public static function format_date( $gmt_datetime, $is_human = true, $date_format = '', $include_time = true ) {
		if ( empty( $gmt_datetime ) ) {
			return '';
		}

		$gmt_time = mysql2date( 'G', $gmt_datetime );

		if ( $is_human ) {
			$time_diff = time() - $gmt_time;

			if ( $time_diff > 0 && $time_diff < DAY_IN_SECONDS ) {
				/* translators: %s: human-readable time difference */
				return sprintf( esc_html__( '%s ago', 'cnvrse' ), human_time_diff( $gmt_time ) );
			}
		}

		$local_time = self::get_local_timestamp( $gmt_time );

		if ( empty( $date_format ) ) {
			$date_format = trim( get_option( 'date_format' ) );
			$date_format = $date_format ? $date_format : 'Y-m-d';
		}

		if ( $include_time ) {
			$time_format = trim( get_option( 'time_format' ) );
			$time_format = $time_format ? $time_format : 'H:i';

			/* translators: 1: date, 2: time */
			return sprintf( esc_html__( '%1$s at %2$s', 'cnvrse' ), date_i18n( $date_format, $local_time, true ), date_i18n( $time_format, $local_time, true ) );
		}

		return date_i18n( $date_format, $local_time, true );
	}

	/**
	 * Get local timestamp from GMT timestamp.
	 *
	 * Based on GF's get_local_timestamp().
	 *
	 * @since 2.6.0
	 *
	 * @param int $gmt_time GMT timestamp.
	 *
	 * @return int Local timestamp.
	 */
	public static function get_local_timestamp( $gmt_time ) {
		return $gmt_time + ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	}

	/**
	 * Get date and time information.
	 *
	 * Based on GF's Date and Time section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array Date/time info items.
	 */
	public static function get_datetime_info() {
		global $wpdb;

		// Get UTC timestamps - exact GF pattern.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- System diagnostic query.
		$db_date  = $wpdb->get_var( 'SELECT utc_timestamp()' );
		$php_date = gmdate( 'Y-m-d H:i:s' );

		return array(
			array(
				'label'        => esc_html__( 'WordPress (Local) Timezone', 'cnvrse' ),
				'label_export' => 'WordPress (Local) Timezone',
				'value'        => self::get_timezone(),
			),
			array(
				'label'        => esc_html__( 'MySQL - Universal time (UTC)', 'cnvrse' ),
				'label_export' => 'MySQL (UTC)',
				'value'        => $db_date,
			),
			array(
				'label'        => esc_html__( 'MySQL - Local time', 'cnvrse' ),
				'label_export' => 'MySQL (Local)',
				'value'        => self::format_date( $db_date, false ),
			),
			array(
				'label'        => esc_html__( 'PHP - Universal time (UTC)', 'cnvrse' ),
				'label_export' => 'PHP (UTC)',
				'value'        => $php_date,
			),
			array(
				'label'        => esc_html__( 'PHP - Local time', 'cnvrse' ),
				'label_export' => 'PHP (Local)',
				'value'        => self::format_date( $php_date, false ),
			),
		);
	}

	/**
	 * Get active theme information.
	 *
	 * Based on GF's Active Theme section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array Active theme info items.
	 */
	public static function get_active_theme_info() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$items = array(
			array(
				'label'        => esc_html( $theme->get( 'Name' ) ),
				'label_export' => $theme->get( 'Name' ),
				'value'        => esc_html( $theme->get( 'Version' ) ),
			),
		);

		// Add parent theme if exists.
		if ( $parent ) {
			$items[] = array(
				'label'        => esc_html( $parent->get( 'Name' ) ) . ' (' . __( 'Parent', 'cnvrse' ) . ')',
				'label_export' => $parent->get( 'Name' ) . ' (Parent)',
				'value'        => esc_html( $parent->get( 'Version' ) ),
			);
		}

		return $items;
	}

	/**
	 * Get active plugins information.
	 *
	 * @since 2.6.0
	 *
	 * @return array Active plugins info items.
	 */
	public static function get_active_plugins_info() {
		$plugins = array();

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$active_plugins = get_option( 'active_plugins', array() );
		$all_plugins    = get_plugins();

		foreach ( $active_plugins as $plugin_path ) {
			if ( isset( $all_plugins[ $plugin_path ] ) ) {
				$plugin_data = $all_plugins[ $plugin_path ];
				$name        = isset( $plugin_data['Name'] ) ? $plugin_data['Name'] : $plugin_path;
				$version     = isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : __( 'Unknown', 'cnvrse' );

				$plugins[] = array(
					'label'        => esc_html( $name ),
					'label_export' => $name,
					'value'        => esc_html( $version ),
				);
			}
		}

		// If no plugins found.
		if ( empty( $plugins ) ) {
			$plugins[] = array(
				'label'        => esc_html__( 'Active Plugins', 'cnvrse' ),
				'label_export' => 'Active Plugins',
				'value'        => __( 'None', 'cnvrse' ),
			);
		}

		return $plugins;
	}

	/**
	 * Get WordPress information.
	 *
	 * Based on GF's WordPress section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array WordPress info items.
	 */
	public static function get_wordpress_info() {
		global $wp_version;

		// Safe constant checks - exact GF pattern.
		$wp_debug       = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$wp_debug_log   = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$script_debug   = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;
		$wp_cron        = ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
		$alternate_cron = defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON;

		// Background tasks check - GF pattern.
		$background_tasks = true;
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$background_tasks = false;
		}

		$wordpress = array(
			array(
				'label'        => esc_html__( 'Home URL', 'cnvrse' ),
				'label_export' => 'Home URL',
				'value'        => get_home_url(),
			),
			array(
				'label'        => esc_html__( 'Site URL', 'cnvrse' ),
				'label_export' => 'Site URL',
				'value'        => get_site_url(),
			),
			array(
				'label'        => esc_html__( 'REST API Base URL', 'cnvrse' ),
				'label_export' => 'REST API Base URL',
				'value'        => rest_url( 'cnvrse/v1/' ),
			),
			array(
				'label'              => esc_html__( 'WordPress Version', 'cnvrse' ),
				'label_export'       => 'WordPress Version',
				'value'              => esc_html( $wp_version ),
				'type'               => 'version_check',
				'version_compare'    => '>=',
				'minimum_version'    => '5.0',
				'validation_message' => esc_html__( 'Cnvrse requires WordPress 5.0 or higher.', 'cnvrse' ),
			),
			array(
				'label'        => esc_html__( 'WordPress Multisite', 'cnvrse' ),
				'label_export' => 'WordPress Multisite',
				'value'        => is_multisite() ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => is_multisite() ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'WordPress Memory Limit', 'cnvrse' ),
				'label_export' => 'WordPress Memory Limit',
				'value'        => WP_MEMORY_LIMIT,
			),
			array(
				'label'        => esc_html__( 'WordPress Debug Mode', 'cnvrse' ),
				'label_export' => 'WordPress Debug Mode',
				'value'        => $wp_debug ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $wp_debug ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'WordPress Debug Log', 'cnvrse' ),
				'label_export' => 'WordPress Debug Log',
				'value'        => $wp_debug_log ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $wp_debug_log ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'WordPress Script Debug Mode', 'cnvrse' ),
				'label_export' => 'WordPress Script Debug Mode',
				'value'        => $script_debug ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $script_debug ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'WordPress Cron', 'cnvrse' ),
				'label_export' => 'WordPress Cron',
				'value'        => $wp_cron ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $wp_cron ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'WordPress Alternate Cron', 'cnvrse' ),
				'label_export' => 'WordPress Alternate Cron',
				'value'        => $alternate_cron ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $alternate_cron ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'Background tasks', 'cnvrse' ),
				'label_export' => 'Background tasks',
				'value'        => $background_tasks ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => $background_tasks ? 'Yes' : 'No',
				'is_valid'     => $background_tasks,
			),
		);

		return $wordpress;
	}

	/**
	 * Get PHP information.
	 *
	 * Based on GF's PHP section - exact same pattern.
	 *
	 * @since 2.6.0
	 *
	 * @return array PHP info items.
	 */
	public static function get_php_info() {
		return array(
			array(
				'label'              => esc_html__( 'Version', 'cnvrse' ),
				'label_export'       => 'Version',
				'value'              => esc_html( phpversion() ),
				'type'               => 'version_check',
				'version_compare'    => '>=',
				'minimum_version'    => '7.4',
				/* translators: %s: PHP version number */
				'validation_message' => sprintf( esc_html__( 'Recommended: PHP %s or higher.', 'cnvrse' ), '7.4' ),
			),
			array(
				'label'        => esc_html__( 'Memory Limit', 'cnvrse' ) . ' (memory_limit)',
				'label_export' => 'Memory Limit',
				'value'        => esc_html( ini_get( 'memory_limit' ) ),
			),
			array(
				'label'        => esc_html__( 'Maximum Execution Time', 'cnvrse' ) . ' (max_execution_time)',
				'label_export' => 'Maximum Execution Time',
				'value'        => esc_html( ini_get( 'max_execution_time' ) ),
			),
			array(
				'label'        => esc_html__( 'Maximum File Upload Size', 'cnvrse' ) . ' (upload_max_filesize)',
				'label_export' => 'Maximum File Upload Size',
				'value'        => esc_html( ini_get( 'upload_max_filesize' ) ),
			),
			array(
				'label'        => esc_html__( 'Maximum File Uploads', 'cnvrse' ) . ' (max_file_uploads)',
				'label_export' => 'Maximum File Uploads',
				'value'        => esc_html( ini_get( 'max_file_uploads' ) ),
			),
			array(
				'label'        => esc_html__( 'Maximum Post Size', 'cnvrse' ) . ' (post_max_size)',
				'label_export' => 'Maximum Post Size',
				'value'        => esc_html( ini_get( 'post_max_size' ) ),
			),
			array(
				'label'        => esc_html__( 'Maximum Input Variables', 'cnvrse' ) . ' (max_input_vars)',
				'label_export' => 'Maximum Input Variables',
				'value'        => esc_html( ini_get( 'max_input_vars' ) ),
			),
			array(
				'label'        => esc_html__( 'cURL Enabled', 'cnvrse' ),
				'label_export' => 'cURL Enabled',
				'value'        => function_exists( 'curl_init' ) ? __( 'Yes', 'cnvrse' ) . ' (' . __( 'version', 'cnvrse' ) . ' ' . self::cnvrse_rgar( curl_version(), 'version' ) . ')' : __( 'No', 'cnvrse' ),
				'value_export' => function_exists( 'curl_init' ) ? 'Yes (' . __( 'version', 'cnvrse' ) . ' ' . self::cnvrse_rgar( curl_version(), 'version' ) . ')' : 'No',
			),
			array(
				'label'        => esc_html__( 'OpenSSL', 'cnvrse' ),
				'label_export' => 'OpenSSL',
				'value'        => defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT . ' (' . OPENSSL_VERSION_NUMBER . ')' : __( 'No', 'cnvrse' ),
				'value_export' => defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT . ' (' . OPENSSL_VERSION_NUMBER . ')' : 'No',
			),
			array(
				'label'        => esc_html__( 'Mcrypt Enabled', 'cnvrse' ),
				'label_export' => 'Mcrypt Enabled',
				'value'        => function_exists( 'mcrypt_encrypt' ) ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => function_exists( 'mcrypt_encrypt' ) ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'Mbstring Enabled', 'cnvrse' ),
				'label_export' => 'Mbstring Enabled',
				'value'        => function_exists( 'mb_strlen' ) ? __( 'Yes', 'cnvrse' ) : __( 'No', 'cnvrse' ),
				'value_export' => function_exists( 'mb_strlen' ) ? 'Yes' : 'No',
			),
			array(
				'label'        => esc_html__( 'Loaded Extensions', 'cnvrse' ),
				'label_export' => 'Loaded Extensions',
				'type'         => 'csv',
				'value'        => get_loaded_extensions(),
			),
		);
	}

	/**
	 * Prepare item value for display.
	 *
	 * Following GF's prepare_item_value pattern for consistent rendering.
	 *
	 * @since 2.6.0
	 *
	 * @param array $item      The item to prepare.
	 * @param bool  $is_export Whether this is for export.
	 *
	 * @return string Prepared value.
	 */
	public static function prepare_item_value( $item, $is_export = false ) {
		$type = self::cnvrse_rgar( $item, 'type', '' );

		switch ( $type ) {
			case 'csv':
				return implode( ', ', $item['value'] );

			case 'version_check':
				// Safe version check.
				$minimum = self::cnvrse_rgar( $item, 'minimum_version', '' );
				if ( empty( $minimum ) ) {
					return self::cnvrse_rgar( $item, 'value', '' );
				}

				$compare       = self::cnvrse_rgar( $item, 'version_compare', '>=' );
				$valid_version = version_compare( $item['value'], $minimum, $compare );

				if ( $valid_version ) {
					return $is_export
						? $item['value'] . ' OK'
						: $item['value'] . ' <span class="dashicons dashicons-yes" style="color:#46b450;"></span>';
				} else {
					$message = self::cnvrse_rgar( $item, 'validation_message', '' );
					return $is_export
						? $item['value'] . ' WARNING: ' . $message
						: $item['value'] . ' <span class="dashicons dashicons-warning" style="color:#ffb900;"></span> <em>' . esc_html( $message ) . '</em>';
				}

			default:
				$value = $is_export
					? self::get_export( $item, 'value' )
					: self::cnvrse_rgar( $item, 'value', '' );

				// Handle is_valid indicator.
				$is_valid = self::cnvrse_rgar( $item, 'is_valid' );

				if ( $is_valid === true ) {
					$value .= $is_export
						? ' OK'
						: ' <span class="dashicons dashicons-yes" style="color:#46b450;"></span>';
				} elseif ( $is_valid === false ) {
					$validation_message = self::cnvrse_rgar( $item, 'validation_message', '' );
					$value             .= $is_export
						? ' FAILED'
						: ' <span class="dashicons dashicons-no" style="color:#dc3232;"></span>';

					if ( ! empty( $validation_message ) ) {
						$value .= $is_export
							? ' ' . $validation_message
							: ' <em style="color:#dc3232;">' . esc_html( $validation_message ) . '</em>';
					}
				}

				return $value;
		}
	}

	/**
	 * Get export value for item.
	 *
	 * @since 2.6.0
	 *
	 * @param array  $array The array.
	 * @param string $item  The item key.
	 *
	 * @return string The export value.
	 */
	public static function get_export( $array, $item ) {
		// Try export-specific value first, then fall back to regular value.
		$value = isset( $array[ "{$item}_export" ] ) ? $array[ "{$item}_export" ] : self::cnvrse_rgar( $array, $item, '' );
		return is_string( $value ) ? trim( $value ) : $value;
	}

	/**
	 * Generate copyable system report text.
	 *
	 * @since 2.6.0
	 *
	 * @param array $sections System report sections.
	 *
	 * @return string Plain text system report.
	 */
	public static function get_system_report_text( $sections ) {
		$text = '';

		foreach ( $sections as $section ) {
			$tables = self::cnvrse_rgar( $section, 'tables', array() );

			foreach ( $tables as $table ) {
				$items = self::cnvrse_rgar( $table, 'items', array() );

				if ( empty( $items ) ) {
					continue;
				}

				$text .= "\n### " . self::get_export( $table, 'title' ) . " ###\n\n";

				foreach ( $items as $item ) {
					$text .= self::get_export( $item, 'label' ) . ': ' . self::prepare_item_value( $item, true ) . "\n";
				}
			}
		}

		return $text;
	}

	/**
	 * Render system report HTML.
	 *
	 * @since 2.6.0
	 *
	 * @return void
	 */
	public static function render_system_report() {
		$sections           = self::get_system_report();
		$system_report_text = self::get_system_report_text( $sections );
		?>
		<style>
		/* System Report Styles - Matching Gravity Forms exactly */
		.cnvrse-system-report {
			max-width: 900px;
		}
		.cnvrse-system-report__header {
			background: #e8ebef;
			border: 1px solid #ddd;
			border-radius: 4px;
			padding: 12px 16px;
			margin-bottom: 20px;
			display: flex;
			align-items: center;
			gap: 16px;
		}
		.cnvrse-system-report__header p {
			margin: 0;
			flex: 1;
			color: #50575e;
			font-size: 13px;
			line-height: 1.5;
		}
		.cnvrse-system-report__header button {
			white-space: nowrap;
			background: #fff;
			border: 1px solid #ccc;
			border-radius: 3px;
			padding: 6px 12px;
			cursor: pointer;
		}
		.cnvrse-system-report__header button:hover {
			background: #f7f7f7;
		}
		.cnvrse-system-report h3 {
			font-size: 14px;
			font-weight: 600;
			color: #23282d;
			margin: 30px 0 12px;
			padding: 0;
		}
		.cnvrse-system-report h3:first-of-type {
			margin-top: 20px;
		}
		.cnvrse-system-report__card {
			background: #fff;
			border: 1px solid #ddd;
			border-radius: 4px;
			margin-bottom: 12px;
			overflow: hidden;
		}
		.cnvrse-system-report__card-title {
			background: #fff;
			padding: 10px 16px;
			font-size: 13px;
			font-weight: 600;
			color: #23282d;
			margin: 0;
			text-align: left;
		}
		.cnvrse-system-report__table {
			width: 100%;
			border-collapse: collapse;
			background: #fff;
		}
		.cnvrse-system-report__table tr {
			border-bottom: 1px solid #f0f0f0;
		}
		.cnvrse-system-report__table tr:last-child {
			border-bottom: none;
		}
		.cnvrse-system-report__table td {
			padding: 10px 16px;
			font-size: 13px;
			color: #50575e;
			vertical-align: middle;
		}
		.cnvrse-system-report__table td:first-child {
			width: 45%;
			color: #23282d;
		}
		.cnvrse-system-report__table tr:nth-child(odd) {
			background: #f4f7f9;
		}
		.cnvrse-system-report .dashicons-yes {
			color: #00a32a !important;
			font-size: 16px;
			width: 16px;
			height: 16px;
			vertical-align: text-bottom;
		}
		.cnvrse-system-report .dashicons-no,
		.cnvrse-system-report .dashicons-warning {
			font-size: 16px;
			width: 16px;
			height: 16px;
			vertical-align: text-bottom;
		}
		</style>

		<div class="cnvrse-system-report">
			<div class="cnvrse-system-report__header">
				<p><?php esc_html_e( 'The following is a system report containing useful technical information for troubleshooting issues. Click "Copy System Report" to copy it to your clipboard.', 'cnvrse' ); ?></p>
				<button type="button" class="button button-secondary" id="cnvrse-copy-system-report">
					<?php esc_html_e( 'Copy System Report', 'cnvrse' ); ?>
				</button>
				<textarea id="cnvrse-system-report-text" style="position:absolute;left:-9999px;" readonly><?php echo esc_textarea( $system_report_text ); ?></textarea>
			</div>

			<?php foreach ( $sections as $section ) : ?>
				<h3><?php echo esc_html( self::cnvrse_rgar( $section, 'title', '' ) ); ?></h3>

				<?php
				$tables = self::cnvrse_rgar( $section, 'tables', array() );
				foreach ( $tables as $table ) :
					$items = self::cnvrse_rgar( $table, 'items', array() );
					if ( empty( $items ) ) {
						continue;
					}
					?>
					<div class="cnvrse-system-report__card">
						<div class="cnvrse-system-report__card-title">
							<?php echo esc_html( self::cnvrse_rgar( $table, 'title', '' ) ); ?>
						</div>
						<table class="cnvrse-system-report__table">
							<tbody>
								<?php foreach ( $items as $item ) : ?>
									<tr>
										<td><?php echo esc_html( self::cnvrse_rgar( $item, 'label', '' ) ); ?></td>
										<td><?php echo wp_kses_post( self::prepare_item_value( $item ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</div>

		<script>
		document.getElementById('cnvrse-copy-system-report').addEventListener('click', function() {
			var textarea = document.getElementById('cnvrse-system-report-text');
			textarea.style.position = 'static';
			textarea.select();
			document.execCommand('copy');
			textarea.style.position = 'absolute';
			this.textContent = '<?php echo esc_js( __( 'Copied!', 'cnvrse' ) ); ?>';
			var btn = this;
			setTimeout(function() {
				btn.textContent = '<?php echo esc_js( __( 'Copy System Report', 'cnvrse' ) ); ?>';
			}, 2000);
		});
		</script>
		<?php
	}
}
