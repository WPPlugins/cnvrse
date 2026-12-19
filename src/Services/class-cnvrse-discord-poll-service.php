<?php
/**
 * Discord Poll Service.
 *
 * @package Cnvrse
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cnvrse_Discord_Poll_Service class
 */
class Cnvrse_Discord_Poll_Service {

	/**
	 * Poll Discord for new messages and process admin replies.
	 *
	 * @return array Result with 'processed' count.
	 */
	public function poll() {
		if ( ! Cnvrse_Discord::is_connected() ) {
			return array( 'processed' => 0, 'reason' => 'not_connected' );
		}

		// Transient lock prevents overlapping polls.
		$lock_key = 'cnvrse_discord_polling';
		if ( get_transient( $lock_key ) ) {
			return array( 'processed' => 0, 'reason' => 'already_polling' );
		}
		set_transient( $lock_key, 1, 60 );

		$discord  = Cnvrse_Discord::instance();
		$messages = $discord->fetch_new_messages();

		if ( empty( $messages ) ) {
			delete_transient( $lock_key );
			return array( 'processed' => 0 );
		}

		$bot_user_id = $discord->get_bot_user_id();
		$processed   = 0;
		$highest_id  = '';

		// Discord returns messages newest-first. Process oldest-first.
		$messages = array_reverse( $messages );

		foreach ( $messages as $msg ) {
			$msg_id = $msg['id'] ?? '';

			// Track highest message ID for next poll.
			// Use strcmp for snowflake comparison (numeric strings of same length).
			if ( empty( $highest_id ) || strcmp( $msg_id, $highest_id ) > 0 ) {
				$highest_id = $msg_id;
			}

			// Skip bot messages (including our own embed notifications).
			$author    = $msg['author'] ?? array();
			$is_bot    = $author['bot'] ?? false;
			$author_id = $author['id'] ?? '';

			if ( $is_bot || $author_id === $bot_user_id ) {
				continue;
			}

			// Skip empty messages (attachments-only, embeds-only, etc).
			$text = $msg['content'] ?? '';
			if ( empty( trim( $text ) ) ) {
				continue;
			}

			// Route: threads add-on injects _cnvrse_conversation_id directly.
			// Default: look up visitor via channel mapping (last-writer-wins).
			$conversation_id = 0;
			$visitor_id      = '';
			$repo            = Cnvrse_Conversation_Repository::instance();

			if ( ! empty( $msg['_cnvrse_conversation_id'] ) ) {
				// Thread-based routing (injected by Cnvrse Discord Threads add-on).
				$conversation_id = (int) $msg['_cnvrse_conversation_id'];
				$conv_data       = $repo->get_by_id( $conversation_id );
				$visitor_id      = $conv_data ? ( $conv_data['visitor_id'] ?? '' ) : '';
			} else {
				// Channel-based routing (default, last-writer-wins).
				$channel_id = $msg['channel_id'] ?? '';
				$visitor_id = get_option( 'cnvrse_discord_channel_' . $channel_id, '' );

				if ( ! empty( $visitor_id ) ) {
					$conversations = $repo->get_by_visitor_id( $visitor_id, 1 );
					if ( ! empty( $conversations ) ) {
						$conversation_id = $conversations[0]['conversation_id'];
					}
				}
			}

			if ( empty( $conversation_id ) || empty( $visitor_id ) ) {
				continue;
			}

			// Insert as admin reply.
			$db = Cnvrse_Database::instance();
			$db->insert_message(
				array(
					'conversation_id' => $conversation_id,
					'visitor_id'      => $visitor_id,
					'message'         => sanitize_text_field( $text ),
					'sender'          => 'admin',
					'created_at'      => Cnvrse_Timezone_Helper::get_utc_timestamp(),
				)
			);

			$repo->update_last_activity( $conversation_id );

			if ( class_exists( 'Cnvrse_Stats' ) ) {
				Cnvrse_Stats::track_discord_reply();
			}

			++$processed;
		}

		// Update the last processed message ID.
		if ( ! empty( $highest_id ) ) {
			$discord->update_last_message_id( $highest_id );
		}

		delete_transient( $lock_key );

		return array( 'processed' => $processed );
	}
}
