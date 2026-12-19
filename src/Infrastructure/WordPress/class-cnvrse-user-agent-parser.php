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
 * User Agent Parser Class
 *
 * Provides methods to extract browser and OS information from user agent strings.
 *
 * @since 1.1.0
 */
class Cnvrse_User_Agent_Parser {

	/**
	 * Parse browser name and version from user agent string
	 *
	 * Detects: Firefox, Chrome, Safari, Edge, Opera, Brave
	 *
	 * @param string $user_agent User agent string.
	 * @return string Browser name and version (e.g., "Chrome 119.0")
	 */
	public function parse_browser( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return 'Unknown';
		}

		// Brave (uses Chrome user agent but has specific indicators).
		if ( strpos( $user_agent, 'Brave' ) !== false ) {
			if ( preg_match( '/Chrome\/([0-9.]+)/', $user_agent, $matches ) ) {
				return 'Brave ' . $matches[1];
			}
			return 'Brave';
		}

		// Edge (check before Chrome as it contains Chrome).
		if ( preg_match( '/Edg\/([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Edge ' . $matches[1];
		} elseif ( preg_match( '/Edge\/([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Edge ' . $matches[1];
		}

		// Opera (check before Chrome as it contains Chrome).
		if ( preg_match( '/OPR\/([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Opera ' . $matches[1];
		} elseif ( preg_match( '/Opera\/([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Opera ' . $matches[1];
		}

		// Firefox.
		if ( preg_match( '/Firefox\/([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Firefox ' . $matches[1];
		}

		// Chrome (check after Edge/Opera as they contain Chrome).
		if ( preg_match( '/Chrome\/([0-9.]+)/', $user_agent, $matches ) && strpos( $user_agent, 'Edg' ) === false && strpos( $user_agent, 'OPR' ) === false ) {
			return 'Chrome ' . $matches[1];
		}

		// Safari (check last as Chrome also contains Safari).
		if ( preg_match( '/Safari\/([0-9.]+)/', $user_agent, $matches ) && strpos( $user_agent, 'Chrome' ) === false ) {
			if ( preg_match( '/Version\/([0-9.]+)/', $user_agent, $version_matches ) ) {
				return 'Safari ' . $version_matches[1];
			}
			return 'Safari ' . $matches[1];
		}

		// Internet Explorer.
		if ( preg_match( '/MSIE ([0-9.]+)/', $user_agent, $matches ) ) {
			return 'IE ' . $matches[1];
		} elseif ( preg_match( '/Trident\/.*rv:([0-9.]+)/', $user_agent, $matches ) ) {
			return 'IE ' . $matches[1];
		}

		return 'Unknown';
	}

	/**
	 * Parse operating system from user agent string
	 *
	 * Detects: Windows, macOS, Linux, Android, iOS, Chrome OS
	 *
	 * @param string $user_agent User agent string.
	 * @return string Operating system name (e.g., "Windows", "Mac OSX", "iOS")
	 */
	public function parse_os( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return 'Unknown';
		}

		// Windows (check version).
		if ( preg_match( '/Windows NT ([0-9.]+)/', $user_agent, $matches ) ) {
			$version = $matches[1];
			if ( '10.0' === $version ) {
				return 'Windows 10/11';
			} elseif ( '6.3' === $version ) {
				return 'Windows 8.1';
			} elseif ( '6.2' === $version ) {
				return 'Windows 8';
			} elseif ( '6.1' === $version ) {
				return 'Windows 7';
			}
			return 'Windows';
		} elseif ( strpos( $user_agent, 'Windows' ) !== false ) {
			return 'Windows';
		}

		// Mac OSX.
		if ( preg_match( '/Mac OS X ([0-9._]+)/', $user_agent, $matches ) ) {
			$version = str_replace( '_', '.', $matches[1] );
			return 'Mac OSX ' . $version;
		} elseif ( strpos( $user_agent, 'Mac OS X' ) !== false || strpos( $user_agent, 'Macintosh' ) !== false ) {
			return 'Mac OSX';
		}

		// iOS (check before generic Mac detection).
		if ( preg_match( '/OS ([0-9_]+) like Mac OS X/', $user_agent, $matches ) ) {
			$version = str_replace( '_', '.', $matches[1] );
			if ( strpos( $user_agent, 'iPad' ) !== false ) {
				return 'iPadOS ' . $version;
			}
			return 'iOS ' . $version;
		} elseif ( strpos( $user_agent, 'iPhone' ) !== false || strpos( $user_agent, 'iPad' ) !== false || strpos( $user_agent, 'iPod' ) !== false ) {
			return 'iOS';
		}

		// Android.
		if ( preg_match( '/Android ([0-9.]+)/', $user_agent, $matches ) ) {
			return 'Android ' . $matches[1];
		} elseif ( strpos( $user_agent, 'Android' ) !== false ) {
			return 'Android';
		}

		// Chrome OS.
		if ( strpos( $user_agent, 'CrOS' ) !== false ) {
			return 'Chrome OS';
		}

		// Linux.
		if ( strpos( $user_agent, 'Linux' ) !== false ) {
			return 'Linux';
		}

		return 'Unknown';
	}

	/**
	 * Get full user agent information
	 *
	 * Returns both browser and OS in a single call for convenience.
	 *
	 * @param string $user_agent User agent string.
	 * @return array {
	 *     User agent information.
	 *
	 *     @type string $browser     Browser name and version.
	 *     @type string $os          Operating system name.
	 *     @type string $device_type Device type: mobile, tablet, or desktop.
	 *     @type string $is_bot      Bot name if detected, empty string otherwise.
	 *     @type string $raw         Original user agent string.
	 * }
	 */
	public function parse( $user_agent ) {
		return array(
			'browser'     => $this->parse_browser( $user_agent ),
			'os'          => $this->parse_os( $user_agent ),
			'device_type' => $this->get_device_type( $user_agent ),
			'is_bot'      => $this->get_bot_name( $user_agent ),
			'raw'         => $user_agent,
		);
	}

	/**
	 * Detect device type from User-Agent.
	 *
	 * @param string $user_agent The user agent string.
	 * @return string Device type: 'mobile', 'tablet', or 'desktop'.
	 */
	public function get_device_type( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return 'desktop';
		}

		$user_agent_lower = strtolower( $user_agent );

		// Tablets first (before mobile, as some tablets contain 'mobile').
		$tablets = array(
			'ipad',
			'tablet',
			'kindle',
			'silk',
			'playbook',
			'nexus 7',
			'nexus 9',
			'nexus 10',
			'sm-t',      // Samsung tablets.
			'gt-p',      // Samsung tablets.
			'surface',
		);

		foreach ( $tablets as $tablet ) {
			if ( strpos( $user_agent_lower, $tablet ) !== false ) {
				return 'tablet';
			}
		}

		// Mobile devices.
		$mobiles = array(
			'mobile',
			'iphone',
			'ipod',
			'android',
			'webos',
			'blackberry',
			'opera mini',
			'opera mobi',
			'windows phone',
			'iemobile',
			'wpdesktop',
			'bb10',
		);

		foreach ( $mobiles as $mobile ) {
			if ( strpos( $user_agent_lower, $mobile ) !== false ) {
				// Android without 'mobile' is likely a tablet.
				if ( 'android' === $mobile && strpos( $user_agent_lower, 'mobile' ) === false ) {
					return 'tablet';
				}
				return 'mobile';
			}
		}

		return 'desktop';
	}

	/**
	 * Get the bot name if User-Agent is a bot.
	 *
	 * @param string $user_agent The user agent string.
	 * @return string Bot name or empty string if not a bot.
	 */
	public function get_bot_name( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return '';
		}

		$user_agent_lower = strtolower( $user_agent );

		// Known bots with their display names.
		$bots = array(
			'googlebot'           => 'Googlebot',
			'bingbot'             => 'Bingbot',
			'slurp'               => 'Yahoo',
			'duckduckbot'         => 'DuckDuckBot',
			'baiduspider'         => 'Baidu',
			'yandexbot'           => 'Yandex',
			'facebookexternalhit' => 'Facebook',
			'facebot'             => 'Facebook',
			'twitterbot'          => 'Twitter',
			'linkedinbot'         => 'LinkedIn',
			'pinterest'           => 'Pinterest',
			'slackbot'            => 'Slack',
			'telegrambot'         => 'Telegram',
			'whatsapp'            => 'WhatsApp',
			'applebot'            => 'Apple',
			'semrushbot'          => 'SEMrush',
			'ahrefsbot'           => 'Ahrefs',
			'mj12bot'             => 'Majestic',
			'dotbot'              => 'Moz',
			'rogerbot'            => 'Moz',
			'screaming frog'      => 'Screaming Frog',
			'uptimerobot'         => 'UptimeRobot',
			'pingdom'             => 'Pingdom',
			'gtmetrix'            => 'GTmetrix',
			'headlesschrome'      => 'Headless Chrome',
			'phantomjs'           => 'PhantomJS',
			'selenium'            => 'Selenium',
			'puppeteer'           => 'Puppeteer',
			'playwright'          => 'Playwright',
			'wget'                => 'Wget',
			'curl'                => 'cURL',
			'python-requests'     => 'Python',
			'go-http-client'      => 'Go HTTP',
			'java/'               => 'Java',
			'bot'                 => 'Bot',
			'crawler'             => 'Crawler',
			'spider'              => 'Spider',
			'scraper'             => 'Scraper',
		);

		foreach ( $bots as $pattern => $name ) {
			if ( strpos( $user_agent_lower, $pattern ) !== false ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Check if user agent is a mobile device
	 *
	 * @param string $user_agent User agent string.
	 * @return bool True if mobile device detected.
	 */
	public function is_mobile( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return false;
		}

		$mobile_indicators = array(
			'Mobile',
			'Android',
			'iPhone',
			'iPad',
			'iPod',
			'BlackBerry',
			'Windows Phone',
			'webOS',
		);

		foreach ( $mobile_indicators as $indicator ) {
			if ( strpos( $user_agent, $indicator ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if user agent is a bot/crawler
	 *
	 * @param string $user_agent User agent string.
	 * @return bool True if bot/crawler detected.
	 */
	public function is_bot( $user_agent ) {
		if ( empty( $user_agent ) ) {
			return false;
		}

		$bot_indicators = array(
			'bot',
			'crawler',
			'spider',
			'scraper',
			'slurp',
			'facebook',
			'twitter',
			'linkedin',
			'google',
			'bing',
			'yahoo',
			'baidu',
			'yandex',
		);

		$user_agent_lower = strtolower( $user_agent );

		foreach ( $bot_indicators as $indicator ) {
			if ( strpos( $user_agent_lower, $indicator ) !== false ) {
				return true;
			}
		}

		return false;
	}
}
