<?php
/**
 * Cnvrse Options Helper.
 *
 * Provides dot-notation access to unified 'cnvrse' option.
 * Mirrors ChimpMatic's mce_get_cmatic/mce_update_cmatic pattern.
 *
 * @package Cnvrse
 * @subpackage Shared
 * @since 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options helper class for unified cnvrse option.
 *
 * @since 1.0.0
 */
class Cnvrse_Options {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'cnvrse';

	/**
	 * Get value from cnvrse option.
	 *
	 * @since 1.0.0
	 * @param string $key     Dot-notation key (e.g., 'install.id', 'telemetry.enabled').
	 * @param mixed  $default Default value if not found.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$cnvrse = get_option( self::OPTION_NAME );

		if ( ! $cnvrse || ! is_array( $cnvrse ) ) {
			return $default;
		}

		// Support dot notation (install.id, telemetry.enabled).
		$keys  = explode( '.', $key );
		$value = $cnvrse;

		foreach ( $keys as $k ) {
			if ( ! isset( $value[ $k ] ) ) {
				return $default;
			}
			$value = $value[ $k ];
		}

		return $value;
	}

	/**
	 * Update value in cnvrse option.
	 *
	 * @since 1.0.0
	 * @param string $key   Dot-notation key (e.g., 'telemetry.enabled', 'stats.sent').
	 * @param mixed  $value Value to set.
	 * @return bool
	 */
	public static function set( string $key, $value ): bool {
		$cnvrse = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $cnvrse ) ) {
			$cnvrse = array();
		}

		// Support dot notation (telemetry.enabled, stats.sent).
		$keys = explode( '.', $key );
		$ref  = &$cnvrse;

		$keys_count = count( $keys );
		foreach ( $keys as $i => $k ) {
			if ( $i === $keys_count - 1 ) {
				$ref[ $k ] = $value;
			} else {
				if ( ! isset( $ref[ $k ] ) || ! is_array( $ref[ $k ] ) ) {
					$ref[ $k ] = array();
				}
				$ref = &$ref[ $k ];
			}
		}

		return update_option( self::OPTION_NAME, $cnvrse, false );
	}

	/**
	 * Delete key from cnvrse option.
	 *
	 * @since 1.0.0
	 * @param string $key Dot-notation key to delete.
	 * @return bool
	 */
	public static function delete( string $key ): bool {
		$cnvrse = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $cnvrse ) ) {
			return false;
		}

		$keys = explode( '.', $key );
		$ref  = &$cnvrse;

		// Navigate to parent of target key.
		$keys_count = count( $keys );
		for ( $i = 0; $i < $keys_count - 1; $i++ ) {
			if ( ! isset( $ref[ $keys[ $i ] ] ) || ! is_array( $ref[ $keys[ $i ] ] ) ) {
				return false;
			}
			$ref = &$ref[ $keys[ $i ] ];
		}

		// Delete the target key.
		$last_key = $keys[ count( $keys ) - 1 ];
		if ( isset( $ref[ $last_key ] ) ) {
			unset( $ref[ $last_key ] );
			return update_option( self::OPTION_NAME, $cnvrse, false );
		}

		return false;
	}

	/**
	 * Get entire cnvrse option array.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public static function get_all(): array {
		$cnvrse = get_option( self::OPTION_NAME, array() );
		return is_array( $cnvrse ) ? $cnvrse : array();
	}

	/**
	 * Check if cnvrse option has been initialized.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public static function is_initialized(): bool {
		$cnvrse = get_option( self::OPTION_NAME );
		return is_array( $cnvrse ) && isset( $cnvrse['version'] );
	}

	/**
	 * Initialize cnvrse option with default structure.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function init_defaults(): void {
		if ( self::is_initialized() ) {
			return;
		}

		$install_id = self::generate_install_id();
		$now        = time();

		$defaults = array(
			'version'   => defined( 'CNVRSE_VERSION' ) ? CNVRSE_VERSION : '1.0.0',
			'install'   => array(
				'id'           => $install_id,
				'quest'        => $now,
				'activated_at' => gmdate( 'Y-m-d H:i:s', $now ),
			),
			'stats'     => array(
				'sent' => 0,
			),
			'ui'        => array(
				'news'          => false,
				'notice_banner' => false,
			),
			'migrated'  => false,
			'telemetry' => array(
				'enabled'         => true,
				'schedule'        => 'frequent',
				'schedule_start'  => $now,
				'last_heartbeat'  => 0,
				'heartbeat_count' => 0,
				'failed_count'    => 0,
				'last_error'      => '',
				'opt_in_date'     => $now,
				'disabled_count'  => 0,
			),
			'lifecycle' => array(
				'first_installed' => $now,
				'activations'     => array( $now ),
				'deactivations'   => array(),
				'is_reactivation' => false,
			),
		);

		// Delete any existing partial option, then add full structure.
		delete_option( self::OPTION_NAME );
		add_option( self::OPTION_NAME, $defaults, '', 'no' );
	}

	/**
	 * Generate unique install ID.
	 *
	 * @since 1.0.0
	 * @return string Random 32-character hexadecimal identifier.
	 */
	public static function generate_install_id(): string {
		return bin2hex( random_bytes( 16 ) );
	}
}
