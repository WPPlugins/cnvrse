<?php
/**
 * IP-API.com Geolocation Provider
 *
 * Adapter for ip-api.com free geolocation service.
 * Implements rate limiting (45 requests/minute as per API limits).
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
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * IP-API Provider Class
 *
 * Implements geolocation lookups using ip-api.com free API.
 *
 * API Details:
 * - Endpoint: GET /json/{ip} on ip-api.com
 * - Rate Limit: 45 requests per minute (free tier)
 * - No API key required
 * - Returns: location + ISP/org data for proxy detection
 *
 * @since 1.2.0
 */
class Cnvrse_IpApi_Provider implements Cnvrse_Geolocation_Provider_Interface {

	/**
	 * API endpoint for geolocation lookups
	 *
	 * @var string
	 */
	private $api_endpoint = 'http://ip-api.com/json';

	/**
	 * API timeout in seconds
	 *
	 * @var int
	 */
	private $timeout = 3;

	/**
	 * Keywords that indicate proxy/VPN services
	 *
	 * Note: 'cloudflare' removed - Cloudflare is CDN infrastructure, not a privacy proxy.
	 * Sites behind Cloudflare CDN should read visitor IP from CF-Connecting-IP header.
	 *
	 * @var array
	 */
	private $proxy_keywords = array( 'telegram', 'vpn', 'proxy', 'tor', 'relay' );

	/**
	 * Rate limit transient key
	 *
	 * @var string
	 */
	private $rate_limit_key = 'cnvrse_ipapi_rate_limit';

	/**
	 * Lookup location by IP address
	 *
	 * Makes a single attempt to lookup location via ip-api.com.
	 * Enforces rate limiting before making the request.
	 *
	 * @since 1.2.0
	 *
	 * @param string $ip IP address to lookup (already validated by service layer).
	 * @param bool   $detect_proxy Whether to detect proxy/VPN connections.
	 * @return array Location data or error information.
	 * @throws Exception If rate limit exceeded or API request fails.
	 */
	public function lookup( $ip, $detect_proxy = true ) {
		// Check rate limit BEFORE making request.
		if ( ! $this->check_rate_limit() ) {
			throw new Exception( 'Rate limit exceeded (45 requests/minute for ip-api.com)' );
		}

		// Default response structure.
		$response = array(
			'success'  => false,
			'city'     => '',
			'region'   => '',
			'country'  => '',
			'is_proxy' => false,
			'isp'      => '',
			'org'      => '',
			'ip'       => $ip,
			'error'    => '',
		);

		// Build API URL with fields.
		$fields = 'status,message,country,regionName,city';
		if ( $detect_proxy ) {
			$fields .= ',isp,org';
		}

		$url = $this->api_endpoint . '/' . $ip . '?fields=' . $fields;

		// Make API request.
		$api_response = wp_remote_get( $url, array( 'timeout' => $this->timeout ) );

		// Increment rate limit counter AFTER making request.
		$this->increment_rate_limit();

		// Check for HTTP errors.
		if ( is_wp_error( $api_response ) ) {
			throw new Exception( esc_html( 'API request failed: ' . $api_response->get_error_message() ) );
		}

		// Parse JSON response.
		$data = json_decode( wp_remote_retrieve_body( $api_response ), true );

		// Check if lookup was successful.
		if ( empty( $data['status'] ) || 'success' !== $data['status'] ) {
			throw new Exception( esc_html( $data['message'] ?? 'Lookup failed' ) );
		}

		// Check for proxy/VPN if detection is enabled.
		$is_proxy = false;
		if ( $detect_proxy && ( ! empty( $data['isp'] ) || ! empty( $data['org'] ) ) ) {
			$isp_lower = strtolower( $data['isp'] ?? '' );
			$org_lower = strtolower( $data['org'] ?? '' );

			foreach ( $this->proxy_keywords as $keyword ) {
				if ( strpos( $isp_lower, $keyword ) !== false || strpos( $org_lower, $keyword ) !== false ) {
					$is_proxy = true;
					break;
				}
			}
		}

		// Build successful response.
		$response['success']  = true;
		$response['is_proxy'] = $is_proxy;
		$response['isp']      = $data['isp'] ?? '';
		$response['org']      = $data['org'] ?? '';

		if ( $is_proxy ) {
			// Proxy connection - indicate this instead of fake location.
			$response['city']    = 'Via Proxy';
			$response['region']  = '';
			$response['country'] = '';
		} else {
			// Regular connection - use real location.
			$response['city']    = ! empty( $data['city'] ) ? sanitize_text_field( $data['city'] ) : '';
			$response['region']  = ! empty( $data['regionName'] ) ? sanitize_text_field( $data['regionName'] ) : '';
			$response['country'] = ! empty( $data['country'] ) ? sanitize_text_field( $data['country'] ) : '';
		}

		return $response;
	}

	/**
	 * Check if provider supports proxy/VPN detection
	 *
	 * @since 1.2.0
	 *
	 * @return bool True (ip-api.com provides ISP/org data for proxy detection).
	 */
	public function supports_proxy_detection() {
		return true;
	}

	/**
	 * Get provider rate limits
	 *
	 * @since 1.2.0
	 *
	 * @return array Rate limit configuration.
	 */
	public function get_rate_limits() {
		return array(
			'requests_per_minute' => 45,
			'requests_per_day'    => 0, // No daily limit for ip-api.com free tier
		);
	}

	/**
	 * Get provider name
	 *
	 * @since 1.2.0
	 *
	 * @return string Provider name.
	 */
	public function get_name() {
		return 'ipapi';
	}

	/**
	 * Check if rate limit allows another request
	 *
	 * Uses WordPress transients to track requests per minute.
	 * Transient structure: ['count' => X, 'window_start' => timestamp]
	 *
	 * @since 1.2.0
	 *
	 * @return bool True if request is allowed, false if rate limit exceeded.
	 */
	private function check_rate_limit() {
		$limits       = $this->get_rate_limits();
		$max_requests = $limits['requests_per_minute'];

		// Get current rate limit data.
		$rate_data = get_transient( $this->rate_limit_key );

		if ( false === $rate_data ) {
			// No data exists - this is the first request in a new window.
			return true;
		}

		// Check if current window has expired (older than 60 seconds).
		$window_age = time() - $rate_data['window_start'];
		if ( $window_age > 60 ) {
			// Window expired - allow request (new window will be created).
			delete_transient( $this->rate_limit_key );
			return true;
		}

		// Window is still active - check count.
		if ( $rate_data['count'] >= $max_requests ) {
			// Rate limit exceeded.
			return false;
		}

		// Under limit - allow request.
		return true;
	}

	/**
	 * Increment rate limit counter
	 *
	 * Creates or updates the rate limit transient after each request.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	private function increment_rate_limit() {
		$rate_data = get_transient( $this->rate_limit_key );

		if ( false === $rate_data ) {
			// Start new window.
			$rate_data = array(
				'count'        => 1,
				'window_start' => time(),
			);
		} else {
			// Increment existing window.
			++$rate_data['count'];
		}

		// Save transient (expires in 60 seconds).
		set_transient( $this->rate_limit_key, $rate_data, 60 );
	}

	/**
	 * Set custom proxy detection keywords
	 *
	 * Allows customization of which ISP/org names indicate proxy/VPN services.
	 *
	 * @since 1.2.0
	 *
	 * @param array $keywords Array of keywords to check for (lowercase).
	 * @return void
	 */
	public function set_proxy_keywords( array $keywords ) {
		$this->proxy_keywords = array_map( 'strtolower', $keywords );
	}

	/**
	 * Get current proxy detection keywords
	 *
	 * @since 1.2.0
	 *
	 * @return array Current proxy detection keywords.
	 */
	public function get_proxy_keywords() {
		return $this->proxy_keywords;
	}

	/**
	 * Set API timeout
	 *
	 * @since 1.2.0
	 *
	 * @param int $timeout Timeout in seconds.
	 * @return void
	 */
	public function set_timeout( $timeout ) {
		$this->timeout = absint( $timeout );
	}
}
