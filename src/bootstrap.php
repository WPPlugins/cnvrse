<?php
/**
 * Cnvrse Bootstrap
 *
 * Single entry point for the Cnvrse plugin.
 * Contains: Autoloader, Main Class, and initialization.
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

/*
|--------------------------------------------------------------------------
| Autoloader
|--------------------------------------------------------------------------
*/

/**
 * Autoloader for Cnvrse classes.
 */
final class Cnvrse_Autoloader {

	/**
	 * @var string
	 */
	private static $base_path = '';

	/**
	 * @var array
	 */
	private static $search_dirs = array(
		'Actions/',
		'Core/',
		'Domain/',
		'Infrastructure/AdminBar/',
		'Infrastructure/Geolocation/',
		'Infrastructure/Geolocation/Providers/',
		'Infrastructure/Http/',
		'Infrastructure/Repository/',
		'Infrastructure/Storage/',
		'Infrastructure/Telegram/',
		'Infrastructure/Discord/',
		'Infrastructure/Utilities/',
		'Infrastructure/WordPress/',
		'migrations/',
		'Navigation/',
		'Presentation/',
		'REST/Controllers/',
		'Services/',
		'Shared/',
		'Utilities/',
	);

	/**
	 * @param string $base_path Base path for src/ directory.
	 * @return void
	 */
	public static function register( string $base_path ): void {
		self::$base_path = trailingslashit( $base_path );
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * @param string $class_name Class name to load.
	 * @return void
	 */
	public static function autoload( string $class_name ): void {
		if ( strpos( $class_name, 'Cnvrse\\' ) === 0 ) {
			$parts         = explode( '\\', $class_name );
			$short_class   = end( $parts );
			$namespace_dir = implode( '/', array_slice( $parts, 1, -1 ) );
			$base_name     = strtolower( str_replace( '_', '-', $short_class ) ) . '.php';

			foreach ( array( 'class-', 'interface-', 'trait-' ) as $prefix ) {
				$file = self::$base_path . $namespace_dir . '/' . $prefix . $base_name;
				if ( file_exists( $file ) ) {
					require_once $file;
					return;
				}
			}
		}

		if ( strpos( $class_name, 'Cnvrse' ) !== 0 && strpos( $class_name, 'Tanu' ) !== 0 ) {
			return;
		}

		$prefix = 'class-';
		if ( strpos( $class_name, '_Trait' ) !== false ) {
			$prefix = 'trait-';
		} elseif ( strpos( $class_name, '_Interface' ) !== false ) {
			$prefix = 'interface-';
		}

		if ( 'Cnvrse_Storage_Provider' === $class_name ) {
			$prefix = 'interface-';
		}

		$file_name = $prefix . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';

		foreach ( self::$search_dirs as $dir ) {
			$file = self::$base_path . $dir . $file_name;
			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
}

// Register autoloader.
Cnvrse_Autoloader::register( __DIR__ . '/' );

/*
|--------------------------------------------------------------------------
| DI Container (global functions)
|--------------------------------------------------------------------------
*/

/**
 * @return \Cnvrse\Shared\Tanu_Container
 */
function cnvrse_container() {
	static $container = null;

	if ( null === $container ) {
		$container = new \Cnvrse\Shared\Tanu_Container();

		$storage_class = apply_filters( 'cnvrse_storage_provider_class', \Cnvrse\Infrastructure\Storage\Cnvrse_Transient_Storage::class );
		$container->bind( 'Cnvrse_Storage_Provider', $storage_class );
		$container->singleton( $storage_class );

		do_action( 'cnvrse_register_bindings', $container );
	}

	return $container;
}

/**
 * @param string $abstract Class or interface to resolve.
 * @return mixed
 */
function cnvrse_make( string $abstract ) {
	return cnvrse_container()->make( $abstract );
}

/*
|--------------------------------------------------------------------------
| Helper Functions & Templates
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/Utilities/helper-functions.php';
require_once __DIR__ . '/Utilities/rest-param-helpers.php';
require_once __DIR__ . '/Presentation/conversation-columns.php';
require_once __DIR__ . '/Presentation/chat-widget-view.php';

/*
|--------------------------------------------------------------------------
| Main Plugin Class
|--------------------------------------------------------------------------
*/

/**
 * @since 1.0.0
 */
final class Cnvrse {

	/**
	 * @var Cnvrse
	 */
	private static $instance = null;

	/**
	 * @return Cnvrse
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->init_components();
		$this->init_hooks();
	}

	/**
	 * @return void
	 */
	private function init_components(): void {
		Cnvrse_Conversation_Hooks::instance();
		Cnvrse_REST_API_Hooks::instance();
		Cnvrse_Frontend_Hooks::instance();
		Cnvrse_Dom_Classes::instance();
		Cnvrse_Notification_Center::instance();
		Cnvrse_Admin_Bar_Menu::instance();

		if ( is_admin() ) {
			Cnvrse_Admin_Hooks::instance();
			Cnvrse_Admin_Menu::instance();
			Cnvrse_Migration_Manager::instance()->init();
			require_once __DIR__ . '/Presentation/admin-dashboard-view.php';
			require_once __DIR__ . '/Presentation/admin-settings-view.php';
			require_once __DIR__ . '/Presentation/system-status-view.php';
		}
	}

	/**
	 * @return void
	 */
	private function init_hooks(): void {
		register_activation_hook( CNVRSE_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( CNVRSE_FILE, array( $this, 'deactivate' ) );
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'plugins_loaded', array( $this, 'loaded' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect_after_activation' ) );
		add_filter( 'rest_allowed_cors_headers', array( $this, 'allow_site_key_header' ), 10, 2 );
		add_filter( 'allowed_http_origins', array( $this, 'allow_registered_origins' ) );
		add_action( 'cnvrse_cleanup_transients', array( $this, 'cleanup_expired_data' ) );
	}

	/**
	 * @param array           $allow_headers Headers to allow.
	 * @param WP_REST_Request $request       Request object.
	 * @return array
	 */
	public function allow_site_key_header( $allow_headers, $request ) {
		$allow_headers[] = 'X-Cnvrse-Site-Key';
		return $allow_headers;
	}

	/**
	 * @param array $origins Allowed origins.
	 * @return array
	 */
	public function allow_registered_origins( $origins ) {
		$satellites = get_option( 'cnvrse_hub_registered_sites', array() );

		if ( ! is_array( $satellites ) ) {
			return $origins;
		}

		foreach ( $satellites as $satellite ) {
			if ( ! empty( $satellite['origin'] ) ) {
				$origins[] = $satellite['origin'];
			}
		}

		return $origins;
	}

	/**
	 * @return void
	 */
	public function activate(): void {
		Cnvrse_Database::instance()->create_tables();
		Cnvrse_Signls_Runtime::activate();
		flush_rewrite_rules();

		if ( ! wp_next_scheduled( 'cnvrse_cleanup_transients' ) ) {
			wp_schedule_event( time(), 'hourly', 'cnvrse_cleanup_transients' );
		}

		if ( $this->can_redirect_on_activation() ) {
			add_option( 'cnvrse_do_activation_redirect', true );
		}
	}

	/**
	 * @return bool
	 */
	private function can_redirect_on_activation(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Activation context, no form submission.
		if ( isset( $_GET['activate-multi'] ) ) {
			return false;
		}

		if ( is_network_admin() ) {
			return false;
		}

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return false;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}

		return true;
	}

	/**
	 * @return void
	 */
	public function maybe_redirect_after_activation(): void {
		if ( ! get_option( 'cnvrse_do_activation_redirect', false ) ) {
			return;
		}

		delete_option( 'cnvrse_do_activation_redirect' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect context, no form submission.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cnvrse-settings' ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function deactivate(): void {
		Cnvrse_Signls_Runtime::deactivate();
		wp_clear_scheduled_hook( 'cnvrse_auto_close_conversations' );
		wp_clear_scheduled_hook( 'cnvrse_check_inactive_visitors' );
		wp_clear_scheduled_hook( 'cnvrse_cleanup_transients' );
		wp_clear_scheduled_hook( 'cnvrse_discord_poll' );
		flush_rewrite_rules();
	}

	/**
	 * @return void
	 */
	public function init(): void {
	}

	/**
	 * @return void
	 */
	public function loaded(): void {
		do_action( 'cnvrse_loaded' );
	}

	/**
	 * @return void
	 */
	public function cleanup_expired_data(): void {
		$storage = cnvrse_make( 'Cnvrse_Storage_Provider' );

		if ( method_exists( $storage, 'cleanup' ) ) {
			$storage->cleanup();
		}
	}
}

/**
 * @return Cnvrse
 */
function cnvrse() {
	return Cnvrse::instance();
}

cnvrse();

/*
|--------------------------------------------------------------------------
| Signals (Telemetry System)
|--------------------------------------------------------------------------
*/

/**
 * @since 1.0.0
 */
add_action(
	'plugins_loaded',
	function () {
		Cnvrse_Signls_Runtime::init();
	},
	20
);
