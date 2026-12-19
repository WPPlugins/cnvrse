<?php
/**
 * This file is part of Cnvrse Lite .
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cnvrse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get the storage provider instance
 *
 * @return Cnvrse_Storage_Provider
 */
function cnvrse_get_storage_provider() {
	static $provider = null;

	if ( null === $provider ) {
		// Allow Pro to override the storage provider.
		if ( has_filter( 'cnvrse_storage_provider' ) ) {
			$provider = apply_filters( 'cnvrse_storage_provider', null );
		} else {
			// Default to container resolution (TransientStorage for Lite).
			$provider = cnvrse_make( 'Cnvrse_Storage_Provider' );
		}
	}

	return $provider;
}

/**
 * Get Pro upgrade URL
 *
 * @return string
 */
function cnvrse_get_pro_url() {
	return apply_filters(
		'cnvrse_pro_upgrade_url',
		'https://cnvrse.com/pro?utm_source=lite&utm_medium=admin&utm_campaign=upgrade'
	);
}

/**
 * Get formatted conversation number (e.g., #251027.012)
 *
 * PERFORMANCE FIX: Now reads from repository meta (stored on creation)
 * Falls back to generation if meta doesn't exist (for backward compatibility)
 *
 * Format: #YYMMDD.XXX where XXX is the conversation count for that day
 *
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $created_date    Conversation creation date (optional, for generation fallback).
 * @return string Formatted conversation number.
 */
function cnvrse_get_conversation_number( $conversation_id, $created_date = null ) {
	$repo = Cnvrse_Conversation_Repository::instance();

	// Try to get from repository meta first (fast path).
	$chat_number = $repo->get_meta( $conversation_id, 'chat_number' );

	if ( ! empty( $chat_number ) ) {
		return $chat_number;
	}

	// Fallback: Generate and store (for backward compatibility with old conversations).
	$chat_number = cnvrse_generate_chat_number( $conversation_id, $created_date );

	// Store in repository for future requests.
	$repo->update_meta( $conversation_id, 'chat_number', $chat_number );

	return $chat_number;
}

/**
 * Generate chat number (internal function - called once per conversation)
 *
 * Format: #YYMMDD.CONVID.COUNT
 *
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository.
 *
 * @param int    $conversation_id Conversation ID.
 * @param string $created_date    Conversation creation date (optional).
 * @return string Formatted conversation number.
 */
function cnvrse_generate_chat_number( $conversation_id, $created_date = null ) {
	global $wpdb;

	$repo       = Cnvrse_Conversation_Repository::instance();
	$conv_table = $wpdb->prefix . 'cnvrse_conversations';

	// Get creation date from repository if not provided.
	if ( ! $created_date ) {
		$data         = $repo->get_by_id( $conversation_id );
		$created_date = $data ? $data['first_seen'] : current_time( 'mysql' );
	}

	// Format: YYMMDD.
	$date_part = gmdate( 'ymd', strtotime( $created_date ) );

	// Count conversations created on the same day (before this one).
	$date_start = gmdate( 'Y-m-d 00:00:00', strtotime( $created_date ) );
	$date_end   = gmdate( 'Y-m-d 23:59:59', strtotime( $created_date ) );

	// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$conv_table} WHERE first_seen BETWEEN %s AND %s AND conversation_id <= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$date_start,
			$date_end,
			$conversation_id
		)
	);

	$count = $count ? (int) $count : 1;

	// Format: XXX (3 digits, zero-padded).
	$count_part = str_pad( $count, 3, '0', STR_PAD_LEFT );

	// Format: #YYMMDD.CONVID.COUNT (e.g., #251028.69.016).
	return '#' . $date_part . '.' . $conversation_id . '.' . $count_part;
}

/**
 * Detect visitor tier based on message engagement and contact identification
 *
 * Tier hierarchy:
 * - Visitor: Browsing only, no messages sent (message_count = 0)
 * - Conversation: Has sent messages (message_count > 0) but no email/name captured
 * - User: Has email OR name captured (identified contact)
 *
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository.
 *
 * @param int $conversation_id Conversation ID.
 * @return string|false 'user', 'conversation', 'visitor', or false on error.
 */
function cnvrse_detect_visitor_tier( $conversation_id ) {
	// Validate conversation ID.
	if ( ! is_numeric( $conversation_id ) ) {
		return false;
	}

	$conversation_id = (int) $conversation_id;
	$repo            = Cnvrse_Conversation_Repository::instance();

	// Verify conversation exists in repository.
	if ( ! $repo->exists( $conversation_id ) ) {
		return false;
	}

	// Get REAL message count to determine engagement level.
	// Excludes system messages like "Visitor returned" which don't indicate engagement.
	$db            = Cnvrse_Database::instance();
	$message_count = $db->get_real_message_count( $conversation_id );

	// Get contact identification from repository.
	$email_meta = $repo->get_meta( $conversation_id, 'visitor_email' );
	$email      = $email_meta ? $email_meta : '';
	$name_meta  = $repo->get_meta( $conversation_id, 'visitor_name' );
	$name       = $name_meta ? $name_meta : '';

	// Tier 1: Visitor (browsing only, no messages sent).
	if ( 0 === $message_count ) {
		return 'visitor';
	}

	// Tier 2: Conversation (has engaged but not identified).
	if ( empty( $email ) && empty( $name ) ) {
		return 'conversation';
	}

	// Tier 3: User (identified contact with email or name).
	return 'user';
}

/**
 * Get unread message count for conversation
 *
 * @param int $conversation_id Conversation post ID.
 * @return int Unread count.
 */
function cnvrse_get_unread_count( $conversation_id ) {
	// Add capability check.
	if ( ! current_user_can( 'manage_options' ) ) {
		return 0;
	}

	// Use existing Database class method.
	$db = Cnvrse_Database::instance();
	return (int) $db->get_unread_count( $conversation_id );
}

/**
 * Update last activity timestamp for conversation
 *
 * Universal function that works for both local and satellite conversations.
 * Updates last_activity field in custom table.
 *
 * This function is called automatically on:
 * - Message sent (visitor or admin)
 * - Page view tracked
 * - Chat started
 * - Session ended
 *
 * @since 0.9.13
 * @since 2.0.0 Uses Cnvrse_Conversation_Repository.
 *
 * @param int $conversation_id Conversation ID.
 * @return bool True on success, false on failure.
 */
function cnvrse_update_last_activity( $conversation_id ) {
	// Validate conversation ID.
	if ( empty( $conversation_id ) || ! is_numeric( $conversation_id ) ) {
		return false;
	}

	$conversation_id = (int) $conversation_id;
	$repo            = Cnvrse_Conversation_Repository::instance();

	// Verify conversation exists.
	if ( ! $repo->exists( $conversation_id ) ) {
		return false;
	}

	// Update last activity in repository (handles both local and GMT timestamps).
	$result = $repo->update_last_activity( $conversation_id );

	return $result;
}
