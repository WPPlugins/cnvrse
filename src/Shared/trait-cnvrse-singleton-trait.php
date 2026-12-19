<?php
/**
 * Singleton Trait
 *
 * Provides singleton pattern implementation for classes that need
 * a single instance throughout the application lifecycle.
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
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton Trait
 *
 * Usage:
 * ```php
 * class MyClass {
 *     use Cnvrse_Singleton;
 *
 *     protected function init(): void {
 *         // Optional initialization logic.
 *     }
 * }
 *
 * // Access singleton.
 * $instance = MyClass::instance();
 * ```
 *
 * @since 1.0.0
 */
trait Cnvrse_Singleton_Trait {

	/**
	 * Singleton instance
	 *
	 * @var static|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @return static
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to prevent direct instantiation
	 */
	private function __construct() {
		if ( method_exists( $this, 'init' ) ) {
			$this->init();
		}
	}

	/**
	 * Prevent cloning
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization
	 *
	 * @return void
	 * @throws \Exception When attempting to unserialize.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Reset instance (for testing purposes only)
	 *
	 * @return void
	 */
	public static function reset_instance(): void {
		self::$instance = null;
	}
}
