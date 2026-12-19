<?php
/**
 * @package Cnvrse_Lite
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages database migrations.
 */
class Cnvrse_Migration_Manager {

	/**
	 * @var string
	 */
	const DB_VERSION = '2.0.0';

	/**
	 * @var string
	 */
	const VERSION_OPTION = 'cnvrse_db_version';

	/**
	 * @var string
	 */
	const STATUS_OPTION = 'cnvrse_migration_status';

	/**
	 * @var Cnvrse_Migration_Manager|null
	 */
	private static $instance = null;

	/**
	 * @return Cnvrse_Migration_Manager
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		// Constructor is private for singleton.
	}

	/**
	 * Initialize migration manager.
	 * Called on plugins_loaded hook.
	 *
	 * @return void
	 */
	public function init() {
		// Check if migration is needed.
		add_action( 'admin_init', array( $this, 'maybe_run_migrations' ), 5 );

		// Add admin notice for migration status.
		add_action( 'admin_notices', array( $this, 'display_migration_notice' ) );

		// Handle AJAX migration progress (for large sites).
		add_action( 'wp_ajax_cnvrse_migration_progress', array( $this, 'ajax_migration_progress' ) );

		// Handle AJAX dismiss of migration notice.
		add_action( 'wp_ajax_cnvrse_dismiss_migration_notice', array( $this, 'ajax_dismiss_migration_notice' ) );

		// WP-Cron hook for batch migration.
		add_action( 'cnvrse_run_migration_batch', array( $this, 'run_migration_batch' ) );
	}

	/**
	 * Check if migrations are needed and run them.
	 *
	 * @return void
	 */
	public function maybe_run_migrations() {
		// Only run for admins.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get installed version.
		$installed_version = get_option( self::VERSION_OPTION, '1.0.0' );

		// Check if upgrade needed.
		if ( version_compare( $installed_version, self::DB_VERSION, '>=' ) ) {
			return;
		}

		// Check if migration is already in progress.
		$status = get_option( self::STATUS_OPTION );
		if ( $status && 'in_progress' === $status['status'] ) {
			// Continue batch migration.
			$this->continue_batch_migration();
			return;
		}

		// Start migration.
		$this->run_migrations( $installed_version );
	}

	/**
	 * Run all pending migrations.
	 *
	 * @param string $from_version Version migrating from.
	 * @return bool True on success.
	 */
	public function run_migrations( $from_version ) {
		// Set migration status.
		$this->set_status( 'in_progress', 'Starting migration...' );

		// Run migrations based on version.
		$success = true;

		// v2.0.0: Database normalization.
		if ( version_compare( $from_version, '2.0.0', '<' ) ) {
			$success = $this->migrate_to_2_0_0();
		}

		if ( $success ) {
			// Update version.
			update_option( self::VERSION_OPTION, self::DB_VERSION );
			$this->set_status( 'complete', 'Migration completed successfully.' );
		}

		return $success;
	}

	/**
	 * Migration to v2.0.0: Database normalization.
	 *
	 * Creates normalized tables and migrates data from postmeta.
	 *
	 * @return bool True on success.
	 */
	private function migrate_to_2_0_0() {
		global $wpdb;

		$this->set_status( 'in_progress', 'Creating normalized tables...' );

		// Step 1: Create tables.
		$tables_created = $this->create_normalized_tables();

		if ( ! $tables_created ) {
			$this->set_status( 'failed', 'Failed to create normalized tables.' );
			return false;
		}

		// Step 2: Check if data migration is needed.
		$conversation_count = $this->get_conversation_count();

		if ( 0 === $conversation_count ) {
			// No data to migrate - just mark as complete.
			$this->set_status( 'complete', 'Tables created. No data to migrate.' );
			return true;
		}

		// Step 3: For small datasets, migrate immediately.
		if ( $conversation_count <= 100 ) {
			$this->set_status( 'in_progress', 'Migrating conversation data...' );
			$migrated = $this->migrate_all_data();

			if ( $migrated ) {
				$this->set_status( 'complete', "Migrated {$conversation_count} conversations." );
				return true;
			} else {
				$this->set_status( 'failed', 'Data migration failed.' );
				return false;
			}
		}

		// Step 4: For large datasets, use batch migration.
		$this->set_status( 'in_progress', "Migrating {$conversation_count} conversations in batches..." );
		update_option( 'cnvrse_migration_offset', 0 );
		update_option( 'cnvrse_migration_total', $conversation_count );

		// Schedule first batch.
		if ( ! wp_next_scheduled( 'cnvrse_run_migration_batch' ) ) {
			wp_schedule_single_event( time() + 5, 'cnvrse_run_migration_batch' );
		}

		return true;
	}

	/**
	 * Create normalized database tables.
	 *
	 * @return bool True on success.
	 */
	private function create_normalized_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate  = $wpdb->get_charset_collate();
		$conv_table       = $wpdb->prefix . 'cnvrse_conversations';
		$meta_table       = $wpdb->prefix . 'cnvrse_conversation_meta';
		$max_index_length = 191;

		// Create conversations table.
		$sql_conv = "CREATE TABLE {$conv_table} (
			conversation_id bigint(20) unsigned NOT NULL,
			visitor_id varchar(255) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			ip varchar(45) DEFAULT NULL,
			user_agent varchar(250) DEFAULT NULL,
			source_url varchar(200) DEFAULT '',
			referrer text,
			first_seen datetime NOT NULL,
			last_activity datetime NOT NULL,
			first_seen_gmt datetime NOT NULL,
			last_activity_gmt datetime NOT NULL,
			closed_at datetime DEFAULT NULL,
			closed_by bigint(20) unsigned DEFAULT NULL,
			created_by bigint(20) unsigned DEFAULT NULL,
			meta json DEFAULT NULL,
			PRIMARY KEY  (conversation_id),
			KEY visitor_id (visitor_id({$max_index_length})),
			KEY status (status),
			KEY last_activity (last_activity),
			KEY last_activity_gmt (last_activity_gmt),
			KEY first_seen (first_seen),
			KEY first_seen_gmt (first_seen_gmt),
			KEY status_last_activity (status, last_activity),
			KEY status_last_activity_gmt (status, last_activity_gmt)
		) {$charset_collate};";

		dbDelta( $sql_conv );

		// Create conversation_meta table.
		$sql_meta = "CREATE TABLE {$meta_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			meta_key varchar(255) NOT NULL,
			meta_value longtext,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY meta_key (meta_key({$max_index_length})),
			KEY conv_meta_key (conversation_id,meta_key({$max_index_length}))
		) {$charset_collate};";

		dbDelta( $sql_meta );

		// Enhance messages table.
		$this->enhance_messages_table();

		// Verify tables were created.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$conv_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $conv_table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $meta_table ) );

		return $conv_exists && $meta_exists;
	}

	/**
	 * Enhance the messages table with new columns.
	 *
	 * @return void
	 */
	private function enhance_messages_table() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'cnvrse_messages';

		// Check if table exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );

		if ( ! $table_exists ) {
			return;
		}

		// Get existing columns.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_col( "DESCRIBE {$table_name}" );

		// Add created_at_gmt if missing.
		if ( ! in_array( 'created_at_gmt', $columns, true ) ) {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Intentional migration.
			$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN created_at_gmt datetime DEFAULT NULL AFTER created_at" );

			// Backfill GMT timestamps.
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "UPDATE {$table_name} SET created_at_gmt = CONVERT_TZ(created_at, @@session.time_zone, '+00:00') WHERE created_at_gmt IS NULL" );
		}

		// Add meta column if missing.
		if ( ! in_array( 'meta', $columns, true ) ) {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Intentional migration.
			$wpdb->query( "ALTER TABLE {$table_name} ADD COLUMN meta json DEFAULT NULL AFTER telegram_message_id" );
		}

		// Update sender ENUM to include 'bot'.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Intentional migration.
		$wpdb->query( "ALTER TABLE {$table_name} MODIFY COLUMN sender enum('visitor','admin','system','bot') DEFAULT 'visitor'" );
	}

	/**
	 * Get total conversation count.
	 *
	 * @return int
	 */
	private function get_conversation_count() {
		$counts = wp_count_posts( 'cnvrsation' );
		return (int) ( $counts->publish + $counts->draft + $counts->pending + $counts->private + $counts->trash );
	}

	/**
	 * Migrate all data at once (for small datasets).
	 *
	 * @return bool True on success.
	 */
	private function migrate_all_data() {
		$offset     = 0;
		$batch_size = 100;
		$migrated   = 0;

		while ( true ) {
			$result = $this->migrate_batch( $offset, $batch_size );

			if ( false === $result ) {
				return false;
			}

			if ( 0 === $result ) {
				break; // No more to migrate.
			}

			$migrated += $result;
			$offset   += $batch_size;
		}

		return true;
	}

	/**
	 * Migrate a batch of conversations.
	 *
	 * @param int $offset     Starting offset.
	 * @param int $batch_size Number to process.
	 * @return int|false Number migrated or false on error.
	 */
	private function migrate_batch( $offset, $batch_size = 100 ) {
		global $wpdb;

		$conv_table = $wpdb->prefix . 'cnvrse_conversations';
		$meta_table = $wpdb->prefix . 'cnvrse_conversation_meta';

		// Core fields mapping (postmeta key => table column).
		$core_fields = array(
			'ip'            => '_cnvrse_visitor_ip',
			'user_agent'    => '_cnvrse_user_agent',
			'source_url'    => '_cnvrse_current_page',
			'referrer'      => '_cnvrse_referrer',
			'first_seen'    => '_cnvrse_first_seen',
			'last_activity' => '_cnvrse_last_activity',
		);

		// Extended fields for meta table.
		$meta_fields = array(
			'visitor_email',
			'visitor_name',
			'visitor_phone',
			'visitor_city',
			'visitor_region',
			'visitor_country',
			'browser',
			'os',
			'device_type',
			'is_bot',
			'screen_resolution',
			'connection_type',
			'landing_page',
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'page_journey',
			'page_views',
			'scroll_depth',
			'cpu_cores',
			'device_memory',
			'touch_points',
			'has_battery',
			'battery_level',
			'battery_charging',
			'ua_platform',
			'ua_platform_version',
			'ua_architecture',
			'accept_language',
			'js_enabled',
			'wp_user_id',
			'satellite_user_id',
		);

		// Get batch of conversations.
		$conversations = get_posts(
			array(
				'post_type'      => 'cnvrsation',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		if ( empty( $conversations ) ) {
			return 0;
		}

		$migrated = 0;

		// Start transaction.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );

		foreach ( $conversations as $conv_id ) {
			try {
				// Get status from taxonomy.
				$terms  = wp_get_post_terms( $conv_id, 'cnvrse_status', array( 'fields' => 'slugs' ) );
				$status = ! empty( $terms ) && ! is_wp_error( $terms ) ? $terms[0] : 'open';

				// Get visitor_id.
				$visitor_id = get_post_meta( $conv_id, '_cnvrse_visitor_id', true );
				if ( empty( $visitor_id ) ) {
					$visitor_id = 'legacy_' . $conv_id;
				}

				// Build core data.
				$core_data = array(
					'conversation_id' => $conv_id,
					'visitor_id'      => $visitor_id,
					'status'          => $status,
				);

				// Add core fields.
				foreach ( $core_fields as $db_field => $meta_key ) {
					$value = get_post_meta( $conv_id, $meta_key, true );
					if ( '' !== $value && null !== $value ) {
						$core_data[ $db_field ] = $value;
					}
				}

				// Handle timestamps.
				$post = get_post( $conv_id );

				if ( empty( $core_data['first_seen'] ) ) {
					$core_data['first_seen']     = $post->post_date;
					$core_data['first_seen_gmt'] = $post->post_date_gmt;
				} else {
					$core_data['first_seen_gmt'] = get_gmt_from_date( $core_data['first_seen'] );
				}

				if ( empty( $core_data['last_activity'] ) ) {
					$core_data['last_activity']     = $core_data['first_seen'];
					$core_data['last_activity_gmt'] = $core_data['first_seen_gmt'];
				} else {
					$core_data['last_activity_gmt'] = get_gmt_from_date( $core_data['last_activity'] );
				}

				// Insert/update core data.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->replace( $conv_table, $core_data );

				// Insert meta fields.
				foreach ( $meta_fields as $meta_key ) {
					$full_key = '_cnvrse_' . $meta_key;
					$value    = get_post_meta( $conv_id, $full_key, true );

					if ( '' !== $value && null !== $value ) {
						// Check if exists.
						// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$exists = $wpdb->get_var(
							$wpdb->prepare(
								"SELECT id FROM {$meta_table} WHERE conversation_id = %d AND meta_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
								$conv_id,
								$meta_key
							)
						);

						$meta_data = array(
							'conversation_id' => $conv_id,
							'meta_key'        => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Custom meta table, indexed.
							'meta_value'      => maybe_serialize( $value ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Custom meta table, indexed.
						);

						if ( $exists ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
							$wpdb->update( $meta_table, $meta_data, array( 'id' => $exists ) );
						} else {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
							$wpdb->insert( $meta_table, $meta_data );
						}
					}
				}

				++$migrated;

			} catch ( Exception $e ) {
				// Log error to WordPress debug log.
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf( 'Cnvrse Migration Error [Conv %d]: %s', $conv_id, $e->getMessage() ) );
				}

				// Also store in options for admin display.
				$errors   = get_option( 'cnvrse_migration_errors', array() );
				$errors[] = "Conversation {$conv_id}: {$e->getMessage()}";
				update_option( 'cnvrse_migration_errors', $errors );
			}
		}

		// Commit transaction.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'COMMIT' );

		return $migrated;
	}

	/**
	 * Run migration batch via WP-Cron.
	 *
	 * @return void
	 */
	public function run_migration_batch() {
		$offset     = (int) get_option( 'cnvrse_migration_offset', 0 );
		$total      = (int) get_option( 'cnvrse_migration_total', 0 );
		$batch_size = 100;

		$migrated = $this->migrate_batch( $offset, $batch_size );

		if ( false === $migrated ) {
			$this->set_status( 'failed', 'Batch migration failed.' );
			delete_option( 'cnvrse_migration_offset' );
			delete_option( 'cnvrse_migration_total' );
			return;
		}

		$new_offset = $offset + $batch_size;
		update_option( 'cnvrse_migration_offset', $new_offset );

		// Update status.
		$progress = min( 100, round( ( $new_offset / max( $total, 1 ) ) * 100 ) );
		$this->set_status( 'in_progress', "Migrating data... {$progress}% complete." );

		if ( $new_offset < $total ) {
			// Schedule next batch.
			wp_schedule_single_event( time() + 5, 'cnvrse_run_migration_batch' );
		} else {
			// Migration complete.
			update_option( self::VERSION_OPTION, self::DB_VERSION );
			$this->set_status( 'complete', "Migration complete. {$total} conversations migrated." );
			delete_option( 'cnvrse_migration_offset' );
			delete_option( 'cnvrse_migration_total' );
		}
	}

	/**
	 * Continue batch migration if in progress.
	 *
	 * @return void
	 */
	private function continue_batch_migration() {
		$offset = get_option( 'cnvrse_migration_offset' );

		if ( false === $offset ) {
			return;
		}

		// Ensure cron is scheduled.
		if ( ! wp_next_scheduled( 'cnvrse_run_migration_batch' ) ) {
			wp_schedule_single_event( time() + 5, 'cnvrse_run_migration_batch' );
		}
	}

	/**
	 * Set migration status.
	 *
	 * @param string $status  Status: in_progress, complete, failed.
	 * @param string $message Status message.
	 * @return void
	 */
	private function set_status( $status, $message ) {
		update_option(
			self::STATUS_OPTION,
			array(
				'status'    => $status,
				'message'   => $message,
				'timestamp' => time(),
			)
		);
	}

	/**
	 * Display admin notice for migration status.
	 *
	 * @return void
	 */
	public function display_migration_notice() {
		$status = get_option( self::STATUS_OPTION );

		if ( ! $status ) {
			return;
		}

		// Only show for 24 hours after completion.
		if ( 'complete' === $status['status'] ) {
			if ( time() - $status['timestamp'] > DAY_IN_SECONDS ) {
				delete_option( self::STATUS_OPTION );
				return;
			}
		}

		// Determine notice class.
		switch ( $status['status'] ) {
			case 'in_progress':
				$class = 'notice-info';
				$icon  = '&#8987;'; // Hourglass.
				break;
			case 'complete':
				$class = 'notice-success';
				$icon  = '&#10004;'; // Checkmark.
				break;
			case 'failed':
				$class = 'notice-error';
				$icon  = '&#10006;'; // X mark.
				break;
			default:
				return;
		}

		$message = esc_html( $status['message'] );
		$nonce   = wp_create_nonce( 'cnvrse_dismiss_migration' );

		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible" id="cnvrse-migration-notice" data-nonce="' . esc_attr( $nonce ) . '">';
		echo '<p><strong>Cnvrse:</strong> ' . wp_kses_post( $icon ) . ' ' . esc_html( $message ) . '</p>';
		echo '</div>';

		// Inline JS to handle dismiss via AJAX.
		?>
		<script>
		jQuery(function($) {
			$(document).on('click', '#cnvrse-migration-notice .notice-dismiss', function() {
				var $notice = $('#cnvrse-migration-notice');
				$.post(ajaxurl, {
					action: 'cnvrse_dismiss_migration_notice',
					nonce: $notice.data('nonce')
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler to dismiss migration notice.
	 *
	 * @return void
	 */
	public function ajax_dismiss_migration_notice() {
		check_ajax_referer( 'cnvrse_dismiss_migration', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		delete_option( self::STATUS_OPTION );
		wp_send_json_success();
	}

	/**
	 * AJAX handler for migration progress.
	 *
	 * @return void
	 */
	public function ajax_migration_progress() {
		check_ajax_referer( 'cnvrse_migration', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$status = get_option( self::STATUS_OPTION );
		$offset = get_option( 'cnvrse_migration_offset', 0 );
		$total  = get_option( 'cnvrse_migration_total', 0 );

		wp_send_json_success(
			array(
				'status'   => $status ? $status['status'] : 'unknown',
				'message'  => $status ? $status['message'] : '',
				'offset'   => $offset,
				'total'    => $total,
				'progress' => $total > 0 ? round( ( $offset / $total ) * 100 ) : 0,
			)
		);
	}

	/**
	 * Check if migration is needed.
	 *
	 * @return bool
	 */
	public function needs_migration() {
		$installed = get_option( self::VERSION_OPTION, '1.0.0' );
		return version_compare( $installed, self::DB_VERSION, '<' );
	}

	/**
	 * Get current migration status.
	 *
	 * @return array|false
	 */
	public function get_status() {
		return get_option( self::STATUS_OPTION );
	}
}
