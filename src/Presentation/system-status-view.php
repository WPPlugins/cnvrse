<?php
/**
 * System Status View
 *
 * Renders the System Status admin page.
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
 * @since 2.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Include the System Report class.
require_once __DIR__ . '/class-cnvrse-system-report.php';

/**
 * Render the System Status page.
 *
 * @since 2.6.0
 *
 * @return void
 */
function cnvrse_render_system_status() {
	?>
	<div class="cnvrse-page">
	<div class="wrap">
		<?php include __DIR__ . '/Templates/admin-header.php'; ?>

		<div class="cnvrse-settings__wrapper">
		<!-- Left Navigation -->
		<nav class="cnvrse-settings__navigation">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse' ) ); ?>">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
				</span>
				<?php esc_html_e( 'Dashboard', 'cnvrse' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-settings' ) ); ?>">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
				</span>
				<?php esc_html_e( 'Settings', 'cnvrse' ); ?>
			</a>
			<?php
			// Pro: Multi-Site Hub link (only shown when Pro is active).
			if ( defined( 'CNVRSE_PRO_VERSION' ) ) :
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-hub' ) ); ?>">
					<span class="icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
					</span>
					<?php esc_html_e( 'Multi-Site Hub', 'cnvrse' ); ?>
				</a>
				<?php
			endif;
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-system-status' ) ); ?>" class="active">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
				</span>
				<?php esc_html_e( 'System Status', 'cnvrse' ); ?>
			</a>
		</nav>

		<!-- Main Content -->
		<main class="cnvrse-settings__content cnvrse-settings__content--system-status">
			<div class="cnvrse-settings__content-inner">
				<?php Cnvrse_System_Report::render_system_report(); ?>
			</div>
		</main><!-- .cnvrse-settings__content -->

		</div><!-- .cnvrse-settings__wrapper -->
	</div><!-- .wrap -->
	</div><!-- .cnvrse-page -->
	<?php
}
