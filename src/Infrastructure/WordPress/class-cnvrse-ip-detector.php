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
	exit; // Exit if accessed directly.
}

/**
 * IP Detector class.
 */
class Cnvrse_IP_Detector {

	/**
	 * Get visitor IP address.
	 *
	 * @return string|null Visitor IP address.
	 */
	public function get_visitor_ip() {
		$ip_keys = array(
			'HTTP_CF_CONNECTING_IP', // CloudFlare.
			'HTTP_X_FORWARDED_FOR',  // Proxy.
			'HTTP_X_REAL_IP',        // Nginx.
			'REMOTE_ADDR',           // Default.
		);

		foreach ( $ip_keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );

				// If multiple IPs (from proxy chain), get the first one.
				if ( strpos( $ip, ',' ) !== false ) {
					$ips = explode( ',', $ip );
					$ip  = trim( $ips[0] );
				}

				return $ip;
			}
		}

		return null;
	}

	/**
	 * Check if IP is local.
	 *
	 * @param string $ip IP address.
	 * @return bool True if local IP.
	 */
	public function is_local_ip( $ip ) {
		if ( empty( $ip ) ) {
			return true;
		}

		// Localhost.
		if ( '127.0.0.1' === $ip || '::1' === $ip ) {
			return true;
		}

		// Private IPv4 ranges.
		if ( strpos( $ip, '192.168.' ) === 0 ) {
			return true;
		}

		if ( strpos( $ip, '10.' ) === 0 ) {
			return true;
		}

		if ( strpos( $ip, '172.16.' ) === 0 || strpos( $ip, '172.17.' ) === 0 ) {
			return true;
		}

		// Docker network.
		if ( strpos( $ip, '172.17.' ) === 0 || strpos( $ip, '172.18.' ) === 0 ) {
			return true;
		}

		return false;
	}

	/**
	 * Get display-friendly IP description
	 *
	 * @param string $ip IP address.
	 * @return string Display string (e.g., "Local" or the IP).
	 */
	public function get_ip_display( $ip ) {
		if ( $this->is_local_ip( $ip ) ) {
			return 'Local';
		}

		return $ip;
	}

	/**
	 * Get all IP sources (for debugging)
	 *
	 * @return array Array of IP sources and values.
	 */
	public function get_all_ip_sources() {
		$sources = array();

		$keys = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_REAL_IP',
			'REMOTE_ADDR',
			'HTTP_CLIENT_IP',
		);

		foreach ( $keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$sources[ $key ] = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		return $sources;
	}
}
