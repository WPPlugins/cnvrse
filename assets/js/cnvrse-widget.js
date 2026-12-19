/**
 * Cnvrse Widget - Complete Widget Stack
 *
 * Merged file containing:
 * - CnvrseWidgetCore: UI and state management
 * - CnvrseTemplates: Widget HTML templates
 * - CnvrseAdapter: Transport layer (REST API, polling)
 * - CnvrseEmbed: Initialization for Local + Satellite modes
 *
 * Supports both:
 * - Local mode (Lite/Pro): Scripts loaded by PHP
 * - Satellite mode (Pro): Scripts loaded from Hub
 *
 * @package Cnvrse
 * @version 2.0.0
 * @merged 2025-11-29 (widget-unified.js + adapter.js + widget-init.js)
 * @requires cnvrse-core.js (CnvrseUtils)
 * @requires cnvrse-visitor.js (CnvrseVisitorTracking)
 */

(function () {
	'use strict';

	/**
	 * Template configuration schema
	 *
	 * @typedef {Object} TeaserConfig
	 * @property {string} agentPicture - URL to agent picture
	 * @property {string} greeting - Greeting text (e.g., "Hi there 👋")
	 * @property {string} message - Welcome message
	 * @property {Array<ButtonConfig>} buttons - Action buttons
	 * @property {string} position - Widget position ('left' or 'right')
	 */

	/**
	 * Button configuration schema
	 *
	 * @typedef {Object} ButtonConfig
	 * @property {string} id - Button identifier (e.g., 'sales', 'customer')
	 * @property {string} label - Button text
	 * @property {string} type - Button type ('primary' or 'secondary')
	 */

	/**
	 * Template generator namespace
	 *
	 * @namespace CnvrseTemplates
	 */
	window.CnvrseTemplates = {
		teaser: function (config) {
			if ( ! config || ! config.greeting || ! config.message) {
				console.error( 'CnvrseTemplates.teaser: Missing required configuration', config );
				return '';
			}

			var buttons = config.buttons || [
				{
					id: 'sales',
					label: (typeof cnvrseChat !== 'undefined' && cnvrseChat.teaserTop) ? cnvrseChat.teaserTop : 'Chat with Sales',
					type: 'primary',
			},
				{
					id: 'customer',
					label: (typeof cnvrseChat !== 'undefined' && cnvrseChat.teaserBottom) ? cnvrseChat.teaserBottom : 'I\'m a Paying Customer & Need Help',
					type: 'secondary',
			},
			];

			var positionClass = config.position === 'left' ? 'cnvrse-position-left' : '';

			return `
				<div id              = "cnvrse-teaser" class = "cnvrse-teaser ${positionClass}" role = "dialog" aria-label = "Chat greeting" aria-live = "polite">
					<div class       = "cnvrse-teaser-close" role = "button" tabindex = "0" aria-label = "Dismiss greeting">
						<svg width   = "16" height = "16" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" aria-hidden = "true">
							<line x1 = "18" y1 = "6" x2 = "6" y2 = "18"></line>
							<line x1 = "6" y1 = "6" x2 = "18" y2 = "18"></line>
						</svg>
					</div>

					<div class     = "cnvrse-teaser-header">
						${config.agentPicture ? ` <img src = "${window.CnvrseUtils.escapeHtml(config.agentPicture)}"
							alt                             = "Chat agent"
							width                           = "36"
							height                          = "36"
							loading                         = "eager"
							class                           = "cnvrse-teaser-icon">` : ''}
						<div class = "cnvrse-teaser-text">
							<h4 class = "cnvrse-teaser-greeting">${window.CnvrseUtils.escapeHtml( config.greeting )} </h4>
							<p class = "cnvrse-teaser-message">${window.CnvrseUtils.escapeHtml( config.message )} </p>
						</div>
					</div>

					<div class = "cnvrse-teaser-buttons">
						${buttons.map(
							function (btn) {
								return `
								<div id = "cnvrse-teaser-${window.CnvrseUtils.escapeHtml(btn.id)}"
								class         = "cnvrse-teaser-btn cnvrse-teaser-btn-${window.CnvrseUtils.escapeHtml(btn.type)}"
								role          = "button"
								tabindex      = "0"
								data-action = "${window.CnvrseUtils.escapeHtml(btn.id)}">
								${window.CnvrseUtils.escapeHtml( btn.label )}
								</div>
								`;
							}
						).join( '' )}
					</div>
					</div>
					`;
		},

		validateConfig: function (config) {
			if ( ! config) {
				console.error( 'CnvrseTemplates: Config is required' );
				return false;
			}

			if ( ! config.agentPicture || typeof config.agentPicture !== 'string') {
				console.error( 'CnvrseTemplates: agentPicture is required and must be a string' );
				return false;
			}

			if ( ! config.greeting || typeof config.greeting !== 'string') {
				console.error( 'CnvrseTemplates: greeting is required and must be a string' );
				return false;
			}

			if ( ! config.message || typeof config.message !== 'string') {
				console.error( 'CnvrseTemplates: message is required and must be a string' );
				return false;
			}

			if (config.buttons && ! Array.isArray( config.buttons )) {
				console.error( 'CnvrseTemplates: buttons must be an array' );
				return false;
			}

			if (config.buttons) {
				for (var i = 0; i < config.buttons.length; i++) {
					var btn = config.buttons[i];
					if ( ! btn.id || ! btn.label || ! btn.type) {
						console.error( 'CnvrseTemplates: Each button must have id, label, and type', btn );
						return false;
					}
				}
			}

			return true;
		},

		getVersion: function () {
			return '2.0.0';
		},

		inputArea: function () {
			return `
				<input type            = "file" id = "cnvrse-image-input" accept = "image/jpeg,image/png,image/gif,image/webp" style = "display:none">
				<div class             = "cnvrse-input-wrapper">
					<button id         = "cnvrse-attach-btn" class = "cnvrse-icon-btn" type = "button" title = "Attach image" aria-label = "Attach image">
						<svg xmlns     = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
							<path d    = "M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
						</svg>
					</button>
					<textarea id       = "cnvrse-message-input" class = "cnvrse-input" placeholder = "Write a message..." rows = "1" maxlength = "4000" aria-label = "Message input"></textarea>
					<button id         = "cnvrse-emoji-btn" class = "cnvrse-icon-btn" type = "button" title = "Emoji" aria-label = "Emoji">
						<svg xmlns     = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
							<circle cx = "12" cy = "12" r = "10" /><path d = "M8 14s1.5 2 4 2 4-2 4-2" /><line x1 = "9" y1 = "9" x2 = "9.01" y2 = "9" /><line x1 = "15" y1 = "9" x2 = "15.01" y2 = "9" />
						</svg>
					</button>
					<button id         = "cnvrse-send-btn" class = "cnvrse-send-btn" type = "button" title = "Send" aria-label = "Send message">
						<svg xmlns     = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
							<line x1   = "22" y1 = "2" x2 = "11" y2 = "13"></line><polygon points = "22 2 15 22 11 13 2 9 22 2"></polygon>
						</svg>
					</button>
				</div>
			`;
		},
	};

	/**
	 * Helper: Bind click + keyboard (Enter/Space) to element
	 */
	function bindAction(el, handler) {
		if ( ! el) {
			return;
		}
		el.addEventListener( 'click', handler );
		el.addEventListener(
			'keydown',
			function (e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					handler.call( this, e );
				}
			}
		);
	}

	window.CnvrseWidgetCore = {
		version: '2.0.0',

		state: {
			isOpen: false,
			isInitialized: false,
			messages: [],
			lastMessageTime: 0,
			visitorId: null,
			visitorName: null,
			visitorEmail: null,
			teaserShown: false,
			teaserAutoHideTimeout: null,
			selectedButtonAction: null, // Track which teaser button was clicked
			showChatButtons: false,      // Whether to show buttons in chat window
		},

		elements: {},
		config: {},
		adapter: null,

		init: function (config, adapter) {
			if (this.state.isInitialized) {
				console.warn( 'CnvrseWidget: Already initialized' );
				return;
			}

			if ( ! window.CnvrseUtils) {
				console.error( 'CnvrseWidget: CnvrseUtils not loaded' );
				return;
			}

			if ( ! window.CnvrseTemplates) {
				console.error( 'CnvrseWidget: CnvrseTemplates not loaded' );
				return;
			}

			if ( ! adapter) {
				console.error( 'CnvrseWidget: No transport adapter provided' );
				return;
			}

			this.config  = this._validateConfig( config );
			this.adapter = adapter;

			this.renderWidget();
			this._cacheElements();

			// Replace hardcoded agent images with config value (for satellite mode)
			this._replaceAgentImages();
			this._attachEventHandlers();

			this.state.isInitialized = true;

			if (this.config.teaser && this.config.teaser.enabled) {
				this.initializeTeaser();
			}

			if (this.adapter.loadMessages) {
				this.adapter.loadMessages();
			}

			if (this.adapter.startRealTimeMessaging) {
				this.adapter.startRealTimeMessaging();
			}
		},

		_validateConfig: function (config) {
			// Check for local mode PHP config first, then satellite config, then defaults
			var localConfig = (typeof cnvrseChat !== 'undefined') ? cnvrseChat : {};

			var defaults = {
				title: 'Chat with us',
				subtitle: 'We typically reply within minutes',
				welcomeMessage: 'Hi there! How can we help you today?',
				primaryColor: '#64c306',
				position: 'right',
				teaser: {
					enabled: true,
					delay: 3000,
					autoHide: 10000,
					// Priority: config.teaser (satellite)>cnvrseChat (local PHP)>defaults
					greeting: (config.teaser && config.teaser.greeting) ? config.teaser.greeting :
						(localConfig.teaserGreeting ? localConfig.teaserGreeting + ' 👋' : 'Hi there 👋'),
					message: (config.teaser && config.teaser.message) ? config.teaser.message :
						(localConfig.teaserMessage || 'Let us know if you have any questions, we are here to help.'),
					buttonTop: (config.teaser && config.teaser.buttonTop) ? config.teaser.buttonTop :
						(localConfig.teaserTop || 'Chat with Sales'),
					buttonBottom: (config.teaser && config.teaser.buttonBottom) ? config.teaser.buttonBottom :
						(localConfig.teaserBottom || "I'm a Paying Customer & Need Help"),
				},
			};

			var merged = {};
			for (var key in defaults) {
				if (defaults.hasOwnProperty( key )) {
					if (typeof defaults[key] === 'object' && ! Array.isArray( defaults[key] )) {
						merged[key] = {};
						for (var subKey in defaults[key]) {
							if (defaults[key].hasOwnProperty( subKey )) {
								merged[key][subKey] = config[key] && config[key][subKey] !== undefined
									? config[key][subKey]
									: defaults[key][subKey];
							}
						}
					} else {
						merged[key] = config[key] !== undefined ? config[key] : defaults[key];
					}
				}
			}

			for (var prop in config) {
				if (config.hasOwnProperty( prop ) && ! merged.hasOwnProperty( prop )) {
					merged[prop] = config[prop];
				}
			}

			return merged;
		},

		renderWidget: function () {
			if (document.getElementById( 'cnvrse-chat-widget' )) {
				console.warn( 'CnvrseWidget: Widget already rendered' );
				return;
			}

			var html                          = `
				<div id                      = "cnvrse-chat-widget">
					<!--Chat Button-->
					<div id                  = "cnvrse-chat-button" class = "cnvrse-launcher" role = "button" tabindex = "0" aria-label = "Open chat">
						<!--Open icon( message bubble ) -->
						<svg class           = "cnvrse-launcher-icon cnvrse-icon-open" xmlns = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
							<path d          = "M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
						</svg>
						<!--Close icon( chevron down ) -->
						<svg class           = "cnvrse-launcher-icon cnvrse-icon-close cnvrse-hidden" xmlns = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
							<polyline points = "6 9 12 15 18 9"></polyline>
						</svg>
						<!--Notification badge-->
						<span id             = "cnvrse-notification-badge" class = "cnvrse-unread-badge">0 </span>
					</div>

					<!--Chat Window-->
					<div id = "cnvrse-chat-window" class = "cnvrse-window cnvrse-hidden">
						<!--Header-->
						<div class     = "cnvrse-header">
							${this.config.agentPicture ?
								'<img src="' + CnvrseUtils.escapeHtml( this.config.agentPicture ) + '" alt="Agent" class="cnvrse-header-icon">' :
								'<svg class="cnvrse-header-icon cnvrse-header-icon-placeholder" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>'
						}
							<div class = "cnvrse-header-content">
								<div class = "cnvrse-title">${CnvrseUtils.escapeHtml( this.config.title )} </div>
								<div class   = "cnvrse-subtitle">${CnvrseUtils.escapeHtml( this.config.subtitle )} </div>
							</div>
							<div id          = "cnvrse-minimize-btn" class = "cnvrse-close-btn" role = "button" tabindex = "0" aria-label = "Close chat">
								<svg xmlns   = "http://www.w3.org/2000/svg" viewBox = "0 0 24 24" fill = "none" stroke = "currentColor" stroke-width = "2" stroke-linecap = "round" stroke-linejoin = "round">
									<line x1 = "18" y1 = "6" x2 = "6" y2 = "18"></line>
									<line x1 = "6" y1 = "6" x2 = "18" y2 = "18"></line>
								</svg>
							</div>
						</div>

						<!--Messages Container-->
						<div id        = "cnvrse-messages-container" class = "cnvrse-messages">
							<!--Welcome message-->
							<div class = "cnvrse-message cnvrse-message-admin">
								<div class = "cnvrse-message-bubble">${CnvrseUtils.escapeHtml( this.config.welcomeMessage )} </div>
							</div>

							<!--Typing Indicator( inside messages container ) -->
							<div id        = "cnvrse-typing-indicator" class = "cnvrse-typing" style = "display: none;">
								<div class = "cnvrse-typing-dot"></div>
								<div class = "cnvrse-typing-dot"></div>
								<div class = "cnvrse-typing-dot"></div>
							</div>
						</div>

						<!--Input Area - Pill Design-->
						<div class  = "cnvrse-input-container">
							${window.CnvrseTemplates.inputArea()}
						</div>
						<div class  = "cnvrse-footer">
							<a href = "https://cnvrse.com" target = "_blank" rel = "noopener">Powered by cnvrse.com </a>
						</div>
						</div>
						</div>
						`;

						var container       = document.createElement( 'div' );
						container.innerHTML = html;
						document.body.appendChild( container.firstElementChild );

						this._injectStyles();
		},

		_cacheElements: function () {
			this.elements = {
				widget: document.getElementById( 'cnvrse-chat-widget' ),
				button: document.getElementById( 'cnvrse-chat-button' ),
				window: document.getElementById( 'cnvrse-chat-window' ),
				messagesContainer: document.getElementById( 'cnvrse-messages-container' ),
				typingIndicator: document.getElementById( 'cnvrse-typing-indicator' ),
				messageInput: document.getElementById( 'cnvrse-message-input' ),
				sendBtn: document.getElementById( 'cnvrse-send-btn' ),
				attachBtn: document.getElementById( 'cnvrse-attach-btn' ),
				emojiBtn: document.getElementById( 'cnvrse-emoji-btn' ),
				imageInput: document.getElementById( 'cnvrse-image-input' ),
				minimizeBtn: document.getElementById( 'cnvrse-minimize-btn' ),
				notificationBadge: document.getElementById( 'cnvrse-notification-badge' ),
				iconOpen: document.querySelector( '.cnvrse-icon-open' ),
				iconClose: document.querySelector( '.cnvrse-icon-close' ),
			};
		},

		_replaceAgentImages: function () {
			if ( ! this.config.agentPicture) {
				return;
			}

			var agentImages = document.querySelectorAll( '.cnvrse-teaser-icon, .cnvrse-header-icon' );

			// Replace src with config value
			for (var i = 0; i < agentImages.length; i++) {
				agentImages[i].src = this.config.agentPicture;
			}
		},

		_attachEventHandlers: function () {
			var self = this;

			// Chat button
			bindAction(
				this.elements.button,
				function () {
					self.toggleChat();
				}
			);

			// Minimize button
			bindAction(
				this.elements.minimizeBtn,
				function () {
					self.closeChat();
				}
			);

			// Send button
			bindAction(
				this.elements.sendBtn,
				function () {
					self._handleSendMessage();
				}
			);

			// Attach button
			if (this.elements.attachBtn && this.elements.imageInput) {
				bindAction(
					this.elements.attachBtn,
					function () {
						self.elements.imageInput.click();
					}
				);

				this.elements.imageInput.addEventListener(
					'change',
					function (e) {
						var file = e.target.files[0];
						if (file) {
							self._handleImageUpload( file );
						}
						e.target.value = '';
					}
				);
			}

			// Emoji button
			if (this.elements.emojiBtn) {
				this.elements.emojiBtn.addEventListener(
					'click',
					function () {
						self._showEmojiTooltip();
					}
				);
			}

			// Textarea events
			if (this.elements.messageInput) {
				this.elements.messageInput.addEventListener(
					'input',
					function () {
						self.autoResizeTextarea();

						// Typing indicator (if adapter supports it)
						if (self.adapter.handleTypingIndicator) {
							self.adapter.handleTypingIndicator();
						}
					}
				);

				// Enter key to send (Shift+Enter for newline)
				this.elements.messageInput.addEventListener(
					'keydown',
					function (e) {
						if (e.key === 'Enter' && ! e.shiftKey) {
							e.preventDefault();
							self._handleSendMessage();
						}
					}
				);
			}
		},

		_handleSendMessage: function () {
			var message = this.elements.messageInput.value.trim();

			if ( ! message) {
				return;
			}

			if (this.adapter && this.adapter.sendMessage) {
				this.adapter.sendMessage( message );
			} else {
				console.error( 'CnvrseWidget: Adapter does not implement sendMessage()' );
			}

			this.elements.messageInput.value = '';
			this.autoResizeTextarea();
		},

		_handleImageUpload: function (file) {
			var self = this;

			var allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
			if (allowedTypes.indexOf( file.type ) === -1) {
				alert( 'Only JPG, PNG, GIF, and WEBP images are allowed.' );
				return;
			}

			var maxSize = 10 * 1024 * 1024;
			if (file.size>maxSize) {
				alert( 'Image must be under 10MB.' );
				return;
			}

			var originalPlaceholder = '';
			if (this.elements.attachBtn) {
				this.elements.attachBtn.classList.add( 'cnvrse-uploading' );
			}
			if (this.elements.messageInput) {
				originalPlaceholder                    = this.elements.messageInput.placeholder;
				this.elements.messageInput.placeholder = 'Uploading image...';
				this.elements.messageInput.disabled    = true;
			}

			var formData = new FormData();
			formData.append( 'image', file );
			formData.append( 'visitor_id', this.adapter.visitorId || CnvrseUtils.getVisitorId() );

			// Upload to server - use Hub URL for satellite mode, local for Lite mode
			// Satellite mode: adapter.config.hub contains hub URL (e.g., "https://cnvrse.test")
			// Lite mode: use cnvrseChat.restUrl or default
			var uploadUrl;
			var fetchOptions = {
				method: 'POST',
				body: formData
			};

			if (this.adapter && this.adapter.config && this.adapter.config.hub) {
				// Satellite mode: upload to hub
				uploadUrl = this.adapter.config.hub + '/wp-json/cnvrse/v1/upload-image';

				formData.append( 'site_key', this.adapter.config.siteKey || '' );
				// CORS mode for cross-origin request
				fetchOptions.mode        = 'cors';
				fetchOptions.credentials = 'include';
			} else {
				// Lite mode: upload to local site
				var restUrl              = (window.cnvrseChat && window.cnvrseChat.restUrl) || '/wp-json/cnvrse/v1';
				uploadUrl                = restUrl + '/upload-image';
				fetchOptions.credentials = 'same-origin';
			}

			fetch( uploadUrl, fetchOptions )
			.then(
				function (response) {
					if ( ! response.ok) {
						throw new Error( 'HTTP ' + response.status );
					}
					return response.json();
				}
			)
			.then(
				function (data) {
					if (self.elements.attachBtn) {
						self.elements.attachBtn.classList.remove( 'cnvrse-uploading' );
					}
					if (self.elements.messageInput) {
						self.elements.messageInput.placeholder = originalPlaceholder || 'Type your message...';
						self.elements.messageInput.disabled    = false;
					}

					if (data.success && data.url) {
						if (self.adapter && self.adapter.sendMessage) {
							self.adapter.sendMessage( '[image]' + data.url + '[/image]' );
						}
					} else {
						alert( data.message || 'Failed to upload image.' );
					}
				}
			)
			.catch(
				function (error) {
					if (self.elements.attachBtn) {
						self.elements.attachBtn.classList.remove( 'cnvrse-uploading' );
					}
					if (self.elements.messageInput) {
						self.elements.messageInput.placeholder = originalPlaceholder || 'Type your message...';
						self.elements.messageInput.disabled    = false;
					}
					console.error( 'CnvrseWidget: Image upload failed', error );
					alert( 'Failed to upload image. Please try again.' );
				}
			);
		},

		openChat: function () {
			this.state.isOpen = true;
			this.elements.window.classList.remove( 'cnvrse-hidden' );
			this.elements.window.classList.add( 'cnvrse-visible' );

			// Always hide teaser when chat opens (fixes teaser/widget overlap bug)
			this.hideTeaser();

			if (this.elements.iconOpen && this.elements.iconClose) {
				this.elements.iconOpen.classList.add( 'cnvrse-hidden' );
				this.elements.iconClose.classList.remove( 'cnvrse-hidden' );
			}

			if (this.state.showChatButtons && ! this.state.selectedButtonAction) {
				this._injectChatButtons();
				// Don't hide input area - buttons are already injected into it
			} else {
				// Normal flow: Focus input
				if (this.elements.messageInput) {
					this.elements.messageInput.focus();
				}
			}

			// Clear notification badge
			this.hideNotificationBadge();

			this.scrollToBottom();
		},

		closeChat: function () {
			this.state.isOpen = false;
			this.elements.window.classList.add( 'cnvrse-hidden' );
			this.elements.window.classList.remove( 'cnvrse-visible' );

			if (this.elements.iconOpen && this.elements.iconClose) {
				this.elements.iconOpen.classList.remove( 'cnvrse-hidden' );
				this.elements.iconClose.classList.add( 'cnvrse-hidden' );
			}
		},

		toggleChat: function () {
			if (this.state.isOpen) {
				this.closeChat();
			} else {
				var teaser = document.getElementById( 'cnvrse-teaser' );
				if (teaser && teaser.classList.contains( 'cnvrse-teaser-visible' )) {
					this.hideTeaser();
					this.state.showChatButtons = true;
				}
				this.openChat();
			}
		},

		addMessageToUI: function (msg, options) {
			options = options || {};

			if (msg.sender === 'system') {
				return;
			}

			var msgId = msg.id || msg.message_id;

			// Check by ID first (most reliable)
			var exists = this.state.messages.find(
				function (m) {
					return (m.id && m.id === msgId) || (m.message_id && m.message_id === msgId);
				}
			);

			// BUGFIX: Also check by content + sender as fallback for real messages
			// This catches cases where a real message arrives before temp message is updated
			if ( ! exists && msgId && ! msgId.toString().startsWith( 'temp_' )) {
				// For real messages, check if temp message with same content already exists
				exists = this.state.messages.find(
					function (m) {
						return m.message === msg.message &&
						m.sender === msg.sender &&
						m.id && m.id.toString().startsWith( 'temp_' ); // Temp message exists
					}
				);
			}

			if (exists) {
				return;
			}

			var messageEl       = document.createElement( 'div' );
			messageEl.className = 'cnvrse-message cnvrse-message-' + msg.sender;
			messageEl.setAttribute( 'data-id', msgId || 'unknown' );

			if (options.pending) {
				messageEl.classList.add( 'cnvrse-message-pending' );
			}

			var contentEl       = document.createElement( 'div' );
			contentEl.className = 'cnvrse-message-bubble';

			// Check for image message format: [image]URL[/image]
			var imageMatch = msg.message.match( /^\[image\](.*?)\[\/image\]$/ );
			if (imageMatch) {
				var imgUrl      = imageMatch[1];
				var imgEl       = document.createElement( 'img' );
				imgEl.src       = imgUrl;
				imgEl.className = 'cnvrse-message-image';
				imgEl.alt       = 'Shared image';
				imgEl.loading   = 'lazy';
				// Click to open full size
				imgEl.addEventListener(
					'click',
					function () {
						window.open( imgUrl, '_blank' );
					}
				);
				contentEl.appendChild( imgEl );
				contentEl.classList.add( 'cnvrse-message-bubble-image' );
			} else {
				contentEl.textContent = msg.message;
			}

			messageEl.appendChild( contentEl );

			this.elements.messagesContainer.appendChild( messageEl );
			this.scrollToBottom();

			this.state.messages.push( msg );
			this.state.lastMessageTime = Date.now();

			if (msg.sender === 'admin') {
				this.playNotificationSound();
			}

			// If admin message and chat closed, show notification badge
			if (msg.sender === 'admin' && ! this.state.isOpen) {
				this.showNotificationBadge();
				// Auto-open (optional, adapter can override)
				if (this.config.autoOpen !== false) {
					this.openChat();
				}
			}
		},

		updateMessageStatus: function (tempId, status, realId) {
			var messageEl = document.querySelector( '[data-id="' + tempId + '"]' );

			if (messageEl) {
				messageEl.classList.remove( 'cnvrse-message-pending' );

				if (status === 'failed') {
					messageEl.classList.add( 'cnvrse-message-failed' );
					messageEl.title = 'Failed to send. Please try again.';
				} else if (status === 'sent' && realId) {
					// BUGFIX: Check if message with realId already exists (from polling)
					// If it does, remove the temp message instead of updating it to prevent duplicates
					var existingRealMsg = this.state.messages.find(
						function (m) {
							return (m.id === realId) || (m.message_id === realId);
						}
					);

					if (existingRealMsg) {
						// Real message already exists (likely added by polling), remove temp message
						messageEl.remove();
						var tempMsgIndex = this.state.messages.findIndex(
							function (m) {
								return m.id === tempId;
							}
						);
						if (tempMsgIndex !== -1) {
							this.state.messages.splice( tempMsgIndex, 1 );
						}
					} else {
						// No duplicate found, update temp message to real ID
						messageEl.setAttribute( 'data-id', realId );

						var msgInState = this.state.messages.find(
							function (m) {
								return m.id === tempId;
							}
						);
						if (msgInState) {
							msgInState.id         = realId;
							msgInState.message_id = realId;
						}
					}
				}
			}
		},

		scrollToBottom: function () {
			var container = this.elements.messagesContainer;
			if (container) {
				container.scrollTop = container.scrollHeight;
			}
		},

		playNotificationSound: function () {
			try {
				var audioContext = new( window.AudioContext || window.webkitAudioContext )();
				var oscillator   = audioContext.createOscillator();
				var gainNode     = audioContext.createGain();

				oscillator.connect( gainNode );
				gainNode.connect( audioContext.destination );

				oscillator.frequency.value = 800; // Hz
				oscillator.type            = 'sine';

				// Fade in/out
				gainNode.gain.setValueAtTime( 0.3, audioContext.currentTime );
				gainNode.gain.exponentialRampToValueAtTime( 0.01, audioContext.currentTime + 0.5 );

				oscillator.start( audioContext.currentTime );
				oscillator.stop( audioContext.currentTime + 0.5 );
			} catch (error) {

			}
		},

		showNotificationBadge: function () {
			if ( ! this.state.isOpen && this.elements.notificationBadge) {
				var count = parseInt( this.elements.notificationBadge.textContent ) || 0;
				count++;
				this.elements.notificationBadge.textContent = count;
				this.elements.notificationBadge.classList.remove( 'cnvrse-badge-hidden' );
				this.elements.notificationBadge.classList.add( 'cnvrse-badge-visible' );
			}
		},

		hideNotificationBadge: function () {
			if (this.elements.notificationBadge) {
				this.elements.notificationBadge.classList.remove( 'cnvrse-badge-visible' );
				this.elements.notificationBadge.classList.add( 'cnvrse-badge-hidden' );
				this.elements.notificationBadge.textContent = '0';
			}
		},

		autoResizeTextarea: function () {
			var input = this.elements.messageInput;
			if (input) {
				input.style.height = 'auto';
				input.style.height = input.scrollHeight + 'px';
			}
		},

		_showEmojiTooltip: function () {
			var self           = this;
			var existingPicker = document.getElementById( 'cnvrse-emoji-picker-container' );

			if (existingPicker) {
				existingPicker.remove();
				return;
			}

			if ( ! customElements.get( 'emoji-picker' )) {
				var script    = document.createElement( 'script' );
				script.type   = 'module';
				script.src    = 'https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js';
				script.onload = function () {
					self._createEmojiPicker();
				};
				document.head.appendChild( script );
			} else {
				this._createEmojiPicker();
			}
		},

		_createEmojiPicker: function () {
			var self = this;

			var container       = document.createElement( 'div' );
			container.id        = 'cnvrse-emoji-picker-container';
			container.className = 'cnvrse-emoji-container';

			var picker = document.createElement( 'emoji-picker' );
			container.appendChild( picker );

			var inputContainer = this.elements.messageInput.closest( '.cnvrse-input-container' );
			if (inputContainer) {
				inputContainer.classList.add( 'cnvrse-has-emoji' );
				inputContainer.appendChild( container );
			}

			picker.addEventListener(
				'emoji-click',
				function (e) {
					if (self.elements.messageInput && e.detail && e.detail.unicode) {
						var input   = self.elements.messageInput;
						var start   = input.selectionStart;
						var end     = input.selectionEnd;
						var text    = input.value;
						input.value = text.substring( 0, start ) + e.detail.unicode + text.substring( end );

						input.selectionStart = input.selectionEnd = start + e.detail.unicode.length;
						input.focus();
					}

					container.remove();
				}
			);

			setTimeout(
				function () {
					document.addEventListener(
						'click',
						function closeOnOutside(e) {
						if ( ! container.contains( e.target ) && e.target !== self.elements.emojiBtn) {
								container.remove();
								document.removeEventListener( 'click', closeOnOutside );
						}
						}
					);
				},
				100
			);
		},

		initializeTeaser: function () {
			// Guardian fix: Prevent duplicate teaser instances
			if (document.getElementById( 'cnvrse-teaser' )) {
				return;
			}

			if (sessionStorage.getItem( 'cnvrse_teaser_dismissed' )) {
				return;
			}

			// Generate teaser HTML using shared template
			// Use config values (set from satellite text overrides or local PHP config)
			var teaserConfig = {
				agentPicture: this.config.agentPicture,
				greeting: this.config.teaser.greeting,
				message: this.config.teaser.message,
				position: this.config.position || 'right',
				buttons: [
					{
						id: 'sales',
						label: this.config.teaser.buttonTop || 'Chat with Sales',
						type: 'primary',
				},
					{
						id: 'customer',
						label: this.config.teaser.buttonBottom || "I'm a Paying Customer & Need Help",
						type: 'secondary',
				},
				],
			};

			var teaserHTML = window.CnvrseTemplates.teaser( teaserConfig );

			var container = this.elements.widget;
			if (container) {
				container.insertAdjacentHTML( 'beforeend', teaserHTML );
				this._attachTeaserEvents();
				this._showTeaserWithDelay();
			}
		},

		_attachTeaserEvents: function () {
			var self   = this;
			var teaser = document.getElementById( 'cnvrse-teaser' );
			if ( ! teaser) {
				return;
			}

			// Close button
			var closeBtn = teaser.querySelector( '.cnvrse-teaser-close' );
			bindAction(
				closeBtn,
				function () {
					self.hideTeaser();
				}
			);

			// Sales button
			var salesBtn = document.getElementById( 'cnvrse-teaser-sales' );
			bindAction(
				salesBtn,
				function () {
					self.hideTeaser();
					self.state.selectedButtonAction = 'sales';
					self.openChat();
					setTimeout(
						function () {
							self._showRegularInput();
						},
						50
					);
				}
			);

			// Customer button
			var customerBtn = document.getElementById( 'cnvrse-teaser-customer' );
			bindAction(
				customerBtn,
				function () {
					self.hideTeaser();
					self.state.selectedButtonAction = 'customer';
					self.openChat();
					setTimeout(
						function () {
							self._showCustomerForm();
						},
						50
					);
				}
			);
		},

		_showTeaserWithDelay: function () {
			var self  = this;
			var delay = this.config.teaser.delay || 3000;

			setTimeout(
				function () {
					// Guardian fix: Check chat state and dismissal state before showing
					var teaser      = document.getElementById( 'cnvrse-teaser' );
					var isDismissed = sessionStorage.getItem( 'cnvrse_teaser_dismissed' );

					if (teaser && ! self.state.isOpen && ! isDismissed) {
						teaser.classList.add( 'cnvrse-teaser-visible' );
					}
				},
				delay
			);
		},

		hideTeaser: function () {
			var teaser = document.getElementById( 'cnvrse-teaser' );
			if (teaser) {
				teaser.classList.remove( 'cnvrse-teaser-visible' );

				setTimeout(
					function () {
						teaser.remove();
					},
					300
				);
			}

			sessionStorage.setItem( 'cnvrse_teaser_dismissed', 'true' );

			// Clear auto-hide timeout
			if (this.state.teaserAutoHideTimeout) {
				clearTimeout( this.state.teaserAutoHideTimeout );
			}
		},

		_injectChatButtons: function () {
			var inputContainer = document.querySelector( '.cnvrse-input-container' );
			if ( ! inputContainer) {
				return;
			}

			if (document.getElementById( 'cnvrse-chat-buttons-container' )) {
				return;
			}

			var self = this;
			// Use config values (set from satellite text overrides or local PHP config)
			var teaserTopLabel    = this.config.teaser.buttonTop || 'Chat with Sales';
			var teaserBottomLabel = this.config.teaser.buttonBottom || "I'm a Paying Customer & Need Help";
			var buttonsHTML       = `
			<div id              = "cnvrse-chat-buttons-container" class = "cnvrse-chat-buttons">
				<div id          = "cnvrse-chat-btn-sales" class = "cnvrse-chat-btn cnvrse-chat-btn-primary" role = "button" tabindex = "0" data-action = "sales">
					${teaserTopLabel}
				</div>
				<div id = "cnvrse-chat-btn-customer" class = "cnvrse-chat-btn cnvrse-chat-btn-secondary" role = "button" tabindex = "0" data-action = "customer">
					${teaserBottomLabel}
				</div>
			</div>
			`;

			inputContainer.innerHTML = buttonsHTML;

			// Sales button
			bindAction(
				document.getElementById( 'cnvrse-chat-btn-sales' ),
				function () {
					self._handleChatButtonClick( 'sales' );
				}
			);

			// Customer button
			bindAction(
				document.getElementById( 'cnvrse-chat-btn-customer' ),
				function () {
					self._handleChatButtonClick( 'customer' );
				}
			);
		},

		_handleChatButtonClick: function (action) {
			this.state.selectedButtonAction = action;
			this._removeChatButtons();

			if (action === 'sales') {
				this._showRegularInput();
			} else if (action === 'customer') {
				this._showCustomerForm();
			}
		},

		_removeChatButtons: function () {
			var buttonsContainer = document.getElementById( 'cnvrse-chat-buttons-container' );
			if (buttonsContainer) {
				buttonsContainer.remove();
			}
		},

		_showRegularInput: function () {
			var inputContainer = document.querySelector( '.cnvrse-input-container' );
			if ( ! inputContainer) {
				return;
			}

			inputContainer.innerHTML = window.CnvrseTemplates.inputArea();

			// Re-cache elements
			this.elements.messageInput = document.getElementById( 'cnvrse-message-input' );
			this.elements.sendBtn      = document.getElementById( 'cnvrse-send-btn' );
			this.elements.attachBtn    = document.getElementById( 'cnvrse-attach-btn' );
			this.elements.imageInput   = document.getElementById( 'cnvrse-image-input' );

			// Re-attach event handlers
			var self = this;

			if (this.elements.sendBtn) {
				this.elements.sendBtn.addEventListener(
					'click',
					function () {
						self._handleSendMessage();
					}
				);
			}

			if (this.elements.attachBtn && this.elements.imageInput) {
				this.elements.attachBtn.addEventListener(
					'click',
					function () {
						self.elements.imageInput.click();
					}
				);
				this.elements.imageInput.addEventListener(
					'change',
					function (e) {
						self._handleImageUpload( e );
					}
				);
			}

			if (this.elements.messageInput) {
				this.elements.messageInput.addEventListener(
					'input',
					function () {
						self.autoResizeTextarea();
						if (self.adapter.handleTypingIndicator) {
							self.adapter.handleTypingIndicator();
						}
					}
				);

				this.elements.messageInput.addEventListener(
					'keydown',
					function (e) {
						if (e.key === 'Enter' && ! e.shiftKey) {
							e.preventDefault();
							self._handleSendMessage();
						}
					}
				);

				this.elements.messageInput.focus();
			}
		},

		_showCustomerForm: function () {
			var inputContainer = document.querySelector( '.cnvrse-input-container' );
			if ( ! inputContainer) {
				return;
			}

			var formHTML         = `
			<div class          = "cnvrse-customer-form">
				<input
					type         = "text"
					id           = "cnvrse-customer-name"
					class        = "cnvrse-form-input"
					placeholder  = "Your Name"
					required
					aria-label = "Your name"
				/>
				<input
					type         = "text"
					id           = "cnvrse-customer-order"
					class        = "cnvrse-form-input"
					placeholder  = "Order Number"
					required
					aria-label = "Order number"
				/>
				<div id         = "cnvrse-customer-submit" class = "cnvrse-form-submit-btn" role = "button" tabindex = "0" aria-label = "Submit">
					Submit
				</div>
			</div>
			`;

			inputContainer.innerHTML = formHTML;

			var self       = this;
			var submitBtn  = document.getElementById( 'cnvrse-customer-submit' );
			var nameInput  = document.getElementById( 'cnvrse-customer-name' );
			var orderInput = document.getElementById( 'cnvrse-customer-order' );

			var handleSubmit = function () {
				var name        = nameInput ? nameInput.value.trim() : '';
				var orderNumber = orderInput ? orderInput.value.trim() : '';

				if ( ! name || ! orderNumber) {
					alert( 'Please fill in both fields' );
					return;
				}

				self.state.visitorName = name;

				var message = 'Customer Support Request\nName: ' + name + '\nOrder Number: ' + orderNumber;

				if (self.adapter && self.adapter.sendMessage) {
					self.adapter.sendMessage( message );
				}

				self._showRegularInput();
			};

			// Submit button
			bindAction( submitBtn, handleSubmit );

			// Enter key on inputs submits form
			if (nameInput) {
				nameInput.addEventListener(
					'keydown',
					function (e) {
						if (e.key === 'Enter') {
							e.preventDefault();
							handleSubmit();
						}
					}
				);
				nameInput.focus();
			}

			if (orderInput) {
				orderInput.addEventListener(
					'keydown',
					function (e) {
						if (e.key === 'Enter') {
							e.preventDefault();
							handleSubmit();
						}
					}
				);
			}
		},

		_hideInputArea: function () {
			var inputContainer = document.querySelector( '.cnvrse-input-container' );
			if (inputContainer) {
				inputContainer.classList.add( 'cnvrse-input-hidden' );
				inputContainer.classList.remove( 'cnvrse-input-visible' );
			}
		},

		_showInputArea: function () {
			var inputContainer = document.querySelector( '.cnvrse-input-container' );
			if (inputContainer) {
				inputContainer.classList.remove( 'cnvrse-input-hidden' );
				inputContainer.classList.add( 'cnvrse-input-visible' );
			}
		},

		_injectStyles: function () {
			// Only inject CSS variables (dynamic colors based on config)
			// Static styles are in cnvrse-widget.css
			var primaryColor = this.config.primaryColor || '#0088cc';
			var colors       = this._calculateColors( primaryColor );
			var position     = this.config.position === 'left' ? 'left' : 'right';

			var css           = `
			:root {
					--cnvrse - primary: ${colors.primary};
					--cnvrse - primary - hover: ${colors.primaryHover};
					--cnvrse - green - start: ${colors.primary};
					--cnvrse - green - end: ${colors.gradientEnd};
					--cnvrse - bubble - visitor: ${colors.bubbleVisitor};
			}
			#cnvrse - chat - widget { ${position}: 20px; }
			@media( max - width: 480px ) { #cnvrse - chat - widget { ${position}: 10px; } }
			`;
			var style         = document.createElement( 'style' );
			style.id          = 'cnvrse-dynamic-vars';
			style.textContent = css;
			document.head.appendChild( style );
		},

		playNotificationSound: function () {
			try {
				var AudioContext = window.AudioContext || window.webkitAudioContext;
				if ( ! AudioContext) {
					return;
				}

				var ctx  = new AudioContext();
				var osc  = ctx.createOscillator();
				var gain = ctx.createGain();

				osc.connect( gain );
				gain.connect( ctx.destination );

				// Glass-like sound: sine wave at 880Hz with quick decay
				osc.frequency.value = 880;
				osc.type            = 'sine';

				gain.gain.setValueAtTime( 0.3, ctx.currentTime );
				gain.gain.exponentialRampToValueAtTime( 0.01, ctx.currentTime + 0.5 );

				osc.start( ctx.currentTime );
				osc.stop( ctx.currentTime + 0.5 );
			} catch (e) {
				// Audio not supported, ignore
			}
		},

		_calculateColors: function (primaryColor) {
			var hex = primaryColor.replace( '#', '' );
			var r   = parseInt( hex.substr( 0, 2 ), 16 );
			var g   = parseInt( hex.substr( 2, 2 ), 16 );
			var b   = parseInt( hex.substr( 4, 2 ), 16 );

			// Calculate gradient start (lighter: RGB + 25)
			var gradientStartR = Math.min( 255, r + 25 );
			var gradientStartG = Math.min( 255, g + 25 );
			var gradientStartB = Math.min( 255, b + 25 );
			var gradientStart  = '#' +
				('0' + gradientStartR.toString( 16 )).slice( -2 ) +
				('0' + gradientStartG.toString( 16 )).slice( -2 ) +
				('0' + gradientStartB.toString( 16 )).slice( -2 );

			// Calculate gradient end (darker: RGB - 16)
			var gradientEndR = Math.max( 0, r - 16 );
			var gradientEndG = Math.max( 0, g - 16 );
			var gradientEndB = Math.max( 0, b - 16 );
			var gradientEnd  = '#' +
				('0' + gradientEndR.toString( 16 )).slice( -2 ) +
				('0' + gradientEndG.toString( 16 )).slice( -2 ) +
				('0' + gradientEndB.toString( 16 )).slice( -2 );

			// Calculate visitor bubble color (3% opacity)
			var bubbleVisitor = 'rgba(' + r + ', ' + g + ', ' + b + ', 0.03)';

			return {
				primary: primaryColor,
				primaryHover: gradientEnd,
				gradientStart: gradientStart,
				gradientEnd: gradientEnd,
				bubbleVisitor: bubbleVisitor,
			};
		},
	};
})();

// =============================================================================
// TRANSPORT ADAPTER (CnvrseAdapter)
// =============================================================================

(function () {
	'use strict';

	function CnvrseAdapter(config, core) {
		this.config = this._mergeConfig( config );
		this.core   = core;

		// Adapter-specific state
		this.state = {
			// BUGFIX: Check sessionStorage for existing conversationId on initialization
			// This allows visitors to receive messages even after page refresh
			conversationId: sessionStorage.getItem( 'cnvrse_conversation_id' ) || null,
			lastMessageId: 0,
			pollingInterval: null,
			currentPollingDelay: this.config.polling.interval,
			isTyping: false,
			typingTimeout: null,
			typingDisplayTimeout: null,
			// Hardware detection (async)
			batteryInfo: null,
			platformInfo: null,
			platformInfoPromise: null,
		};

		// Start async hardware detection
		this._detectBattery();
		this._detectPlatformInfo();
	}

	CnvrseAdapter.prototype._mergeConfig = function (config) {
		var defaults = {
			polling: {
				interval: 5000,
				backoff: {
					enabled: true,
					maxInterval: 30000,
					increaseAfter: 60000,
				},
			},
			retry: {
				enabled: true,
				maxRetries: 3,
				delays: [2000, 4000, 8000],
			},
		};

		var merged = JSON.parse( JSON.stringify( defaults ) );
		for (var key in config) {
			if (config.hasOwnProperty( key )) {
				if (typeof config[key] === 'object' && ! Array.isArray( config[key] )) {
					merged[key] = merged[key] || {};
					for (var subKey in config[key]) {
						if (config[key].hasOwnProperty( subKey )) {
							if (typeof config[key][subKey] === 'object' && ! Array.isArray( config[key][subKey] )) {
								merged[key][subKey] = merged[key][subKey] || {};
								for (var deepKey in config[key][subKey]) {
									if (config[key][subKey].hasOwnProperty( deepKey )) {
										merged[key][subKey][deepKey] = config[key][subKey][deepKey];
									}
								}
							} else {
								merged[key][subKey] = config[key][subKey];
							}
						}
					}
				} else {
					merged[key] = config[key];
				}
			}
		}

		return merged;
	};

	CnvrseAdapter.prototype._getFeatures = function () {
		var features = this.config.features || {};

		return {
			retry: features.retry !== undefined ? features.retry : false,
			typing: features.typing !== undefined ? features.typing : false,
			smartPolling: features.smartPolling !== undefined ? features.smartPolling : false,
			sessionInit: features.sessionInit !== undefined ? features.sessionInit : false,
			optimisticUI: features.optimisticUI !== undefined ? features.optimisticUI : false,
		};
	};

	/**
	 * Detect battery info (async)
	 * If battery is detected, the device is likely a laptop/mobile
	 */
	CnvrseAdapter.prototype._detectBattery = function () {
		var self = this;
		if (navigator.getBattery) {
			navigator.getBattery().then(
				function (battery) {
					self.state.batteryInfo = {
						level: Math.round( battery.level * 100 ),
						charging: battery.charging
					};
				}
			).catch(
				function () {
					self.state.batteryInfo = null;
				}
			);
		}
	};

	/**
	 * Detect platform info using UA Client Hints API
	 * Provides accurate OS version (Chrome freezes UA string to 10.15.7)
	 */
	CnvrseAdapter.prototype._detectPlatformInfo = function () {
		var self = this;
		
		// Return existing Promise if already started
		if (self.state.platformInfoPromise) {
			return self.state.platformInfoPromise;
		}
		
		// Create Promise for UA Client Hints
		self.state.platformInfoPromise = new Promise(function(resolve) {
			if (navigator.userAgentData && navigator.userAgentData.getHighEntropyValues) {
				navigator.userAgentData.getHighEntropyValues([
					'platform',
					'platformVersion',
					'architecture',
					'model',
					'mobile'
				]).then(function(ua) {
					self.state.platformInfo = {
						platform: ua.platform || '',
						platformVersion: ua.platformVersion || '',
						architecture: ua.architecture || '',
						model: ua.model || '',
						mobile: ua.mobile || false
					};
					resolve(self.state.platformInfo);
				}).catch(function() {
					// UA Client Hints not available or blocked
					self.state.platformInfo = null;
					resolve(null);
				});
			} else {
				// UA Client Hints not supported
				self.state.platformInfo = null;
				resolve(null);
			}
		});
		
		return self.state.platformInfoPromise;
	};

	/**
	 * Collect all client-side data for sending to Hub
	 * Includes hardware, screen, connection, UTMs, etc.
	 *
	 * @returns {Object} Client data object
	 */
	CnvrseAdapter.prototype._collectClientData = function () {
		var data = {};

		// Screen resolution
		if (window.screen) {
			data.screen_resolution = window.screen.width + 'x' + window.screen.height;
		}

		// Connection type (Network Information API)
		if (navigator.connection && navigator.connection.effectiveType) {
			data.connection_type = navigator.connection.effectiveType;
		}

		// Hardware detection
		if (navigator.hardwareConcurrency) {
			data.cpu_cores = navigator.hardwareConcurrency;
		}
		if (navigator.deviceMemory) {
			data.device_memory = navigator.deviceMemory;
		}
		if (typeof navigator.maxTouchPoints !== 'undefined') {
			data.touch_points = navigator.maxTouchPoints;
		}

		// WebDriver detection (automation/bot)
		if (navigator.webdriver) {
			data.is_webdriver = true;
		}

		// Battery info (if detected - indicates laptop)
		if (this.state.batteryInfo) {
			data.has_battery      = true;
			data.battery_level    = this.state.batteryInfo.level;
			data.battery_charging = this.state.batteryInfo.charging;
		}

		// Platform info from UA Client Hints (accurate OS version)
		if (this.state.platformInfo) {
			data.ua_platform         = this.state.platformInfo.platform;
			data.ua_platform_version = this.state.platformInfo.platformVersion;
			data.ua_architecture     = this.state.platformInfo.architecture;
		}

		// Landing page (first page in session)
		var landingPage = sessionStorage.getItem( 'cnvrse_landing_page' );
		if ( ! landingPage) {
			landingPage = window.location.href;
			sessionStorage.setItem( 'cnvrse_landing_page', landingPage );
		}
		data.landing_page = landingPage;

		// UTM parameters
		var urlParams = new URLSearchParams( window.location.search );
		if (urlParams.get( 'utm_source' )) {
			data.utm_source = urlParams.get( 'utm_source' );
		}
		if (urlParams.get( 'utm_medium' )) {
			data.utm_medium = urlParams.get( 'utm_medium' );
		}
		if (urlParams.get( 'utm_campaign' )) {
			data.utm_campaign = urlParams.get( 'utm_campaign' );
		}

		return data;
	};

	CnvrseAdapter.prototype.initSession = async function () {
		if ( ! this._getFeatures().sessionInit) {
			return;
		}

		var visitorId = this.core.state.visitorId;

		if ( ! visitorId) {
			console.error( 'CnvrseAdapter: No visitor ID for session init' );
			return;
		}

		try {
			// Use Lite endpoint with smart routing (consolidation 2025-11-08)
			// Smart routing delegates to Hub API when X-Cnvrse-Site-Key header is present

			// Wait for platform info Promise to resolve (UA Client Hints)
			await this._detectPlatformInfo();

			// Collect client-side data (hardware, screen, UTMs, etc.)
			var clientData = this._collectClientData();
			var payload    = {
				visitor_id: visitorId,
				page_title: document.title || '',
				current_page: window.location.href,
				referrer: document.referrer || '',
				user_agent: navigator.userAgent || '',
			};

			// Merge client data into payload
			for (var key in clientData) {
				if (clientData.hasOwnProperty( key )) {
					payload[key] = clientData[key];
				}
			}

			var response = await fetch(
				this.config.hub + '/wp-json/cnvrse/v1/page-view',
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-Cnvrse-Site-Key': this.config.siteKey,
						'Referer': window.location.origin,
					},
					body: JSON.stringify( payload ),
				}
			);

			if ( ! response.ok) {
				throw new Error( 'HTTP ' + response.status );
			}

			var data = await response.json();

			if (data.success && data.conversation_id) {
				this.state.conversationId = data.conversation_id;
				// Detect and save visitor timezone (skip for satellite - CORS issues)
				if ( ! this.config.hub) {
					this.saveVisitorTimezone();
				}
			}

			// Return data for always-on widget check
			return data;

		} catch (error) {
			console.error( 'CnvrseAdapter: Session init failed', error );
			return null;
		}
	};

	CnvrseAdapter.prototype.sendMessage = async function (message) {
		if ( ! message || ! message.trim()) {
			return;
		}

		var visitorId   = this.core.state.visitorId;
		var visitorName = this.core.state.visitorName;
		var features    = this._getFeatures();

		if ( ! visitorId) {
			console.error( 'CnvrseAdapter: No visitor ID' );
			return;
		}

		var tempId = 'temp_' + Date.now();

		// Optimistic UI (Pro only)
		if (features.optimisticUI) {
			this.core.addMessageToUI(
				{
					id: tempId,
					message: message,
					sender: 'visitor',
					created_at: new Date().toISOString(),
				},
				{
					pending: true,
				}
			);
		} else {
			// Lite: Add to UI immediately without pending state
			this.core.addMessageToUI(
				{
					id: tempId,
					message: message,
					sender: 'visitor',
					created_at: new Date().toISOString(),
				}
			);
		}

		if (features.retry) {
			await this._sendWithRetry( message, tempId, visitorId, visitorName );
		} else {
			await this._sendSimple( message, tempId, visitorId, visitorName );
		}
	};

	CnvrseAdapter.prototype._sendSimple = async function (message, tempId, visitorId, visitorName) {
		try {
			var url = this.config.hub ?
				this.config.hub + '/wp-json/cnvrse/v1/send-message' :
				this.config.restUrl + '/send-message';

			var headers = {
				'Content-Type': 'application/json',
			};

			if (this.config.siteKey) {
				headers['X-Cnvrse-Site-Key'] = this.config.siteKey;
			}

			if (this.config.nonce) {
				headers['X-WP-Nonce'] = this.config.nonce;
			}

			// Build payload with client data for first message (creates conversation)
			var payload = {
				visitor_id: visitorId,
				visitor_name: visitorName,
				message: message,
				current_page: window.location.href,
			};

			// Include client data (hardware, screen, UTMs, etc.)
			var clientData = this._collectClientData();
			for (var key in clientData) {
				if (clientData.hasOwnProperty( key )) {
					payload[key] = clientData[key];
				}
			}

			var response = await fetch(
				url,
				{
					method: 'POST',
					headers: headers,
					body: JSON.stringify( payload ),
				}
			);

			if ( ! response.ok) {
				throw new Error( 'HTTP ' + response.status );
			}

			var data = await response.json();

			if (data.success) {
				// Sync conversation ID to visitor tracking script for page tracking (Lite mode)
				if (data.conversation_id && window.CnvrseVisitorTracking) {
					window.CnvrseVisitorTracking.conversationId = data.conversation_id;
					window.CnvrseVisitorTracking.sessionStarted = true;
					sessionStorage.setItem( 'cnvrse_conversation_id', data.conversation_id );
				}
			} else {
				throw new Error( 'API returned success: false' );
			}

		} catch (error) {
			console.error( 'CnvrseAdapter: Failed to send message', error );
		}
	};

	CnvrseAdapter.prototype._sendWithRetry = async function (message, tempId, visitorId, visitorName) {
		var maxRetries = this.config.retry.enabled ? this.config.retry.maxRetries : 1;

		for (var attempt = 1; attempt <= maxRetries; attempt++) {
			try {
				var response = await fetch(
					this.config.hub + '/wp-json/cnvrse/v1/send-message',
					{
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							'X-Cnvrse-Site-Key': this.config.siteKey,
						},
						body: JSON.stringify(
							{
								visitor_id: visitorId,
								visitor_name: visitorName,
								message: message,
							}
						),
					}
				);

				if ( ! response.ok) {
					throw new Error( 'HTTP ' + response.status );
				}

				var data = await response.json();

				if (data.success) {
					this.state.conversationId = data.conversation_id;
					this.state.lastMessageId  = data.message_id;

					this.core.updateMessageStatus( tempId, 'sent', data.message_id );
					return;
				}

				throw new Error( 'API returned success: false' );

			} catch (error) {
				console.error( 'CnvrseAdapter: Send failed (attempt ' + attempt + '/' + maxRetries + ')', error );

				if (attempt < maxRetries) {
					// Wait before retry (exponential backoff)
					var delay = this.config.retry.delays[attempt - 1] || 2000;
					await this._sleep( delay );
				} else {
					// Final attempt failed
					this.core.updateMessageStatus( tempId, 'failed' );
				}
			}
		}
	};

	CnvrseAdapter.prototype._sleep = function (ms) {
		return new Promise(
			function (resolve) {
				setTimeout( resolve, ms );
			}
		);
	};

	CnvrseAdapter.prototype.loadMessages = async function () {
		var visitorId = this.core.state.visitorId;

		if ( ! visitorId) {
			console.warn( 'CnvrseAdapter: No visitor ID, skipping load messages' );
			return;
		}

		try {
			var url = this.config.hub ?
			this.config.hub + '/wp-json/cnvrse/v1/messages?visitor_id=' + visitorId :
			this.config.restUrl + '/messages?visitor_id=' + visitorId;

			var headers = {};
			if (this.config.hub) {
				headers["X-Cnvrse-Site-Key"] = this.config.siteKey;
			}

			var response = await fetch(
				url,
				{
					headers: headers,
				}
			);

			if ( ! response.ok) {
				return;
			}

			var data = await response.json();

			if (data.success && data.messages && data.messages.length>0) {
				data.messages.forEach(
					function (msg) {
						this.core.addMessageToUI( msg );
						// Track last message ID
						if (msg.id && msg.id>this.state.lastMessageId) {
							this.state.lastMessageId = msg.id;
						}
					}.bind( this )
				);
			}

		} catch (error) {
			console.error( 'CnvrseAdapter: Failed to load messages', error );
		}
	};

	CnvrseAdapter.prototype.startRealTimeMessaging = function () {
		this._startPolling();
	};

	CnvrseAdapter.prototype.stopRealTimeMessaging = function () {
		this._stopPolling();
	};

	CnvrseAdapter.prototype._startPolling = function () {
		var self = this;

		if (this.state.pollingInterval) {
			console.warn( 'CnvrseAdapter: Polling already started' );
			return;
		}
		this.state.pollingInterval = setInterval(
			function () {
				self._pollMessages();
			},
			this.state.currentPollingDelay
		);
	};

	CnvrseAdapter.prototype._stopPolling = function () {
		if (this.state.pollingInterval) {
			clearInterval( this.state.pollingInterval );
			this.state.pollingInterval = null;
		}
	};

	CnvrseAdapter.prototype._pollMessages = async function () {
		var visitorId = this.core.state.visitorId;

		if ( ! visitorId) {
			return;
		}

		try {
			var since = Math.floor( this.core.state.lastMessageTime / 1000 );

			var url;
			if (this.config.hub) {
				// Satellite mode: Use Hub API
				// BUGFIX: Allow polling with visitor_id even if conversationId not set yet
				// This allows visitors to receive operator messages sent before their first message
				url = this.config.hub + '/wp-json/cnvrse/v1/messages?visitor_id=' + visitorId + '&since=' + since;

				if (this.state.conversationId) {
					url += '&conversation_id=' + this.state.conversationId;
				}
			} else {
				// Local mode: Use local REST API (works with visitor_id only)
				url = this.config.restUrl + '/messages?visitor_id=' + visitorId + '&since=' + since;
			}

			var headers = {};
			if (this.config.siteKey) {
				headers['X-Cnvrse-Site-Key'] = this.config.siteKey;
			}

			var response = await fetch(
				url,
				{
					headers: headers,
				}
			);

			if ( ! response.ok) {
				return;
			}

			var data = await response.json();

			if (data.success && data.messages && data.messages.length>0) {
				var hasNewAdminMessages = false;

				data.messages.forEach(
					function (msg) {
						// Only add new messages (not already in UI)
						// Use == for type coercion (string "2" == number 2)
						var msgId  = msg.id;
						var exists = this.core.state.messages.find(
							function (m) {
								return m.id == msgId || m.message_id == msgId;
							}
						);

						if ( ! exists) {
							this.core.addMessageToUI( msg );

							if (msg.sender === 'admin') {
								hasNewAdminMessages = true;
							}
						}

						// Track last message ID
						if (msg.id && msg.id>this.state.lastMessageId) {
							this.state.lastMessageId = msg.id;
						}
					}.bind( this )
				);

				if (hasNewAdminMessages) {
					// Notification already played in addMessageToUI
				}

				this._resetPollingInterval();
			} else {
				// No new messages - increase polling interval if enabled
				this._increasePollingInterval();
			}

			// Also check for admin typing status
			this._pollTypingStatus();

		} catch (error) {
			console.error( 'CnvrseAdapter: Polling failed', error );
		}
	};

	CnvrseAdapter.prototype._pollTypingStatus = async function () {
		if ( ! this.state.conversationId) {
			return;
		}

		try {
			var url;
			if (this.config.hub) {
				url = this.config.hub + '/wp-json/cnvrse/v1/typing?conversation_id=' + this.state.conversationId + '&check_sender=admin';
			} else {
				url = this.config.restUrl + '/typing?conversation_id=' + this.state.conversationId + '&check_sender=admin';
			}

			var response = await fetch( url );
			var data     = await response.json();

			if (data.success && data.is_typing) {
				this._showTypingIndicator();
			} else {
				this._hideTypingIndicator();
			}
		} catch (error) {

		}
	};

	CnvrseAdapter.prototype._increasePollingInterval = function () {
		var features = this._getFeatures();

		// Smart polling backoff only in Pro mode
		if ( ! features.smartPolling || ! this.config.polling.backoff.enabled) {
			return;
		}

		var timeSinceLastMessage = Date.now() - this.core.state.lastMessageTime;

		if (timeSinceLastMessage>this.config.polling.backoff.increaseAfter) {
			var newInterval = Math.min(
				this.state.currentPollingDelay * 1.5,
				this.config.polling.backoff.maxInterval
			);

			// Only restart if interval actually changed
			if (newInterval !== this.state.currentPollingDelay) {
				this.state.currentPollingDelay = newInterval;
				// Restart polling with new interval
				this._stopPolling();
				this._startPolling();
			}
		}
	};

	CnvrseAdapter.prototype._resetPollingInterval = function () {
		var defaultInterval = this.config.polling.interval;

		// Only restart if interval has changed
		if (this.state.currentPollingDelay !== defaultInterval) {
			this.state.currentPollingDelay = defaultInterval;
			this._stopPolling();
			this._startPolling();
		} else {
			// Just update the interval value without restarting
			this.state.currentPollingDelay = defaultInterval;
		}
	};

	CnvrseAdapter.prototype.handleTypingIndicator = function () {
		var features = this._getFeatures();

		// Typing indicators only in Pro mode
		if ( ! features.typing || ! this.state.conversationId) {
			return;
		}

		var self = this;

		if ( ! this.state.isTyping) {
			this.state.isTyping = true;
			this._sendTypingStatus( true );
		}

		// Clear previous timeout
		if (this.state.typingTimeout) {
			clearTimeout( this.state.typingTimeout );
		}

		this.state.typingTimeout = setTimeout(
			function () {
				self.state.isTyping = false;
				self._sendTypingStatus( false );
			},
			3000
		);
	};

	CnvrseAdapter.prototype._sendTypingStatus = async function (isTyping) {
		try {
			var url;
			if (this.config.hub) {
				url = this.config.hub + '/wp-json/cnvrse/v1/typing';
			} else {
				url = this.config.apiBase + '/typing';
			}

			await fetch(
				url,
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
					},
					body: JSON.stringify(
						{
							conversation_id: this.state.conversationId,
							sender: 'visitor',
							is_typing: isTyping,
						}
					),
				}
			);
		} catch (error) {

		}
	};

	CnvrseAdapter.prototype._handleTypingEvent = function (data) {
		if ( ! data || ! data.sender) {
			return;
		}

		// Only show typing indicator for admin messages
		if (data.sender === 'admin' && data.is_typing) {
			this._showTypingIndicator();
		} else {
			this._hideTypingIndicator();
		}
	};

	CnvrseAdapter.prototype._showTypingIndicator = function () {
		if ( ! this.core.elements.typingIndicator || ! this.core.elements.messagesContainer) {
			return;
		}

		this.core.elements.messagesContainer.appendChild( this.core.elements.typingIndicator );
		this.core.elements.typingIndicator.classList.remove( 'cnvrse-typing-hidden' );
		this.core.elements.typingIndicator.classList.add( 'cnvrse-typing-visible' );

		this.core.elements.messagesContainer.scrollTop = this.core.elements.messagesContainer.scrollHeight;

		var self = this;

		// Auto-hide after 5 seconds (in case we miss the stop event)
		if (this.state.typingDisplayTimeout) {
			clearTimeout( this.state.typingDisplayTimeout );
		}

		this.state.typingDisplayTimeout = setTimeout(
			function () {
				self._hideTypingIndicator();
			},
			5000
		);
	};

	CnvrseAdapter.prototype._hideTypingIndicator = function () {
		if ( ! this.core.elements.typingIndicator) {
			return;
		}

		this.core.elements.typingIndicator.classList.remove( 'cnvrse-typing-visible' );
		this.core.elements.typingIndicator.classList.add( 'cnvrse-typing-hidden' );

		if (this.state.typingDisplayTimeout) {
			clearTimeout( this.state.typingDisplayTimeout );
			this.state.typingDisplayTimeout = null;
		}
	};

	CnvrseAdapter.prototype.saveVisitorTimezone = async function () {
		if ( ! this.state.conversationId) {
			return;
		}

		// Detect timezone using Intl API (supported in all modern browsers)
		try {
			var timezoneName   = Intl.DateTimeFormat().resolvedOptions().timeZone;
			var timezoneOffset = new Date().getTimezoneOffset(); // Minutes from UTC (negative for ahead)

			if ( ! timezoneName || typeof timezoneName !== 'string') {
				console.warn( 'CnvrseAdapter: Invalid timezone detected' );
				return;
			}

			var maxRetries = 3;
			var self       = this;

			for (var attempt = 1; attempt <= maxRetries; attempt++) {
				try {
					var apiBase  = this.config.hub ? this.config.hub + '/wp-json' : this.config.restUrl;
					var response = await fetch(
						apiBase + '/cnvrse/v1/visitor-timezone',
						{
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': this.config.nonce
							},
							body: JSON.stringify(
								{
									conversation_id: this.state.conversationId,
									timezone_name: timezoneName,
									timezone_offset: timezoneOffset
								}
							)
						}
					);

					if (response.ok) {
						return;
					}

					// Check for rate limiting (429)
					if (response.status === 429) {
						console.warn( 'CnvrseAdapter: Timezone rate limited, skipping' );
						return;
					}

					// Retry on server errors
					if (attempt < maxRetries && response.status>= 500) {
						var delay = Math.pow( 2, attempt ) * 1000; // 2s, 4s, 8s
						await new Promise(
							function (resolve) {
								setTimeout( resolve, delay );
							}
						);
						continue;
					}

					throw new Error( 'HTTP ' + response.status );

				} catch (error) {
					if (attempt === maxRetries) {
						console.error( 'CnvrseAdapter: Failed to save timezone after ' + maxRetries + ' attempts', error );
					}
				}
			}

		} catch (error) {
			console.error( 'CnvrseAdapter: Timezone detection failed', error );
		}
	};

	/**
	 * Identify visitor with user data (email, name, phone)
	 * Called when user logs in on satellite site
	 * Sends data via page-view endpoint
	 */
	CnvrseAdapter.prototype.identify = async function (userData) {
		if ( ! userData || ( ! userData.email && ! userData.name)) {
			console.warn( 'CnvrseAdapter: identify() requires email or name' );
			return;
		}

		// Store user data for future requests
		this.userData = userData;

		// Send immediately via page-view if we have a visitor ID
		var visitorId = this.core && this.core.state && this.core.state.visitorId;
		if ( ! visitorId) {
			visitorId = CnvrseUtils.getVisitorId();
		}

		if ( ! visitorId) {
			console.warn( 'CnvrseAdapter: No visitor ID for identify' );
			return;
		}

		try {
			var apiBase = this.config.hub ? this.config.hub + '/wp-json' : this.config.restUrl;
			var headers = {
				'Content-Type': 'application/json',
			};

			// Add site key header for satellite mode
			if (this.config.siteKey) {
				headers['X-Cnvrse-Site-Key'] = this.config.siteKey;
			}

			// Add nonce for local mode
			if (this.config.nonce) {
				headers['X-WP-Nonce'] = this.config.nonce;
			}

			var response = await fetch(
				apiBase + '/cnvrse/v1/page-view',
				{
					method: 'POST',
					headers: headers,
					body: JSON.stringify(
						{
							visitor_id: visitorId,
							current_page: window.location.href,
							page_title: document.title,
							email: userData.email || '',
							name: userData.name || '',
							phone: userData.phone || '',
							user_id: userData.user_id || 0
						}
					)
				}
			);

			if ( ! response.ok) {
				throw new Error( 'HTTP ' + response.status );
			}

			var data = await response.json();
			if (data.success) {
				console.log( 'CnvrseAdapter: Visitor identified' );
			}

		} catch (error) {
			console.error( 'CnvrseAdapter: Identify failed', error );
		}
	};

	// Expose adapter globally
	window.CnvrseAdapter = CnvrseAdapter;

	// Backward compatibility aliases
	window.CnvrseLiteAdapter = CnvrseAdapter;
	window.CnvrseProAdapter  = CnvrseAdapter;

})();

// =============================================================================
// WIDGET INITIALIZER (CnvrseEmbed)
// =============================================================================

(function () {
	'use strict';

	// SATELLITE MODE: Queue API
	if (typeof window.CnvrseEmbed !== 'undefined') {
		initSatelliteMode();
	} else {
		// LOCAL MODE: Standard initialization
		initLocalMode();
	}

	function initLocalMode() {
		if (document.readyState === 'loading') {
			document.addEventListener( 'DOMContentLoaded', initLocal );
		} else {
			initLocal();
		}

		function initLocal() {
			if ( ! CnvrseUtils.validateDependencies( ['CnvrseWidgetCore', 'CnvrseAdapter'] )) {
				return;
			}

			var phpConfig = window.cnvrseConfig || window.cnvrseChat;

			if ( ! phpConfig) {
				console.error( 'Cnvrse: Configuration not found' );
				return;
			}

			var visitorId = CnvrseUtils.getVisitorId();

			// Allow null visitor ID - server will generate on first /page-view request
			if ( ! visitorId) {
				visitorId = null; // Explicitly null, not undefined
			}

			// Prepare widget configuration
			var config = CnvrseUtils.buildWidgetConfig( phpConfig );

			// Prepare adapter configuration (features controlled by PHP)
			var adapterConfig = {
				restUrl: phpConfig.restUrl,
				nonce: phpConfig.nonce,
				hub: phpConfig.hub,
				siteKey: phpConfig.siteKey,
				siteName: phpConfig.siteName,
				features: phpConfig.features || {
					sse: false,
					retry: false,
					typing: false,
					smartPolling: false,
					sessionInit: false,
					optimisticUI: false,
				},
			};

			var adapter = new CnvrseAdapter( adapterConfig, window.CnvrseWidgetCore );

			window.CnvrseWidgetCore.state.visitorId = visitorId;

			var initPromise = adapterConfig.features.sessionInit && adapter.initSession
				? adapter.initSession()
				: Promise.resolve();

			initPromise.then(
				function () {
					// Always-on: Check if widget should render
					// Note: wp_localize_script converts booleans to strings ("1" or "")
					if (phpConfig.widgetEnabled === false || phpConfig.widgetEnabled === '' || phpConfig.widgetEnabled === '0') {
						// Widget disabled - don't render, but tracking continues
						// Heartbeat will check status and render when enabled
						console.log( 'Cnvrse: Widget disabled, tracking only' );
						return;
					}

					window.CnvrseWidgetRendered = true;
					window.CnvrseWidgetCore.init( config, adapter );

					// Identify logged-in user (local Hub mode)
					if (phpConfig.loggedInUser && adapter.identify) {
						adapter.identify(
							{
								email: phpConfig.loggedInUser.email,
								name: phpConfig.loggedInUser.name,
								user_id: phpConfig.loggedInUser.user_id
							}
						);
					}
				}
			);
		}
	}

	function initSatelliteMode() {
		var CnvrseEmbed    = window.CnvrseEmbed || [];
		window.CnvrseEmbed = CnvrseEmbed;

		if (CnvrseEmbed.initialized || CnvrseEmbed._initializing) {
			return;
		}
		CnvrseEmbed._initializing = true;

		var initCommand = null;
		for (var i = 0; i < CnvrseEmbed.length; i++) {
			if (Array.isArray( CnvrseEmbed[i] ) && CnvrseEmbed[i][0] === 'init') {
				initCommand = CnvrseEmbed[i];
				break;
			}
		}

		if ( ! initCommand) {
			console.error( 'CnvrseSatellite: No init command found in queue' );
			return;
		}

		var userConfig = initCommand[1] || {};

		if ( ! userConfig.hub) {
			console.error( 'CnvrseSatellite: Missing required config: hub' );
			return;
		}

		if ( ! userConfig.siteKey) {
			console.error( 'CnvrseSatellite: Missing required config: siteKey' );
			return;
		}

		loadDependencies(
			userConfig.hub,
			function () {
				initSatellite( userConfig );
			}
		);

		function loadDependencies(hub, callback) {
			var loaded = 0;
			var total  = 2; // CSS + cnvrse-core.js

			function checkComplete() {
				loaded++;
				if (loaded === total) {
					callback();
				}
			}

			// 1. Load CSS
			var cssId = 'cnvrse-widget-css';
			if (document.getElementById( cssId )) {
				checkComplete();
			} else {
				var link     = document.createElement( 'link' );
				link.id      = cssId;
				link.rel     = 'stylesheet';
				link.href    = hub + '/wp-content/plugins/cnvrse/assets/css/cnvrse-widget.css';
				link.onload  = checkComplete;
				link.onerror = checkComplete;
				document.head.appendChild( link );
			}

			// 2. Load cnvrse-core.js (provides CnvrseUtils)
			if (window.CnvrseUtils) {
				checkComplete();
			} else {
				var script     = document.createElement( 'script' );
				script.id      = 'cnvrse-core';
				script.src     = hub + '/wp-content/plugins/cnvrse/assets/js/cnvrse-core.js';
				script.onload  = checkComplete;
				script.onerror = checkComplete;
				document.head.appendChild( script );
			}
		}

		function initSatellite(userConfig) {
			if ( ! CnvrseUtils.validateDependencies( ['CnvrseWidgetCore', 'CnvrseAdapter'] )) {
				return;
			}

			var storageKey = 'cnvrse_visitor_id_' + userConfig.siteKey;
			var visitorId  = CnvrseUtils.getVisitorId( storageKey );

			if ( ! visitorId) {
				console.error( 'CnvrseSatellite: Failed to get visitor ID' );
				return;
			}

			// Prepare configuration
			var config = CnvrseUtils.buildWidgetConfig( userConfig, {isSatellite: true} );

			// Prepare adapter configuration (Pro features enabled)
			var adapterConfig = {
				hub: userConfig.hub,
				siteKey: userConfig.siteKey,
				siteName: userConfig.siteName || '',
				polling: userConfig.polling || {},
				retry: userConfig.retry || {},
				features: {
					retry: true,             // Exponential retry
					typing: true,            // Typing indicators
					smartPolling: true,      // Smart backoff
					sessionInit: true,       // Hub session init
					optimisticUI: false,     // Use polling for message display
				},
			};

			var adapter = new CnvrseAdapter( adapterConfig, window.CnvrseWidgetCore );

			window.CnvrseWidgetCore.state.visitorId = visitorId;

			adapter.initSession().then(
				function (sessionData) {
					// Always-on: Check if widget should render based on Hub response
					if (sessionData && sessionData.widget_enabled === false) {
						// Widget disabled on Hub - don't render, tracking continues
						console.log( 'Cnvrse: Widget disabled on Hub, tracking only' );
						CnvrseEmbed.initialized = true;
						processQueue();
						return;
					}

					window.CnvrseWidgetRendered = true;
					window.CnvrseWidgetCore.init( config, adapter );

					CnvrseEmbed.initialized = true;

					// Process any queued commands
					processQueue();

					// Override push to handle commands added after initialization
					CnvrseEmbed.push = function (command) {
						if (Array.isArray( command ) && command.length === 2) {
							executeCommand( command[0], command[1] );
						}
					};
				}
			);
		}

		function processQueue() {
			while (CnvrseEmbed.length>0) {
				var command = CnvrseEmbed.shift();
				if (Array.isArray( command ) && command.length === 2) {
					var method = command[0];
					var args   = command[1];

					if (method !== 'init') {
						executeCommand( method, args );
					}
				}
			}
		}

		function executeCommand(method, args) {
			switch (method) {
				case 'openChat':
					if (window.CnvrseWidgetCore && window.CnvrseWidgetCore.openChat) {
						window.CnvrseWidgetCore.openChat();
					}
					break;
				case 'closeChat':
					if (window.CnvrseWidgetCore && window.CnvrseWidgetCore.closeChat) {
						window.CnvrseWidgetCore.closeChat();
					}
					break;
				case 'sendMessage':
					if (window.CnvrseWidgetCore && window.CnvrseWidgetCore.adapter && window.CnvrseWidgetCore.adapter.sendMessage) {
						window.CnvrseWidgetCore.adapter.sendMessage( args.message );
					}
					break;
				case 'identify':
					if (window.CnvrseWidgetCore && window.CnvrseWidgetCore.adapter && window.CnvrseWidgetCore.adapter.identify) {
						window.CnvrseWidgetCore.adapter.identify( args );
					}
					break;
				default:
					console.warn( 'CnvrseSatellite: Unknown command:', method );
			}
		}
	}

})();
