<?php
/**
 * Plugin Name: Cnvrse
 * Plugin URI: https://cnvrse.com/cnvrse-lite
 * Description: Cnvrse Lite is a simple, privacy-friendly live chat widget for WordPress. Reply to your visitors directly from your WordPress Admin, Telegram, or Discord. No external accounts required.
 * Version: 26.12.19.11
 * Author: cnvrse
 * Author URI: https://profiles.wordpress.org/cnvrse
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cnvrse
 * Domain Path: /languages
 * Requires at least: 6.1
 * Requires PHP: 7.4
 *
 * @package Cnvrse hello@cnvrse.com
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


define( 'CNVRSE_VERSION', '26.12.19.11' );
define( 'CNVRSE_FILE', __FILE__ );
define( 'CNVRSE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CNVRSE_URL', plugin_dir_url( __FILE__ ) );
define( 'CNVRSE_BASENAME', plugin_basename( __FILE__ ) );


require_once CNVRSE_DIR . 'src/bootstrap.php';
