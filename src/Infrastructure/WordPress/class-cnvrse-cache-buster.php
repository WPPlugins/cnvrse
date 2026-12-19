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
 * Cache Buster Class
 *
 * Singleton class for generating dynamic version strings to prevent
 * browser caching of admin assets during development.
 */
final class Cnvrse_Cache_Buster {

	/**
	 * Singleton instance
	 *
	 * @var Cnvrse_Cache_Buster|null
	 */
	private static $instance = null;

	/**
	 * Plugin version
	 *
	 * @var string
	 */
	private $plugin_version;

	/**
	 * Constructor
	 *
	 * Private to enforce singleton pattern.
	 */
	private function __construct() {
		$this->plugin_version = defined( 'CNVRSE_VERSION' ) ? CNVRSE_VERSION : '1.0.0';
	}

	/**
	 * Get singleton instance
	 *
	 * @return Cnvrse_Cache_Buster
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Generate cache-busting version string
	 *
	 * Creates a multi-layer version string that changes on every page load
	 * and file modification, ensuring zero browser caching during development.
	 *
	 * Format: {version}-{mtime}-{hash}-{timestamp}
	 * Example: "1.1.0-1730000000-abc12345-1730000100"
	 *
	 * @param string $file_path Absolute path to asset file.
	 * @return string Version string for cache busting.
	 */
	public function get_version( $file_path ) {
		$version_parts = array( $this->plugin_version );

		// Add file-based cache busting.
		if ( file_exists( $file_path ) ) {
			// Layer 2: File modification time.
			$version_parts[] = filemtime( $file_path );

			// Layer 3: Content hash (first 8 characters).
			$version_parts[] = substr( md5_file( $file_path ), 0, 8 );
		}

		// Layer 4: ALWAYS add timestamp for aggressive cache busting.
		// This ensures ZERO browser caching during development.
		$version_parts[] = time();

		return implode( '-', $version_parts );
	}
}
