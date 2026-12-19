/**
 * Discord Settings JS + Channel Card Toggle
 *
 * @package Cnvrse
 * @since 3.0.0
 */
(function () {
	'use strict';

	/* =========================================
	   Channel Card Toggle
	   ========================================= */
	window.cnvrseToggleChannelForm = function ( channel ) {
		var telegramForm = document.getElementById( 'cnvrse-telegram-form' );
		var discordForm = document.getElementById( 'cnvrse-discord-form' );
		var cards = document.querySelectorAll( '[data-channel]' );

		if ( telegramForm ) {
			telegramForm.style.display = 'none';
		}
		if ( discordForm ) {
			discordForm.style.display = 'none';
		}

		cards.forEach( function ( card ) {
			if ( ! card.classList.contains( 'cnvrse-channel-card--connected' ) ) {
				card.classList.remove( 'cnvrse-channel-card--active', 'cnvrse-channel-card--active-telegram', 'cnvrse-channel-card--active-discord' );
			}
		});

		if ( 'telegram' === channel && telegramForm ) {
			telegramForm.style.display = 'block';
			var tgCard = document.querySelector( '[data-channel="telegram"]' );
			if ( tgCard && ! tgCard.classList.contains( 'cnvrse-channel-card--connected' ) ) {
				tgCard.classList.add( 'cnvrse-channel-card--active', 'cnvrse-channel-card--active-telegram' );
			}
		} else if ( 'discord' === channel && discordForm ) {
			discordForm.style.display = 'block';
			var dcCard = document.querySelector( '[data-channel="discord"]' );
			if ( dcCard && ! dcCard.classList.contains( 'cnvrse-channel-card--connected' ) ) {
				dcCard.classList.add( 'cnvrse-channel-card--active', 'cnvrse-channel-card--active-discord' );
			}
		}
	};

	/* =========================================
	   Discord Connect / Disconnect
	   ========================================= */
	var Discord = {
		init: function () {
			this.connectBtn = document.getElementById( 'cnvrse-discord-connect-btn' );
			this.disconnectBtn = document.getElementById( 'cnvrse-discord-disconnect-btn' );
			this.tokenInput = document.getElementById( 'cnvrse_discord_bot_token' );
			this.channelInput = document.getElementById( 'cnvrse_discord_channel_id' );
			this.helper = document.getElementById( 'cnvrse-discord-helper' );

			if ( this.connectBtn ) {
				this.connectBtn.addEventListener( 'click', this.connect.bind( this ) );
			}
			if ( this.disconnectBtn ) {
				this.disconnectBtn.addEventListener( 'click', this.disconnect.bind( this ) );
			}
		},

		setHelper: function ( text, isError ) {
			if ( ! this.helper ) {
				return;
			}
			this.helper.textContent = text;
			this.helper.style.color = isError ? '#d63638' : '';
		},

		setButtonState: function ( text, disabled ) {
			if ( ! this.connectBtn ) {
				return;
			}
			this.connectBtn.textContent = text;
			this.connectBtn.disabled = disabled;
		},

		connect: function () {
			var self = this;
			var token = this.tokenInput ? this.tokenInput.value.trim() : '';
			var channelId = this.channelInput ? this.channelInput.value.trim() : '';

			if ( ! token ) {
				this.setHelper( cnvrseDiscordParams.i18n.enterToken, true );
				return;
			}
			if ( ! channelId ) {
				this.setHelper( cnvrseDiscordParams.i18n.enterChannel, true );
				return;
			}

			this.setButtonState( cnvrseDiscordParams.i18n.validating, true );
			this.setHelper( cnvrseDiscordParams.i18n.validatingToken, false );

			this.apiCall( 'discord/validate-token', { bot_token: token } )
				.then( function ( tokenResult ) {
					if ( ! tokenResult.success ) {
						self.setHelper( tokenResult.message || cnvrseDiscordParams.i18n.invalidToken, true );
						self.setButtonState( cnvrseDiscordParams.i18n.connect, false );
						return;
					}

					self.setHelper( cnvrseDiscordParams.i18n.validatingChannel, false );

					return self.apiCall( 'discord/validate-channel', { channel_id: channelId } )
						.then( function ( channelResult ) {
							if ( ! channelResult.success ) {
								self.setHelper( channelResult.message || cnvrseDiscordParams.i18n.invalidChannel, true );
								self.setButtonState( cnvrseDiscordParams.i18n.connect, false );
								return;
							}

							self.setHelper( cnvrseDiscordParams.i18n.saving, false );

							return self.apiCall( 'discord/connect', {
								token: token,
								channel_id: channelId,
								bot_name: tokenResult.bot_name || '',
								bot_username: tokenResult.bot_username || '',
								bot_id: tokenResult.bot_id || '',
								channel_name: channelResult.channel_name || '',
								guild_name: channelResult.guild_name || '',
							}).then( function () {
								window.location.reload();
							});
						});
				})
				.catch( function () {
					self.setHelper( cnvrseDiscordParams.i18n.connectionError, true );
					self.setButtonState( cnvrseDiscordParams.i18n.connect, false );
				});
		},

		disconnect: function () {
			var self = this;
			if ( ! confirm( cnvrseDiscordParams.i18n.confirmDisconnect ) ) {
				return;
			}

			this.apiCall( 'discord/disconnect', {} )
				.then( function () {
					window.location.reload();
				})
				.catch( function () {
					self.setHelper( cnvrseDiscordParams.i18n.connectionError, true );
				});
		},

		apiCall: function ( endpoint, data ) {
			return fetch( cnvrseDiscordParams.apiUrl + endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cnvrseDiscordParams.nonce,
				},
				body: JSON.stringify( data ),
			}).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.json();
			});
		},
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () { Discord.init(); } );
	} else {
		Discord.init();
	}
})();
