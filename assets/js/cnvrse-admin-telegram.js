/**
 * Cnvrse Admin Telegram Settings
 *
 * Handles the connection logic for the Telegram integration on the settings page.
 *
 * @package Cnvrse
 * @since 2.9.0
 */

/* global cnvrseSettings, cnvrseAdminParams, wp */

document.addEventListener(
	'DOMContentLoaded',
	function () {
		console.log('[CNVRSE DEBUG] Telegram admin JS loaded');
		console.log('[CNVRSE DEBUG] cnvrseSettings:', cnvrseSettings);
		console.log('[CNVRSE DEBUG] cnvrseAdminParams:', cnvrseAdminParams);

		var tokenInput    = document.getElementById( 'cnvrse_telegram_bot_token' );
		var chatIdInput   = document.getElementById( 'cnvrse_telegram_chat_id' );
		var connectBtn    = document.getElementById( 'cnvrse-connect-btn' );
		var disconnectBtn = document.getElementById( 'cnvrse-disconnect-btn' );
		var helper        = document.getElementById( 'cnvrse-connection-helper' );

		console.log('[CNVRSE DEBUG] Elements found:', {
			tokenInput: !!tokenInput,
			chatIdInput: !!chatIdInput,
			connectBtn: !!connectBtn,
			disconnectBtn: !!disconnectBtn,
			helper: !!helper
		});

		// isConnected logic derived from passed params
		var isConnected = cnvrseAdminParams.isConnected;
		console.log('[CNVRSE DEBUG] isConnected:', isConnected);

		var botUsername    = '';
		var validatedToken = '';
		var pollInterval   = null;

		// Connect button click
		if (connectBtn && ! isConnected) {
			console.log('[CNVRSE DEBUG] Adding click listener to connect button');
			connectBtn.addEventListener(
				'click',
				function () {
					var token = tokenInput.value.trim();
					console.log('[CNVRSE DEBUG] Connect clicked, token length:', token.length);
					console.log('[CNVRSE DEBUG] Token (first 10 chars):', token.substring(0, 10) + '...');

					if ( ! token) {
						alert( cnvrseAdminParams.i18n.enterToken );
						tokenInput.focus();
						return;
					}

					// Show validating state
					tokenInput.classList.add( 'cnvrse-telegram-field__input--validating' );
					connectBtn.classList.add( 'cnvrse-telegram-field__btn--validating' );
					connectBtn.innerHTML = '<span class="cnvrse-telegram-field__spinner"></span> ' + cnvrseAdminParams.i18n.connecting;
					helper.classList.add( 'cnvrse-telegram-field__helper--validating' );
					helper.textContent = cnvrseAdminParams.i18n.validating;

					var apiUrl = cnvrseSettings.apiUrl + 'telegram/validate-token';
					console.log('[CNVRSE DEBUG] Calling API:', apiUrl);
					console.log('[CNVRSE DEBUG] Nonce:', cnvrseSettings.nonce);

					// Validate bot token via REST API
					fetch(
						apiUrl,
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': cnvrseSettings.nonce
							},
							body: JSON.stringify( { bot_token: token } )
						}
					)
					.then(
						function (response) {
							console.log('[CNVRSE DEBUG] Response status:', response.status);
							console.log('[CNVRSE DEBUG] Response ok:', response.ok);
							console.log('[CNVRSE DEBUG] Response headers:', [...response.headers.entries()]);
							return response.json();
						}
					)
					.then(
						function (data) {
							console.log('[CNVRSE DEBUG] Response data:', JSON.stringify(data, null, 2));

							if (data.success) {
								console.log('[CNVRSE DEBUG] Token validated successfully!');
								// Handle both response formats: {data: {bot_username}} or {bot_username}
								var responseData = data.data || data;
								botUsername    = responseData.bot_username || '';
								var botName    = responseData.bot_name || '';
								validatedToken = token;
								console.log('[CNVRSE DEBUG] Bot username:', botUsername, 'Bot name:', botName);

								// Bot validated, now auto-detect chat ID
								helper.textContent = cnvrseAdminParams.i18n.lookingForChatId;

								console.log('[CNVRSE DEBUG] Now detecting chat...');
								fetch(
									cnvrseSettings.apiUrl + 'telegram/detect-chat',
									{
										method: 'POST',
										headers: {
											'Content-Type': 'application/json',
											'X-WP-Nonce': cnvrseSettings.nonce
										},
										body: JSON.stringify( { token: token } )
									}
								)
									.then(
										function (response) {
											console.log('[CNVRSE DEBUG] Chat detect response status:', response.status);
											return response.json();
										}
									)
									.then(
										function (chatData) {
											console.log('[CNVRSE DEBUG] Chat detect data:', JSON.stringify(chatData, null, 2));
											// Handle both response formats: {success: true, chat_id} or {chat_id}
											var chatResponseData = chatData.data || chatData;
											var chatId = chatResponseData.chat_id;

											// Check if we got a chat_id (success) or an error
											if (chatId) {
												console.log('[CNVRSE DEBUG] Chat ID found:', chatId);
												chatIdInput.value = chatId;

												// Save settings and show connected state
												saveAndReload( token, chatId, botName, botUsername );
											} else {
												// No chat found - show "Open in Telegram" button
												console.log('[CNVRSE DEBUG] No chat found, showing QR flow');
												showOpenTelegramFlow( botName, botUsername );
											}
										}
									)
									.catch(
										function (err) {
											console.error('[CNVRSE DEBUG] Chat detect error:', err);
											resetToEmpty( cnvrseAdminParams.i18n.connectionError );
										}
									);
							} else {
								// Token validation failed
								console.error('[CNVRSE DEBUG] Token validation FAILED:', data);
								var errorMsg = data.message || (data.data && data.data.message) || data.data || cnvrseAdminParams.i18n.invalidToken;
								console.error('[CNVRSE DEBUG] Error message:', errorMsg);
								resetToEmpty( errorMsg );
							}
						}
					)
					.catch(
						function (err) {
							console.error('[CNVRSE DEBUG] Fetch error:', err);
							console.error('[CNVRSE DEBUG] Error name:', err.name);
							console.error('[CNVRSE DEBUG] Error message:', err.message);
							console.error('[CNVRSE DEBUG] Error stack:', err.stack);
							resetToEmpty( cnvrseAdminParams.i18n.connectionError );
						}
					);
				}
			);
		}

		// Show "Open in Telegram" flow with QR code
		function showOpenTelegramFlow(botName, username) {
			var telegramUrl = 'https://t.me/' + username + '?start=connect';
			var qrApiUrl    = 'https://api.qrserver.com/v1/create-qr-code?size=150x150&data=' + encodeURIComponent( telegramUrl );

			// Hide input row, show QR code UI
			var fieldRow           = document.querySelector( '.cnvrse-telegram-field__row' );
			fieldRow.style.display = 'none';

			// Create QR code container
			var qrContainer           = document.createElement( 'div' );
			qrContainer.id            = 'cnvrse-qr-container';
			qrContainer.style.cssText = 'text-align:center;padding:20px;background:#f8f9fa;border-radius:8px;border:2px solid #229ED9;';
			qrContainer.innerHTML     = '<div style="margin-bottom:12px;font-weight:600;color:#1d2327;">' + cnvrseAdminParams.i18n.scanToConnect + '</div>' +
			'<img src="' + qrApiUrl + '" alt="QR Code" style="border-radius:8px;margin-bottom:12px;" />' +
			'<div style="font-size:13px;color:#646970;margin-bottom:8px;">' + cnvrseAdminParams.i18n.orOpenDevice + '</div>' +
			'<a href="' + telegramUrl + '" target="_blank" style="display:inline-block;padding:8px 16px;background:#229ED9;color:#fff;border-radius:4px;text-decoration:none;font-size:13px;">📱 ' + cnvrseAdminParams.i18n.openTelegram + '</a>';

			fieldRow.parentNode.insertBefore( qrContainer, fieldRow.nextSibling );

			// Update helper text
			helper.classList.remove( 'cnvrse-telegram-field__helper--validating' );
			helper.innerHTML   = '<span class="cnvrse-telegram-field__spinner" style="display:inline-block;width:12px;height:12px;border-width:2px;margin-right:6px;border-color:#229ED9;border-top-color:transparent;"></span> ' + cnvrseAdminParams.i18n.waitingForStart;
			helper.style.color = '#229ED9';

			// Start polling immediately
			startPolling();
		}

		// Poll for chat ID after user clicks Start in Telegram
		function startPolling() {
			helper.innerHTML = '<span class="cnvrse-telegram-field__spinner" style="display:inline-block;width:12px;height:12px;border-width:2px;margin-right:6px;border-color:#229ED9;border-top-color:transparent;"></span> ' + cnvrseAdminParams.i18n.waitingForStart;

			var attempts    = 0;
			var maxAttempts = 30; // Poll for 30 seconds

			pollInterval = setInterval(
				function () {
					attempts++;

					if (attempts > maxAttempts) {
						clearInterval( pollInterval );
						helper.textContent = cnvrseAdminParams.i18n.timedOut;
						helper.style.color = '#b32d2e';
						return;
					}

					// Check for new messages via REST API
					fetch(
						cnvrseSettings.apiUrl + 'telegram/detect-chat',
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': cnvrseSettings.nonce
							},
							body: JSON.stringify( { token: validatedToken } )
						}
					)
					.then(
						function (response) {
							return response.json(); }
					)
					.then(
						function (chatData) {
							// Handle both response formats
							var chatResponseData = chatData.data || chatData;
							var chatId = chatResponseData.chat_id;

							if (chatId) {
								clearInterval( pollInterval );
								chatIdInput.value = chatId;

								helper.innerHTML   = '✓ ' + cnvrseAdminParams.i18n.connectedSaving;
								helper.style.color = '#00a32a';

								// Get bot info and save
								saveAndReload( validatedToken, chatId, '', botUsername );
							}
						}
					);
				},
				1000
			); // Poll every 1 second
		}

		// Save settings and reload page via REST API
		function saveAndReload(token, chatId, botName, username) {
			fetch(
				cnvrseSettings.apiUrl + 'telegram/connect',
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cnvrseSettings.nonce
					},
					body: JSON.stringify(
						{
							token: token,
							chat_id: chatId,
							bot_name: botName || '',
							bot_username: username || ''
						}
					)
				}
			)
				.then(
					function () {
						window.location.reload();
					}
				);
		}

		// Disconnect button click
		if (disconnectBtn) {
			disconnectBtn.addEventListener(
				'click',
				function () {
					if (confirm( cnvrseAdminParams.i18n.confirmDisconnect )) {
						fetch(
							cnvrseSettings.apiUrl + 'telegram/disconnect',
							{
								method: 'POST',
								headers: {
									'Content-Type': 'application/json',
									'X-WP-Nonce': cnvrseSettings.nonce
								},
								body: JSON.stringify( {} )
							}
						)
							.then(
								function () {
									window.location.reload();
								}
							);
					}
				}
			);
		}

		function resetToEmpty(errorMsg) {
			console.log('[CNVRSE DEBUG] resetToEmpty called with:', errorMsg);
			tokenInput.classList.remove( 'cnvrse-telegram-field__input--validating' );
			connectBtn.classList.remove( 'cnvrse-telegram-field__btn--validating' );
			connectBtn.innerHTML = cnvrseAdminParams.i18n.connect;
			helper.classList.remove( 'cnvrse-telegram-field__helper--validating' );
			helper.textContent = errorMsg || cnvrseAdminParams.i18n.getToken; // Assuming getToken is added to i18n
			helper.style.color = '#b32d2e';
			setTimeout(
				function () {
					helper.style.color = '';
					helper.textContent = cnvrseAdminParams.i18n.getToken;
				},
				3000
			);
		}

		// Color picker sync
		var colorPicker = document.getElementById( 'cnvrse_widget_color_picker' );
		var colorText   = document.getElementById( 'cnvrse_widget_color' );
		var resetBtn    = document.getElementById( 'cnvrse-reset-color' );

		if (colorPicker && colorText) {
			// Sync picker to text
			colorPicker.addEventListener(
				'input',
				function () {
					colorText.value = colorPicker.value;
				}
			);

			// Sync text to picker
			colorText.addEventListener(
				'input',
				function () {
					if (/^#[0-9A-Fa-f]{6}$/.test( colorText.value )) {
						colorPicker.value = colorText.value;
					}
				}
			);
		}

		if (resetBtn && colorPicker && colorText) {
			resetBtn.addEventListener(
				'click',
				function (e) {
					e.preventDefault();
					colorPicker.value = '#1a212b';
					colorText.value   = '#1a212b';
					this.textContent  = '✓ Reset!';
					var btn           = this;
					setTimeout(
						function () {
							btn.textContent = cnvrseAdminParams.i18n.resetToDefault;
						},
						1500
					);
				}
			);
		}

		// Agent Picture Media Uploader
		var cnvrseMediaUploader;
		var uploadButton   = document.getElementById( 'cnvrse_upload_agent_picture' );
		var removeButton   = document.getElementById( 'cnvrse_remove_agent_picture' );
		var pictureIdInput = document.getElementById( 'cnvrse_agent_picture_id' );
		var picturePreview = document.getElementById( 'cnvrse-agent-picture-preview' );

		if (uploadButton) {
			uploadButton.addEventListener(
				'click',
				function (e) {
					e.preventDefault();

					if (cnvrseMediaUploader) {
						cnvrseMediaUploader.open();
						return;
					}

					cnvrseMediaUploader = wp.media(
						{
							title: cnvrseAdminParams.i18n.choosePicture,
							button: { text: cnvrseAdminParams.i18n.usePicture },
							library: { type: 'image' },
							multiple: false
						}
					);

					cnvrseMediaUploader.on(
						'select',
						function () {
							var attachment       = cnvrseMediaUploader.state().get( 'selection' ).first().toJSON();
							pictureIdInput.value = attachment.id;

							var imageUrl = attachment.sizes && attachment.sizes.thumbnail
							? attachment.sizes.thumbnail.url
							: attachment.url;

							picturePreview.innerHTML = '<img src="' + imageUrl + '" style="max-width: 150px; height: auto; border: 1px solid #ddd; border-radius: 4px;" alt="' + cnvrseAdminParams.i18n.agentPicture + '">';
							uploadButton.textContent = cnvrseAdminParams.i18n.changePicture;

							if ( ! document.getElementById( 'cnvrse_remove_agent_picture' )) {
								var newRemoveBtn         = document.createElement( 'button' );
								newRemoveBtn.type        = 'button';
								newRemoveBtn.className   = 'button';
								newRemoveBtn.id          = 'cnvrse_remove_agent_picture';
								newRemoveBtn.textContent = cnvrseAdminParams.i18n.removePicture;
								uploadButton.parentNode.insertBefore( newRemoveBtn, uploadButton.nextSibling );
								newRemoveBtn.addEventListener( 'click', handleRemovePicture );
							}
						}
					);

					cnvrseMediaUploader.open();
				}
			);
		}

		function handleRemovePicture(e) {
			if (e) {
				e.preventDefault();
			}
			pictureIdInput.value     = '0';
			picturePreview.innerHTML = '<div style="width: 150px; height: 150px; border: 2px dashed #ddd; border-radius: 4px; display: flex; align-items: center; justify-content: center; color: #666; font-size: 14px;">' + cnvrseAdminParams.i18n.noImage + '</div>';
			uploadButton.textContent = cnvrseAdminParams.i18n.uploadPicture;
			var currentRemoveBtn     = document.getElementById( 'cnvrse_remove_agent_picture' );
			if (currentRemoveBtn) {
				currentRemoveBtn.remove();
			}
		}

		if (removeButton) {
			removeButton.addEventListener( 'click', handleRemovePicture );
		}

		// Signals toggle - REST API handler
		var signalsToggle = document.getElementById( 'cnvrse_signals_enabled' );
		if (signalsToggle) {
			signalsToggle.addEventListener(
				'change',
				function () {
					var isEnabled = this.checked;

					fetch(
						cnvrseSettings.apiUrl + 'signals/toggle',
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': cnvrseSettings.nonce
							},
							body: JSON.stringify( { enabled: isEnabled } )
						}
					)
					.then(
						function (response) {
							return response.json(); }
					)
					.then(
						function (data) {
							if ( ! data.success) {
								// Revert on failure
								signalsToggle.checked = ! isEnabled;
								alert( data.message ? data.message : cnvrseAdminParams.i18n.failedInput );
							}
						}
					)
					.catch(
						function () {
							// Revert on error
							signalsToggle.checked = ! isEnabled;
						}
					);
				}
			);
		}
	}
);
