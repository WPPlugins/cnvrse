<?php
/**
 * DOM Version Classes
 *
 * Injects Cnvrse fingerprint classes onto the front-end <html> and <body>
 * elements: the running version (e.g. cnvrse-026062618) and integration
 * connection state (e.g. cnvrse-tg / cnvrse-dis when Telegram / Discord are
 * connected).
 * Server-side only, no JavaScript, so the deployed version and live channel
 * status are visible by inspecting the page source — useful for support,
 * field debugging, and state-driven CSS.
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
 * @since 026.06.26.18
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Dom_Classes
 *
 * Adds version fingerprint and integration connection-state classes to the
 * document <html> and <body> tags.
 */
final class Cnvrse_Dom_Classes {

	/**
	 * Singleton instance.
	 *
	 * @var Cnvrse_Dom_Classes|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Cnvrse_Dom_Classes
	 */
	public static function instance(): Cnvrse_Dom_Classes {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor - register hooks.
	 *
	 * body_class is the native filter for the <body> tag. The <html> tag has
	 * no dedicated filter, so language_attributes is used (see add_html_class).
	 */
	private function __construct() {
		add_filter( 'body_class', array( $this, 'add_body_class' ) );
		add_filter( 'language_attributes', array( $this, 'add_html_class' ) );
	}

	/**
	 * Append the version classes to the <body> class list.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[] Classes with the version fingerprint appended.
	 */
	public function add_body_class( array $classes ): array {
		return array_merge( $classes, $this->dom_classes() );
	}

	/**
	 * Splice the version classes into the opening <html> tag.
	 *
	 * WordPress exposes no html_class filter, so language_attributes — the
	 * string WordPress prints inside <html ...> (for example lang="en-US") — is
	 * the only server-side seam into that tag. If a class attribute already
	 * exists the classes are prepended into it; otherwise a class attribute is
	 * appended. Admin requests are skipped (front-end fingerprint only).
	 *
	 * @param string $output The language_attributes string.
	 * @return string The output with the version classes merged in.
	 */
	public function add_html_class( string $output ): string {
		if ( is_admin() ) {
			return $output;
		}

		$classes = $this->dom_classes();

		if ( empty( $classes ) ) {
			return $output;
		}

		$escaped = esc_attr( implode( ' ', $classes ) );

		if ( preg_match( '/class\s*=\s*"[^"]*"/i', $output ) ) {
			return preg_replace( '/(class\s*=\s*")/i', '${1}' . $escaped . ' ', $output, 1 );
		}

		return $output . ' class="' . $escaped . '"';
	}

	/**
	 * Compose all Cnvrse DOM classes: version fingerprint + connection state.
	 *
	 * @return string[] The full set of classes to add to <html> and <body>.
	 */
	private function dom_classes(): array {
		return array_merge( $this->version_classes(), $this->connection_classes() );
	}

	/**
	 * Build the version fingerprint classes.
	 *
	 * Produces cnvrse-<version> for Lite, plus cnvrse-pro-<version> when the
	 * Pro add-on is active. Dots are stripped and each value is passed through
	 * sanitize_html_class() so the result is always a safe single token.
	 *
	 * @return string[] Sanitized version classes (may be empty).
	 */
	private function version_classes(): array {
		$classes = array();

		if ( defined( 'CNVRSE_VERSION' ) ) {
			$classes[] = sanitize_html_class( 'cnvrse-' . str_replace( '.', '', CNVRSE_VERSION ) );
		}

		if ( defined( 'CNVRSE_PRO_VERSION' ) ) {
			$classes[] = sanitize_html_class( 'cnvrse-pro-' . str_replace( '.', '', CNVRSE_PRO_VERSION ) );
		}

		return $classes;
	}

	/**
	 * Build integration connection-state classes.
	 *
	 * Emits one class per fully-connected channel:
	 * - cnvrse-tg  when Telegram is connected (bot + chat validated and configured).
	 * - cnvrse-dis when Discord is connected.
	 *
	 * Each reflects the exact "Connected" condition the admin UI and notification
	 * center use, so the front-end DOM mirrors the real, validated state. Telegram
	 * is checked inline (it exposes no public helper, matching Cnvrse_Admin_Hooks /
	 * the telemetry collector); Discord delegates to its own canonical
	 * Cnvrse_Discord::is_connected(). Classes are presence-based — absence means
	 * "not connected" — so CSS can target either case (.cnvrse-tg / :not(.cnvrse-tg)).
	 *
	 * @return string[] Connection-state classes (may be empty).
	 */
	private function connection_classes(): array {
		$classes = array();

		$telegram = get_option( 'cnvrse_telegram', array() );

		if ( is_array( $telegram )
			&& ! empty( $telegram['bot_validated'] )
			&& ! empty( $telegram['chat_validated'] )
			&& ! empty( $telegram['bot_token'] )
			&& ! empty( $telegram['chat_id'] )
		) {
			$classes[] = 'cnvrse-tg';
		}

		if ( Cnvrse_Discord::is_connected() ) {
			$classes[] = 'cnvrse-dis';
		}

		return $classes;
	}
}
