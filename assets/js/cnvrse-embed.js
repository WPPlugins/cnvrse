/**
 * Cnvrse Embed Script
 *
 * Loaded on satellite sites via /wp-json/cnvrse-hub/v1/embed
 * Creates the chat widget and communicates with the Hub.
 *
 * @package Cnvrse
 * @since 2.1.0
 */

(function () {
	'use strict';

	/**
	 * CnvrseWidget - Main widget class for satellite sites
	 */
	var CnvrseWidget = {
		config: null,
		container: null,
		iframe: null,
		isOpen: false,
		visitorId: null,
		conversationId: null,

		/**
		 * Initialize the widget with configuration
		 */
		init: function (config) {
			if ( ! config || ! config.hub || ! config.siteKey) {
				console.error( 'Cnvrse: Missing required config (hub, siteKey)' );
				return;
			}

			this.config    = config;
			this.visitorId = this.getOrCreateVisitorId();

			// Create session on Hub
			this.createSession();

			// Build widget UI
			this.createWidget();

			// Track page views
			this.trackPageView();

			// Listen for navigation (SPA support)
			this.setupNavigationTracking();
		},

		/**
		 * Get or create a unique visitor ID
		 */
		getOrCreateVisitorId: function () {
			var storageKey = 'cnvrse_visitor_id';
			var visitorId  = localStorage.getItem( storageKey );

			if ( ! visitorId) {
				visitorId = 'vis_' + this.generateUUID();
				localStorage.setItem( storageKey, visitorId );
			}

			return visitorId;
		},

		/**
		 * Generate a UUID
		 */
		generateUUID: function () {
			return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(
				/[xy]/g,
				function (c) {
					var r = Math.random() * 16 | 0;
					var v = c === 'x' ? r : (r & 0x3 | 0x8);
					return v.toString( 16 );
				}
			);
		},

		/**
		 * Create session on Hub
		 */
		createSession: function () {
			var self = this;
			var url  = this.config.hub + '/wp-json/cnvrse-hub/v1/session';

			var data = {
				visitor_id: this.visitorId,
				page_url: window.location.href,
				referrer: document.referrer,
				user_agent: navigator.userAgent
			};

			this.apiRequest(
				'POST',
				url,
				data,
				function (response) {
					if (response && response.success && response.conversation_id) {
						self.conversationId = response.conversation_id;
					}
				}
			);
		},

		/**
		 * Track page view
		 */
		trackPageView: function () {
			var url = this.config.hub + '/wp-json/cnvrse-hub/v1/page-view';

			var data = {
				visitor_id: this.visitorId,
				current_page: window.location.href,
				page_title: document.title
			};

			// Include user identity if available
			if (this.userData) {
				if (this.userData.email) {
					data.email = this.userData.email;
				}
				if (this.userData.name) {
					data.name = this.userData.name;
				}
				if (this.userData.phone) {
					data.phone = this.userData.phone;
				}
				if (this.userData.user_id) {
					data.user_id = this.userData.user_id;
				}
			}

			this.apiRequest( 'POST', url, data );
		},

		/**
		 * Setup navigation tracking for SPAs
		 */
		setupNavigationTracking: function () {
			var self    = this;
			var lastUrl = window.location.href;

			// Check for URL changes periodically
			setInterval(
				function () {
					if (window.location.href !== lastUrl) {
						lastUrl = window.location.href;
						self.trackPageView();
					}
				},
				1000
			);

			// Also listen for popstate (back/forward)
			window.addEventListener(
				'popstate',
				function () {
					self.trackPageView();
				}
			);
		},

		/**
		 * Create the widget UI
		 */
		createWidget: function () {
			// Create container
			this.container           = document.createElement( 'div' );
			this.container.id        = 'cnvrse-widget-container';
			this.container.className = 'cnvrse-satellite-widget';

			// Apply position
			var position = (this.config.widget && this.config.widget.position) || 'right';
			var color    = (this.config.widget && this.config.widget.color) || '#0073aa';

			this.container.innerHTML = this.getWidgetHTML( position, color );
			document.body.appendChild( this.container );

			// Add styles
			this.injectStyles( position, color );

			// Bind events
			this.bindEvents();
		},

		/**
		 * Get widget HTML
		 */
		getWidgetHTML: function (position, color) {
			var agentPicture = this.config.agentPicture || '';
			var siteName     = this.config.siteName || 'Chat Support';

			return '' +
				'<div class="cnvrse-widget-button" style="background-color: ' + color + ';">' +
					'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
						'<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>' +
					'</svg>' +
				'</div>' +
				'<div class="cnvrse-widget-window">' +
					'<div class="cnvrse-widget-header" style="background-color: ' + color + ';">' +
						(agentPicture ? '<img src="' + agentPicture + '" alt="Agent" class="cnvrse-agent-avatar">' : '') +
						'<span class="cnvrse-header-title">' + this.escapeHtml( siteName ) + '</span>' +
						'<button class="cnvrse-close-btn">&times;</button>' +
					'</div>' +
					'<div class="cnvrse-widget-body">' +
						'<div class="cnvrse-messages" id="cnvrse-messages"></div>' +
						'<div class="cnvrse-input-area">' +
							'<textarea id="cnvrse-message-input" placeholder="Type a message..." rows="1"></textarea>' +
							'<button class="cnvrse-send-btn" style="background-color: ' + color + ';">Send</button>' +
						'</div>' +
					'</div>' +
				'</div>';
		},

		/**
		 * Inject widget styles
		 */
		injectStyles: function (position, color) {
			var positionStyles = position === 'left'
				? 'left: 20px; right: auto;'
				: 'right: 20px; left: auto;';

			var css = '' +
				'#cnvrse-widget-container {' +
					'position: fixed;' +
					'bottom: 20px;' +
					positionStyles +
					'z-index: 999999;' +
					'font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;' +
					'font-size: 14px;' +
					'line-height: 1.4;' +
				'}' +
				'.cnvrse-widget-button {' +
					'width: 60px;' +
					'height: 60px;' +
					'border-radius: 50%;' +
					'cursor: pointer;' +
					'display: flex;' +
					'align-items: center;' +
					'justify-content: center;' +
					'color: white;' +
					'box-shadow: 0 4px 12px rgba(0,0,0,0.15);' +
					'transition: transform 0.2s, box-shadow 0.2s;' +
				'}' +
				'.cnvrse-widget-button:hover {' +
					'transform: scale(1.1);' +
					'box-shadow: 0 6px 16px rgba(0,0,0,0.2);' +
				'}' +
				'.cnvrse-widget-window {' +
					'display: none;' +
					'position: absolute;' +
					'bottom: 80px;' +
					(position === 'left' ? 'left: 0;' : 'right: 0;') +
					'width: 360px;' +
					'max-width: calc(100vw - 40px);' +
					'height: 500px;' +
					'max-height: calc(100vh - 120px);' +
					'background: white;' +
					'border-radius: 12px;' +
					'box-shadow: 0 8px 32px rgba(0,0,0,0.15);' +
					'overflow: hidden;' +
					'flex-direction: column;' +
				'}' +
				'.cnvrse-widget-window.open {' +
					'display: flex;' +
				'}' +
				'.cnvrse-widget-header {' +
					'padding: 16px;' +
					'color: white;' +
					'display: flex;' +
					'align-items: center;' +
					'gap: 12px;' +
				'}' +
				'.cnvrse-agent-avatar {' +
					'width: 40px;' +
					'height: 40px;' +
					'border-radius: 50%;' +
					'object-fit: cover;' +
				'}' +
				'.cnvrse-header-title {' +
					'flex: 1;' +
					'font-weight: 600;' +
				'}' +
				'.cnvrse-close-btn {' +
					'background: none;' +
					'border: none;' +
					'color: white;' +
					'font-size: 24px;' +
					'cursor: pointer;' +
					'padding: 0;' +
					'line-height: 1;' +
				'}' +
				'.cnvrse-widget-body {' +
					'flex: 1;' +
					'display: flex;' +
					'flex-direction: column;' +
					'overflow: hidden;' +
				'}' +
				'.cnvrse-messages {' +
					'flex: 1;' +
					'overflow-y: auto;' +
					'padding: 16px;' +
				'}' +
				'.cnvrse-message {' +
					'margin-bottom: 12px;' +
					'max-width: 80%;' +
				'}' +
				'.cnvrse-message.visitor {' +
					'margin-left: auto;' +
					'background: ' + color + ';' +
					'color: white;' +
					'border-radius: 12px 12px 4px 12px;' +
					'padding: 10px 14px;' +
				'}' +
				'.cnvrse-message.admin {' +
					'margin-right: auto;' +
					'background: #f0f0f0;' +
					'color: #333;' +
					'border-radius: 12px 12px 12px 4px;' +
					'padding: 10px 14px;' +
				'}' +
				'.cnvrse-input-area {' +
					'padding: 12px;' +
					'border-top: 1px solid #eee;' +
					'display: flex;' +
					'gap: 8px;' +
				'}' +
				'#cnvrse-message-input {' +
					'flex: 1;' +
					'padding: 10px 14px;' +
					'border: 1px solid #ddd;' +
					'border-radius: 20px;' +
					'resize: none;' +
					'font-family: inherit;' +
					'font-size: 14px;' +
					'outline: none;' +
				'}' +
				'#cnvrse-message-input:focus {' +
					'border-color: ' + color + ';' +
				'}' +
				'.cnvrse-send-btn {' +
					'padding: 10px 20px;' +
					'border: none;' +
					'border-radius: 20px;' +
					'color: white;' +
					'cursor: pointer;' +
					'font-weight: 500;' +
				'}' +
				'.cnvrse-send-btn:hover {' +
					'opacity: 0.9;' +
				'}';

			var style         = document.createElement( 'style' );
			style.textContent = css;
			document.head.appendChild( style );
		},

		/**
		 * Bind widget events
		 */
		bindEvents: function () {
			var self     = this;
			var button   = this.container.querySelector( '.cnvrse-widget-button' );
			var window   = this.container.querySelector( '.cnvrse-widget-window' );
			var closeBtn = this.container.querySelector( '.cnvrse-close-btn' );
			var sendBtn  = this.container.querySelector( '.cnvrse-send-btn' );
			var input    = this.container.querySelector( '#cnvrse-message-input' );

			// Toggle widget
			button.addEventListener(
				'click',
				function () {
					self.isOpen = ! self.isOpen;
					window.classList.toggle( 'open', self.isOpen );
					button.style.display = self.isOpen ? 'none' : 'flex';

					if (self.isOpen && ! self.pollingStarted) {
						self.startPolling();
					}
				}
			);

			// Close widget
			closeBtn.addEventListener(
				'click',
				function () {
					self.isOpen = false;
					window.classList.remove( 'open' );
					button.style.display = 'flex';
				}
			);

			// Send message
			sendBtn.addEventListener(
				'click',
				function () {
					self.sendMessage();
				}
			);

			// Enter to send
			input.addEventListener(
				'keydown',
				function (e) {
					if (e.key === 'Enter' && ! e.shiftKey) {
						e.preventDefault();
						self.sendMessage();
					}
				}
			);
		},

		/**
		 * Send a message
		 */
		sendMessage: function () {
			var self    = this;
			var input   = this.container.querySelector( '#cnvrse-message-input' );
			var message = input.value.trim();

			if ( ! message) {
				return;
			}

			// Add message to UI immediately
			this.addMessageToUI( message, 'visitor' );

			// Clear input
			input.value = '';

			// Send to Hub
			var url  = this.config.hub + '/wp-json/cnvrse-hub/v1/message';
			var data = {
				visitor_id: this.visitorId,
				message: message,
				page_url: window.location.href
			};

			this.apiRequest(
				'POST',
				url,
				data,
				function (response) {
					if (response && response.success && response.conversation_id) {
						self.conversationId = response.conversation_id;
					}
				}
			);
		},

		/**
		 * Add message to UI
		 */
		addMessageToUI: function (text, sender) {
			var messagesContainer = this.container.querySelector( '#cnvrse-messages' );
			var messageEl         = document.createElement( 'div' );
			messageEl.className   = 'cnvrse-message ' + sender;
			messageEl.textContent = text;
			messagesContainer.appendChild( messageEl );
			messagesContainer.scrollTop = messagesContainer.scrollHeight;
		},

		/**
		 * Start polling for new messages
		 */
		startPolling: function () {
			var self            = this;
			this.pollingStarted = true;

			setInterval(
				function () {
					if (self.isOpen && self.conversationId) {
						self.fetchMessages();
					}
				},
				3000
			);
		},

		/**
		 * Fetch messages from Hub
		 */
		fetchMessages: function () {
			var self = this;
			var url  = this.config.hub + '/wp-json/cnvrse-hub/v1/messages?visitor_id=' +
				encodeURIComponent( this.visitorId ) + '&since=' + (this.lastMessageId || 0);

			this.apiRequest(
				'GET',
				url,
				null,
				function (response) {
					if (response && response.success && response.messages) {
						response.messages.forEach(
							function (msg) {
								if (msg.sender === 'admin') {
									self.addMessageToUI( msg.content, 'admin' );
								}
								if (msg.id) {
									self.lastMessageId = msg.id;
								}
							}
						);
					}
				}
			);
		},

		/**
		 * Make API request
		 */
		apiRequest: function (method, url, data, callback) {
			var xhr = new XMLHttpRequest();
			xhr.open( method, url, true );
			xhr.setRequestHeader( 'Content-Type', 'application/json' );
			xhr.setRequestHeader( 'X-Cnvrse-Site-Key', this.config.siteKey );

			xhr.onreadystatechange = function () {
				if (xhr.readyState === 4) {
					if (xhr.status >= 200 && xhr.status < 300) {
						try {
							var response = JSON.parse( xhr.responseText );
							if (callback) {
								callback( response );
							}
						} catch (e) {
							console.error( 'Cnvrse: Failed to parse response', e );
						}
					} else {
						console.error( 'Cnvrse: API request failed', xhr.status );
					}
				}
			};

			if (data) {
				xhr.send( JSON.stringify( data ) );
			} else {
				xhr.send();
			}
		},

		/**
		 * Escape HTML
		 */
		escapeHtml: function (text) {
			var div         = document.createElement( 'div' );
			div.textContent = text;
			return div.innerHTML;
		},

		/**
		 * Identify visitor with user data (email, name, phone)
		 * Called when user logs in on satellite site
		 * Data will be sent with next page-view request
		 */
		identify: function (userData) {
			if ( ! userData || ( ! userData.email && ! userData.name)) {
				console.warn( 'Cnvrse: identify() requires email or name' );
				return;
			}

			// Store for inclusion in page-view requests
			this.userData = userData;

			// If widget already initialized, send a page-view to update immediately
			if (this.config && this.visitorId) {
				this.trackPageView();
			}
		}
	};

	/**
	 * Process a single command
	 */
	function processCommand(command, data) {
		switch (command) {
			case 'init':
				CnvrseWidget.init( data );
				break;
			case 'identify':
				CnvrseWidget.identify( data );
				break;
			default:
				console.warn( 'Cnvrse: Unknown command:', command );
		}
	}

	/**
	 * Process the embed queue
	 */
	function processQueue() {
		var queue = window.CnvrseEmbed || [];

		for (var i = 0; i < queue.length; i++) {
			var item = queue[i];
			if (Array.isArray( item )) {
				processCommand( item[0], item[1] );
			}
		}

		// Replace queue with proxy that processes immediately
		window.CnvrseEmbed = {
			push: function (item) {
				if (Array.isArray( item )) {
					processCommand( item[0], item[1] );
				}
			}
		};
	}

	// Process queue when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener( 'DOMContentLoaded', processQueue );
	} else {
		processQueue();
	}

})();
