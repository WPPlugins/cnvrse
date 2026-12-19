<?php
/**
 * Settings Page Class
 *
 * Renders the admin settings page. Designed for extension by Pro plugin.
 *
 * @package Cnvrse
 * @since 2.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings Page Class.
 *
 * Base class that renders Lite settings. Pro hooks into extension points
 * to add additional fields without modifying this file.
 *
 * @since 2.9.0
 */
class Cnvrse_Settings_Page {

	/**
	 * Option values loaded from database.
	 *
	 * @var array
	 */
	protected $options = array();

	/**
	 * Whether Telegram is connected.
	 *
	 * @var bool
	 */
	protected $is_connected = false;

	/**
	 * Obfuscated token for display.
	 *
	 * @var string
	 */
	protected $obfuscated_token = '';

	/**
	 * Obfuscated chat ID for display.
	 *
	 * @var string
	 */
	protected $obfuscated_chat = '';

	/**
	 * @var bool
	 */
	protected $is_discord_connected = false;

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render(): void {
		$this->load_options();
		$this->render_page_start();
		$this->render_content_start();
		$this->render_notices();
		$this->render_form_start();
		$this->render_messaging_channels();
		$this->render_widget_section();
		$this->render_form_end();
		$this->render_scripts();
		$this->render_content_end();
		$this->render_page_end();
	}

	/**
	 * Load options from database.
	 *
	 * @return void
	 */
	protected function load_options(): void {
		// Load from grouped options (cnvrse_widget, cnvrse_teaser, cnvrse_telegram).
		$widget   = get_option( 'cnvrse_widget', array() );
		$teaser   = get_option( 'cnvrse_teaser', array() );
		$telegram = get_option( 'cnvrse_telegram', array() );
		$discord  = get_option( 'cnvrse_discord', array() );

		$this->options = array(
			// Telegram options.
			'bot_token'       => $telegram['bot_token'] ?? '',
			'chat_id'         => $telegram['chat_id'] ?? '',
			'bot_validated'   => $telegram['bot_validated'] ?? false,
			'bot_name'        => $telegram['bot_name'] ?? '',
			'bot_username'    => $telegram['bot_username'] ?? '',
			'chat_validated'  => $telegram['chat_validated'] ?? false,
			// Discord options.
			'discord_bot_token'         => $discord['bot_token'] ?? '',
			'discord_channel_id'        => $discord['channel_id'] ?? '',
			'discord_bot_validated'     => $discord['bot_validated'] ?? false,
			'discord_bot_name'          => $discord['bot_name'] ?? '',
			'discord_bot_username'      => $discord['bot_username'] ?? '',
			'discord_channel_validated' => $discord['channel_validated'] ?? false,
			'discord_channel_name'      => $discord['channel_name'] ?? '',
			'discord_guild_name'        => $discord['guild_name'] ?? '',
			// Widget options.
			'enable_chat'     => $widget['enabled'] ?? true,
			'chat_title'      => $widget['title'] ?? __( 'Chat with us', 'cnvrse' ),
			'chat_subtitle'   => $widget['subtitle'] ?? __( 'We typically reply within minutes', 'cnvrse' ),
			'welcome_msg'     => $widget['welcome'] ?? __( 'Hi! How can we help you today?', 'cnvrse' ),
			'widget_color'    => $widget['widget_color'] ?? '#1a212b',
			// Teaser options.
			'teaser_top'      => $teaser['suggestion_top'] ?? __( 'Chat with Sales', 'cnvrse' ),
			'teaser_bottom'   => $teaser['suggestion_bottom'] ?? __( "I'm a Paying Customer & Need Help", 'cnvrse' ),
			'teaser_greeting' => $teaser['greeting'] ?? __( 'Hi there', 'cnvrse' ),
			'teaser_message'  => $teaser['message'] ?? __( 'Let us know if you have any questions, we are here to help.', 'cnvrse' ),
			// Signals.
			'signals_enabled' => 'disabled' !== Cnvrse_Signls_Runtime::consent_status(),
		);

		// Determine connection state.
		$this->is_connected = $this->options['bot_validated']
			&& $this->options['chat_validated']
			&& $this->options['bot_token']
			&& $this->options['chat_id'];

		$this->is_discord_connected = $this->options['discord_bot_validated']
			&& $this->options['discord_channel_validated']
			&& $this->options['discord_bot_token']
			&& $this->options['discord_channel_id'];

		// Generate obfuscated values.
		if ( $this->is_connected && $this->options['bot_token'] ) {
			$parts = explode( ':', $this->options['bot_token'] );
			if ( count( $parts ) === 2 ) {
				$this->obfuscated_token = $parts[0] . ':' . substr( $parts[1], 0, 3 ) . str_repeat( '•', 18 );
			} else {
				$this->obfuscated_token = substr( $this->options['bot_token'], 0, 15 ) . str_repeat( '•', 15 );
			}
		}
		if ( $this->is_connected && $this->options['chat_id'] ) {
			$this->obfuscated_chat = substr( $this->options['chat_id'], 0, 5 ) . str_repeat( '*', max( 0, strlen( $this->options['chat_id'] ) - 5 ) );
		}
	}

	/**
	 * Render page wrapper start.
	 *
	 * @return void
	 */
	protected function render_page_start(): void {
		?>
	<div class="cnvrse-page">
	<div class="wrap">
		<?php include __DIR__ . '/Templates/admin-header.php'; ?>
		<?php
	}

	/**
	 * Render content wrapper start with navigation.
	 *
	 * @return void
	 */
	protected function render_content_start(): void {
		?>
		<div class="cnvrse-settings__wrapper">
		<!-- Left Navigation -->
		<nav class="cnvrse-settings__navigation">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse' ) ); ?>">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
				</span>
				<?php esc_html_e( 'Dashboard', 'cnvrse' ); ?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-settings' ) ); ?>" class="active">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
				</span>
				<?php esc_html_e( 'Settings', 'cnvrse' ); ?>
			</a>
			<?php
			// Pro: Multi-Site Hub link (only shown when Pro is active).
			if ( defined( 'CNVRSE_PRO_VERSION' ) ) :
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-hub' ) ); ?>">
					<span class="icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
					</span>
					<?php esc_html_e( 'Multi-Site Hub', 'cnvrse' ); ?>
				</a>
				<?php
			endif;
			?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cnvrse-system-status' ) ); ?>">
				<span class="icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
				</span>
				<?php esc_html_e( 'System Status', 'cnvrse' ); ?>
			</a>
		</nav>

		<!-- Main Content -->
		<main class="cnvrse-settings__content cnvrse-settings__content--settings">
			<div class="cnvrse-settings__content-inner">
		<?php
	}

	/**
	 * Render success/error notices.
	 *
	 * @return void
	 */
	protected function render_notices(): void {
		$settings_saved = get_transient( 'cnvrse_settings_saved' );
		if ( $settings_saved && current_user_can( 'manage_options' ) ) :
			delete_transient( 'cnvrse_settings_saved' );
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Settings saved successfully.', 'cnvrse' ); ?></p>
			</div>
			<?php
		endif;
	}

	/**
	 * Render form opening tag with nonce.
	 *
	 * @return void
	 */
	protected function render_form_start(): void {
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'cnvrse_settings', 'cnvrse_settings_nonce' ); ?>
		<?php
	}

	/**
	 * Render Telegram Integration section.
	 *
	 * @return void
	 */
	/**
	 * Render unified Messaging Channels with card picker.
	 *
	 * @return void
	 */
	protected function render_messaging_channels(): void {
		$any_connected = $this->is_connected || $this->is_discord_connected;
		$show_telegram = ( ! $this->is_connected && ! $this->is_discord_connected );
		?>
		<h2><?php esc_html_e( 'Messaging Channels', 'cnvrse' ); ?></h2>
		<p class="cnvrse-channels__description">
			<?php
			if ( $any_connected ) {
				esc_html_e( 'Visitor messages are forwarded to all connected channels. Reply from whichever app you prefer.', 'cnvrse' );
			} else {
				esc_html_e( 'Connect a messaging app to receive visitor messages and reply from your phone. You can connect one or both.', 'cnvrse' );
			}
			?>
		</p>

		<div class="cnvrse-channels">
			<?php $this->render_channel_card( 'telegram' ); ?>
			<?php $this->render_channel_card( 'discord' ); ?>
		</div>

		<div id="cnvrse-telegram-form" class="cnvrse-channel-form" <?php echo $show_telegram ? '' : 'style="display:none;"'; ?>>
			<?php $this->render_telegram_section(); ?>
		</div>

		<div id="cnvrse-discord-form" class="cnvrse-channel-form" style="display:none;">
			<?php $this->render_discord_section(); ?>
		</div>
		<?php
	}

	/**
	 * @param string $channel 'telegram' or 'discord'.
	 * @return void
	 */
	protected function render_channel_card( $channel ): void {
		$is_telegram = 'telegram' === $channel;
		$connected   = $is_telegram ? $this->is_connected : $this->is_discord_connected;
		$name        = $is_telegram ? 'Telegram' : 'Discord';
		$desc        = $is_telegram
			? __( 'Reply to visitors from Telegram. Free, instant delivery via webhooks.', 'cnvrse' )
			: __( 'Reply to visitors from a Discord channel. Free, replies sync every 30s.', 'cnvrse' );

		$classes = 'cnvrse-channel-card';
		if ( $connected ) {
			$classes .= ' cnvrse-channel-card--connected';
		}
		if ( ! $this->is_connected && ! $this->is_discord_connected && $is_telegram ) {
			$classes .= ' cnvrse-channel-card--active cnvrse-channel-card--active-telegram';
		}

		$onclick = '';
		if ( ! $connected ) {
			$onclick = 'onclick="cnvrseToggleChannelForm(\'' . esc_attr( $channel ) . '\')"';
		}
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-channel="<?php echo esc_attr( $channel ); ?>" <?php echo $onclick; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<div class="cnvrse-channel-card__header">
				<div class="cnvrse-channel-card__icon cnvrse-channel-card__icon--<?php echo esc_attr( $channel ); ?>">
					<?php echo $is_telegram ? $this->get_telegram_svg() : $this->get_discord_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<span class="cnvrse-channel-card__title"><?php echo esc_html( $name ); ?></span>
			</div>
			<p class="cnvrse-channel-card__description"><?php echo esc_html( $desc ); ?></p>
			<?php if ( $connected ) : ?>
				<span class="cnvrse-channel-card__badge cnvrse-channel-card__badge--connected">
					<span class="cnvrse-channel-card__badge-dot cnvrse-channel-card__badge-dot--green"></span>
					<?php esc_html_e( 'Connected', 'cnvrse' ); ?>
				</span>
				<?php $this->render_channel_connected_info( $channel ); ?>
			<?php else : ?>
				<span class="cnvrse-channel-card__badge cnvrse-channel-card__badge--not-connected">
					<span class="cnvrse-channel-card__badge-dot cnvrse-channel-card__badge-dot--gray"></span>
					<?php esc_html_e( 'Not connected', 'cnvrse' ); ?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param string $channel 'telegram' or 'discord'.
	 * @return void
	 */
	protected function render_channel_connected_info( $channel ): void {
		?>
		<div class="cnvrse-channel-connected">
			<span>&#10003;
			<?php if ( 'telegram' === $channel ) : ?>
				<?php
				printf(
					/* translators: 1: bot username, 2: obfuscated chat ID */
					esc_html__( '@%1$s · Chat ID %2$s', 'cnvrse' ),
					esc_html( $this->options['bot_username'] ),
					esc_html( $this->obfuscated_chat )
				);
				?>
			<?php else : ?>
				<?php
				printf(
					/* translators: 1: bot name, 2: channel name, 3: server name */
					esc_html__( '%1$s → #%2$s in %3$s', 'cnvrse' ),
					esc_html( $this->options['discord_bot_name'] ),
					esc_html( $this->options['discord_channel_name'] ),
					esc_html( $this->options['discord_guild_name'] )
				);
				?>
			<?php endif; ?>
			</span>
			<?php if ( 'discord' === $channel ) : ?>
				<button type="button" id="cnvrse-discord-disconnect-btn" class="cnvrse-channel-connected__disconnect">
					<?php esc_html_e( 'Disconnect', 'cnvrse' ); ?>
				</button>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @return void
	 */
	protected function render_discord_section(): void {
		?>
		<div class="cnvrse-telegram-field" id="cnvrse-discord-field">
			<label for="cnvrse_discord_bot_token" class="cnvrse-discord-field__label">
				<?php esc_html_e( 'Discord Bot Token', 'cnvrse' ); ?>
			</label>
			<input type="text"
				id="cnvrse_discord_bot_token"
				class="cnvrse-telegram-field__input cnvrse-discord-field__input-standalone"
				placeholder="<?php esc_attr_e( 'Paste your Discord bot token', 'cnvrse' ); ?>" />
			<p class="cnvrse-telegram-field__helper">
				<?php esc_html_e( 'Create a bot at discord.com/developers → Applications → New Application → Bot', 'cnvrse' ); ?>
			</p>

			<label for="cnvrse_discord_channel_id" class="cnvrse-discord-field__label">
				<?php esc_html_e( 'Channel ID', 'cnvrse' ); ?>
			</label>
			<div class="cnvrse-telegram-field__row">
				<input type="text"
					id="cnvrse_discord_channel_id"
					class="cnvrse-telegram-field__input"
					placeholder="<?php esc_attr_e( 'Right-click channel → Copy Channel ID', 'cnvrse' ); ?>" />
				<button type="button"
					id="cnvrse-discord-connect-btn"
					class="cnvrse-telegram-field__btn cnvrse-telegram-field__btn--discord">
					<?php esc_html_e( 'Connect', 'cnvrse' ); ?>
				</button>
			</div>
			<p class="cnvrse-telegram-field__helper" id="cnvrse-discord-helper">
				<?php esc_html_e( 'Enable Developer Mode in Discord Settings → App Settings → Advanced', 'cnvrse' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * @return string
	 */
	protected function get_telegram_svg(): string {
		return '<svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>';
	}

	/**
	 * @return string
	 */
	protected function get_discord_svg(): string {
		return '<svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M20.317 4.3698a19.7913 19.7913 0 00-4.8851-1.5152.0741.0741 0 00-.0785.0371c-.211.3753-.4447.8648-.6083 1.2495-1.8447-.2762-3.68-.2762-5.4868 0-.1636-.3933-.4058-.8742-.6177-1.2495a.077.077 0 00-.0785-.037 19.7363 19.7363 0 00-4.8852 1.515.0699.0699 0 00-.0321.0277C.5334 9.0458-.319 13.5799.0992 18.0578a.0824.0824 0 00.0312.0561c2.0528 1.5076 4.0413 2.4228 5.9929 3.0294a.0777.0777 0 00.0842-.0276c.4616-.6304.8731-1.2952 1.226-1.9942a.076.076 0 00-.0416-.1057c-.6528-.2476-1.2743-.5495-1.8722-.8923a.077.077 0 01-.0076-.1277c.1258-.0943.2517-.1923.3718-.2914a.0743.0743 0 01.0776-.0105c3.9278 1.7933 8.18 1.7933 12.0614 0a.0739.0739 0 01.0785.0095c.1202.099.246.1981.3728.2924a.077.077 0 01-.0066.1276 12.2986 12.2986 0 01-1.873.8914.0766.0766 0 00-.0407.1067c.3604.698.7719 1.3628 1.225 1.9932a.076.076 0 00.0842.0286c1.961-.6067 3.9495-1.5219 6.0023-3.0294a.077.077 0 00.0313-.0552c.5004-5.177-.8382-9.6739-3.5485-13.6604a.061.061 0 00-.0312-.0286zM8.02 15.3312c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9555-2.4189 2.157-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.9555 2.4189-2.1569 2.4189zm7.9748 0c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9554-2.4189 2.1569-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.946 2.4189-2.1568 2.4189z"/></svg>';
	}

	protected function render_telegram_section(): void {
		?>
			<!-- Telegram Configuration Section -->
			<h2><?php esc_html_e( 'Telegram Integration', 'cnvrse' ); ?></h2>

			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="cnvrse_telegram_bot_token"><?php esc_html_e( 'Telegram Bot Token', 'cnvrse' ); ?></label>
					</th>
					<td>
						<div class="cnvrse-telegram-field" id="cnvrse-telegram-field">
							<div class="cnvrse-telegram-field__row">
								<input type="text"
									id="cnvrse_telegram_bot_token"
									name="cnvrse_telegram_bot_token"
									class="cnvrse-telegram-field__input <?php echo $this->is_connected ? 'cnvrse-telegram-field__input--connected' : ''; ?>"
									value="<?php echo $this->is_connected ? esc_attr( $this->obfuscated_token ) : esc_attr( $this->options['bot_token'] ); ?>"
									placeholder="123456789:ABCdefGHIjklMNOpqrsTUVwxyz"
									<?php echo $this->is_connected ? 'readonly' : ''; ?>
									data-real-token="<?php echo esc_attr( $this->options['bot_token'] ); ?>" />
								<button type="button"
									id="cnvrse-connect-btn"
									class="cnvrse-telegram-field__btn <?php echo $this->is_connected ? 'cnvrse-telegram-field__btn--connected' : ''; ?>">
									<?php if ( $this->is_connected ) : ?>
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
											<polyline points="20 6 9 17 4 12"></polyline>
										</svg>
										<?php esc_html_e( 'Connected', 'cnvrse' ); ?>
									<?php else : ?>
										<?php esc_html_e( 'Connect', 'cnvrse' ); ?>
									<?php endif; ?>
								</button>
							</div>
							<input type="hidden" id="cnvrse_telegram_chat_id" name="cnvrse_telegram_chat_id" value="<?php echo esc_attr( $this->options['chat_id'] ); ?>" />
							<p class="cnvrse-telegram-field__helper <?php echo $this->is_connected ? 'cnvrse-telegram-field__helper--connected' : ''; ?>" id="cnvrse-connection-helper">
								<?php if ( $this->is_connected ) : ?>
									<span>
										<span class="cnvrse-telegram-field__checkmark">&#10003;</span>
										<?php
										printf(
											/* translators: 1: bot username, 2: obfuscated chat ID */
											esc_html__( 'Connected to @%1$s with Chat ID %2$s', 'cnvrse' ),
											esc_html( $this->options['bot_username'] ),
											esc_html( $this->obfuscated_chat )
										);
										?>
									</span>
									<button type="button" class="cnvrse-telegram-field__disconnect" id="cnvrse-disconnect-btn">
										<?php esc_html_e( 'Disconnect', 'cnvrse' ); ?>
									</button>
								<?php else : ?>
									<?php esc_html_e( 'Get your bot token from @BotFather on Telegram', 'cnvrse' ); ?>
								<?php endif; ?>
							</p>
						</div>
					</td>
				</tr>
			</table>
		<?php
	}

	/**
	 * Render Widget Settings section.
	 *
	 * @return void
	 */
	protected function render_widget_section(): void {
		?>
			<!-- Widget Settings Section -->
			<h2><?php esc_html_e( 'Widget Settings', 'cnvrse' ); ?></h2>

			<table class="form-table">
		<?php
		$this->render_field_enable_chat();
		$this->render_field_chat_title();
		$this->render_field_chat_subtitle();
		$this->render_field_welcome_message();

		// Pro-only fields (teaser customization, agent picture).
		if ( defined( 'CNVRSE_PRO_VERSION' ) ) {
			$this->render_field_teaser_greeting();
			$this->render_field_teaser_message();
			$this->render_field_teaser_top();
			$this->render_field_teaser_bottom();
			$this->render_field_agent_picture();
		}

		// Extension point for additional Pro fields.
		do_action( 'cnvrse_settings_widget_fields', $this );

		$this->render_field_widget_color();
		$this->render_field_enable_stats();
		?>
			</table>
		<?php
	}

	/**
	 * Render Enable Chat field.
	 *
	 * @return void
	 */
	protected function render_field_enable_chat(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_enable_chat"><?php esc_html_e( 'Enable Chat', 'cnvrse' ); ?></label>
					</th>
					<td>
						<label class="cnvrse-toggle">
							<input type="checkbox" id="cnvrse_enable_chat" name="cnvrse_enable_chat" value="1"
									<?php checked( $this->options['enable_chat'], true ); ?> />
							<span class="cnvrse-toggle-slider"></span>
						</label>
						<span style="margin-left: 10px;"><?php esc_html_e( 'Show chat widget on website', 'cnvrse' ); ?></span>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Chat Title field.
	 *
	 * @return void
	 */
	protected function render_field_chat_title(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_chat_title"><?php esc_html_e( 'Chat Title', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_chat_title" name="cnvrse_chat_title"
								value="<?php echo esc_attr( $this->options['chat_title'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Displayed at the top of the chat window', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Chat Subtitle field.
	 *
	 * @return void
	 */
	protected function render_field_chat_subtitle(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_chat_subtitle"><?php esc_html_e( 'Chat Subtitle', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_chat_subtitle" name="cnvrse_chat_subtitle"
								value="<?php echo esc_attr( $this->options['chat_subtitle'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Secondary text below the title', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Welcome Message field.
	 *
	 * @return void
	 */
	protected function render_field_welcome_message(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_welcome_message"><?php esc_html_e( 'Welcome Message', 'cnvrse' ); ?></label>
					</th>
					<td>
						<textarea id="cnvrse_welcome_message" name="cnvrse_welcome_message" rows="3" class="large-text"><?php echo esc_textarea( $this->options['welcome_msg'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'First message visitors see when opening chat', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Teaser Greeting field.
	 *
	 * @return void
	 */
	protected function render_field_teaser_greeting(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_teaser_greeting"><?php esc_html_e( 'Teaser Greeting', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_teaser_greeting" name="cnvrse_teaser_greeting"
								value="<?php echo esc_attr( $this->options['teaser_greeting'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Title text in the teaser card (e.g., "Hi there")', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Teaser Message field.
	 *
	 * @return void
	 */
	protected function render_field_teaser_message(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_teaser_message"><?php esc_html_e( 'Teaser Message', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_teaser_message" name="cnvrse_teaser_message"
								value="<?php echo esc_attr( $this->options['teaser_message'] ); ?>" class="large-text" />
						<p class="description"><?php esc_html_e( 'Description text below the greeting', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Teaser Button (Top) field.
	 *
	 * @return void
	 */
	protected function render_field_teaser_top(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_teaser_top"><?php esc_html_e( 'Teaser Button (Top)', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_teaser_top" name="cnvrse_teaser_top"
								value="<?php echo esc_attr( $this->options['teaser_top'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Primary action button in the teaser popup', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Teaser Button (Bottom) field.
	 *
	 * @return void
	 */
	protected function render_field_teaser_bottom(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_teaser_bottom"><?php esc_html_e( 'Teaser Button (Bottom)', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="text" id="cnvrse_teaser_bottom" name="cnvrse_teaser_bottom"
								value="<?php echo esc_attr( $this->options['teaser_bottom'] ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Secondary action button for existing customers', 'cnvrse' ); ?></p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Agent Picture field.
	 *
	 * @return void
	 */
	protected function render_field_agent_picture(): void {
		$widget            = get_option( 'cnvrse_widget', array() );
		$agent_picture_id  = $widget['agent_picture_id'] ?? 0;
		$agent_picture_url = '';
		if ( $agent_picture_id ) {
			$agent_picture_url = wp_get_attachment_image_url( $agent_picture_id, array( 150, 150 ) );
		}
		?>
				<tr>
					<th scope="row">
						<?php esc_html_e( 'Agent Picture', 'cnvrse' ); ?>
					</th>
					<td>
						<div class="cnvrse-agent-picture-wrapper">
							<div id="cnvrse-agent-picture-preview" style="margin-bottom: 10px;">
								<?php if ( $agent_picture_url ) : ?>
									<img src="<?php echo esc_url( $agent_picture_url ); ?>" style="max-width: 150px; height: auto; border: 1px solid #ddd; border-radius: 4px;" alt="<?php esc_attr_e( 'Agent Picture', 'cnvrse' ); ?>">
								<?php else : ?>
									<div style="width: 150px; height: 150px; border: 2px dashed #ddd; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: #666; font-size: 14px;">
										<?php esc_html_e( 'No image', 'cnvrse' ); ?>
									</div>
								<?php endif; ?>
							</div>
							<input type="hidden" name="cnvrse_agent_picture_id" id="cnvrse_agent_picture_id" value="<?php echo esc_attr( $agent_picture_id ); ?>">
							<button type="button" class="button" id="cnvrse_upload_agent_picture" style="margin-right: 8px;">
								<?php echo $agent_picture_id ? esc_html__( 'Change Picture', 'cnvrse' ) : esc_html__( 'Upload Picture', 'cnvrse' ); ?>
							</button>
							<?php if ( $agent_picture_id ) : ?>
								<button type="button" class="button" id="cnvrse_remove_agent_picture">
									<?php esc_html_e( 'Remove Picture', 'cnvrse' ); ?>
								</button>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Upload a picture of your chat operator/agent. Recommended size: 150x150 pixels.', 'cnvrse' ); ?>
							</p>
						</div>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Widget Color field.
	 *
	 * @return void
	 */
	protected function render_field_widget_color(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_widget_color"><?php esc_html_e( 'Widget Color', 'cnvrse' ); ?></label>
					</th>
					<td>
						<input type="color" id="cnvrse_widget_color_picker"
								value="<?php echo esc_attr( $this->options['widget_color'] ); ?>"
								style="width: 80px; height: 35px; cursor: pointer; vertical-align: middle;" />
						<input type="text" id="cnvrse_widget_color" name="cnvrse_widget_color"
								value="<?php echo esc_attr( $this->options['widget_color'] ); ?>"
								style="margin-left: 10px; width: 100px; vertical-align: middle;"
								pattern="^#[0-9A-Fa-f]{6}$" />
						<button type="button" id="cnvrse-reset-color" class="button button-secondary" style="margin-left: 10px; vertical-align: middle;">
							<?php esc_html_e( 'Reset to Default', 'cnvrse' ); ?>
						</button>
						<p class="description">
							<?php esc_html_e( 'Main color for the chat widget', 'cnvrse' ); ?>
							<span style="color: #666;"> | <?php esc_html_e( 'Default:', 'cnvrse' ); ?> <code>#1a212b</code></span>
						</p>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render Enable Stats (Signals) field.
	 *
	 * @return void
	 */
	protected function render_field_enable_stats(): void {
		?>
				<tr>
					<th scope="row">
						<label for="cnvrse_signals_enabled"><?php esc_html_e( 'Enable Stats', 'cnvrse' ); ?></label>
					</th>
					<td>
						<label class="cnvrse-toggle">
							<input type="checkbox" id="cnvrse_signals_enabled" name="cnvrse_signals_enabled" value="1"
									<?php checked( $this->options['signals_enabled'], true ); ?> />
							<span class="cnvrse-toggle-slider"></span>
						</label>
						<span style="margin-left: 10px;"><?php esc_html_e( 'Help us improve Cnvrse', 'cnvrse' ); ?></span>
					</td>
				</tr>
		<?php
	}

	/**
	 * Render form end with submit button.
	 *
	 * @return void
	 */
	protected function render_form_end(): void {
		submit_button( __( 'Save Settings', 'cnvrse' ), 'primary', 'cnvrse_save_settings' );
		?>
		</form>
		<?php
	}

	/**
	 * Render JavaScript.
	 *
	 * @return void
	 */
	protected function render_scripts(): void {
		// Scripts are now enqueued via Cnvrse_Admin_Hooks class.
		return;
	}

	/**
	 * Render content wrapper end.
	 *
	 * @return void
	 */
	protected function render_content_end(): void {
		?>
			</div><!-- .cnvrse-settings__content-inner -->
		</main><!-- .cnvrse-settings__content -->

		</div><!-- .cnvrse-settings__wrapper -->
		<?php
	}

	/**
	 * Render page wrapper end.
	 *
	 * @return void
	 */
	protected function render_page_end(): void {
		?>
	</div><!-- .wrap -->
	</div><!-- .cnvrse-page -->
		<?php
	}

	/**
	 * Get option value (for use by Pro extension).
	 *
	 * @param string $key Option key.
	 * @return mixed Option value.
	 */
	public function get_option( string $key ) {
		return $this->options[ $key ] ?? null;
	}
}
