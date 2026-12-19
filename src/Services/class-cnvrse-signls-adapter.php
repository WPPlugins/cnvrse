<?php
/**
 * Closed schema-1 snapshot adapter for Cnvrse.
 *
 * @package Cnvrse
 */

defined( 'ABSPATH' ) || exit;

/**
 * Supplies fixed capability state and bounded aggregate outcomes.
 */
final class Cnvrse_Signls_Adapter implements \Signls\Sdk\V1\ProductAdapterInterface {

	private const INTEGRATIONS    = array( 'core', 'telegram', 'discord', 'slack', 'whatsapp' );
	private const OPERATIONS      = array( 'connect', 'disconnect', 'delivery', 'reply', 'activation', 'deactivation', 'upgrade', 'heartbeat' );
	private const FAILURE_CLASSES = array( 'transport_dns', 'transport_tls', 'transport_connect', 'transport_timeout', 'http_4xx', 'http_429', 'http_5xx', 'auth', 'configuration', 'validation', 'remote_rejected', 'unknown' );

	public function product_slug(): string {
		return Cnvrse_Signls_Runtime::PRODUCT;
	}

	public function product_version(): string {
		return defined( 'CNVRSE_VERSION' ) ? (string) CNVRSE_VERSION : 'unknown';
	}

	public function signal_sharing_enabled(): bool {
		return 'enabled' === Cnvrse_Signls_Runtime::consent_status();
	}

	public function install_id(): string {
		return Cnvrse_Signls_Runtime::resolve_install_id( false );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function contract(): array {
		return array(
			'snapshot_schema_version'   => 1,
			'snapshot_payload_revision' => 1,
			'integrations'              => self::INTEGRATIONS,
			'features'                  => array( 'widget_enabled', 'dashboard_enabled' ),
			'operations'                => self::OPERATIONS,
			'companions'                => array( 'cnvrse-pro' ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function snapshot(): array {
		if ( ! $this->signal_sharing_enabled() ) {
			return array();
		}

		$capabilities = $this->capabilities();
		$outcomes     = $this->outcomes();
		$integrations = array();
		foreach ( self::INTEGRATIONS as $slug ) {
			$state          = $capabilities[ $slug ];
			$totals         = isset( $outcomes['integrations'][ $slug ] ) ? $outcomes['integrations'][ $slug ] : array();
			$integrations[] = array(
				'slug'              => $slug,
				'configured_units'  => $state['configured'] ? 1 : 0,
				'credential_units'  => $state['credential'] ? 1 : 0,
				'oauth_units'       => 0,
				'api_key_units'     => $state['credential'] ? 1 : 0,
				'destination_units' => $state['destination'] ? 1 : 0,
				'mapping_count'     => 0,
				'attempts'          => isset( $totals['attempts'] ) ? $totals['attempts'] : 0,
				'successes'         => isset( $totals['successes'] ) ? $totals['successes'] : 0,
				'failures'          => isset( $totals['failures'] ) ? $totals['failures'] : 0,
			);
		}

		$widget         = get_option( 'cnvrse_widget', array() );
		$widget         = is_array( $widget ) ? $widget : array();
		$widget_enabled = ! array_key_exists( 'enabled', $widget ) || ! empty( $widget['enabled'] );
		$pro            = $this->pro_state();

		return array(
			'versions'         => array( 'wordpress' => get_bloginfo( 'version' ) ),
			'is_multisite'     => is_multisite(),
			'configured_units' => 1,
			'active_units'     => $widget_enabled ? 1 : 0,
			'integrations'     => $integrations,
			'features'         => array(
				array(
					'slug'             => 'widget_enabled',
					'configured_units' => $widget_enabled ? 1 : 0,
					'source'           => 'lite_config',
				),
				array(
					'slug'             => 'dashboard_enabled',
					'configured_units' => 1,
					'source'           => 'lite_config',
				),
			),
			'operation_health' => $outcomes['operations'],
			'companions'       => array(
				array(
					'slug'                   => 'cnvrse-pro',
					'installed'              => $pro['installed'],
					'active'                 => $pro['active'],
					'version'                => $pro['version'],
					'license_state'          => 'unknown',
					'source'                 => 'lite_observed',
					'observation_started_at' => self::counter( Cnvrse_Options::get( 'install.quest', time() ) ),
				),
			),
		);
	}

	/**
	 * Inspect only fixed keys and reduce them to booleans.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private function capabilities(): array {
		$telegram = get_option( 'cnvrse_telegram', array() );
		$telegram = is_array( $telegram ) ? $telegram : array();
		$discord  = get_option( 'cnvrse_discord', array() );
		$discord  = is_array( $discord ) ? $discord : array();
		$pro      = get_option( 'cnvrse_pro', array() );
		$pro      = is_array( $pro ) ? $pro : array();

		return array(
			'core'     => array(
				'configured'  => true,
				'credential'  => false,
				'destination' => true,
			),
			'telegram' => array(
				'configured'  => ! empty( $telegram['bot_token'] ) || ! empty( $telegram['chat_id'] ),
				'credential'  => ! empty( $telegram['bot_token'] ) && ! empty( $telegram['bot_validated'] ),
				'destination' => ! empty( $telegram['chat_id'] ) && ! empty( $telegram['chat_validated'] ),
			),
			'discord'  => array(
				'configured'  => ! empty( $discord['bot_token'] ) || ! empty( $discord['channel_id'] ),
				'credential'  => ! empty( $discord['bot_token'] ) && ! empty( $discord['bot_validated'] ),
				'destination' => ! empty( $discord['channel_id'] ) && ! empty( $discord['channel_validated'] ),
			),
			'slack'    => $this->pro_capability( $pro, 'slack' ),
			'whatsapp' => $this->pro_capability( $pro, 'whatsapp' ),
		);
	}

	/**
	 * Inspect a fixed Pro capability key.
	 *
	 * @param array<string, mixed> $pro Pro settings.
	 * @param string               $key Fixed capability key.
	 * @return array<string, bool>
	 */
	private function pro_capability( array $pro, string $key ): array {
		$config      = isset( $pro[ $key ] ) && is_array( $pro[ $key ] ) ? $pro[ $key ] : array();
		$enabled_key = $key . '_enabled';
		$configured  = ! empty( $pro[ $enabled_key ] ) || ! empty( $config['enabled'] ) || ! empty( $config['configured'] );
		return array(
			'configured'  => $configured,
			'credential'  => $configured && ! empty( $config['validated'] ),
			'destination' => $configured && ! empty( $config['destination_configured'] ),
		);
	}

	/**
	 * @return array{integrations:array<string, array<string, int>>, operations:array<int, array<string, mixed>>}
	 */
	private function outcomes(): array {
		$grouped = array();
		foreach ( self::INTEGRATIONS as $integration ) {
			$grouped[ $integration ] = array();
		}
		$rows = \Signls\Sdk\V1\CounterStore::read_product( Cnvrse_Signls_Runtime::PRODUCT );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$integration = isset( $row['integration_slug'] ) && is_string( $row['integration_slug'] ) ? $row['integration_slug'] : '';
			$operation   = isset( $row['operation_slug'] ) && is_string( $row['operation_slug'] ) ? $row['operation_slug'] : '';
			$counter     = isset( $row['counter_slug'] ) && is_string( $row['counter_slug'] ) ? $row['counter_slug'] : '';
			if ( ! isset( $grouped[ $integration ] ) || ! in_array( $operation, self::OPERATIONS, true ) || '' === $counter ) {
				continue;
			}
			if ( ! isset( $grouped[ $integration ][ $operation ] ) ) {
				$grouped[ $integration ][ $operation ] = array(
					'counters'        => array(),
					'last_success_at' => 0,
					'last_failure_at' => 0,
				);
			}
			$grouped[ $integration ][ $operation ]['counters'][ $counter ] = self::counter( isset( $row['counter_value'] ) ? $row['counter_value'] : 0 );
			$grouped[ $integration ][ $operation ]['last_success_at']      = max( $grouped[ $integration ][ $operation ]['last_success_at'], self::counter( isset( $row['last_success_at'] ) ? $row['last_success_at'] : 0 ) );
			$grouped[ $integration ][ $operation ]['last_failure_at']      = max( $grouped[ $integration ][ $operation ]['last_failure_at'], self::counter( isset( $row['last_failure_at'] ) ? $row['last_failure_at'] : 0 ) );
		}

		$this->add_heartbeat_state( $grouped );
		$totals     = array();
		$operations = array();
		foreach ( $grouped as $integration => $by_operation ) {
			$totals[ $integration ] = array(
				'attempts'  => 0,
				'successes' => 0,
				'failures'  => 0,
			);
			foreach ( $by_operation as $operation => $data ) {
				/** @var array{counters:array<string, int>, last_success_at:int, last_failure_at:int} $data */
				$counters = $data['counters'];
				foreach ( array( 'attempts', 'successes', 'failures' ) as $name ) {
					$totals[ $integration ][ $name ] += isset( $counters[ $name ] ) ? self::counter( $counters[ $name ] ) : 0;
				}
				$classes = array();
				foreach ( self::FAILURE_CLASSES as $class ) {
					$classes[ $class ] = isset( $counters[ 'failure_' . $class ] ) ? self::counter( $counters[ 'failure_' . $class ] ) : 0;
				}
				$operations[] = array(
					'integration'      => $integration,
					'operation'        => $operation,
					'last_success_age' => $data['last_success_at'] > 0 ? max( 0, time() - $data['last_success_at'] ) : null,
					'last_failure_age' => $data['last_failure_at'] > 0 ? max( 0, time() - $data['last_failure_at'] ) : null,
					'failure_classes'  => $classes,
				);
			}
		}
		return array(
			'integrations' => $totals,
			'operations'   => $operations,
		);
	}

	/**
	 * Add SDK acknowledgement/retry state after reducing its class to an enum.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $grouped Outcome groups.
	 */
	private function add_heartbeat_state( array &$grouped ): void {
		$state     = \Signls\Sdk\V1\Runtime::state( Cnvrse_Signls_Runtime::PRODUCT );
		$successes = self::counter( isset( $state['last_acknowledged_sequence'] ) ? $state['last_acknowledged_sequence'] : 0 );
		$failures  = self::counter( isset( $state['retry_attempt'] ) ? $state['retry_attempt'] : 0 );
		$class     = $this->heartbeat_failure_class( isset( $state['failure_class'] ) ? $state['failure_class'] : '' );
		$counters  = array(
			'attempts'  => $successes + $failures,
			'successes' => $successes,
			'failures'  => $failures,
		);
		if ( $failures > 0 ) {
			$counters[ 'failure_' . $class ] = $failures;
		}
		$grouped['core']['heartbeat'] = array(
			'counters'        => $counters,
			'last_success_at' => self::counter( isset( $state['last_acknowledged_at'] ) ? $state['last_acknowledged_at'] : 0 ),
			'last_failure_at' => $failures > 0 ? self::counter( isset( $state['last_attempt_finished_at'] ) ? $state['last_attempt_finished_at'] : 0 ) : 0,
		);
	}

	/**
	 * Reduce an SDK delivery class to the closed failure taxonomy.
	 *
	 * @param mixed $value SDK state value.
	 */
	private function heartbeat_failure_class( $value ): string {
		$value = is_string( $value ) ? $value : '';
		if ( 'rate_limited' === $value ) {
			return 'http_429';
		}
		if ( 0 === strpos( $value, 'http_5' ) || 'wordpress_signals_v2_not_ready' === $value ) {
			return 'http_5xx';
		}
		if ( in_array( $value, array( 'invalid_credential', 'invalid_signature' ), true ) ) {
			return 'auth';
		}
		if ( in_array( $value, array( 'invalid_schema', 'invalid_bounds', 'contract_violation', 'unknown_product' ), true ) ) {
			return 'validation';
		}
		return '' === $value ? 'unknown' : 'transport_connect';
	}

	/**
	 * @return array{installed:bool, active:bool, version:string}
	 */
	private function pro_state(): array {
		$active    = defined( 'CNVRSE_PRO_VERSION' ) || class_exists( 'Cnvrse_Pro', false );
		$installed = $active;
		if ( ! $installed && function_exists( 'get_plugins' ) ) {
			$plugins   = get_plugins();
			$installed = isset( $plugins['cnvrse-pro/cnvrse-pro.php'] );
		}
		return array(
			'installed' => $installed,
			'active'    => $active,
			'version'   => defined( 'CNVRSE_PRO_VERSION' ) ? (string) CNVRSE_PRO_VERSION : 'unknown',
		);
	}

	/**
	 * Bound a mixed counter to the public contract.
	 *
	 * @param mixed $value Counter value.
	 */
	private static function counter( $value ): int {
		return max( 0, min( 4294967295, is_scalar( $value ) ? (int) $value : 0 ) );
	}
}
