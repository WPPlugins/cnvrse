<?php
/**
 * This file is part of Cnvrse Lite.
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @since 1.3.0
 * @since 2.0.0
 */
class Cnvrse_Page_View_Service {

	/**
	 * @var Cnvrse_Conversation_Repository
	 */
	private $repo;

	public function __construct() {
		$this->repo = Cnvrse_Conversation_Repository::instance();
	}

	/**
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response Response object.
	 */
	public function track( $request ) {
		$visitor_id   = cnvrse_get_string_param( $request, 'visitor_id' );
		$current_page = cnvrse_get_url_param( $request, 'current_page' );
		$page_title   = cnvrse_get_string_param( $request, 'page_title' );
		$referrer     = cnvrse_get_url_param( $request, 'referrer' );

		$user_email = cnvrse_get_string_param( $request, 'email' );
		$user_name  = cnvrse_get_string_param( $request, 'name' );
		$user_phone = cnvrse_get_string_param( $request, 'phone' );
		$user_id    = absint( $request->get_param( 'user_id' ) );

		$client_data = array(
			'screen_resolution'   => cnvrse_get_string_param( $request, 'screen_resolution' ),
			'connection_type'     => cnvrse_get_string_param( $request, 'connection_type' ),
			'is_webdriver'        => (bool) $request->get_param( 'is_webdriver' ),
			'landing_page'        => cnvrse_get_url_param( $request, 'landing_page' ),
			'utm_source'          => cnvrse_get_string_param( $request, 'utm_source' ),
			'utm_medium'          => cnvrse_get_string_param( $request, 'utm_medium' ),
			'utm_campaign'        => cnvrse_get_string_param( $request, 'utm_campaign' ),
			'scroll_depth'        => absint( $request->get_param( 'scroll_depth' ) ),
			'cpu_cores'           => absint( $request->get_param( 'cpu_cores' ) ),
			'device_memory'       => (float) $request->get_param( 'device_memory' ),
			'touch_points'        => $request->get_param( 'touch_points' ),
			'has_battery'         => (bool) $request->get_param( 'has_battery' ),
			'battery_level'       => absint( $request->get_param( 'battery_level' ) ),
			'battery_charging'    => (bool) $request->get_param( 'battery_charging' ),
			'ua_platform'         => cnvrse_get_string_param( $request, 'ua_platform' ),
			'ua_platform_version' => cnvrse_get_string_param( $request, 'ua_platform_version' ),
			'ua_architecture'     => cnvrse_get_string_param( $request, 'ua_architecture' ),
		);

		$site_key = $request->get_header( 'X-Cnvrse-Site-Key' );
		$is_local = empty( $site_key );

		$visitor_data  = $this->resolve_visitor_id( $visitor_id );
		$visitor_id    = $visitor_data['visitor_id'];
		$was_generated = $visitor_data['generated'];

		if ( empty( $current_page ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'current_page required',
				),
				400
			);
		}

		$pro_response = $this->handle_pro_routing( $request );
		if ( null !== $pro_response ) {
			return $pro_response;
		}

		$conversation_id = $this->find_or_create_conversation( $visitor_id, $current_page, $referrer );

		if ( is_wp_error( $conversation_id ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => $conversation_id->get_error_message(),
				),
				500
			);
		}

		$this->store_client_data( $conversation_id, $client_data );
		$this->update_page_metadata( $conversation_id, $current_page, $page_title );
		$this->maybe_identify_visitor( $conversation_id, $user_email, $user_name, $user_phone, $user_id, $is_local );
		cnvrse_update_last_activity( $conversation_id );

		$widget        = get_option( 'cnvrse_widget', array() );
		$response_data = array(
			'success'         => true,
			'conversation_id' => $conversation_id,
			'visitor_id'      => $visitor_id,
			'widget_enabled'  => (bool) apply_filters(
				'cnvrse_widget_enabled',
				$widget['enabled'] ?? true
			),
		);

		if ( $was_generated ) {
			$response_data['visitor_id_generated'] = true;
		}

		return new WP_REST_Response( $response_data, 200 );
	}

	/**
	 * @param string $visitor_id Visitor ID from request.
	 * @return array Array with 'visitor_id' and 'generated' keys.
	 */
	private function resolve_visitor_id( $visitor_id ) {
		$generated = false;

		if ( empty( $visitor_id ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( isset( $_COOKIE['cnvrse_vid'] ) && ! empty( $_COOKIE['cnvrse_vid'] ) ) {
				$visitor_id = sanitize_text_field( wp_unslash( $_COOKIE['cnvrse_vid'] ) );
			} else {
				$visitor_id = 'vis_' . time() . '_' . wp_generate_password( 8, false, false );
				$generated  = true;
			}
		}

		return array(
			'visitor_id' => $visitor_id,
			'generated'  => $generated,
		);
	}

	/**
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|null
	 */
	private function handle_pro_routing( $request ) {
		$site_key = $request->get_header( 'X-Cnvrse-Site-Key' );

		if ( $site_key && defined( 'CNVRSE_PRO_VERSION' ) ) {
			if ( class_exists( 'CNVRSE_HUB_API' ) ) {
				$hub_api    = CNVRSE_HUB_API::instance();
				$validation = $hub_api->validate_site_key( $request );

				if ( is_wp_error( $validation ) ) {
					return $validation;
				}

				return $hub_api->track_page_view( $request );
			}
		}

		return null;
	}

	/**
	 * @param string $visitor_id   Visitor ID.
	 * @param string $current_page Current page URL.
	 * @param string $referrer     External referrer URL.
	 * @return int|WP_Error Conversation ID or error.
	 */
	private function find_or_create_conversation( $visitor_id, $current_page, $referrer = '' ) {
		$conversations = $this->repo->get_by_visitor_id( sanitize_key( $visitor_id ), 1 );

		if ( empty( $conversations ) ) {
			return $this->create_new_conversation( $visitor_id, $current_page, $referrer );
		}

		$conversation_id = $conversations[0]['conversation_id'];
		$this->maybe_reopen_conversation( $conversation_id, $visitor_id );

		return $conversation_id;
	}

	/**
	 * @param string $visitor_id   Visitor ID.
	 * @param string $current_page Current page URL.
	 * @param string $referrer     External referrer URL.
	 * @return int|WP_Error Conversation ID or error.
	 */
	private function create_new_conversation( $visitor_id, $current_page, $referrer = '' ) {
		$manager = Cnvrse_Conversation_Manager::instance();

		$ip_detector = new \Cnvrse_IP_Detector();
		$ip          = $ip_detector->get_visitor_ip();

		$conversation_meta = array(
			'_cnvrse_visitor_id'   => $visitor_id,
			'_cnvrse_current_page' => $current_page,
			'_cnvrse_first_seen'   => Cnvrse_Timezone_Helper::get_utc_timestamp(),
			'_cnvrse_visitor_ip'   => $ip,
		);

		if ( ! empty( $referrer ) ) {
			$conversation_meta['_cnvrse_referrer'] = $referrer;
		}

		$accept_language = $this->get_accept_language();
		if ( ! empty( $accept_language ) ) {
			$conversation_meta['_cnvrse_accept_language'] = $accept_language;
		}

		$conversation_meta['_cnvrse_js_enabled'] = 'yes';

		$browser_data      = $this->capture_browser_data();
		$conversation_meta = array_merge( $conversation_meta, $browser_data );

		if ( ! empty( $ip ) && ! $ip_detector->is_local_ip( $ip ) ) {
			$geolocation = new \Cnvrse_Geolocation();
			$location    = $geolocation->lookup( $ip, true );

			if ( $location['success'] ) {
				$conversation_meta['_cnvrse_visitor_city']    = $location['city'];
				$conversation_meta['_cnvrse_visitor_region']  = $location['region'];
				$conversation_meta['_cnvrse_visitor_country'] = $location['country'];
			}
		} elseif ( ! empty( $ip ) && $ip_detector->is_local_ip( $ip ) ) {
			$conversation_meta['_cnvrse_visitor_city'] = 'Local';
		}

		$conversation_id = $manager->create_conversation(
			array(
				'meta' => $conversation_meta,
			)
		);

		if ( ! $conversation_id || is_wp_error( $conversation_id ) ) {
			return new WP_Error( 'create_failed', 'Failed to create conversation' );
		}

		return $conversation_id;
	}

	/**
	 * Reopen conversation if visitor left and returned
	 *
	 * @param int    $conversation_id Conversation ID.
	 * @param string $visitor_id      Visitor ID.
	 * @return void
	 */
	private function maybe_reopen_conversation( $conversation_id, $visitor_id ) {
		$manager = Cnvrse_Conversation_Manager::instance();
		$status  = $manager->get_status( $conversation_id );

		if ( 'visitor_left' !== $status ) {
			return;
		}

		$manager->update_status( $conversation_id, 'open' );

		$db = Cnvrse_Database::instance();
		$db->insert_message(
			array(
				'conversation_id' => $conversation_id,
				'visitor_id'      => $visitor_id,
				'message'         => '— Visitor returned —',
				'sender'          => 'system',
			)
		);

		$this->repo->update_last_activity( $conversation_id );
	}

	/**
	 * @return array Meta data array.
	 */
	private function capture_browser_data() {
		$meta = array();

		$request_helper = new \Cnvrse_Request_Helper();
		$user_agent     = $request_helper->get_user_agent();

		if ( ! $user_agent ) {
			return $meta;
		}

		$meta['_cnvrse_user_agent'] = $user_agent;

		$parser = new \Cnvrse_User_Agent_Parser();
		$parsed = $parser->parse( $user_agent );

		if ( ! empty( $parsed['browser'] ) ) {
			$meta['_cnvrse_browser'] = $parsed['browser'];
		}

		if ( ! empty( $parsed['os'] ) ) {
			$meta['_cnvrse_os'] = $parsed['os'];
		}

		if ( ! empty( $parsed['device_type'] ) ) {
			$meta['_cnvrse_device_type'] = $parsed['device_type'];
		}

		if ( ! empty( $parsed['is_bot'] ) ) {
			$meta['_cnvrse_is_bot'] = $parsed['is_bot'];
		}

		return $meta;
	}

	/**
	 * @return string Language code or empty string.
	 */
	private function get_accept_language() {
		if ( ! isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$lang_header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) );
		$languages   = explode( ',', $lang_header );

		if ( empty( $languages[0] ) ) {
			return '';
		}

		$primary = explode( ';', $languages[0] );
		return trim( $primary[0] );
	}

	/**
	 * @param int         $conversation_id Conversation ID.
	 * @param string      $current_page    Current page URL.
	 * @param string|null $page_title      Page title.
	 * @return void
	 */
	private function update_page_metadata( $conversation_id, $current_page, $page_title ) {
		$conv_data = $this->repo->get_by_id( $conversation_id );
		if ( ! $conv_data ) {
			return;
		}

		$previous_page = $conv_data['source_url'] ?? '';
		$page_changed  = ( $previous_page !== $current_page );

		$this->repo->update_core( $conversation_id, array( 'source_url' => $current_page ) );

		$page_views_meta = $this->repo->get_meta( $conversation_id, 'page_views' );
		$page_views      = (int) ( $page_views_meta ? $page_views_meta : 0 );
		$this->repo->update_meta( $conversation_id, 'page_views', $page_views + 1 );

		$this->maybe_backfill_browser_data( $conversation_id );
		$this->record_page_journey( $conversation_id, $current_page, $page_title );

		if ( $page_changed ) {
			$this->repo->update_last_activity( $conversation_id );
		}
	}

	/**
	 * @param int $conversation_id Conversation ID.
	 * @return void
	 */
	private function maybe_backfill_browser_data( $conversation_id ) {
		$conv_data = $this->repo->get_by_id( $conversation_id );
		if ( ! $conv_data ) {
			return;
		}

		$has_user_agent = ! empty( $conv_data['user_agent'] );

		if ( ! $has_user_agent ) {
			$browser_data = $this->capture_browser_data();
			foreach ( $browser_data as $key => $value ) {
				$meta_key = str_replace( '_cnvrse_', '', $key );
				if ( 'user_agent' === $meta_key ) {
					$this->repo->update_core( $conversation_id, array( 'user_agent' => $value ) );
				} else {
					$this->repo->update_meta( $conversation_id, $meta_key, $value );
				}
			}
			return;
		}

		$backfill_fields = array(
			'device_type'     => null,
			'accept_language' => null,
			'js_enabled'      => 'yes',
		);

		foreach ( $backfill_fields as $meta_key => $default_value ) {
			$existing = $this->repo->get_meta( $conversation_id, $meta_key );
			if ( empty( $existing ) ) {
				if ( 'device_type' === $meta_key ) {
					$user_agent = $conv_data['user_agent'];
					if ( $user_agent && class_exists( 'Cnvrse_User_Agent_Parser' ) ) {
						$parser      = new \Cnvrse_User_Agent_Parser();
						$device_type = $parser->get_device_type( $user_agent );
						$this->repo->update_meta( $conversation_id, $meta_key, $device_type );
					}
				} elseif ( 'accept_language' === $meta_key ) {
					$accept_language = $this->get_accept_language();
					if ( ! empty( $accept_language ) ) {
						$this->repo->update_meta( $conversation_id, $meta_key, $accept_language );
					}
				} elseif ( null !== $default_value ) {
					$this->repo->update_meta( $conversation_id, $meta_key, $default_value );
				}
			}
		}
	}

	/**
	 * @param int         $conversation_id Conversation ID.
	 * @param string      $url             Page URL.
	 * @param string|null $title           Page title.
	 * @return void
	 */
	private function record_page_journey( $conversation_id, $url, $title ) {
		$page_journey = $this->repo->get_meta( $conversation_id, 'page_journey' );

		if ( ! is_array( $page_journey ) ) {
			$page_journey = array();
		}

		$last_entry = ! empty( $page_journey ) ? end( $page_journey ) : null;

		if ( $last_entry && $last_entry['url'] === $url ) {
			return;
		}

		$page_journey[] = array(
			'url'       => $url,
			'title'     => $title,
			'timestamp' => current_time( 'mysql', 1 ),
		);

		if ( count( $page_journey ) > 20 ) {
			$page_journey = array_slice( $page_journey, -20 );
		}

		$this->repo->update_meta( $conversation_id, 'page_journey', $page_journey );
	}

	/**
	 * @param int    $conversation_id Conversation ID.
	 * @param string $email           User email.
	 * @param string $name            User name.
	 * @param string $phone           User phone.
	 * @param int    $user_id         WordPress user ID.
	 * @param bool   $is_local        Local Hub request.
	 * @return void
	 */
	private function maybe_identify_visitor( $conversation_id, $email, $name, $phone, $user_id = 0, $is_local = false ) {
		if ( empty( $email ) && empty( $name ) && empty( $phone ) && empty( $user_id ) ) {
			return;
		}

		if ( ! empty( $email ) ) {
			$existing = $this->repo->get_meta( $conversation_id, 'visitor_email' );
			if ( empty( $existing ) ) {
				$this->repo->update_meta( $conversation_id, 'visitor_email', sanitize_email( $email ) );
			}
		}

		if ( ! empty( $name ) ) {
			$existing = $this->repo->get_meta( $conversation_id, 'visitor_name' );
			if ( empty( $existing ) ) {
				$this->repo->update_meta( $conversation_id, 'visitor_name', sanitize_text_field( $name ) );
			}
		}

		if ( ! empty( $phone ) ) {
			$existing = $this->repo->get_meta( $conversation_id, 'visitor_phone' );
			if ( empty( $existing ) ) {
				$this->repo->update_meta( $conversation_id, 'visitor_phone', sanitize_text_field( $phone ) );
			}
		}

		if ( $user_id > 0 ) {
			$meta_key = $is_local ? 'wp_user_id' : 'satellite_user_id';
			$existing = $this->repo->get_meta( $conversation_id, $meta_key );
			if ( empty( $existing ) ) {
				$this->repo->update_meta( $conversation_id, $meta_key, absint( $user_id ) );
			}
		}
	}

	/**
	 * @param int   $conversation_id Conversation ID.
	 * @param array $client_data     Client data array.
	 * @return void
	 */
	private function store_client_data( $conversation_id, $client_data ) {
		$string_fields = array(
			'screen_resolution',
			'connection_type',
			'landing_page',
			'utm_source',
			'utm_medium',
			'utm_campaign',
		);

		foreach ( $string_fields as $meta_key ) {
			if ( ! empty( $client_data[ $meta_key ] ) ) {
				$existing = $this->repo->get_meta( $conversation_id, $meta_key );
				if ( empty( $existing ) ) {
					$this->repo->update_meta( $conversation_id, $meta_key, $client_data[ $meta_key ] );
				}
			}
		}

		$ua_fields = array(
			'ua_platform',
			'ua_platform_version',
			'ua_architecture',
		);

		foreach ( $ua_fields as $meta_key ) {
			if ( ! empty( $client_data[ $meta_key ] ) ) {
				$existing = $this->repo->get_meta( $conversation_id, $meta_key );
				
				if ( empty( $existing ) || $existing !== $client_data[ $meta_key ] ) {
					$this->repo->update_meta( $conversation_id, $meta_key, $client_data[ $meta_key ] );
				}
			}
		}

		$numeric_fields = array( 'cpu_cores', 'device_memory' );

		foreach ( $numeric_fields as $meta_key ) {
			if ( ! empty( $client_data[ $meta_key ] ) && $client_data[ $meta_key ] > 0 ) {
				$existing = $this->repo->get_meta( $conversation_id, $meta_key );
				if ( null === $existing ) {
					$this->repo->update_meta( $conversation_id, $meta_key, $client_data[ $meta_key ] );
				}
			}
		}

		if ( isset( $client_data['touch_points'] ) && null !== $client_data['touch_points'] ) {
			$existing = $this->repo->get_meta( $conversation_id, 'touch_points' );
			if ( null === $existing ) {
				$this->repo->update_meta( $conversation_id, 'touch_points', (int) $client_data['touch_points'] );
			}
		}

		if ( ! empty( $client_data['is_webdriver'] ) && $client_data['is_webdriver'] ) {
			$existing_bot = $this->repo->get_meta( $conversation_id, 'is_bot' );
			if ( empty( $existing_bot ) ) {
				$this->repo->update_meta( $conversation_id, 'is_bot', 'WebDriver' );
			}
		}

		if ( ! empty( $client_data['scroll_depth'] ) && $client_data['scroll_depth'] > 0 ) {
			$scroll_depth_meta = $this->repo->get_meta( $conversation_id, 'scroll_depth' );
			$current_depth      = (int) ( $scroll_depth_meta ? $scroll_depth_meta : 0 );
			if ( $client_data['scroll_depth'] > $current_depth ) {
				$this->repo->update_meta( $conversation_id, 'scroll_depth', $client_data['scroll_depth'] );
			}
		}

		if ( ! empty( $client_data['has_battery'] ) ) {
			$existing_battery = $this->repo->get_meta( $conversation_id, 'has_battery' );
			if ( empty( $existing_battery ) ) {
				$this->repo->update_meta( $conversation_id, 'has_battery', 'yes' );

				if ( isset( $client_data['battery_level'] ) ) {
					$this->repo->update_meta( $conversation_id, 'battery_level', absint( $client_data['battery_level'] ) );
				}
				if ( isset( $client_data['battery_charging'] ) ) {
					$this->repo->update_meta( $conversation_id, 'battery_charging', $client_data['battery_charging'] ? 'yes' : 'no' );
				}

				$current_device_type = $this->repo->get_meta( $conversation_id, 'device_type' );
				if ( 'desktop' === $current_device_type ) {
					$this->repo->update_meta( $conversation_id, 'device_type', 'laptop' );
				}
			}
		}
	}
}
