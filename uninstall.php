<?php
/**
 * Cnvrse Lite Uninstall
 *
 * Fired when the plugin is uninstalled via WordPress admin.
 * Removes all plugin data from the database.
 *
 * @package Cnvrse
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Security check: Ensure user has proper permissions.
if ( ! current_user_can( 'activate_plugins' ) ) {
	exit;
}

/**
 * Delete plugin database tables.
 *
 * Drops all custom tables created by the plugin:
 * - wp_cnvrse_messages (chat messages)
 * - wp_cnvrse_conversations (normalized conversation data, v2.0+)
 * - wp_cnvrse_conversation_meta (extended conversation metadata, v2.0+)
 */
function cnvrse_uninstall_delete_table() {
	global $wpdb;

	// List of all plugin tables (order matters for foreign key constraints).
	$tables = array(
		$wpdb->prefix . 'cnvrse_conversation_meta', // Meta table first (references conversations).
		$wpdb->prefix . 'cnvrse_conversations',     // Conversations table.
		$wpdb->prefix . 'cnvrse_messages',          // Messages table.
	);

	foreach ( $tables as $table_name ) {
		$table_name = esc_sql( $table_name );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Intentional schema change during uninstall. Table name is safely prefixed and escaped.
		$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
	}
}

/**
 * Delete all conversation posts and their meta
 */
function cnvrse_uninstall_delete_posts() {
	global $wpdb;

	// Get all conversation post IDs.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables require direct queries
	$post_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
			'cnvrsation'
		)
	);

	if ( ! empty( $post_ids ) ) {
		foreach ( $post_ids as $post_id ) {
			// Delete all post meta.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->postmeta} WHERE post_id = %d",
					$post_id
				)
			);

			// Delete the post.
			wp_delete_post( $post_id, true );
		}
	}

	// Clean up any orphaned post meta (just in case).
	$wpdb->query(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_cnvrse_%'"
	);
}

/**
 * Delete plugin options
 */
function cnvrse_uninstall_delete_options() {
	$sdk_bootstrap = __DIR__ . '/includes/signls/sdk.php';
	if ( is_file( $sdk_bootstrap ) ) {
		require_once $sdk_bootstrap;
		if ( class_exists( 'Signls\\Sdk\\V1\\CounterStore' ) ) {
			\Signls\Sdk\V1\CounterStore::delete_product( 'cnvrse' );
		}
	}

	// Delete grouped options (v1.6.0+).
	delete_option( 'cnvrse' );           // Unified option (stats, telemetry, lifecycle).
	delete_option( 'cnvrse_widget' );    // Widget settings.
	delete_option( 'cnvrse_teaser' );    // Teaser settings.
	delete_option( 'cnvrse_telegram' );  // Telegram settings.
	delete_option( 'cnvrse_pro' );       // Pro settings.

	// Delete migration-related options (v2.0+).
	delete_option( 'cnvrse_migration_assessment' ); // Pre-migration assessment data.
	delete_option( 'cnvrse_migration_offset' );     // Batch migration progress.
	delete_option( 'cnvrse_migration_errors' );     // Migration error log.

	// Delete legacy standalone options (pre-1.6.0).
	delete_option( 'cnvrse_telegram_bot_token' );
	delete_option( 'cnvrse_telegram_chat_id' );
	delete_option( 'cnvrse_telegram_bot_validated' );
	delete_option( 'cnvrse_telegram_bot_name' );
	delete_option( 'cnvrse_telegram_bot_username' );
	delete_option( 'cnvrse_telegram_bot_validated_at' );
	delete_option( 'cnvrse_telegram_chat_validated' );
	delete_option( 'cnvrse_telegram_chat_validated_at' );
	delete_option( 'cnvrse_enable_chat' );
	delete_option( 'cnvrse_chat_title' );
	delete_option( 'cnvrse_chat_subtitle' );
	delete_option( 'cnvrse_welcome_message' );
	delete_option( 'cnvrse_primary_color' );
	delete_option( 'cnvrse_widget_color' );
	delete_option( 'cnvrse_agent_picture_id' );
	delete_option( 'cnvrse_teaser_greeting' );
	delete_option( 'cnvrse_teaser_message' );
	delete_option( 'cnvrse_teaser_top' );
	delete_option( 'cnvrse_teaser_bottom' );
	delete_option( 'cnvrse_pro_version' );
	delete_option( 'cnvrse_hub_migration_date' );
	delete_option( 'cnvrse_hub_url' );
	delete_option( 'cnvrse_last_weekly_run' );
	delete_option( 'cnvrse_signls_sdk_migration_version' );
	delete_option( 'signls_sdk_v1_' . substr( hash( 'sha256', 'cnvrse' ), 0, 12 ) );

	// Delete any remaining cnvrse_* options.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE 'cnvrse_%'"
	);

	// Delete any activation transients.
	delete_transient( 'cnvrse_activation_redirect' );
}

/**
 * Delete plugin transients
 */
function cnvrse_uninstall_delete_transients() {
	global $wpdb;

	// Delete all transients with cnvrse prefix.
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		WHERE option_name LIKE '_transient_cnvrse_%'
		OR option_name LIKE '_transient_timeout_cnvrse_%'"
	);

	// For multisite, delete site transients too.
	if ( is_multisite() ) {
		$wpdb->query(
			"DELETE FROM {$wpdb->sitemeta}
			WHERE meta_key LIKE '_site_transient_cnvrse_%'
			OR meta_key LIKE '_site_transient_timeout_cnvrse_%'"
		);
	}
}

/**
 * Unregister taxonomies
 */
function cnvrse_uninstall_delete_taxonomies() {
	global $wpdb;

	$taxonomies = array( 'cnvrse_status', 'cnvrse_sentiment' );

	foreach ( $taxonomies as $taxonomy ) {
		// Get all terms.
		$terms = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, tt.term_taxonomy_id
				FROM {$wpdb->terms} AS t
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON t.term_id = tt.term_id
				WHERE tt.taxonomy = %s",
				$taxonomy
			)
		);

		if ( ! empty( $terms ) ) {
			foreach ( $terms as $term ) {
				// Delete term relationships.
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d",
						$term->term_taxonomy_id
					)
				);

				// Delete term taxonomy.
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d",
						$term->term_taxonomy_id
					)
				);

				// Delete term.
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$wpdb->terms} WHERE term_id = %d",
						$term->term_id
					)
				);
			}
		}
	}

	// Clean up term meta if any.
	$wpdb->query(
		"DELETE FROM {$wpdb->termmeta}
		WHERE term_id NOT IN (SELECT term_id FROM {$wpdb->terms})"
	);
}

/**
 * Delete cron jobs
 */
function cnvrse_uninstall_delete_cron() {
	$signls_hash = substr( hash( 'sha256', 'cnvrse' ), 0, 12 );
	wp_clear_scheduled_hook( 'signls_sdk_v1_' . $signls_hash . '_routine' );
	wp_clear_scheduled_hook( 'signls_sdk_v1_' . $signls_hash . '_refresh' );

	// Remove scheduled auto-close cron job.
	$timestamp = wp_next_scheduled( 'cnvrse_auto_close_conversations' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'cnvrse_auto_close_conversations' );
	}

	// Remove any other scheduled events with cnvrse prefix.
	$crons = _get_cron_array();
	if ( ! empty( $crons ) ) {
		foreach ( $crons as $timestamp => $cron ) {
			if ( ! empty( $cron ) ) {
				foreach ( $cron as $hook => $events ) {
					if ( strpos( $hook, 'cnvrse_' ) === 0 ) {
						foreach ( $events as $event ) {
							wp_unschedule_event( $timestamp, $hook, $event['args'] );
						}
					}
				}
			}
		}
	}
}

/**
 * Clear any cached data
 */
function cnvrse_uninstall_clear_cache() {
	// Flush rewrite rules.
	flush_rewrite_rules();

	// Clear WordPress object cache.
	wp_cache_flush();
}

// ============================================================================
// Execute Uninstall.
// ============================================================================

// Delete database table.
cnvrse_uninstall_delete_table();

// Delete all posts and post meta.
cnvrse_uninstall_delete_posts();

// Delete plugin options.
cnvrse_uninstall_delete_options();

// Delete transients.
cnvrse_uninstall_delete_transients();

// Delete taxonomies and terms.
cnvrse_uninstall_delete_taxonomies();

// Delete cron jobs.
cnvrse_uninstall_delete_cron();

// Clear cache.
cnvrse_uninstall_clear_cache();
