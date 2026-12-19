<?php
/**
 * Dashboard Template
 *
 * 3-column dashboard with visitor tier detection
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format URL for display (relative path only)
 *
 * Extracts relative path from full URL for compact display.
 * Reuses logic from Cnvrse_Pro_Dashboard::format_url()
 *
 * @param string $url Full URL.
 * @return string Relative path (e.g., "/products/widget" or "homepage")
 */
function cnvrse_format_url_for_display( $url ) {
	if ( empty( $url ) ) {
		return __( 'homepage', 'cnvrse' );
	}

	$parsed = wp_parse_url( $url );

	if ( ! $parsed || empty( $parsed['path'] ) ) {
		// No path, just domain (homepage).
		return __( 'homepage', 'cnvrse' );
	}

	$path = $parsed['path'];

	// Shorten path if too long (40 chars).
	if ( strlen( $path ) > 40 ) {
		$path = substr( $path, 0, 37 ) . '...';
	}

	return $path;
}

/**
 * Get tier badge HTML
 *
 * @param string $tier Tier level ('user', 'conversation', 'visitor').
 * @return string Badge HTML (escaped).
 */
function cnvrse_get_tier_badge_html( $tier ) {
	// Validate tier value.
	$valid_tiers = array( 'user', 'conversation', 'visitor' );
	if ( ! in_array( $tier, $valid_tiers, true ) ) {
		$tier = 'visitor'; // Default fallback.
	}

	// Properly escape output.
	$badges = array(
		'user'         => sprintf(
			'<span class="tier-badge tier-user">%s</span>',
			esc_html__( 'User', 'cnvrse' )
		),
		'conversation' => sprintf(
			'<span class="tier-badge tier-conversation">%s</span>',
			esc_html__( 'Conversation', 'cnvrse' )
		),
		'visitor'      => sprintf(
			'<span class="tier-badge tier-visitor">%s</span>',
			esc_html__( 'Visitor', 'cnvrse' )
		),
	);

	return $badges[ $tier ];
}

/**
 * Render single inbox item HTML (for AJAX polling)
 *
 * REFACTORED: Now uses OOP architecture (Visitor entity + Repository + Renderer)
 *
 * @param array $conversation Conversation data array from Cnvrse_Conversation_Manager.
 * @return string HTML for inbox item.
 */
function cnvrse_render_inbox_item( $conversation ) {
	// Get visitor object from repository.
	$repository = Cnvrse_Visitor_Repository::instance();
	$visitor    = $repository->find_by_id( $conversation['id'] );

	// Return empty string if visitor not found.
	if ( ! $visitor ) {
		return '';
	}

	// Render using renderer class.
	$renderer = Cnvrse_Inbox_Item_Renderer::instance();
	return $renderer->render( $visitor );
}

/**
 * Render Dashboard page
 */
function cnvrse_render_admin_dashboard() {
	// Primary capability check.
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'cnvrse' ) );
	}

	// Get conversations from repository (limited for initial load - more loaded via AJAX).
	// Uses custom tables via Cnvrse_Conversation_Repository.
	$conv_repo     = Cnvrse_Conversation_Repository::instance();
	$conversations = $conv_repo->get_active( 50 ); // Get active conversations (excludes closed/visitor_left).

	// Pre-sort conversations by tier for direct rendering into accordions.
	$visitors_html      = array();
	$conversations_html = array();
	$users_html         = array();

	if ( ! empty( $conversations ) ) {
		$repository = Cnvrse_Visitor_Repository::instance();
		$renderer   = Cnvrse_Inbox_Item_Renderer::instance();

		foreach ( $conversations as $conv ) {
			$visitor = $repository->find_by_id( $conv['conversation_id'] );
			if ( ! $visitor ) {
				continue;
			}

			$item_html = $renderer->render( $visitor );
			$tier      = $visitor->get_tier();

			// Sort into tier buckets.
			switch ( $tier ) {
				case 'user':
					$users_html[] = $item_html;
					break;
				case 'conversation':
					$conversations_html[] = $item_html;
					break;
				default:
					$visitors_html[] = $item_html;
					break;
			}
		}
	}
	?>

	<div class="cnvrse-page">
	<div class="wrap">
		<?php include __DIR__ . '/Templates/admin-header.php'; ?>

		<div class="cnvrse-dashboard__container">
			<!-- Column 1: Inbox Sidebar -->
			<div class="cnvrse-inbox">
				<div class="inbox-accordions">
					<!-- Visitors Accordion - Items rendered directly (no JS move needed) -->
					<div class="cnvrse-section-inbox" data-filter="visitor">
						<button class="accordion-header" type="button">
							<span class="accordion-title"><?php esc_html_e( 'Visitors', 'cnvrse' ); ?></span>
							<span class="accordion-count"><?php echo count( $visitors_html ); ?></span>
						</button>
						<div class="accordion-content expanded">
							<?php echo implode( '', $visitors_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>

					<!-- Conversations Accordion -->
					<div class="cnvrse-section-inbox" data-filter="conversation">
						<button class="accordion-header" type="button">
							<span class="accordion-title"><?php esc_html_e( 'Conversations', 'cnvrse' ); ?></span>
							<span class="accordion-count"><?php echo count( $conversations_html ); ?></span>
						</button>
						<div class="accordion-content expanded">
							<?php echo implode( '', $conversations_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>

					<!-- Users Accordion -->
					<div class="cnvrse-section-inbox" data-filter="user">
						<button class="accordion-header" type="button">
							<span class="accordion-title"><?php esc_html_e( 'Users', 'cnvrse' ); ?></span>
							<span class="accordion-count"><?php echo count( $users_html ); ?></span>
						</button>
						<div class="accordion-content expanded">
							<?php echo implode( '', $users_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>
				</div>

				<!-- Staging area (hidden) - JS injects new items here then moves to accordions -->
				<div class="inbox-list"
					role="list"
					style="display:none;"
					aria-label="<?php esc_attr_e( 'Conversation inbox', 'cnvrse' ); ?>">
				</div>
				<?php
				// Show empty state only if ALL tiers are empty.
				$total_items = count( $visitors_html ) + count( $conversations_html ) + count( $users_html );
				if ( 0 === $total_items ) :
					?>
					<div class="inbox-empty-state">
						<p><?php esc_html_e( 'No conversations yet.', 'cnvrse' ); ?></p>
						<p><?php esc_html_e( 'New conversations will appear here.', 'cnvrse' ); ?></p>
					</div>
				<?php endif; ?>
			</div>

			<!-- Column 2: Chat Container -->
			<div class="cnvrse-main">
				<!-- Column 2A: Chat Window -->
				<div class="cnvrse-messages">
					<!-- v2 Header: Avatar + Location · #ChatID | Domain · Path -->
					<div class="chat-header">
						<div class="chat-header__avatar" id="chat-header-avatar">?</div>
						<div class="chat-header__info">
							<span class="chat-header__location" id="chat-header-location"></span>
							<span class="chat-header__separator">·</span>
							<span class="chat-header__id" id="chat-header-id"></span>
						</div>
						<div class="chat-header__meta" id="chat-header-meta"></div>
					</div>

					<div class="chat-messages">
					<!-- Skeleton/Hydration: All states in PHP, JavaScript toggles visibility -->
					<p class="loading"><?php esc_html_e( 'Loading conversation...', 'cnvrse' ); ?></p>
					<p class="no-messages"><?php esc_html_e( 'Select a conversation to view messages', 'cnvrse' ); ?></p>

					</div>

					<div class="chat-input-area">
						<input type="file" id="admin-image-input" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;">
						<!-- Pill-shaped input wrapper (matches frontend widget) -->
						<div class="chat-input-pill">
							<!-- Attach image button -->
							<button id="admin-attach-image" class="chat-input-pill__icon" type="button" aria-label="<?php esc_attr_e( 'Attach image', 'cnvrse' ); ?>" title="<?php esc_attr_e( 'Attach image', 'cnvrse' ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
									<rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
									<circle cx="8.5" cy="8.5" r="1.5"></circle>
									<polyline points="21 15 16 10 5 21"></polyline>
								</svg>
							</button>
							<!-- Emoji button placeholder -->
							<button class="chat-input-pill__icon" type="button" aria-label="<?php esc_attr_e( 'Add emoji', 'cnvrse' ); ?>" title="<?php esc_attr_e( 'Add emoji', 'cnvrse' ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18">
									<circle cx="12" cy="12" r="10"></circle>
									<path d="M8 14s1.5 2 4 2 4-2 4-2"></path>
									<line x1="9" y1="9" x2="9.01" y2="9"></line>
									<line x1="15" y1="9" x2="15.01" y2="9"></line>
								</svg>
							</button>
							<!-- Text input -->
							<textarea id="admin-reply-input"
										class="chat-input-pill__input"
										aria-label="<?php esc_attr_e( 'Type your message', 'cnvrse' ); ?>"
										placeholder="<?php esc_attr_e( 'Type your message...', 'cnvrse' ); ?>"
										rows="1"></textarea>
							<!-- Send button -->
							<button id="admin-send-reply" class="chat-input-pill__send" type="button" aria-label="<?php esc_attr_e( 'Send message', 'cnvrse' ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="18" height="18">
									<path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
								</svg>
							</button>
						</div>
					</div>
				</div>

				<!-- Column 2B: Profile Sidebar -->
				<div class="cnvrse-profile" id="profile-content">
					<!-- Profile Header -->
					<div class="cnvrse-profile__header">
						<!-- Unified Avatar with Tooltip (for ALL visitors) -->
						<!-- Badge visibility controlled by JS based on wp_user_id -->
						<a href="#" class="cnvrse-profile__avatar-link" id="profile-avatar-link">
							<div class="cnvrse-profile__tooltip">
								<div class="cnvrse-profile__tooltip-name" id="tooltip-name"></div>
								<div class="cnvrse-profile__tooltip-email" id="tooltip-email"></div>
								<div class="cnvrse-profile__tooltip-meta" id="tooltip-meta"></div>
							</div>
							<div class="cnvrse-profile__avatar" id="profile-avatar">?</div>
							<div class="cnvrse-profile__wp-badge" id="wp-badge" style="display: none;">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
									<polyline points="20 6 9 17 4 12"></polyline>
								</svg>
							</div>
						</a>
					</div>

					<!-- Contact Info Section -->
					<div class="cnvrse-profile__section" id="section-contact">
						<div class="cnvrse-profile__section-title">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
							<?php esc_html_e( 'Contact Info', 'cnvrse' ); ?>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="phone">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Phone', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value">867-5309</span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="location">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Location', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value">Naboo, Outer Rim</span>
						</div>
					</div>

					<!-- Technical Info Section -->
					<div class="cnvrse-profile__section" id="section-technical">
						<div class="cnvrse-profile__section-title">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
							<?php esc_html_e( 'Technical Info', 'cnvrse' ); ?>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="browser">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Browser', 'cnvrse' ); ?></span>
							<?php if ( defined( 'CNVRSE_PRO_VERSION' ) ) : ?>
								<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
							<?php else : ?>
								<span class="cnvrse-profile__field-value profile-value cnvrse-upsell-text"><?php esc_html_e( 'Pro', 'cnvrse' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="os">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'OS', 'cnvrse' ); ?></span>
							<?php if ( defined( 'CNVRSE_PRO_VERSION' ) ) : ?>
								<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
							<?php else : ?>
								<span class="cnvrse-profile__field-value profile-value cnvrse-upsell-text"><?php esc_html_e( 'Pro', 'cnvrse' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="first_seen">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'First Seen', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="last_activity">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Last Activity', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="device_type">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Device', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="screen_resolution">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Screen', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="connection_type">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Connection', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="cpu_cores">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'CPU Cores', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="device_memory">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Memory', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="touch_points">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Touch Points', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="battery_info">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Battery', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="accept_language">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Language', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="js_enabled">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'JavaScript', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="scroll_depth">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Scroll Depth', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="is_bot">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Bot Status', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="user_agent">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'User Agent', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="landing_page">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Landing Page', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="utm_source">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'UTM Source', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="utm_medium">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'UTM Medium', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="utm_campaign">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'UTM Campaign', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
						</div>
					</div>

					<!-- Page Journey Section -->
					<div class="cnvrse-profile__section" id="section-journey">
						<div class="cnvrse-profile__section-title">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
							<?php esc_html_e( 'Page Journey', 'cnvrse' ); ?>
						</div>
						<div class="cnvrse-profile__journey profile-field" data-field="journey">
							<?php if ( defined( 'CNVRSE_PRO_VERSION' ) ) : ?>
								<span class="profile-value page-journey"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></span>
							<?php else : ?>
								<span class="profile-value page-journey">
									<div class="journey-item"><span class="journey-url"><?php esc_html_e( 'Upgrade', 'cnvrse' ); ?></span></div>
									<div class="journey-item"><span class="journey-url"><?php esc_html_e( 'to Cnvrse Pro', 'cnvrse' ); ?></span></div>
									<div class="journey-item"><span class="journey-url"><?php esc_html_e( 'to unlock', 'cnvrse' ); ?></span></div>
									<div class="journey-item"><span class="journey-url"><?php esc_html_e( 'Visitor', 'cnvrse' ); ?></span></div>
									<div class="journey-item"><span class="journey-url"><?php esc_html_e( 'Journey', 'cnvrse' ); ?></span></div>
								</span>
							<?php endif; ?>
						</div>
					</div>

					<!-- Referrer Section -->
					<div class="cnvrse-profile__section" id="section-referrer">
						<div class="cnvrse-profile__section-title">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
							<?php esc_html_e( 'Referrer', 'cnvrse' ); ?>
						</div>
						<div class="cnvrse-profile__field profile-field" data-field="referrer">
							<span class="cnvrse-profile__field-label"><?php esc_html_e( 'Source', 'cnvrse' ); ?></span>
							<span class="cnvrse-profile__field-value profile-value">
								<a class="profile-link" href="#" target="_blank" rel="noopener noreferrer"><?php esc_html_e( '(not set)', 'cnvrse' ); ?></a>
							</span>
						</div>
					</div>

					<!-- Empty State -->
					<p class="cnvrse-profile__empty no-profile"><?php esc_html_e( 'Select a conversation to view profile', 'cnvrse' ); ?></p>
				</div>
			</div>
		</div>
	</div><!-- .wrap -->
	</div><!-- .cnvrse-page -->
	<?php
}
