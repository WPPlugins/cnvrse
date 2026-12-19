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
 * Render chat widget HTML
 */
function cnvrse_render_chat_widget() {
	// Load from grouped options.
	$widget = get_option( 'cnvrse_widget', array() );
	$teaser = get_option( 'cnvrse_teaser', array() );

	$title           = $widget['title'] ?? __( 'Chat with us', 'cnvrse' );
	$subtitle        = $widget['subtitle'] ?? __( 'Ask us anything', 'cnvrse' );
	$welcome_message = $widget['welcome'] ?? __( 'Hi! How can we help you today?', 'cnvrse' );
	$primary_color   = $widget['widget_color'] ?? '#1a212b';
	$teaser_top      = $teaser['suggestion_top'] ?? __( 'Chat with Sales', 'cnvrse' );
	$teaser_bottom   = $teaser['suggestion_bottom'] ?? __( "I'm a Paying Customer & Need Help", 'cnvrse' );
	$teaser_greeting = $teaser['greeting'] ?? __( 'Hi there', 'cnvrse' );
	$teaser_message  = $teaser['message'] ?? __( 'Let us know if you have any questions, we are here to help.', 'cnvrse' );

	// Parse RGB from hex color.
	$rgb = sscanf( $primary_color, '#%02x%02x%02x' );

	// Calculate gradient start (lighter - add 25 to each RGB).
	$gradient_start_r = min( 255, $rgb[0] + 25 );
	$gradient_start_g = min( 255, $rgb[1] + 25 );
	$gradient_start_b = min( 255, $rgb[2] + 25 );
	$gradient_start   = sprintf( '#%02x%02x%02x', $gradient_start_r, $gradient_start_g, $gradient_start_b );

	// Calculate gradient end (darker - subtract 16 from each RGB).
	$gradient_end_r = max( 0, $rgb[0] - 16 );
	$gradient_end_g = max( 0, $rgb[1] - 16 );
	$gradient_end_b = max( 0, $rgb[2] - 16 );
	$gradient_end   = sprintf( '#%02x%02x%02x', $gradient_end_r, $gradient_end_g, $gradient_end_b );

	// Calculate hover color (same as gradient end for consistency).
	$hover_color = $gradient_end;

	// Calculate visitor bubble color with 3% opacity (very light tint).
	$bubble_visitor_color = sprintf(
		'rgba(%d, %d, %d, 0.03)',
		$rgb[0],
		$rgb[1],
		$rgb[2]
	);

	?>
	<!-- Apply user's custom primary color with auto-calculated gradient -->
	<style type="text/css">
		:root {
			--cnvrse-primary: <?php echo esc_attr( $primary_color ); ?>;
			--cnvrse-primary-hover: <?php echo esc_attr( $hover_color ); ?>;
			--cnvrse-green-start: <?php echo esc_attr( $gradient_start ); ?>;
			--cnvrse-green-end: <?php echo esc_attr( $gradient_end ); ?>;
			--cnvrse-bubble-visitor: <?php echo esc_attr( $bubble_visitor_color ); ?>;
		}
		/* Use dark text for light background visitor bubbles */
		.cnvrse-message-visitor .cnvrse-message-bubble {
			color: #2c3e50 !important;
		}
	</style>

	<div id="cnvrse-chat-widget" data-visitor-id="">
		<!-- Chat Launcher Button -->
		<button id="cnvrse-chat-launcher" class="cnvrse-launcher" aria-label="<?php esc_attr_e( 'Open chat', 'cnvrse' ); ?>">
			<svg class="cnvrse-launcher-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
				<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
			</svg>
			<span class="cnvrse-unread-badge">0</span>
		</button>

		<!-- Proactive Teaser Card -->
		<div id="cnvrse-teaser" class="cnvrse-teaser">
			<button class="cnvrse-teaser-close" aria-label="<?php esc_attr_e( 'Dismiss', 'cnvrse' ); ?>">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
					<line x1="18" y1="6" x2="6" y2="18"></line>
					<line x1="6" y1="6" x2="18" y2="18"></line>
				</svg>
			</button>

			<div class="cnvrse-teaser-content">
				<div class="cnvrse-teaser-header">
					<img src="<?php echo esc_url( CNVRSE_URL . 'assets/images/cnvrse-icon.jpg' ); ?>" alt="<?php esc_attr_e( 'Cnvrse', 'cnvrse' ); ?>" class="cnvrse-teaser-icon">
					<div class="cnvrse-teaser-text">
						<h4 class="cnvrse-teaser-greeting"><?php echo esc_html( $teaser_greeting ); ?> 👋</h4>
						<p class="cnvrse-teaser-message"><?php echo esc_html( $teaser_message ); ?></p>
					</div>
				</div>

				<div class="cnvrse-teaser-buttons">
					<button id="cnvrse-teaser-sales" class="cnvrse-teaser-btn cnvrse-teaser-btn-primary">
						<?php echo esc_html( $teaser_top ); ?>
					</button>
					<button id="cnvrse-teaser-customer" class="cnvrse-teaser-btn cnvrse-teaser-btn-secondary">
						<?php echo esc_html( $teaser_bottom ); ?>
					</button>
				</div>
			</div>
		</div>

		<!-- Chat Window -->
		<div id="cnvrse-chat-window" class="cnvrse-window cnvrse-hidden">
			<!-- Header -->
			<div class="cnvrse-header">
				<img src="<?php echo esc_url( CNVRSE_URL . 'assets/images/cnvrse-icon.jpg' ); ?>" alt="<?php esc_attr_e( 'Cnvrse', 'cnvrse' ); ?>" class="cnvrse-header-icon">
				<div class="cnvrse-header-content">
					<h3 class="cnvrse-title"><?php echo esc_html( $title ); ?></h3>
					<p class="cnvrse-subtitle"><?php echo esc_html( $subtitle ); ?></p>
				</div>
				<button class="cnvrse-close-btn" aria-label="<?php esc_attr_e( 'Close chat', 'cnvrse' ); ?>">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
						<line x1="18" y1="6" x2="6" y2="18"></line>
						<line x1="6" y1="6" x2="18" y2="18"></line>
					</svg>
				</button>
			</div>

			<!-- Messages Container -->
			<div class="cnvrse-messages" id="cnvrse-messages">
				<!-- Welcome message -->
				<div class="cnvrse-message cnvrse-message-admin">
					<div class="cnvrse-message-bubble">
						<?php echo esc_html( $welcome_message ); ?>
					</div>
					<div class="cnvrse-message-time"><?php esc_html_e( 'just now', 'cnvrse' ); ?></div>
				</div>

				<!-- Customer Support Form (Hidden by default, shown when "Paying Customer" clicked) -->
				<div id="cnvrse-customer-form-container" class="cnvrse-customer-form-container">
					<div class="cnvrse-message cnvrse-message-admin">
						<div class="cnvrse-message-bubble">
							<?php esc_html_e( 'Please provide your information so we can better assist you:', 'cnvrse' ); ?>
						</div>
					</div>

					<form id="cnvrse-customer-form" class="cnvrse-customer-form">
						<div class="cnvrse-form-field">
							<label for="cnvrse-customer-name"><?php esc_html_e( 'Name', 'cnvrse' ); ?></label>
							<input type="text" id="cnvrse-customer-name" name="customer_name" placeholder="<?php esc_attr_e( 'Your name', 'cnvrse' ); ?>" required>
						</div>

						<div class="cnvrse-form-field">
							<label for="cnvrse-customer-email"><?php esc_html_e( 'Email', 'cnvrse' ); ?></label>
							<input type="email" id="cnvrse-customer-email" name="customer_email" placeholder="<?php esc_attr_e( 'your@email.com', 'cnvrse' ); ?>" required>
						</div>

						<div class="cnvrse-form-field">
							<label for="cnvrse-customer-order"><?php esc_html_e( 'Order Number', 'cnvrse' ); ?></label>
							<input type="text" id="cnvrse-customer-order" name="customer_order" placeholder="<?php esc_attr_e( '#12345', 'cnvrse' ); ?>" required>
						</div>

						<button type="submit" class="cnvrse-customer-submit">
							<?php esc_html_e( 'Start Chat', 'cnvrse' ); ?>
						</button>
					</form>
				</div>
			</div>

			<!-- Input Form -->
			<div class="cnvrse-input-container">
				<form id="cnvrse-message-form" class="cnvrse-form">
					<textarea
						id="cnvrse-message-input"
						class="cnvrse-input"
						placeholder="<?php esc_attr_e( 'Type your message...', 'cnvrse' ); ?>"
						rows="1"
					></textarea>
					<button type="submit" class="cnvrse-send-btn" aria-label="<?php esc_attr_e( 'Send message', 'cnvrse' ); ?>">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
							<line x1="22" y1="2" x2="11" y2="13"></line>
							<polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
						</svg>
					</button>
				</form>
			</div>

			<!-- Footer -->
			<div class="cnvrse-footer">
				<span class="cnvrse-footer-branding">
					<?php esc_html_e( 'Powered by', 'cnvrse' ); ?> <a href="https://cnvrse.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Cnvrse', 'cnvrse' ); ?></a>
				</span>
			</div>
		</div>
	</div>
	<?php
}
