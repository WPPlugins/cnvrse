<?php
/**
 * Cnvrse Admin Sidebar Template
 *
 * Reusable sidebar for Cnvrse admin pages (not Dashboard).
 * Usage: include this file in the content area of admin pages.
 *
 * @package Cnvrse
 * @since   2.0.0
 */

defined( 'ABSPATH' ) || exit;

// Placeholder data - will be connected to real PHP later.
$cnvrse_widget_active      = true;
$cnvrse_telegram_connected = false;
$cnvrse_license_type       = 'Lite';
?>
<aside class="cnvrse-admin-sidebar" style="width: 300px; flex-shrink: 0; align-self: flex-start;">

	<!-- Status Card -->
	<div class="cnvrse-sidebar-card" style="background: #fff; border: 1px solid #b5bec7; border-radius: 4px; margin-bottom: 16px;">
		<div class="cnvrse-sidebar-card__header" style="padding: 12px 16px; border-bottom: 1px solid #b5bec7; font-weight: 600; font-size: 14px; color: #1d2327;">
			Status
		</div>
		<div class="cnvrse-sidebar-card__body" style="padding: 0;">
			<!-- Chat Widget Status -->
			<div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #f0f0f1;">
				<span style="color: #1d2327; font-size: 13px;">Chat Widget</span>
				<?php if ( $cnvrse_widget_active ) : ?>
					<span style="background: #d4edda; color: #155724; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 500;">Active</span>
				<?php else : ?>
					<span style="background: #f8d7da; color: #721c24; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 500;">Inactive</span>
				<?php endif; ?>
			</div>
			<!-- Telegram Status -->
			<div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid #f0f0f1;">
				<span style="color: #1d2327; font-size: 13px;">Telegram</span>
				<?php if ( $cnvrse_telegram_connected ) : ?>
					<span style="background: #d4edda; color: #155724; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 500;">Connected</span>
				<?php else : ?>
					<span style="background: #f8d7da; color: #721c24; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 500;">Disconnected</span>
				<?php endif; ?>
			</div>
			<!-- License Status -->
			<div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px;">
				<span style="color: #1d2327; font-size: 13px;">License</span>
				<span style="background: #e7f3ff; color: #0073aa; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 500;"><?php echo esc_html( $cnvrse_license_type ); ?></span>
			</div>
		</div>
	</div>

	<!-- Helpful Links Card -->
	<div class="cnvrse-sidebar-card" style="background: #fff; border: 1px solid #b5bec7; border-radius: 4px;">
		<div class="cnvrse-sidebar-card__header" style="padding: 12px 16px; border-bottom: 1px solid #b5bec7; font-weight: 600; font-size: 14px; color: #1d2327;">
			Helpful Links
		</div>
		<div class="cnvrse-sidebar-card__body" style="padding: 8px 0;">
			<a href="https://cnvrse.com/docs" target="_blank" style="display: block; padding: 8px 16px; color: #2271b1; text-decoration: none; font-size: 13px;">
				<?php esc_html_e( 'Documentation', 'cnvrse' ); ?>
			</a>
			<a href="https://cnvrse.com/docs/telegram-setup" target="_blank" style="display: block; padding: 8px 16px; color: #2271b1; text-decoration: none; font-size: 13px;">
				<?php esc_html_e( 'Telegram Setup Guide', 'cnvrse' ); ?>
			</a>
			<a href="https://cnvrse.com/docs/widget-customization" target="_blank" style="display: block; padding: 8px 16px; color: #2271b1; text-decoration: none; font-size: 13px;">
				<?php esc_html_e( 'Widget Customization', 'cnvrse' ); ?>
			</a>
			<a href="https://wordpress.org/support/plugin/cnvrse" target="_blank" style="display: block; padding: 8px 16px; color: #2271b1; text-decoration: none; font-size: 13px;">
				<?php esc_html_e( 'Support Forum', 'cnvrse' ); ?>
			</a>
			<a href="https://wordpress.org/support/plugin/cnvrse/reviews#new-post" target="_blank" style="display: block; padding: 8px 16px; color: #2271b1; text-decoration: none; font-size: 13px;">
				<?php esc_html_e( 'Leave a Review', 'cnvrse' ); ?>
			</a>
		</div>
	</div>

</aside>
