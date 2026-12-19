<?php
/**
 * Geolocation Provider Interface
 *
 * Contract for all geolocation service providers.
 * Enables swapping providers (ip-api.com, MaxMind, IpInfo, etc.) with single config change.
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
 * Interface for geolocation providers
 *
 * All providers must implement this interface to ensure consistent behavior.
 * This enables the hexagonal architecture pattern (Ports & Adapters) where
 * the domain layer (GeolocationService) depends on this port (interface),
 * and concrete implementations (IpApiProvider, MaxMindProvider) are adapters
 * that can be swapped without modifying the domain layer.
 *
 * @since 1.2.0
 */
interface Cnvrse_Geolocation_Provider_Interface {

	/**
	 * Lookup location by IP address
	 *
	 * Returns comprehensive location data for the given IP address.
	 * This method should NOT implement retry logic - that's handled by
	 * the service layer (GeolocationService). Providers should make a
	 * single attempt and return success or error.
	 *
	 * @since 1.2.0
	 *
	 * @param string $ip IP address to lookup (already validated by service layer).
	 * @param bool   $detect_proxy Whether to detect proxy/VPN connections.
	 * @return array {
	 *     Location data or error information.
	 *
	 *     @type bool   $success     Whether lookup was successful.
	 *     @type string $city        City name (or "Via Proxy" if is_proxy=true).
	 *     @type string $region      Region/state name.
	 *     @type string $country     Country name.
	 *     @type bool   $is_proxy    Whether connection is via proxy/VPN.
	 *     @type string $isp         Internet service provider (if available).
	 *     @type string $org         Organization name (if available).
	 *     @type string $ip          IP address that was looked up (echo back).
	 *     @type string $error       Error message (if success is false).
	 * }
	 */
	public function lookup( $ip, $detect_proxy = true );

	/**
	 * Check if provider supports proxy/VPN detection
	 *
	 * Some providers (like ip-api.com) return ISP/organization data
	 * that can be used for proxy detection. Others (like basic MaxMind)
	 * may only provide location data.
	 *
	 * @since 1.2.0
	 *
	 * @return bool True if provider can detect proxies/VPNs.
	 */
	public function supports_proxy_detection();

	/**
	 * Get provider rate limits
	 *
	 * Returns the rate limits for this provider. The service layer uses
	 * this information to implement rate limiting before making requests.
	 *
	 * Example return values:
	 * - ip-api.com: 45 requests/minute (free tier)
	 * - MaxMind: Unlimited (local database)
	 * - IpInfo: 50,000 requests/month (free tier)
	 *
	 * @since 1.2.0
	 *
	 * @return array {
	 *     Rate limit configuration.
	 *
	 *     @type int $requests_per_minute Rate limit per minute (0 = unlimited).
	 *     @type int $requests_per_day Rate limit per day (0 = unlimited).
	 * }
	 */
	public function get_rate_limits();

	/**
	 * Get provider name
	 *
	 * Returns a unique identifier for this provider. Used for:
	 * - WordPress option storage (cnvrse_geolocation_provider)
	 * - Rate limiting transient keys
	 * - Logging and debugging
	 *
	 * @since 1.2.0
	 *
	 * @return string Provider name (e.g., 'ipapi', 'maxmind', 'ipinfo').
	 */
	public function get_name();
}
