<?php
/**
 * Inbox Item Renderer Class
 *
 * Presentation layer for inbox items.
 * Renders HTML for visitor inbox items in the dashboard.
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cnvrse_Inbox_Item_Renderer
 *
 * Responsible for rendering inbox item HTML.
 * Separates presentation logic from data and business logic.
 */
class Cnvrse_Inbox_Item_Renderer {

	/**
	 * Singleton instance
	 *
	 * @var Cnvrse_Inbox_Item_Renderer
	 */
	private static $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @return Cnvrse_Inbox_Item_Renderer
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor (singleton pattern)
	 */
	private function __construct() {
		// Private constructor.
	}

	/**
	 * Render inbox item HTML
	 *
	 * Modern card-style layout with avatar, status, and preview.
	 *
	 * @param Cnvrse_Visitor $visitor Visitor object.
	 * @return string HTML markup.
	 */
	public function render( Cnvrse_Visitor $visitor ) {
		$has_unread = $visitor->has_unread();
		$item_class = 'inbox-item' . ( $has_unread ? ' inbox-item--unread' : '' );

		// Get chat number for ID display.
		$chat_number = $visitor->get_chat_number();

		// Get location.
		$location = $visitor->get_location_display();

		// Parse URL for domain and path tags.
		$current_page = $visitor->get_current_page();
		$domain       = '';
		$path         = '/';
		if ( ! empty( $current_page ) ) {
			$parsed = wp_parse_url( $current_page );
			$domain = isset( $parsed['host'] ) ? $parsed['host'] : '';
			$path   = isset( $parsed['path'] ) ? $parsed['path'] : '/';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $item_class ); ?>"
			role="listitem"
			tabindex="0"
			<?php // translators: %s: Visitor display name. ?>
			aria-label="<?php echo esc_attr( sprintf( __( 'Conversation with %s', 'cnvrse' ), $visitor->get_display_name() ) ); ?>"
			data-conversation-id="<?php echo esc_attr( $visitor->get_id() ); ?>"
			data-tier="<?php echo esc_attr( $visitor->get_tier() ); ?>">

			<?php $this->render_avatar( $visitor, $has_unread ? $visitor->get_unread_count() : 0 ); ?>

			<div class="inbox-item__content">
				<!-- Row 1: Chat ID + Time -->
				<div class="inbox-item__top">
					<span class="inbox-item__id"><?php echo esc_html( $chat_number ); ?></span>
					<span class="inbox-item__time"><?php echo esc_html( $this->get_relative_time( $visitor ) ); ?></span>
				</div>
				<!-- Row 2: Location -->
				<div class="inbox-item__location"><?php echo esc_html( $location ); ?></div>
				<!-- Row 3: Domain + Path tags -->
				<div class="inbox-item__tags">
					<?php if ( ! empty( $domain ) ) : ?>
						<span class="inbox-item__tag"><?php echo esc_html( $domain ); ?></span>
					<?php endif; ?>
					<span class="inbox-item__tag"><?php echo esc_html( $path ); ?></span>
				</div>
			</div>

			<?php
			/**
			 * Fires after inbox item content
			 *
			 * @param Cnvrse_Visitor $visitor Visitor object.
			 */
			do_action( 'cnvrse_inbox_item_after_content', $visitor );
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render avatar with initials, online status, and unread badge
	 *
	 * @param Cnvrse_Visitor $visitor      Visitor object.
	 * @param int            $unread_count Unread message count.
	 * @return void
	 */
	private function render_avatar( Cnvrse_Visitor $visitor, int $unread_count = 0 ) {
		$initials  = $this->get_initials( $visitor );
		$is_online = method_exists( $visitor, 'is_online' ) ? $visitor->is_online() : false;
		$email     = $visitor->get_email();

		// Generate Gravatar URL from email (same as JS does for profile sidebar).
		$gravatar_url = '';
		if ( ! empty( $email ) ) {
			$hash         = md5( strtolower( trim( $email ) ) );
			$gravatar_url = 'https://www.gravatar.com/avatar' . '/' . $hash . '?d=404&s=40';
		}

		// Compute placeholder index (1-10) from visitor_id - MUST match REST API formula!
		// REST API extracts numeric from visitor_id string (e.g., "vis_1234567890_abc" -> 1234567890)
		$placeholder_index = 1;
		$visitor_id        = $visitor->get_visitor_id();
		if ( ! empty( $visitor_id ) ) {
			$numeric = preg_replace( '/[^0-9]/', '', $visitor_id );
			if ( ! empty( $numeric ) ) {
				$placeholder_index = ( absint( substr( $numeric, 0, 10 ) ) % 10 ) + 1;
			}
		}
		$avatar_class = 'inbox-item__avatar inbox-item__avatar--placeholder-' . $placeholder_index;

		// Cap unread display at 9+ (iOS/WhatsApp style).
		$unread_display = $unread_count > 9 ? '9+' : (string) $unread_count;
		?>
		<div class="<?php echo esc_attr( $avatar_class ); ?>">
			<?php if ( ! empty( $gravatar_url ) ) : ?>
				<img src="<?php echo esc_url( $gravatar_url ); ?>"
					alt=""
					class="inbox-item__avatar-img"
					onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
				<span class="inbox-item__avatar-initials" style="display:none;"><?php echo esc_html( $initials ); ?></span>
			<?php else : ?>
				<span class="inbox-item__avatar-initials"><?php echo esc_html( $initials ); ?></span>
			<?php endif; ?>
			<?php if ( $is_online ) : ?>
				<span class="inbox-item__status inbox-item__status--online"></span>
			<?php endif; ?>
			<?php if ( $unread_count > 0 ) : ?>
				<span class="inbox-item__unread-badge"><?php echo esc_html( $unread_display ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Get initials from visitor name
	 *
	 * @param Cnvrse_Visitor $visitor Visitor object.
	 * @return string 1-2 character initials.
	 */
	private function get_initials( Cnvrse_Visitor $visitor ) {
		$name = $visitor->get_display_name();

		// If it's an email, use first letter.
		if ( strpos( $name, '@' ) !== false ) {
			return strtoupper( substr( $name, 0, 1 ) );
		}

		// If it starts with "Unknown", use "?"
		if ( strpos( $name, 'Unknown' ) === 0 ) {
			return '?';
		}

		// Get initials from words.
		$words    = preg_split( '/[\s,]+/', $name );
		$initials = '';
		foreach ( $words as $word ) {
			if ( ! empty( $word ) && ctype_alpha( $word[0] ) ) {
				$initials .= strtoupper( $word[0] );
				if ( strlen( $initials ) >= 2 ) {
					break;
				}
			}
		}

		return ! empty( $initials ) ? $initials : '?';
	}

	/**
	 * Get relative time string
	 *
	 * @param Cnvrse_Visitor $visitor Visitor object.
	 * @return string Relative time (e.g., "2m", "1h", "3d").
	 */
	private function get_relative_time( Cnvrse_Visitor $visitor ) {
		$last_activity = $visitor->get_last_activity();

		if ( empty( $last_activity ) ) {
			return '';
		}

		// last_activity is always a Unix timestamp (int) - see cnvrse_update_last_activity().
		$timestamp = (int) $last_activity;
		if ( ! $timestamp ) {
			return '';
		}

		$diff = time() - $timestamp;

		if ( $diff < 60 ) {
			return __( 'now', 'cnvrse' );
		} elseif ( $diff < 3600 ) {
			// translators: %d: Number of minutes ago (e.g., "5m" for 5 minutes).
			return sprintf( __( '%dm', 'cnvrse' ), floor( $diff / 60 ) );
		} elseif ( $diff < 86400 ) {
			// translators: %d: Number of hours ago (e.g., "2h" for 2 hours).
			return sprintf( __( '%dh', 'cnvrse' ), floor( $diff / 3600 ) );
		} elseif ( $diff < 604800 ) {
			// translators: %d: Number of days ago (e.g., "3d" for 3 days).
			return sprintf( __( '%dd', 'cnvrse' ), floor( $diff / 86400 ) );
		} else {
			// Convert Unix timestamp to datetime for display helper.
			$datetime_utc = gmdate( 'Y-m-d H:i:s', $timestamp );
			return Cnvrse_Timezone_Helper::format_for_display( $datetime_utc, 'M j' );
		}
	}
}
