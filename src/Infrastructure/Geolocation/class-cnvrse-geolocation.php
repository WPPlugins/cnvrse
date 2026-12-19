<?php
/**
 * This file is part of Cnvrse Lite .
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 */



// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Geolocation Service Class (Orchestrator)
 *
 * Hexagonal architecture implementation for geolocation services.
 * Uses pluggable providers (ip-api.com, MaxMind, IpInfo, etc.) with
 * enterprise features: retry logic, caching, rate limiting.
 *
 * Change provider with one line:
 * ```php
 * add_filter( 'cnvrse_geolocation_provider', function() { return 'maxmind'; } );
 * ```
 *
 * @since 1.1.0
 * @since 1.2.0 Refactored to hexagonal architecture
 */
class Cnvrse_Geolocation {

	/**
	 * Geolocation provider instance
	 *
	 * @var Cnvrse_Geolocation_Provider_Interface
	 */
	private $provider;

	/**
	 * Retry handler instance
	 *
	 * @var Cnvrse_Retry_Handler
	 */
	private $retry_handler;

	/**
	 * Cache duration in seconds (24 hours)
	 *
	 * @var int
	 */
	private $cache_duration = DAY_IN_SECONDS;

	/**
	 * Negative-cache duration in seconds for FAILED lookups.
	 *
	 * Kept short so a transient outage self-heals, but long enough that a slow,
	 * rate-limited, or unreachable provider is not re-queried on every page
	 * view (the lookup runs synchronously on the visitor's request).
	 *
	 * @var int
	 */
	private $failure_cache_duration = HOUR_IN_SECONDS;

	/**
	 * Constructor
	 *
	 * @since 1.2.0
	 *
	 * @param Cnvrse_Geolocation_Provider_Interface|null $provider Optional provider instance.
	 */
	public function __construct( $provider = null ) {
		$this->provider      = $provider ?? $this->get_default_provider();
		$this->retry_handler = new Cnvrse_Retry_Handler();
	}

	/**
	 * Lookup location by IP address
	 *
	 * Enterprise implementation with caching and rate limiting.
	 * - Validates IP address
	 * - Checks 24-hour cache first
	 * - Makes a SINGLE synchronous request — no blocking retry/backoff, because
	 *   this runs on the page-view request and must never sleep while the
	 *   visitor waits (a slow/rate-limited/unreachable provider would otherwise
	 *   stall every page view)
	 * - Caches successful results (24h) and negative-caches failures (short TTL)
	 * - Returns same structure as v1.1.0 (backward compatible)
	 *
	 * @since 1.1.0
	 * @since 1.2.0 Added caching, retry logic, hexagonal architecture
	 *
	 * @param string $ip IP address to lookup.
	 * @param bool   $detect_proxy Whether to detect proxy/VPN (default: true).
	 * @return array {
	 *     Location data or error information.
	 *
	 *     @type bool   $success     Whether lookup was successful.
	 *     @type string $city        City name (or "Via Proxy"/"Local").
	 *     @type string $region      Region/state name.
	 *     @type string $country     Country name.
	 *     @type bool   $is_proxy    Whether connection is via proxy/VPN.
	 *     @type string $isp         Internet service provider.
	 *     @type string $org         Organization name.
	 *     @type string $ip          IP address that was looked up.
	 *     @type string $error       Error message (if success is false).
	 * }
	 */
	public function lookup( $ip, $detect_proxy = true ) {
		// Default response.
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

		// Validate IP.
		if ( empty( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$response['error'] = 'Invalid IP address';
			return $response;
		}

		// Check if local/private IP.
		if ( $this->is_local_ip( $ip ) ) {
			$response['success'] = true;
			$response['city']    = 'Local';
			return $response;
		}

		// Check cache first (24-hour transient per IP).
		$cache_key = $this->get_cache_key( $ip, $detect_proxy );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			// Cache hit - return cached data.
			return $cached;
		}

		// Cache miss - single synchronous lookup. This executes on the page-view
		// request, so we do NOT sleep-retry with exponential backoff: that would
		// block the visitor for seconds on every failure (rate limit, timeout, or
		// a firewall that blocks the outbound call). One attempt is made; any
		// failure is negative-cached so repeated page views from the same IP do
		// not keep re-querying a slow/rate-limited/unreachable provider.
		try {
			$result = $this->retry_handler->execute(
				function () use ( $ip, $detect_proxy ) {
					return $this->provider->lookup( $ip, $detect_proxy );
				},
				1, // single attempt — never sleep-retry on the visitor's request.
				0  // no backoff delay.
			);

			// Cache the result: successful lookups for the full duration, an
			// unsuccessful one only briefly (negative cache).
			$ttl = ! empty( $result['success'] ) ? $this->cache_duration : $this->failure_cache_duration;
			set_transient( $cache_key, $result, $ttl );
			return $result;

		} catch ( Exception $e ) {
			// Lookup failed (timeout, rate limit, blocked, or network error).
			// Negative-cache the empty response so we fail fast for this IP until
			// the short TTL expires, instead of re-running a blocking lookup on
			// every page view.
			$response['error'] = $e->getMessage();
			set_transient( $cache_key, $response, $this->failure_cache_duration );
			return $response;
		}
	}

	/**
	 * Lookup and save location to post meta
	 *
	 * Convenience method that combines lookup + WordPress post meta updates.
	 *
	 * @param int    $post_id      Post ID to save location data to.
	 * @param string $ip           IP address to lookup.
	 * @param bool   $detect_proxy Whether to detect proxy/VPN (default: true).
	 * @return bool True if location was saved, false otherwise.
	 */
	public function lookup_and_save( $post_id, $ip, $detect_proxy = true ) {
		$location = $this->lookup( $ip, $detect_proxy );

		if ( ! $location['success'] ) {
			return false;
		}

		// Save location data using repository.
		$repo = Cnvrse_Conversation_Repository::instance();
		if ( ! empty( $location['city'] ) ) {
			$repo->update_meta( $post_id, '_cnvrse_visitor_city', $location['city'] );
		}

		if ( ! empty( $location['region'] ) ) {
			$repo->update_meta( $post_id, '_cnvrse_visitor_region', $location['region'] );
		}

		if ( ! empty( $location['country'] ) ) {
			$repo->update_meta( $post_id, '_cnvrse_visitor_country', $location['country'] );
		}

		// Save IP for reference.
		$repo->update_meta( $post_id, '_cnvrse_visitor_ip', $ip );

		return true;
	}

	/**
	 * Get default geolocation provider
	 *
	 * Determines which provider to use based on WordPress filter.
	 * Allows changing provider with single line:
	 *
	 * ```php
	 * add_filter( 'cnvrse_geolocation_provider', function() { return 'maxmind'; } );
	 * ```
	 *
	 * @since 1.2.0
	 *
	 * @return Cnvrse_Geolocation_Provider_Interface Provider instance.
	 */
	private function get_default_provider() {
		/**
		 * Filter the geolocation provider
		 *
		 * @since 1.2.0
		 *
		 * @param string $provider Provider name ('ipapi').
		 */
		$provider_name = apply_filters( 'cnvrse_geolocation_provider', 'ipapi' );

		// Currently only ip-api.com provider is implemented.
		// Future providers (MaxMind, IPInfo) can be added via this filter.
		return new Cnvrse_IpApi_Provider();
	}

	/**
	 * Get cache key for IP lookup
	 *
	 * Cache key includes IP and proxy detection flag to ensure
	 * we don't return cached data with wrong proxy detection setting.
	 *
	 * @since 1.2.0
	 *
	 * @param string $ip IP address.
	 * @param bool   $detect_proxy Whether proxy detection was enabled.
	 * @return string Cache key for transient.
	 */
	private function get_cache_key( $ip, $detect_proxy ) {
		$proxy_suffix = $detect_proxy ? '_proxy' : '_noproxy';
		return 'cnvrse_geo_' . md5( $ip ) . $proxy_suffix;
	}

	/**
	 * Get current provider instance
	 *
	 * Allows Pro plugin or other code to inspect current provider.
	 *
	 * @since 1.2.0
	 *
	 * @return Cnvrse_Geolocation_Provider_Interface Current provider.
	 */
	public function get_provider() {
		return $this->provider;
	}

	/**
	 * Set cache duration
	 *
	 * Allows customizing how long results are cached.
	 *
	 * @since 1.2.0
	 *
	 * @param int $seconds Cache duration in seconds.
	 * @return void
	 */
	public function set_cache_duration( $seconds ) {
		$this->cache_duration = absint( $seconds );
	}

	/**
	 * Check if IP is local/private
	 *
	 * Convenience wrapper for Cnvrse_IP_Detector::is_local_ip()
	 * This allows this class to handle both detection and lookup.
	 *
	 * @param string $ip IP address to check.
	 * @return bool True if local/private IP.
	 */
	public function is_local_ip( $ip ) {
		$ip_detector = new Cnvrse_IP_Detector();
		return $ip_detector->is_local_ip( $ip );
	}
}
