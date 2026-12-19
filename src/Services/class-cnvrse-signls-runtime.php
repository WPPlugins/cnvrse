<?php
/**
 * Cnvrse product integration for the shared Signls SDK.
 *
 * @package Cnvrse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns product consent, lifecycle hooks, and bounded outcome recording.
 */
final class Cnvrse_Signls_Runtime {

	public const PRODUCT = 'cnvrse';

	private const SDK_VERSION       = '1.1.18';
	private const CONSENT_VERSION   = 1;
	private const NOTICE_VERSION    = 1;
	private const MIGRATION_VERSION = 1;

	private const INTEGRATIONS    = array( 'core', 'telegram', 'discord', 'slack', 'whatsapp' );
	private const OPERATIONS      = array( 'connect', 'disconnect', 'delivery', 'reply', 'activation', 'deactivation', 'upgrade', 'heartbeat' );
	private const FAILURE_CLASSES = array(
		'transport_dns',
		'transport_tls',
		'transport_connect',
		'transport_timeout',
		'http_4xx',
		'http_429',
		'http_5xx',
		'auth',
		'configuration',
		'validation',
		'remote_rejected',
		'unknown',
	);

	/**
	 * Initialize product consent and register the SDK only when enabled.
	 */
	public static function init(): void {
		self::migrate_consent();
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );

		if ( 'enabled' !== self::consent_status() ) {
			return;
		}

		try {
			self::resolve_install_id( true );
		} catch ( Throwable $error ) {
			unset( $error );
			return;
		}

		if ( self::register_sdk() ) {
			self::sync_sdk_consent();
			self::record_upgrade_once();
		}
	}

	/**
	 * Initialize a new install and record a local activation outcome.
	 */
	public static function activate(): void {
		self::init();
		self::record_outcome( 'core', 'activation', true );
	}

	/**
	 * Record deactivation locally and stop this product's schedules.
	 */
	public static function deactivate(): void {
		self::record_outcome( 'core', 'deactivation', true );
		self::clear_schedules();
	}

	/**
	 * Read the authoritative, three-state product consent choice.
	 */
	public static function consent_status(): string {
		$options = Cnvrse_Options::get_all();
		$signls  = isset( $options['signls'] ) && is_array( $options['signls'] ) ? $options['signls'] : array();
		$status  = isset( $signls['consent_status'] ) && is_string( $signls['consent_status'] ) ? $signls['consent_status'] : 'unset';

		return in_array( $status, array( 'unset', 'enabled', 'disabled' ), true ) ? $status : 'unset';
	}

	/**
	 * Save the administrator-controlled checkbox choice.
	 */
	public static function save_consent( bool $enabled ): bool {
		$previous = self::consent_status();
		if ( ! $enabled ) {
			if ( ! self::write_product_consent( 'disabled', 'admin_form_save' ) ) {
				return false;
			}
			self::cleanup_after_disable();
			return true;
		}

		try {
			self::resolve_install_id( true );
		} catch ( Throwable $error ) {
			unset( $error );
			return false;
		}

		if ( ! self::write_product_consent( 'enabled', 'admin_form_save' ) || ! self::register_sdk() ) {
			self::write_product_consent( $previous, 'sdk_enable_failed' );
			self::cleanup_sdk_state();
			return false;
		}

		try {
			$state = \Signls\Sdk\V1\Runtime::state( self::PRODUCT );
			$ok    = 'enabled' === ( isset( $state['consent_status'] ) ? $state['consent_status'] : 'unset' )
				|| \Signls\Sdk\V1\Runtime::enable( self::PRODUCT, 'admin_form_save', self::NOTICE_VERSION );
		} catch ( Throwable $error ) {
			unset( $error );
			$ok = false;
		}

		if ( ! $ok ) {
			self::write_product_consent( $previous, 'sdk_enable_failed' );
			self::cleanup_sdk_state();
			return false;
		}
		return true;
	}

	/**
	 * Record one terminal outcome using fixed allowlisted dimensions only.
	 */
	public static function record_outcome( string $integration, string $operation, bool $success, string $failure_class = 'unknown' ): bool {
		if (
			'enabled' !== self::consent_status()
			|| ! in_array( $integration, self::INTEGRATIONS, true )
			|| ! in_array( $operation, self::OPERATIONS, true )
			|| ! class_exists( 'Signls\\Sdk\\V1\\CounterStore' )
		) {
			return false;
		}

		$failure_class = in_array( $failure_class, self::FAILURE_CLASSES, true ) ? $failure_class : 'unknown';
		$recorded      = \Signls\Sdk\V1\CounterStore::record_outcome(
			self::PRODUCT,
			$integration,
			$operation,
			$success,
			$success ? 'unknown' : $failure_class
		);
		if ( $recorded && class_exists( 'Signls\\Sdk\\V1\\Runtime' ) ) {
			\Signls\Sdk\V1\Runtime::relevant_change( self::PRODUCT );
		}
		return $recorded;
	}

	/**
	 * Map a WordPress error to a closed failure class without retaining text.
	 *
	 * @param mixed $error Possible WP_Error.
	 */
	public static function failure_class( $error ): string {
		if ( ! is_wp_error( $error ) ) {
			return 'unknown';
		}
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) && is_scalar( $data['status'] ) ? (int) $data['status'] : 0;
		if ( 401 === $status || 403 === $status ) {
			return 'auth';
		}
		if ( 429 === $status ) {
			return 'http_429';
		}
		if ( $status >= 500 ) {
			return 'http_5xx';
		}
		if ( $status >= 400 ) {
			return 'http_4xx';
		}
		$code = (string) $error->get_error_code();
		if ( in_array( $code, array( 'http_request_failed', 'connect_error' ), true ) ) {
			return 'transport_connect';
		}
		if ( in_array( $code, array( 'missing_token', 'missing_chat', 'missing_chat_id', 'missing_channel' ), true ) ) {
			return 'configuration';
		}
		return 'remote_rejected';
	}

	/**
	 * Return the stable random install identity.
	 *
	 * @throws RuntimeException If stored identity is malformed.
	 */
	public static function resolve_install_id( bool $create ): string {
		$value      = Cnvrse_Options::get( 'install.id', '' );
		$install_id = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		if ( '' !== $install_id && 1 !== preg_match( '/^(?:[a-f0-9]{12}|[a-f0-9]{32})$/D', $install_id ) ) {
			throw new RuntimeException( 'Invalid installation identity.' );
		}
		if ( '' === $install_id && $create ) {
			$install_id = bin2hex( random_bytes( 16 ) );
			Cnvrse_Options::set( 'install.id', $install_id );
		}
		return $install_id;
	}

	/**
	 * SDK loader callback.
	 */
	public static function read_install_id(): string {
		return self::resolve_install_id( false );
	}

	/**
	 * Add an accurate disclosure to the WordPress privacy guide.
	 */
	public static function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p>' . esc_html__( 'Cnvrse shares a bounded operational snapshot with Signls when “Help us improve Cnvrse” is enabled. New installations enable this setting by default, and an administrator can turn it off at any time.', 'cnvrse' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The snapshot contains only plugin, WordPress, and PHP versions; multisite status; widget and dashboard enabled state; Telegram, Discord, Slack, and WhatsApp capability state; Cnvrse Pro presence; and aggregate connection, delivery, reply, lifecycle, and heartbeat reliability counters.', 'cnvrse' ) . '</p>';
		$content .= '<p>' . esc_html__( 'It excludes messages, message bodies, visitor or customer data, credentials, tokens, provider and chat identifiers, URLs, IP addresses, page journeys, content, email addresses, secrets, raw errors, and arbitrary strings.', 'cnvrse' ) . '</p>';
		wp_add_privacy_policy_content( 'Cnvrse', wp_kses_post( $content ) );
	}

	/**
	 * Preserve legacy choices. Only a truly new install receives default-on.
	 */
	private static function migrate_consent(): void {
		$stored = get_option( 'cnvrse_signls_sdk_migration_version', 0 );
		if ( is_scalar( $stored ) && (int) $stored >= self::MIGRATION_VERSION ) {
			return;
		}

		$existing = get_option( 'cnvrse', false );
		$is_new   = ! is_array( $existing ) || ! isset( $existing['version'] );
		Cnvrse_Options::init_defaults();
		$options = Cnvrse_Options::get_all();
		$signls  = isset( $options['signls'] ) && is_array( $options['signls'] ) ? $options['signls'] : array();
		$current = isset( $signls['consent_status'] ) && is_string( $signls['consent_status'] ) ? $signls['consent_status'] : '';

		if ( in_array( $current, array( 'enabled', 'disabled' ), true ) ) {
			$status = $current;
			$source = 'product_state';
		} elseif ( isset( $options['telemetry'] ) && is_array( $options['telemetry'] ) && array_key_exists( 'enabled', $options['telemetry'] ) ) {
			$status = self::truthy( $options['telemetry']['enabled'] ) ? 'enabled' : 'disabled';
			$source = $is_new ? 'new_install_default' : 'legacy_choice';
		} else {
			$status = $is_new ? 'enabled' : 'unset';
			$source = $is_new ? 'new_install_default' : 'no_saved_choice';
		}

		self::write_product_consent( $status, $source );
		wp_clear_scheduled_hook( 'cnvrse_signals_heartbeat' );
		update_option( 'cnvrse_signls_sdk_migration_version', self::MIGRATION_VERSION, false );
	}

	private static function register_sdk(): bool {
		require_once CNVRSE_DIR . 'includes/signls/loader.php';
		$descriptor = array(
			'product_slug'      => self::PRODUCT,
			'main_file'         => CNVRSE_FILE,
			'sdk_path'          => CNVRSE_DIR . 'includes/signls',
			'sdk_version'       => self::SDK_VERSION,
			'adapter_file'      => CNVRSE_DIR . 'src/Services/class-cnvrse-signls-adapter.php',
			'adapter_class'     => 'Cnvrse_Signls_Adapter',
			'consent_reader'    => array( __CLASS__, 'consent_status' ),
			'install_id_reader' => array( __CLASS__, 'read_install_id' ),
		);
		$registered = Signls_Sdk_Bridge_1_1_7::register( $descriptor );
		if ( $registered && class_exists( 'Signls\\Sdk\\V1\\Runtime' ) ) {
			require_once $descriptor['adapter_file'];
			$registered = \Signls\Sdk\V1\Runtime::boot( $descriptor );
		}
		return $registered;
	}

	private static function sync_sdk_consent(): void {
		if ( ! class_exists( 'Signls\\Sdk\\V1\\Runtime' ) ) {
			return;
		}
		$state = \Signls\Sdk\V1\Runtime::state( self::PRODUCT );
		if ( 'enabled' !== ( isset( $state['consent_status'] ) ? $state['consent_status'] : 'unset' ) ) {
			try {
				\Signls\Sdk\V1\Runtime::enable( self::PRODUCT, 'product_state_sync', self::NOTICE_VERSION );
			} catch ( Throwable $error ) {
				unset( $error );
			}
		}
	}

	private static function write_product_consent( string $status, string $source ): bool {
		if ( ! in_array( $status, array( 'unset', 'enabled', 'disabled' ), true ) ) {
			return false;
		}
		$options                              = Cnvrse_Options::get_all();
		$options['telemetry']                 = isset( $options['telemetry'] ) && is_array( $options['telemetry'] ) ? $options['telemetry'] : array();
		$options['signls']                    = isset( $options['signls'] ) && is_array( $options['signls'] ) ? $options['signls'] : array();
		$options['telemetry']['enabled']      = 'enabled' === $status;
		$options['signls']['consent_status']  = $status;
		$options['signls']['consent_version'] = self::CONSENT_VERSION;
		$options['signls']['consent_source']  = sanitize_key( $source );
		$options['signls']['last_changed_at'] = time();
		if ( 'enabled' === $status && empty( $options['signls']['first_enabled_at'] ) ) {
			$options['signls']['first_enabled_at'] = time();
		}
		update_option( 'cnvrse', $options, false );
		return self::consent_status() === $status;
	}

	private static function cleanup_after_disable(): void {
		if ( class_exists( 'Signls\\Sdk\\V1\\Runtime' ) ) {
			try {
				\Signls\Sdk\V1\Runtime::disable( self::PRODUCT, 'admin_form_save', self::NOTICE_VERSION );
				\Signls\Sdk\V1\Runtime::cleanup( self::PRODUCT );
				return;
			} catch ( Throwable $error ) {
				unset( $error );
			}
		}
		self::cleanup_sdk_state();
	}

	private static function cleanup_sdk_state(): void {
		self::clear_schedules();
		delete_option( 'signls_sdk_v1_' . substr( hash( 'sha256', self::PRODUCT ), 0, 12 ) );
	}

	private static function clear_schedules(): void {
		$hash = substr( hash( 'sha256', self::PRODUCT ), 0, 12 );
		wp_clear_scheduled_hook( 'signls_sdk_v1_' . $hash . '_routine' );
		wp_clear_scheduled_hook( 'signls_sdk_v1_' . $hash . '_refresh' );
		wp_clear_scheduled_hook( 'cnvrse_signals_heartbeat' );
	}

	private static function record_upgrade_once(): void {
		$current  = defined( 'CNVRSE_VERSION' ) ? (string) CNVRSE_VERSION : 'unknown';
		$previous = Cnvrse_Options::get( 'signls.last_product_version', '' );
		if ( is_string( $previous ) && '' !== $previous && $previous !== $current ) {
			self::record_outcome( 'core', 'upgrade', true );
		}
		Cnvrse_Options::set( 'signls.last_product_version', $current );
	}

	/**
	 * Normalize a stored checkbox value.
	 *
	 * @param mixed $value Stored value.
	 */
	private static function truthy( $value ): bool {
		return true === $value || 1 === $value || '1' === $value;
	}

	private function __construct() {}
}
