<?php
/**
 * Cnvrse Migration - Consolidate Options.
 *
 * Migrates 23 standalone cnvrse_* options into 4 grouped options.
 *
 * @package Cnvrse
 * @subpackage Migrations
 * @since 1.6.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Migration class for options consolidation.
 *
 * @since 1.6.0
 */
class Cnvrse_Migration_Consolidate_Options {

	/**
	 * Migration flag key stored in unified cnvrse option.
	 *
	 * @var string
	 */
	private const MIGRATION_KEY = 'options_consolidated';

	/**
	 * Widget options mapping: 7 options → 1.
	 *
	 * @var array
	 */
	private const WIDGET_MAP = array(
		'cnvrse_enable_chat'      => 'enabled',
		'cnvrse_chat_title'       => 'title',
		'cnvrse_chat_subtitle'    => 'subtitle',
		'cnvrse_welcome_message'  => 'welcome',
		'cnvrse_primary_color'    => 'primary_color',
		'cnvrse_widget_color'     => 'widget_color',
		'cnvrse_agent_picture_id' => 'agent_picture_id',
	);

	/**
	 * Teaser options mapping: 4 options → 1.
	 *
	 * @var array
	 */
	private const TEASER_MAP = array(
		'cnvrse_teaser_greeting' => 'greeting',
		'cnvrse_teaser_message'  => 'message',
		'cnvrse_teaser_top'      => 'suggestion_top',
		'cnvrse_teaser_bottom'   => 'suggestion_bottom',
	);

	/**
	 * Telegram options mapping: 7 options → 1.
	 *
	 * @var array
	 */
	private const TELEGRAM_MAP = array(
		'cnvrse_telegram_bot_token'        => 'bot_token',
		'cnvrse_telegram_bot_name'         => 'bot_name',
		'cnvrse_telegram_bot_username'     => 'bot_username',
		'cnvrse_telegram_bot_validated'    => 'bot_validated',
		'cnvrse_telegram_bot_validated_at' => 'bot_validated_at',
		'cnvrse_telegram_chat_id'          => 'chat_id',
		'cnvrse_telegram_chat_validated'   => 'chat_validated',
	);

	/**
	 * Pro options mapping: 2 options → 1.
	 *
	 * @var array
	 */
	private const PRO_MAP = array(
		'cnvrse_pro_version'        => 'version',
		'cnvrse_hub_migration_date' => 'hub_migration_date',
	);

	/**
	 * Stats structure to initialize.
	 *
	 * @var array
	 */
	private const STATS_STRUCTURE = array(
		'sent'          => 0,
		'messages'      => array(
			'visitor' => 0,
			'admin'   => 0,
			'system'  => 0,
			'total'   => 0,
		),
		'telegram'      => array(
			'sent'       => 0,
			'delivered'  => 0,
			'failed'     => 0,
			'replies'    => 0,
			'last_sent'  => 0,
			'last_error' => '',
		),
		'widget'        => array(
			'sessions' => 0,
			'opens'    => 0,
		),
		'response'      => array(
			'total_ms' => 0,
			'count'    => 0,
		),
		'conversations' => array(
			'created' => 0,
		),
	);

	/**
	 * Run the migration.
	 *
	 * @return bool True if migration ran, false if already migrated.
	 */
	public static function run(): bool {
		if ( true === Cnvrse_Options::get( self::MIGRATION_KEY, false ) ) {
			return false;
		}

		self::migrate_group( 'cnvrse_widget', self::WIDGET_MAP );
		self::migrate_group( 'cnvrse_teaser', self::TEASER_MAP );
		self::migrate_group( 'cnvrse_telegram', self::TELEGRAM_MAP );
		self::migrate_group( 'cnvrse_pro', self::PRO_MAP );
		self::init_stats();

		Cnvrse_Options::set( self::MIGRATION_KEY, true );
		return true;
	}

	/**
	 * Migrate a group of options to a single grouped option.
	 *
	 * @param string $new_option New grouped option name.
	 * @param array  $map        Mapping of old option names to new keys.
	 * @return void
	 */
	private static function migrate_group( string $new_option, array $map ): void {
		$existing = get_option( $new_option, array() );
		if ( ! empty( $existing ) ) {
			// Already migrated, just cleanup old options.
			foreach ( array_keys( $map ) as $old ) {
				delete_option( $old );
			}
			return;
		}

		$data = array();
		foreach ( $map as $old_key => $new_key ) {
			$value = get_option( $old_key );
			if ( false !== $value ) {
				$data[ $new_key ] = $value;
			}
			delete_option( $old_key );
		}

		if ( ! empty( $data ) ) {
			update_option( $new_option, $data, false );
		}
	}

	/**
	 * Initialize stats structure in unified option.
	 *
	 * @return void
	 */
	private static function init_stats(): void {
		$current = Cnvrse_Options::get( 'stats', array() );
		$sent    = isset( $current['sent'] ) ? (int) $current['sent'] : 0;

		$stats         = self::STATS_STRUCTURE;
		$stats['sent'] = $sent;

		Cnvrse_Options::set( 'stats', $stats );
	}

	/**
	 * Check if migration is needed.
	 *
	 * @return bool True if migration needed.
	 */
	public static function needs_migration(): bool {
		return true !== Cnvrse_Options::get( self::MIGRATION_KEY, false );
	}
}
