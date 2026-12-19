<?php
/**
 * Conversation Hooks Class
 *
 * Handles conversation CPT, taxonomy, and cron hooks.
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
 * Class Cnvrse_Conversation_Hooks
 *
 * Registers conversation post type, taxonomy, and related hooks.
 */
final class Cnvrse_Conversation_Hooks {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Conversation_Hooks|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_Conversation_Hooks
	 */
	public static function instance(): Cnvrse_Conversation_Hooks {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 */
	private function __construct() {
		// CPT and taxonomy (priority 0 for taxonomy).
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomy' ), 0 );

		// Cleanup.
		add_action( 'before_delete_post', array( $this, 'delete_conversation_data' ) );

		// Admin columns.
		add_filter( 'manage_cnvrsation_posts_columns', array( $this, 'add_custom_columns' ) );
		add_action( 'manage_cnvrsation_posts_custom_column', array( $this, 'render_custom_column' ), 10, 2 );
		add_filter( 'manage_edit-cnvrsation_sortable_columns', array( $this, 'make_columns_sortable' ) );

		// Cron.
		add_action( 'cnvrse_auto_close_conversations', array( $this, 'auto_close_conversations' ) );
		add_action( 'init', array( $this, 'schedule_auto_close_cron' ) );
		add_action( 'init', array( $this, 'schedule_inactive_check_cron' ) );
		add_action( 'init', array( $this, 'register_cron_intervals' ), 0 );
		add_action( 'cnvrse_check_inactive_visitors', array( $this, 'check_inactive_visitors' ) );
		add_action( 'cnvrse_discord_poll', array( $this, 'execute_discord_poll' ) );
	}

	/**
	 * Register conversation custom post type.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Cnvrsations', 'cnvrse' ),
			'singular_name'      => __( 'Conversation', 'cnvrse' ),
			'menu_name'          => __( 'Conversations', 'cnvrse' ),
			'add_new'            => __( 'Add New', 'cnvrse' ),
			'add_new_item'       => __( 'Add New Conversation', 'cnvrse' ),
			'edit_item'          => __( 'View Conversation', 'cnvrse' ),
			'new_item'           => __( 'New Conversation', 'cnvrse' ),
			'view_item'          => __( 'View Conversation', 'cnvrse' ),
			'search_items'       => __( 'Search Conversations', 'cnvrse' ),
			'not_found'          => __( 'No conversations found', 'cnvrse' ),
			'not_found_in_trash' => __( 'No conversations found in trash', 'cnvrse' ),
			'all_items'          => __( 'All Cnvrsations', 'cnvrse' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'query_var'          => true,
			'rewrite'            => false,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'hierarchical'       => false,
			'supports'           => array( 'title' ),
			'show_in_rest'       => false,
			'capabilities'       => array(
				'create_posts' => 'do_not_allow',
			),
			'map_meta_cap'       => true,
		);

		register_post_type( 'cnvrsation', $args );
	}

	/**
	 * Register conversation status taxonomy.
	 *
	 * @return void
	 */
	public function register_taxonomy(): void {
		$labels = array(
			'name'          => __( 'Status', 'cnvrse' ),
			'singular_name' => __( 'Status', 'cnvrse' ),
			'search_items'  => __( 'Search Status', 'cnvrse' ),
			'all_items'     => __( 'All Status', 'cnvrse' ),
			'edit_item'     => __( 'Edit Status', 'cnvrse' ),
			'update_item'   => __( 'Update Status', 'cnvrse' ),
			'add_new_item'  => __( 'Add New Status', 'cnvrse' ),
			'new_item_name' => __( 'New Status Name', 'cnvrse' ),
			'menu_name'     => __( 'Status', 'cnvrse' ),
		);

		$args = array(
			'labels'            => $labels,
			'public'            => false,
			'show_ui'           => false,
			'show_admin_column' => true,
			'query_var'         => true,
			'rewrite'           => false,
			'hierarchical'      => false,
			'show_in_rest'      => false,
		);

		register_taxonomy( 'cnvrse_status', array( 'cnvrsation' ), $args );

		// Add default terms.
		$default_terms = array(
			'open'         => __( 'Open', 'cnvrse' ),
			'pending'      => __( 'Pending', 'cnvrse' ),
			'closed'       => __( 'Closed', 'cnvrse' ),
			'visitor_left' => __( 'Visitor Left', 'cnvrse' ),
		);

		foreach ( $default_terms as $slug => $name ) {
			if ( ! term_exists( $slug, 'cnvrse_status' ) ) {
				wp_insert_term( $name, 'cnvrse_status', array( 'slug' => $slug ) );
			}
		}
	}

	/**
	 * Delete conversation data when post is deleted.
	 *
	 * @param int $post_id Post ID being deleted.
	 * @return void
	 */
	public function delete_conversation_data( $post_id ): void {
		$post = get_post( $post_id );

		if ( $post && 'cnvrsation' === $post->post_type ) {
			Cnvrse_Conversation_Manager::instance()->delete_conversation( $post_id );
		}
	}

	/**
	 * Add custom columns to conversation list.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string> Modified columns.
	 */
	public function add_custom_columns( $columns ): array {
		return array(
			'cb'              => $columns['cb'],
			'cnvrse_id'       => __( 'ID', 'cnvrse' ),
			'title'           => $columns['title'],
			'cnvrse_visitor'  => __( 'Visitor', 'cnvrse' ),
			'cnvrse_messages' => __( 'Messages', 'cnvrse' ),
			'cnvrse_status'   => __( 'Status', 'cnvrse' ),
			'date'            => $columns['date'],
		);
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column Column name.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_custom_column( $column, $post_id ): void {
		cnvrse_render_conversation_column( $column, $post_id );
	}

	/**
	 * Make columns sortable.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string> Modified sortable columns.
	 */
	public function make_columns_sortable( $columns ): array {
		$columns['cnvrse_id']       = 'ID';
		$columns['cnvrse_messages'] = 'cnvrse_messages';
		return $columns;
	}

	/**
	 * Auto-close inactive conversations (daily cron).
	 *
	 * @return void
	 */
	public function auto_close_conversations(): void {
		$hours_inactive = apply_filters( 'cnvrse_auto_close_hours', 24 );
		$manager        = Cnvrse_Conversation_Manager::instance();
		$manager->auto_close_inactive( $hours_inactive );
	}

	/**
	 * Schedule auto-close cron if not scheduled.
	 *
	 * @return void
	 */
	public function schedule_auto_close_cron(): void {
		if ( ! wp_next_scheduled( 'cnvrse_auto_close_conversations' ) ) {
			wp_schedule_event( time(), 'daily', 'cnvrse_auto_close_conversations' );
		}
	}

	/**
	 * Schedule inactive visitor check cron if not scheduled.
	 *
	 * @return void
	 */
	public function schedule_inactive_check_cron(): void {
		if ( ! wp_next_scheduled( 'cnvrse_check_inactive_visitors' ) ) {
			wp_schedule_event( time(), 'cnvrse_two_minutes', 'cnvrse_check_inactive_visitors' );
		}
	}

	/**
	 * Register custom schedules only after WordPress translation loading is safe.
	 *
	 * @return void
	 */
	public function register_cron_intervals(): void {
		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );
	}

	/**
	 * Register custom cron interval for 2 minutes.
	 *
	 * @param array<string, array{interval:int, display:string}> $schedules Existing schedules.
	 * @return array<string, array{interval:int, display:string}> Modified schedules.
	 */
	public function add_cron_intervals( $schedules ): array {
		$schedules['cnvrse_two_minutes']    = array(
			'interval' => 120,
			'display'  => __( 'Every 2 Minutes', 'cnvrse' ),
		);
		$schedules['cnvrse_thirty_seconds'] = array(
			'interval' => 30,
			'display'  => __( 'Every 30 Seconds', 'cnvrse' ),
		);
		return $schedules;
	}

	/**
	 * Mark inactive visitors as "left" after 5 minutes of no activity.
	 *
	 * @return void
	 */
	public function check_inactive_visitors(): void {
		global $wpdb;

		$five_minutes_ago = gmdate( 'Y-m-d H:i:s', time() - ( 5 * 60 ) );
		$conv_table       = $wpdb->prefix . 'cnvrse_conversations';

		// Query conversations table directly for inactive open conversations.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$inactive_conversations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT conversation_id FROM {$conv_table}
				WHERE status = 'open'
				AND last_activity < %s
				LIMIT 100",
				$five_minutes_ago
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! empty( $inactive_conversations ) ) {
			$manager = Cnvrse_Conversation_Manager::instance();
			foreach ( $inactive_conversations as $conversation ) {
				$manager->update_status( $conversation->conversation_id, 'visitor_left' );
			}
		}
	}

	/**
	 * Execute Discord poll (cron callback).
	 *
	 * @return void
	 */
	public function execute_discord_poll(): void {
		if ( ! class_exists( 'Cnvrse_Discord' ) || ! Cnvrse_Discord::is_connected() ) {
			return;
		}

		$service = new Cnvrse_Discord_Poll_Service();
		$service->poll();
	}
}
