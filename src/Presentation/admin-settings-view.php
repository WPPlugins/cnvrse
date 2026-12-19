<?php
/**
 * Admin Settings View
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
 * Render admin settings page.
 *
 * Delegates to Cnvrse_Settings_Page class for actual rendering.
 * This function is kept for backward compatibility with menu callbacks.
 *
 * @return void
 */
function cnvrse_render_admin_settings() {
	$settings_page = new Cnvrse_Settings_Page();
	$settings_page->render();
}
