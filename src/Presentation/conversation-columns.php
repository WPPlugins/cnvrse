<?php
/**
 * This file is part of Cnvrse Lite .
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 */



if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render conversation column content
 *
 * @param string $column Column name
 * @param int    $post_id Post ID
 */
function cnvrse_render_conversation_column( $column, $post_id ) {
	switch ( $column ) {
		case 'cnvrse_visitor':
			cnvrse_render_visitor_column( $post_id );
			break;

		case 'cnvrse_messages':
			cnvrse_render_messages_column( $post_id );
			break;

		case 'cnvrse_status':
			cnvrse_render_status_column( $post_id );
			break;
	}
}

/**
 * Render visitor column
 *
 * @param int $post_id Post ID
 */
function cnvrse_render_visitor_column( $post_id ) {
	// Fix: Ensure null values are converted to empty strings.
	$repo         = Cnvrse_Conversation_Repository::instance();
	$visitor_name = $repo->get_meta( $post_id, '_cnvrse_visitor_name' ) ?? '';
	$visitor_city = $repo->get_meta( $post_id, '_cnvrse_visitor_city' ) ?? '';

	if ( $visitor_city ) {
		echo '<span class="dashicons dashicons-location cnvrse-text-muted"></span> ';
		echo esc_html( $visitor_city );
	} elseif ( $visitor_name ) {
		echo esc_html( $visitor_name );
	} else {
		echo '<span class="cnvrse-text-muted">' . esc_html__( 'Anonymous', 'cnvrse' ) . '</span>';
	}
}

/**
 * Render messages column
 *
 * MEMORY FIX: Use get_message_count() instead of loading all messages
 *
 * @param int $post_id Post ID
 */
function cnvrse_render_messages_column( $post_id ) {
	$db    = Cnvrse_Database::instance();
	$count = $db->get_message_count( $post_id ); // Efficient count without loading messages.

	echo '<span class="cnvrse-message-count">' . esc_html( $count ) . '</span>';
}

/**
 * Render status column
 *
 * @param int $post_id Post ID
 */
function cnvrse_render_status_column( $post_id ) {
	$repo   = Cnvrse_Conversation_Repository::instance();
	$conv   = $repo->get_by_id( $post_id );
	$status = $conv['status'] ?? 'open';

	$status_labels = array(
		'open'    => __( 'Open', 'cnvrse' ),
		'pending' => __( 'Pending', 'cnvrse' ),
		'closed'  => __( 'Closed', 'cnvrse' ),
	);

	$label = $status_labels[ $status ] ?? ucfirst( $status );

	?>
	<div class="cnvrse-status-buttons-inline" data-post-id="<?php echo esc_attr( $post_id ); ?>">
		<button
			type="button"
			class="cnvrse-status-btn-inline <?php echo 'open' === $status ? 'active' : ''; ?>"
			data-status="open"
			title="<?php esc_attr_e( 'Mark as Open', 'cnvrse' ); ?>"
		>
			<span class="dashicons dashicons-yes-alt"></span>
		</button>
		<button
			type="button"
			class="cnvrse-status-btn-inline <?php echo 'pending' === $status ? 'active' : ''; ?>"
			data-status="pending"
			title="<?php esc_attr_e( 'Mark as Pending', 'cnvrse' ); ?>"
		>
			<span class="dashicons dashicons-clock"></span>
		</button>
		<button
			type="button"
			class="cnvrse-status-btn-inline <?php echo 'closed' === $status ? 'active' : ''; ?>"
			data-status="closed"
			title="<?php esc_attr_e( 'Mark as Closed', 'cnvrse' ); ?>"
		>
			<span class="dashicons dashicons-lock"></span>
		</button>
	</div>
	<?php
}
