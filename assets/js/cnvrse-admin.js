/**
 * Dashboard V2 JavaScript
 *
 * Dashboard with conversation management
 *
 * GUARDIAN FIX (High #1): NO jQuery dependency - 100% vanilla JavaScript
 *
 * @package Cnvrse_Lite
 * @since 1.2.0
 */

// GUARDIAN FIX (High #1): Removed jQuery wrapper completely - pure vanilla JS
(function() {
	'use strict';

	// Helper: Bind click + keyboard (Enter/Space) to element
	function bindAction(el, handler) {
		if (!el) return;
		el.addEventListener('click', handler);
		el.addEventListener('keydown', function(e) {
			if (e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				handler.call(this, e);
			}
		});
	}

	const DashboardV2 = {
		currentConversationId: null,
		isPolling: false, // GUARDIAN FIX (Critical #8): Prevent stacked requests
		isInboxPolling: false, // Prevent stacked inbox requests
		inboxRetryCount: 0, // Track retry attempts (Guardian Pillar 3)
		lastInboxCheck: Date.now(), // Track last poll time
		inboxPollInterval: null,
		lastMessageCount: 0, // Track message count for incremental rendering optimization
		lastMessageId: 0, // Track last message ID for deduplication
		currentMessages: [], // In-memory message store


		playNotificationSound() {
			try {
				const AudioContext = window.AudioContext || window.webkitAudioContext;
				if (!AudioContext) return;

				const ctx = new AudioContext();
				const osc = ctx.createOscillator();
				const gain = ctx.createGain();

				osc.connect(gain);
				gain.connect(ctx.destination);

				// Tink-like sound: higher frequency, shorter duration
				osc.frequency.value = 1200;
				osc.type = 'sine';

				gain.gain.setValueAtTime(0.2, ctx.currentTime);
				gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.15);

				osc.start(ctx.currentTime);
				osc.stop(ctx.currentTime + 0.15);
			} catch (e) {
				// Audio not supported
			}
		},


		init() {
			// Only run Dashboard functionality on the Dashboard page
			const isDashboard = document.querySelector('.cnvrse-inbox') !== null;
			if (!isDashboard) {
				return; // Not on Dashboard - skip polling and sounds
			}

			this.bindEvents();
			this.startPolling(); // Polls current conversation messages
			this.startInboxPolling(); // Polls inbox for new conversations
			this.createLightbox();
		},


		createLightbox() {

			if (document.getElementById('cnvrse-lightbox')) {
				return;
			}

			const lightbox = document.createElement('div');
			lightbox.id = 'cnvrse-lightbox';
			lightbox.className = 'cnvrse-lightbox';
			lightbox.innerHTML = `
				<button class="cnvrse-lightbox-close" aria-label="Close">&times;</button>
				<img class="cnvrse-lightbox-img" src="" alt="Full size image">
			`;

			document.body.appendChild(lightbox);


			lightbox.addEventListener('click', () => {
				this.closeLightbox();
			});


			document.addEventListener('keydown', (e) => {
				if (e.key === 'Escape') {
					this.closeLightbox();
				}
			});
		},


		openLightbox(imageUrl) {
			const lightbox = document.getElementById('cnvrse-lightbox');
			if (!lightbox) return;

			const img = lightbox.querySelector('.cnvrse-lightbox-img');
			img.src = imageUrl;

			lightbox.classList.add('is-active');
			document.body.style.overflow = 'hidden'; // Prevent background scrolling
		},


		closeLightbox() {
			const lightbox = document.getElementById('cnvrse-lightbox');
			if (!lightbox) return;

			lightbox.classList.remove('is-active');
			document.body.style.overflow = ''; // Restore scrolling
		},


		bindEvents() {

			this.initAccordions();


			const sendBtn = document.getElementById('admin-send-reply');
			if (sendBtn) {
				sendBtn.addEventListener('click', () => {
					this.sendReply();
				});
			}

			// GUARDIAN FIX (Medium #6): Enter to send (Shift+Enter for newline)
			const textarea = document.getElementById('admin-reply-input');
			if (textarea) {
				textarea.addEventListener('keydown', (e) => {
					if (e.key === 'Enter' && !e.shiftKey) {
						e.preventDefault();
						this.sendReply();
					}
				});

				// Broadcast typing status when admin types
				textarea.addEventListener('input', () => {
					this.broadcastTyping(textarea.value.length > 0);
				});


				textarea.addEventListener('blur', () => {
					this.broadcastTyping(false);
				});
			}

			// Image attach button
			const attachBtn = document.getElementById('admin-attach-image');
			const imageInput = document.getElementById('admin-image-input');
			if (attachBtn && imageInput) {
				attachBtn.addEventListener('click', () => {
					imageInput.click();
				});
				imageInput.addEventListener('change', (e) => {
					if (e.target.files && e.target.files[0]) {
						this.uploadAdminImage(e.target.files[0]);
						e.target.value = '';
					}
				});
			}
		},


		async uploadAdminImage(file) {
			if (!this.currentConversationId) {
				alert('Please select a conversation first.');
				return;
			}


			const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
			if (!allowedTypes.includes(file.type)) {
				alert('Only JPG, PNG, GIF, and WEBP images are allowed.');
				return;
			}


			if (file.size > 10 * 1024 * 1024) {
				alert('Image must be under 10MB.');
				return;
			}

			const attachBtn = document.getElementById('admin-attach-image');
			const originalHTML = attachBtn.innerHTML;
			attachBtn.disabled = true;
			attachBtn.innerHTML = '...';

			try {
				// Upload image
				const formData = new FormData();
				formData.append('image', file);

				const uploadResponse = await fetch(cnvrseDashboardV2.restUrl + 'cnvrse/v1/upload-image', {
					method: 'POST',
					headers: {
						'X-WP-Nonce': cnvrseDashboardV2.nonce
					},
					body: formData
				});

				const uploadData = await uploadResponse.json();

				if (!uploadData.success || !uploadData.url) {
					throw new Error(uploadData.message || 'Upload failed');
				}


				const imageMessage = '[image]' + uploadData.url + '[/image]';
				const replyResponse = await fetch(cnvrseDashboardV2.restUrl + 'cnvrse/v1/admin-reply', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cnvrseDashboardV2.nonce
					},
					body: JSON.stringify({
						conversation_id: this.currentConversationId,
						message: imageMessage
					})
				});

				const replyData = await replyResponse.json();

				if (replyData.success) {
					// Refresh messages to show the new image
					this.loadConversation(this.currentConversationId);
				} else {
					throw new Error(replyData.message || 'Failed to send image');
				}

			} catch (error) {
				console.error('Admin image upload error:', error);
				alert('Failed to upload image: ' + error.message);
			} finally {
				attachBtn.disabled = false;
				attachBtn.innerHTML = originalHTML;
			}
		},


		broadcastTyping(isTyping) {
			if (!this.currentConversationId) return;

			// Clear any pending stop-typing timeout
			if (this._typingTimeout) {
				clearTimeout(this._typingTimeout);
				this._typingTimeout = null;
			}

			if (isTyping) {
				// Only start interval if not already running
				if (!this._typingInterval) {
					this._sendTypingStatus(true);
					// Keep sending every 3 seconds while typing
					this._typingInterval = setInterval(() => {
						this._sendTypingStatus(true);
					}, 3000);
				}
			} else {

				if (this._typingInterval) {
					clearInterval(this._typingInterval);
					this._typingInterval = null;
				}
				// Debounce the stop signal
				this._typingTimeout = setTimeout(() => {
					this._sendTypingStatus(false);
				}, 500);
			}
		},


		_sendTypingStatus(isTyping) {
			if (!this.currentConversationId) return;

			fetch(cnvrseDashboardV2.restUrl + 'cnvrse/v1/typing', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cnvrseDashboardV2.nonce
				},
				body: JSON.stringify({
					conversation_id: this.currentConversationId,
					sender: 'admin',
					is_typing: isTyping
				})
			}).catch(() => {});
		},


		initAccordions() {
			const sections = document.querySelectorAll('.cnvrse-section-inbox');

			sections.forEach(section => {
				const header = section.querySelector('.accordion-header');

				// Just update counts (in case PHP count differs from actual DOM)
				this.updateAccordionCount(section);

				// Accordion header toggle
				bindAction(header, () => this.toggleAccordion(section));
			});

			this.bindInboxItemEvents();
		},


		populateAccordionContent(section, filter) {
			const content = section.querySelector('.accordion-content');


			const inboxList = document.querySelector('.inbox-list');
			if (!inboxList) {
				return;
			}

			const allItems = Array.from(inboxList.querySelectorAll('.inbox-item'));


			// Higher IDs = more recent conversations
			allItems.sort((a, b) => {
				const idA = parseInt(a.dataset.conversationId) || 0;
				const idB = parseInt(b.dataset.conversationId) || 0;
				return idB - idA; // Descending order
			});

			allItems.forEach(item => {
				let itemTier = item.dataset.tier;

				// Fallback to visitor if tier is missing/invalid
				if (!itemTier || itemTier === 'false') {
					itemTier = 'visitor';
				}

				// Match filter to tier
				if (itemTier === filter) {

					content.appendChild(item);


					this.bindSingleItemEvent(item);
				}
			});
		},


		bindInboxItemEvents() {
			document.querySelectorAll('.accordion-content .inbox-item').forEach(item => {
				this.bindSingleItemEvent(item);
			});
		},


		bindSingleItemEvent(item) {
			bindAction(item, (e) => {
				const conversationId = e.currentTarget.dataset.conversationId;
				this.loadConversation(conversationId);
			});
		},


		updateAccordionCount(section) {
			const content = section.querySelector('.accordion-content');
			const count = content.querySelectorAll('.inbox-item').length;
			const badge = section.querySelector('.accordion-count');

			if (badge) {
				badge.textContent = count;
			}
		},


		toggleAccordion(section) {
			const header = section.querySelector('.accordion-header');
			const content = section.querySelector('.accordion-content');

			if (content.classList.contains('expanded')) {
				content.classList.remove('expanded');
				header.classList.add('collapsed');
			} else {
				content.classList.add('expanded');
				header.classList.remove('collapsed');
			}
		},


		moveItemToSection(item, newTier) {

			if (!newTier || newTier === 'false') {
				newTier = 'visitor';
			}


			const sections = document.querySelectorAll('.cnvrse-section-inbox');
			let targetSection = null;

			sections.forEach(section => {
				if (section.dataset.filter === newTier) {
					targetSection = section;
				}
			});

			if (!targetSection) {
				return;
			}


			item.remove();


			const inboxList = document.querySelector('.inbox-list');
			if (inboxList) {
				inboxList.appendChild(item);
			}


			const targetContent = targetSection.querySelector('.accordion-content');
			if (targetContent) {
				const currentItemId = parseInt(item.dataset.conversationId) || 0;
				const existingItems = Array.from(targetContent.querySelectorAll('.inbox-item'));


				let inserted = false;
				for (let existingItem of existingItems) {
					const existingId = parseInt(existingItem.dataset.conversationId) || 0;
					if (currentItemId > existingId) {
						targetContent.insertBefore(item, existingItem);
						inserted = true;
						break;
					}
				}

				// If not inserted, append to end (it's the oldest)
				if (!inserted) {
					targetContent.appendChild(item);
				}
			}


			this.updateAccordionCount(targetSection);


			sections.forEach(section => {
				this.updateAccordionCount(section);
			});
		},


		refreshAccordions() {
			const sections = document.querySelectorAll('.cnvrse-section-inbox');

			// First, move all items back to inbox-list temporarily
			const inboxList = document.querySelector('.inbox-list');
			if (!inboxList) {
				return;
			}

			sections.forEach(section => {
				const content = section.querySelector('.accordion-content');
				const items = content.querySelectorAll('.inbox-item');

				items.forEach(item => {
					inboxList.appendChild(item);
				});
			});

			// Now repopulate all accordions
			sections.forEach(section => {
				const filter = section.dataset.filter;

				// Repopulate with updated items
				this.populateAccordionContent(section, filter);


				this.updateAccordionCount(section);
			});
		},


		loadConversation(conversationId) {
		// Skeleton/Hydration: Show loading state with CSS classes ONLY
		const messagesContainer = document.querySelector('.chat-messages');


		messagesContainer.querySelectorAll('.message').forEach(msg => msg.remove());


		messagesContainer.classList.add('is-loading');
		messagesContainer.classList.remove('is-loaded', 'is-empty');

			this.currentConversationId = conversationId;
			this.currentMessages = []; // CLEAR in-memory cache when switching conversations
			this.lastMessageCount = 0; // INCREMENTAL RENDERING: Reset for new conversation


			document.querySelectorAll('.inbox-item').forEach(item => {
				item.classList.remove('active');
			});
			const activeItem = document.querySelector(`[data-conversation-id="${conversationId}"]`);
			if (activeItem) {
				activeItem.classList.add('active');

				// Show profile panel
				const container = document.querySelector('.cnvrse-dashboard__container');
				if (container) {
					container.classList.add('has-active-conversation');
				}

				// GUARDIAN FIX (Critical #1): Use new REST endpoint /conversation/{id}
				const url = `${cnvrseDashboardV2.restUrl}cnvrse/v1/conversation/${conversationId}`;

				fetch(url, {
					method: 'GET',
					headers: {
						'X-WP-Nonce': cnvrseDashboardV2.nonce
					}
				})
				.then(response => {
					return response.json().then(data => ({status: response.status, data: data}));
				})
				.then(({status, data}) => {
					// GUARDIAN FIX (Critical #7): Check response status
					if (status !== 200) {
						throw new Error(`HTTP error! status: ${status}, message: ${data.message || 'Unknown error'}`);
					}
					// GUARDIAN FIX (Critical #7): Check for API error
					if (data.success === false) {
						throw new Error(data.message || cnvrseDashboardV2.i18n.loadError);
					}


					this.currentMessages = data.messages || [];
					if (this.currentMessages.length > 0) {
						this.lastMessageId = this.currentMessages[this.currentMessages.length - 1].id || 0;
					}

					this.renderMessages(data.messages);
					this.renderProfile(data.conversation);

					// Clear unread badge when viewing conversation
					this.updateInboxItem({
						id: conversationId,
						unread_count: 0
					});
				})
				.catch(error => {
					console.error('Error loading conversation:', error);
					// GUARDIAN FIX (Critical #7): User-friendly error message
					messagesContainer.innerHTML = `<p class="error-message">${cnvrseDashboardV2.i18n.loadError}</p>`;
				});
			}
		},


		renderMessages(messages) {
		const container = document.querySelector('.chat-messages');

		// Skeleton/Hydration: Hide loading, update state (CSS controls visibility)
		container.classList.remove('is-loading');


		if (!messages || messages.length === 0) {
			container.classList.add('is-empty');
			container.classList.remove('is-loaded');
			return;
			}

			// INCREMENTAL RENDERING: Build set of existing message IDs (including visitor-returned dividers)
			const existingIds = new Set();
			container.querySelectorAll('.message[data-message-id], .visitor-returned[data-message-id]').forEach(msgEl => {
				const id = parseInt(msgEl.dataset.messageId);
				if (id) {
					existingIds.add(id);
				}
			});

			// INCREMENTAL RENDERING: Only append NEW messages (skip existing)
			let newMessagesAdded = false;
			messages.forEach(msg => {

				if (existingIds.has(msg.id)) {
					return;
				}

				newMessagesAdded = true;

				// Check for system message "Visitor returned" - render as centered divider
				if (msg.message && msg.message.includes('Visitor returned')) {
					const divider = document.createElement('div');
					divider.className = 'visitor-returned';
					divider.dataset.messageId = msg.id;

					const text = document.createElement('span');
					text.className = 'visitor-returned__text';
					text.innerHTML = 'Visitor returned<span class="visitor-returned__date">' + this.formatTimestamp(msg.created) + '</span>';
					divider.appendChild(text);

					container.appendChild(divider);
					return;
				}

				const div = document.createElement('div');
				div.className = `message message-${msg.sender}`;
				div.dataset.messageId = msg.id; // Track message ID for incremental rendering

				// Check for image message format: [image]URL[/image]
				const imageMatch = msg.message.match(/^\[image\](.*?)\[\/image\]$/);
				if (imageMatch) {
					const imgUrl = imageMatch[1];
					const imgEl = document.createElement('img');
					imgEl.src = imgUrl;
					imgEl.className = 'message-image';
					imgEl.alt = 'Shared image';
					imgEl.loading = 'lazy';
					imgEl.addEventListener('click', () => this.openLightbox(imgUrl));
					div.appendChild(imgEl);
					div.classList.add('message-has-image');
				} else {
					// GUARDIAN FIX: Use textNode to prevent XSS
					const messageText = document.createElement('div');
					messageText.className = 'message__bubble';
					const textNode = document.createTextNode(msg.message);
					messageText.appendChild(textNode);
					div.appendChild(messageText);
				}

				// GUARDIAN FIX: Add timestamp
				if (msg.created) {
					const time = document.createElement('span');
					time.className = 'message-time';
					time.textContent = this.formatTimestamp(msg.created);
					div.appendChild(time);
				}

				container.appendChild(div);
			});

			// INCREMENTAL RENDERING: Only scroll if new messages were added
			if (newMessagesAdded) {
				container.scrollTop = container.scrollHeight;
			}

		// Skeleton/Hydration: Mark as loaded (CSS controls visibility)
		container.classList.add('is-loaded');
		container.classList.remove('is-empty');
		},


		formatTimestamp(dateString) {
			const date = new Date(dateString);
			const now = new Date();
			const diffMs = now - date;
			const diffMins = Math.floor(diffMs / 60000);

		// Only show relative time for very recent messages (< 2 minutes)
		if (diffMins < 2) {
			if (diffMins < 1) {
				return cnvrseDashboardV2.i18n?.justNow || 'Just now';
			}
			return diffMins === 1 ? '1 minute ago' : `${diffMins} minutes ago`;
		}

		// For everything else, show actual time

		// Critical for satellite users to sync times with operators
		return date.toLocaleDateString('en-US', {
			month: 'short',
			day: 'numeric',
			year: 'numeric'
		}) + ' at ' + date.toLocaleTimeString('en-US', {
			hour: 'numeric',
			minute: '2-digit',
			hour12: true
		});
		},


		formatUrl(url) {
			try {
				const urlObj = new URL(url);
				let path = urlObj.pathname;


				if (path.endsWith('/') && path.length > 1) {
					path = path.slice(0, -1);
				}


				if (path === '/' || path === '') {
					return 'Home';
				}

				// Truncate if too long (max 40 chars)
				if (path.length > 40) {
					return path.substring(0, 37) + '...';
				}

				return path;
			} catch (e) {
				// Invalid URL, return as-is but truncated
				return url.length > 40 ? url.substring(0, 37) + '...' : url;
			}
		},

		// v2 Chat Header: Avatar + Location · #ChatID | Domain · Path
		updateChatHeader(conversation) {
			const avatarEl = document.getElementById('chat-header-avatar');
			const locationEl = document.getElementById('chat-header-location');
			const idEl = document.getElementById('chat-header-id');
			const metaEl = document.getElementById('chat-header-meta');

			if (!avatarEl || !locationEl || !idEl || !metaEl) return;

			// Extract city from location (format: "Country (City, State)" or "City, State")
			let city = conversation.location || 'Unknown';
			const cityMatch = city.match(/\(([^,]+)/);
			if (cityMatch) {
				city = cityMatch[1].trim();
			} else if (city.includes(',')) {
				city = city.split(',')[0].trim();
			}

			// Get country code for avatar initials
			let initials = '?';
			if (conversation.country_code) {
				initials = conversation.country_code.toUpperCase();
			} else if (conversation.location && conversation.location !== 'Unknown') {
				// Try to get first 2 chars of country name
				const parts = conversation.location.split(' ');
				initials = parts[0].substring(0, 2).toUpperCase();
			}

			// Compute placeholder class from visitor_id (same as inbox/profile)
			let placeholderIndex = 1;
			if (conversation.visitor_id) {
				const numeric = conversation.visitor_id.replace(/[^0-9]/g, '');
				if (numeric) {
					placeholderIndex = (parseInt(numeric.substring(0, 10)) % 10) + 1;
				}
			}

			// Update avatar
			avatarEl.textContent = initials;
			avatarEl.className = 'chat-header__avatar chat-header__avatar--placeholder-' + placeholderIndex;

			// Update location
			locationEl.textContent = city;

			// Update chat ID
			idEl.textContent = conversation.chat_number || '#' + conversation.id;

			// Update meta (domain · path)
			let domain = '';
			let path = '/';
			if (conversation.current_page) {
				try {
					const url = new URL(conversation.current_page);
					domain = url.hostname;
					path = url.pathname || '/';
				} catch (e) {
					domain = '';
				}
			}
			metaEl.textContent = domain ? `${domain} · ${path}` : '';
		},

		renderProfile(conversation) {
			const container = document.getElementById('profile-content');


			if (!conversation) {

				document.querySelectorAll('.profile-field').forEach(field => {
					field.classList.remove('has-value');
				});
				const noProfile = container.querySelector('.no-profile');
				if (noProfile) {
					noProfile.classList.add('is-visible');
					noProfile.textContent = cnvrseDashboardV2.i18n.profileError || 'Error loading profile';
				}
				return;
			}

			// Update chat header (v2 single-line layout)
			this.updateChatHeader(conversation);

			const noProfile = container.querySelector('.no-profile');
			if (noProfile) noProfile.classList.remove('is-visible');


			const data = {
				name: conversation.visitor_name || '',
				email: conversation.visitor_email || '',
				location: conversation.location || '',
				browser: conversation.browser || '',
				os: conversation.os || '',
				first_seen: conversation.first_seen || '',
				last_activity: conversation.last_activity || '',
				referrer: conversation.referrer || '',
				ip: conversation.ip_address || '',
				phone: conversation.phone || '',
				region: conversation.region || '',
				// NEW: Technical info fields
				device_type: conversation.device_type || '',
				screen_resolution: conversation.screen_resolution || '',
				connection_type: conversation.connection_type || '',
				accept_language: conversation.accept_language || '',
				js_enabled: conversation.js_enabled || '',
				scroll_depth: conversation.scroll_depth || 0,
				is_bot: conversation.is_bot || '',
				user_agent: conversation.user_agent || '',
				landing_page: conversation.landing_page || '',
				utm_source: conversation.utm_source || '',
				utm_medium: conversation.utm_medium || '',
				utm_campaign: conversation.utm_campaign || '',
				// NEW: Hardware info fields
				cpu_cores: conversation.cpu_cores || 0,
				device_memory: conversation.device_memory || 0,
				touch_points: conversation.touch_points,
				has_battery: conversation.has_battery || '',
				battery_level: conversation.battery_level || 0,
				battery_charging: conversation.battery_charging || '',
				// UA Client Hints (accurate OS version)
				ua_platform: conversation.ua_platform || '',
				ua_platform_version: conversation.ua_platform_version || '',
				ua_architecture: conversation.ua_architecture || ''
			};

			// Hydrate each field by data-field attribute
			Object.keys(data).forEach(fieldName => {
				const fieldEl = container.querySelector(`[data-field="${fieldName}"]`);
				if (!fieldEl) return;

				const value = data[fieldName];


				if (fieldName === 'referrer') {
					const link = fieldEl.querySelector('.profile-link');
					if (link) {
						if (value) {
							link.href = value;
							link.title = value;
							link.textContent = this.formatUrl(value);
							fieldEl.classList.add('has-value');
						} else {
							link.href = '#';
							link.title = '';
							link.textContent = '(not set)';
							fieldEl.classList.remove('has-value');
						}
					}
				}

			// Location field - link to DB-IP for IP investigation
			else if (fieldName === 'location') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) {
						valueEl.textContent = 'Naboo, Outer Rim';
						valueEl.removeAttribute('title');
						valueEl.removeAttribute('href');
						if (valueEl.tagName === 'A') {
							// Replace link with span
							const span = document.createElement('span');
							span.className = valueEl.className;
							span.textContent = valueEl.textContent;
							valueEl.parentNode.replaceChild(span, valueEl);
						}
					}
					fieldEl.classList.remove('has-value');
				} else {
					// Create or update link to DB-IP
					if (data.ip) {
						let linkEl = valueEl;
						if (valueEl.tagName !== 'A') {
							// Replace span with link
							linkEl = document.createElement('a');
							linkEl.className = valueEl.className;
							valueEl.parentNode.replaceChild(linkEl, valueEl);
						}
						linkEl.href = 'https://db-ip.com/' + data.ip;
						linkEl.target = '_blank';
						linkEl.rel = 'noopener noreferrer';
						linkEl.title = 'IP: ' + data.ip + ' - Click to investigate';
						linkEl.textContent = value;
					} else {
						if (valueEl) {
							valueEl.textContent = value;
							valueEl.removeAttribute('title');
						}
					}
					fieldEl.classList.add('has-value');
				}
			}

			// Browser field requires Pro - Lite shows "Pro" upsell text in PHP template
			else if (fieldName === 'browser') {
				if (!window.CnvrseProActive) return; // Skip in Lite - keep upsell text
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value;
					fieldEl.classList.add('has-value');
				}
			}

			// OS field - use UA Client Hints for accurate version when available
			else if (fieldName === 'os') {
				if (!window.CnvrseProActive) return; // Skip in Lite - keep upsell text
				const valueEl = fieldEl.querySelector('.profile-value');

				// Build accurate OS string from Client Hints if available
				let osDisplay = value; // Fallback to User-Agent parsed value
				const platform = data.ua_platform;
				const platformVersion = data.ua_platform_version;

				if (platform && platformVersion) {
					// Map platform names to display names
					let platformName = platform;
					if (platform === 'macOS') {
						platformName = 'macOS';
					} else if (platform === 'Windows') {
						platformName = 'Windows';
					} else if (platform === 'Linux') {
						platformName = 'Linux';
					} else if (platform === 'Chrome OS') {
						platformName = 'Chrome OS';
					} else if (platform === 'Android') {
						platformName = 'Android';
					}

					osDisplay = platformName + ' ' + platformVersion;

					// Add architecture if available (e.g., "macOS 15.2.0 (arm64)")
					if (data.ua_architecture) {
						osDisplay += ' (' + data.ua_architecture + ')';
					}
				}

				if (!osDisplay) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = osDisplay;
					fieldEl.classList.add('has-value');
				}
			}

			else if (fieldName === 'first_seen' || fieldName === 'last_activity') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) {
						// first_seen is MySQL datetime (UTC), last_activity is Unix timestamp. Add 'Z' for UTC parsing
						const timestamp = fieldName === 'last_activity' ? value * 1000 : new Date(value + 'Z').getTime();
						const date = new Date(timestamp);


						const formatted = date.toLocaleString('en-US', {
							month: 'short',
							day: 'numeric',
							year: 'numeric',
							hour: 'numeric',
							minute: '2-digit',
							hour12: true
						}).replace(',', ' at');

						valueEl.textContent = formatted;
					}
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: scroll_depth - display as percentage
			else if (fieldName === 'scroll_depth') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value || value === 0) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value + '%';
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: js_enabled - display as Yes/No
			else if (fieldName === 'js_enabled') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value === 'yes' ? 'Yes' : 'No';
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: is_bot - display bot name or "Human"
			else if (fieldName === 'is_bot') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = 'Human';
					fieldEl.classList.add('has-value');
				} else {
					if (valueEl) valueEl.textContent = value; // Bot name (e.g., "Googlebot", "WebDriver")
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: device_type - capitalize first letter
			else if (fieldName === 'device_type') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value.charAt(0).toUpperCase() + value.slice(1);
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: user_agent - truncate long strings with title tooltip
			else if (fieldName === 'user_agent') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) {
						// Truncate to 50 chars for display
						const displayValue = value.length > 50 ? value.substring(0, 47) + '...' : value;
						valueEl.textContent = displayValue;
						valueEl.title = value; // Full UA on hover
					}
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: landing_page - format as URL path
			else if (fieldName === 'landing_page') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) {
						valueEl.textContent = this.formatUrl(value);
						valueEl.title = value; // Full URL on hover
					}
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: cpu_cores - display as number with "cores" suffix
			else if (fieldName === 'cpu_cores') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value || value === 0) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value + ' cores';
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: device_memory - display as GB
			else if (fieldName === 'device_memory') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (!value || value === 0) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) valueEl.textContent = value + ' GB';
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: touch_points - display as number (0 = no touch capability)
			else if (fieldName === 'touch_points') {
				const valueEl = fieldEl.querySelector('.profile-value');
				if (value === null || value === undefined) {
					if (valueEl) valueEl.textContent = '(not set)';
					fieldEl.classList.remove('has-value');
				} else {
					if (valueEl) {
						if (value === 0) {
							valueEl.textContent = '0 (no touch)';
						} else {
							valueEl.textContent = value + ' points';
						}
					}
					fieldEl.classList.add('has-value');
				}
			}

			// NEW: battery_info - combine has_battery, battery_level, battery_charging
			else if (fieldName === 'battery_info') {
				const valueEl = fieldEl.querySelector('.profile-value');
				const hasBattery = data.has_battery;
				const batteryLevel = data.battery_level;
				const batteryCharging = data.battery_charging;

				if (!hasBattery || hasBattery !== 'yes') {
					if (valueEl) valueEl.textContent = 'No (Desktop)';
					fieldEl.classList.add('has-value');
				} else {
					// Has battery = laptop
					let displayText = 'Yes';
					if (batteryLevel > 0) {
						displayText += ' (' + batteryLevel + '%';
						if (batteryCharging === 'yes') {
							displayText += ', Charging';
						}
						displayText += ')';
					}
					if (valueEl) valueEl.textContent = displayText;
					fieldEl.classList.add('has-value');
				}
			}


				else if (value) {
					const valueEl = fieldEl.querySelector('.profile-value');
					if (valueEl) {
						valueEl.textContent = value;
					}

					fieldEl.classList.add('has-value');
				}

				else {
					const valueEl = fieldEl.querySelector('.profile-value');
					if (valueEl) {
						// Easter eggs for empty fields
						const placeholders = {
							phone: '867-5309',
							location: 'Naboo, Outer Rim'
						};
						valueEl.textContent = placeholders[fieldName] || '(not set)';
					}
					fieldEl.classList.remove('has-value');
				}
			});


			// Also handles WP user detection for tooltip
			this.renderAvatar(conversation);
		},


		renderAvatar(conversation) {
			const avatarEl = document.getElementById('profile-avatar');
			const avatarLink = document.getElementById('profile-avatar-link');
			const wpBadge = document.getElementById('wp-badge');
			if (!avatarEl) return;

			// Use pre-computed values from PHP (eliminates 105-line MD5 function)
			const gravatarUrl = conversation.gravatar_url || '';
			const placeholderIndex = conversation.placeholder_index || 1;
			const wpUserId = conversation.wp_user_id || 0;
			const satelliteUserId = conversation.satellite_user_id || 0;
			const currentPage = conversation.current_page || '';
			const name = conversation.visitor_name || 'Visitor';
			const email = conversation.visitor_email || '';
			const firstSeen = conversation.first_seen || '';

			// Helper to escape HTML
			const escapeHtml = (text) => {
				const div = document.createElement('div');
				div.textContent = text;
				return div.innerHTML;
			};

			// Populate tooltip (for ALL visitors)
			const tooltipName = document.getElementById('tooltip-name');
			const tooltipEmail = document.getElementById('tooltip-email');
			const tooltipMeta = document.getElementById('tooltip-meta');

			// Build customer link URL if we have user ID
			let customerUrl = null;

			// Priority 1: Satellite user - link to satellite site's WooCommerce
			if (satelliteUserId && currentPage) {
				try {
					const url = new URL(currentPage);
					customerUrl = url.origin + '/wp-admin/edit.php?post_type=shop_order&_customer_user=' + satelliteUserId;
				} catch (e) {
					// Invalid URL, skip
				}
			}
			// Priority 2: Local Hub user - link to Hub admin
			else if (wpUserId) {
				customerUrl = window.location.origin + '/wp-admin/edit.php?post_type=shop_order&_customer_user=' + wpUserId;
			}

			// Render name with or without link
			if (tooltipName) {
				if (customerUrl) {
					tooltipName.innerHTML = '<a href="' + escapeHtml(customerUrl) + '" target="_blank" rel="noopener" class="cnvrse-customer-link">' +
						escapeHtml(name) + ' <span class="dashicons dashicons-external"></span></a>';
				} else {
					tooltipName.textContent = name;
				}
			}
			if (tooltipEmail) tooltipEmail.textContent = email;
			if (tooltipMeta && firstSeen) {
				const date = new Date(firstSeen + 'Z');
				const formatted = date.toLocaleDateString('en-US', { month: 'short', year: 'numeric' });
				tooltipMeta.textContent = `Member since ${formatted}`;
			} else if (tooltipMeta) {
				tooltipMeta.textContent = '';
			}

			if (wpBadge) {
				wpBadge.style.display = wpUserId ? 'flex' : 'none';
			}

			if (avatarLink) {
				if (wpUserId) {
					avatarLink.href = `${cnvrseDashboardV2.adminUrl}user-edit.php?user_id=${wpUserId}`;
				} else {
					avatarLink.removeAttribute('href');
					avatarLink.style.cursor = 'default';
				}
			}

			// Use pre-computed Gravatar URL from PHP
			if (gravatarUrl) {
				const img = new Image();
				img.onload = () => {
					avatarEl.innerHTML = '';
					avatarEl.style.background = 'none';
					const imgEl = document.createElement('img');
					imgEl.src = gravatarUrl;
					imgEl.alt = name;
					imgEl.style.cssText = 'width: 100%; height: 100%; border-radius: 50%; object-fit: cover;';
					avatarEl.appendChild(imgEl);
				};
				img.onerror = () => this.showAvatarPlaceholder(avatarEl, placeholderIndex);
				img.src = gravatarUrl;
			} else {
				this.showAvatarPlaceholder(avatarEl, placeholderIndex);
			}
		},


		showAvatarPlaceholder(avatarEl, index) {
			// SVG placeholder definitions
			const placeholders = {
				1: { gradient: ['#FF6B6B', '#FFE66D'], shapes: '<circle cx="25" cy="30" r="15" fill="#fff" opacity="0.3"/><circle cx="55" cy="50" r="20" fill="#fff" opacity="0.2"/><rect x="10" y="55" width="25" height="25" rx="5" fill="#fff" opacity="0.25" transform="rotate(-15 22 67)"/>' },
				2: { gradient: ['#4ECDC4', '#556270'], shapes: '<path d="M0 50 Q20 30 40 50 T80 50 L80 80 L0 80 Z" fill="#fff" opacity="0.2"/><path d="M0 60 Q20 40 40 60 T80 60 L80 80 L0 80 Z" fill="#fff" opacity="0.15"/><circle cx="60" cy="25" r="12" fill="#fff" opacity="0.25"/>' },
				3: { gradient: ['#A855F7', '#6366F1'], shapes: '<circle cx="30" cy="30" r="18" fill="#fff" opacity="0.2"/><circle cx="50" cy="35" r="22" fill="#fff" opacity="0.15"/><circle cx="35" cy="55" r="16" fill="#fff" opacity="0.25"/>' },
				4: { gradient: ['#34D399', '#059669'], shapes: '<rect x="10" y="10" width="25" height="25" rx="4" fill="#fff" opacity="0.3"/><rect x="45" y="20" width="20" height="20" rx="4" fill="#fff" opacity="0.2"/><rect x="25" y="45" width="30" height="30" rx="4" fill="#fff" opacity="0.25"/>' },
				5: { gradient: ['#F472B6', '#EC4899'], shapes: '<ellipse cx="25" cy="35" rx="18" ry="15" fill="#fff" opacity="0.25"/><ellipse cx="55" cy="25" rx="14" ry="12" fill="#fff" opacity="0.2"/><ellipse cx="45" cy="55" rx="20" ry="16" fill="#fff" opacity="0.3"/>' },
				6: { gradient: ['#3B82F6', '#1D4ED8'], shapes: '<polygon points="10,50 30,20 50,50" fill="#fff" opacity="0.25"/><polygon points="40,60 60,30 80,60" fill="#fff" opacity="0.2"/><rect x="50" y="10" width="20" height="20" fill="#fff" opacity="0.3" transform="rotate(45 60 20)"/>' },
				7: { gradient: ['#F59E0B', '#D97706'], shapes: '<circle cx="40" cy="40" r="30" fill="none" stroke="#fff" stroke-width="4" opacity="0.2"/><circle cx="40" cy="40" r="20" fill="none" stroke="#fff" stroke-width="4" opacity="0.25"/><circle cx="40" cy="40" r="10" fill="#fff" opacity="0.3"/>' },
				8: { gradient: ['#6366F1', '#4F46E5'], shapes: '<circle cx="20" cy="20" r="8" fill="#fff" opacity="0.3"/><circle cx="55" cy="15" r="6" fill="#fff" opacity="0.25"/><circle cx="65" cy="45" r="10" fill="#fff" opacity="0.2"/><circle cx="25" cy="55" r="12" fill="#fff" opacity="0.25"/><circle cx="50" cy="65" r="7" fill="#fff" opacity="0.3"/>' },
				9: { gradient: ['#FB7185', '#E11D48'], shapes: '<path d="M0 80 Q40 40 80 80" fill="#fff" opacity="0.2"/><path d="M0 80 Q40 50 80 80" fill="#fff" opacity="0.15"/><path d="M0 80 Q40 60 80 80" fill="#fff" opacity="0.1"/><circle cx="60" cy="20" r="15" fill="#fff" opacity="0.25"/>' },
				10: { gradient: ['#06B6D4', '#0891B2'], shapes: '<rect x="-20" y="10" width="120" height="12" fill="#fff" opacity="0.2" transform="rotate(-45)"/><rect x="-20" y="35" width="120" height="8" fill="#fff" opacity="0.15" transform="rotate(-45)"/><rect x="-20" y="55" width="120" height="15" fill="#fff" opacity="0.25" transform="rotate(-45)"/>' }
			};

			const p = placeholders[index] || placeholders[1];
			const gradId = `cnvrse-grad-${index}`;

			avatarEl.innerHTML = `<svg viewBox="0 0 80 80" xmlns="http://www.w3.org/2000/svg" style="width:100%;height:100%;">
				<defs>
					<linearGradient id="${gradId}" x1="0%" y1="0%" x2="100%" y2="100%">
						<stop offset="0%" style="stop-color:${p.gradient[0]}"/>
						<stop offset="100%" style="stop-color:${p.gradient[1]}"/>
					</linearGradient>
				</defs>
				<rect width="80" height="80" fill="url(#${gradId})"/>
				${p.shapes}
			</svg>`;
			avatarEl.style.background = 'none';
		},


		sendReply() {

			this.broadcastTyping(false);
			this._sendTypingStatus(false);

			const input = document.getElementById('admin-reply-input');
			const sendBtn = document.getElementById('admin-send-reply');
			const message = input.value.trim();

			// GUARDIAN FIX (Critical #5): Enhanced validation
			if (!message) {
				alert(cnvrseDashboardV2.i18n.emptyMessage);
				return;
			}

			// GUARDIAN FIX (Critical #5): Max length validation (5000 chars)
			if (message.length > 5000) {
				alert(cnvrseDashboardV2.i18n.messageTooLong);
				return;
			}

			if (!this.currentConversationId) {
				alert(cnvrseDashboardV2.i18n.noConversation);
				return;
			}

			// GUARDIAN FIX (Medium #4): Disable input during submission
			input.disabled = true;
			sendBtn.disabled = true;
			// Store original SVG content before changing
			const originalSvg = sendBtn.innerHTML;

			// GUARDIAN FIX (High #3): Use existing /admin-reply endpoint
			fetch(`${cnvrseDashboardV2.restUrl}cnvrse/v1/admin-reply`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cnvrseDashboardV2.nonce
				},
				body: JSON.stringify({
					conversation_id: this.currentConversationId,
					message: message
				})
			})
			.then(response => {
				// GUARDIAN FIX (Critical #7): Check response status
				if (!response.ok) {
					throw new Error('Network response was not ok');
				}
				return response.json();
			})
			.then(data => {
				// GUARDIAN FIX (Critical #7): Check for API error
				if (data.success) {
					input.value = '';
					this.loadConversation(this.currentConversationId);


					this.updateInboxItem({
						id: this.currentConversationId,
						unread_count: 0
					});
				} else {
					throw new Error(data.message || cnvrseDashboardV2.i18n.sendError);
				}
			})
			.catch(error => {
				console.error('Error sending reply:', error);
				alert(`${cnvrseDashboardV2.i18n.sendError}: ${error.message}`);
			})
			.finally(() => {
				// GUARDIAN FIX (Medium #4): Re-enable input
				input.disabled = false;
				sendBtn.disabled = false;
				// Restore original SVG icon
				sendBtn.innerHTML = originalSvg;
			});
		},


		handleNewMessage(message) {
			// Track last message ID for deduplication
			if (message.id > (this.lastMessageId || 0)) {
				this.lastMessageId = message.id;


				this.currentMessages.push(message);

				// Re-render all messages (uses incremental rendering)
				this.renderMessages(this.currentMessages);


				this.lastMessageCount = this.currentMessages.length;
			}
		},


		startPolling() {
			setInterval(() => {
				// GUARDIAN FIX (Critical #8): Skip if already polling or no conversation selected
				if (!this.currentConversationId || this.isPolling) {
					return;
				}

				this.isPolling = true;

				fetch(`${cnvrseDashboardV2.restUrl}cnvrse/v1/conversation/${this.currentConversationId}`, {
					method: 'GET',
					headers: {
						'X-WP-Nonce': cnvrseDashboardV2.nonce
					}
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						// INCREMENTAL RENDERING: Only call renderMessages if count changed
						const currentCount = data.messages ? data.messages.length : 0;
						const lastCount = this.lastMessageCount || 0;

						// Always render on first poll, or when count changed
						if (lastCount === 0 || currentCount !== lastCount) {

							if (lastCount > 0 && currentCount > lastCount && data.messages) {
								const lastMsg = data.messages[data.messages.length - 1];
								if (lastMsg && lastMsg.sender === 'visitor') {
									this.playNotificationSound();
								}
							}
							this.renderMessages(data.messages);
							this.lastMessageCount = currentCount;
						}
						// Otherwise skip rendering (no new messages = no DOM changes needed)

						// Always refresh profile to show real-time metadata updates
						if (data.conversation) {
							this.renderProfile(data.conversation);
						}
					}
				})
				.catch(error => {
					console.error('Polling error:', error);
					// Silent failure - don't disrupt UX
				})
				.finally(() => {
					this.isPolling = false;
				});

				// Also poll for visitor typing status
				this.pollVisitorTyping();
			}, 5000); // Poll every 5 seconds
		},


		pollVisitorTyping() {
			if (!this.currentConversationId) return;

			fetch(`${cnvrseDashboardV2.restUrl}cnvrse/v1/typing?conversation_id=${this.currentConversationId}&check_sender=visitor`, {
				method: 'GET',
				headers: {
					'X-WP-Nonce': cnvrseDashboardV2.nonce
				}
			})
			.then(response => response.json())
			.then(data => {
				if (data.success && data.is_typing) {
					this.showVisitorTyping();
				} else {
					this.hideVisitorTyping();
				}
			})
			.catch(() => {});
		},


		showVisitorTyping() {
			const chatPanel = document.getElementById('chat-panel');
			if (!chatPanel) return;

			let typingEl = chatPanel.querySelector('.visitor-typing-indicator');
			if (!typingEl) {
				typingEl = document.createElement('div');
				typingEl.className = 'visitor-typing-indicator';
				typingEl.innerHTML = '<span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span> Visitor is typing...';
				const inputArea = chatPanel.querySelector('.chat-input-area');
				if (inputArea) {
					inputArea.insertAdjacentElement('beforebegin', typingEl);
				}
			}
			typingEl.style.display = 'flex';
		},


		hideVisitorTyping() {
			const typingEl = document.querySelector('.visitor-typing-indicator');
			if (typingEl) {
				typingEl.style.display = 'none';
			}
		},


		startInboxPolling() {

			if (this.inboxPollInterval) {
				clearInterval(this.inboxPollInterval);
			}


			this.inboxPollInterval = setInterval(() => {
				this.pollInboxUpdates();
			}, 5000);

			// NO immediate poll - items are already rendered by PHP server-side
			// First poll happens after 5 seconds (via setInterval above)
		},


		pollInboxUpdates() {
			// Prevent stacked requests
			if (this.isInboxPolling) {
				return;
			}

			this.isInboxPolling = true;


			const existingIds = [];
			document.querySelectorAll('.inbox-item').forEach(item => {
				const id = parseInt(item.dataset.conversationId);
				if (id) {
					existingIds.push(id);
				}
			});

			// Fetch updated cards
			fetch(`${cnvrseDashboardV2.restUrl}cnvrse/v1/dashboard/cards`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cnvrseDashboardV2.nonce
				},
				body: JSON.stringify({
					last_check: Math.floor(this.lastInboxCheck / 1000), // Unix timestamp
					status_filter: 'all', // Always fetch all (accordions handle filtering)
					existing_ids: existingIds
				})
			})
			.then(response => {
				if (!response.ok) {
					throw new Error(`HTTP ${response.status}`);
				}
				return response.json();
			})
			.then(data => {
				// SUCCESS: Reset retry counter
				this.inboxRetryCount = 0;


				if (data.new_cards && data.new_cards.length > 0) {
					data.new_cards.forEach(card => {
						this.injectNewInboxItem(card);
					});
				}


				if (data.updated_cards && data.updated_cards.length > 0) {
					data.updated_cards.forEach(card => {
						this.updateInboxItem(card);
					});
				}

				// Only update accordion counts (don't refresh/move items - they're already positioned by PHP)
				document.querySelectorAll('.cnvrse-section-inbox').forEach(section => {
					this.updateAccordionCount(section);
				});


				this.lastInboxCheck = Date.now();
			})
			.catch(error => {
				// GUARDIAN PILLAR 3: Retry logic with exponential backoff
				console.error(`Inbox polling error (attempt ${this.inboxRetryCount + 1}/3):`, error);

				// Retry up to 2 times with exponential backoff
				if (this.inboxRetryCount < 2) {
					this.inboxRetryCount++;
					const retryDelay = 1000 * this.inboxRetryCount; // 1s, 2s

					setTimeout(() => {
						this.isInboxPolling = false;
						this.pollInboxUpdates();
					}, retryDelay);
				} else {
					// Max retries reached - reset counter and wait for next poll cycle
					console.error('Max retries reached. Waiting for next poll cycle.');
					this.inboxRetryCount = 0;
				}
			})
			.finally(() => {
				// Only reset flag if NOT retrying
				if (this.inboxRetryCount === 0) {
					this.isInboxPolling = false;
				}
			});
		},


		injectNewInboxItem(card) {

			const tempDiv = document.createElement('div');
			tempDiv.innerHTML = card.html.trim();
			const newItem = tempDiv.firstChild;

			if (!newItem) {
				return;
			}

			const existing = document.querySelector(`[data-conversation-id="${card.id}"]`);
			if (existing) {
				return;
			}

			const emptyState = document.querySelector('.inbox-empty-state');
			if (emptyState) {
				emptyState.style.display = 'none';
			}

			newItem.classList.add('fade-in-initial');

			// Bind click/keyboard events
			bindAction(newItem, (e) => {
				const conversationId = e.currentTarget.dataset.conversationId;
				this.loadConversation(conversationId);
			});

			// Set tier data attribute from card
			const tier = card.tier || 'visitor';
			newItem.dataset.tier = tier;

			// Move to correct accordion section (this inserts into DOM)
			this.moveItemToSection(newItem, tier);

			setTimeout(() => {
				newItem.classList.remove('fade-in-initial');
				newItem.classList.add('fade-in-complete');
			}, 10);

			// Play notification sound for new visitors
			this.playNotificationSound();
		},


		updateInboxItem(card) {

			const item = document.querySelector(`[data-conversation-id="${card.id}"]`);
			if (!item) {
				return; // Item not in DOM (maybe filtered out)
			}


			if (card.tier && card.tier !== item.dataset.tier) {

				item.dataset.tier = card.tier;


				this.moveItemToSection(item, card.tier);
			} else if (!item.dataset.tier || item.dataset.tier === 'false') {
				// Fix missing tier
				const defaultTier = card.tier || 'visitor';
				item.dataset.tier = defaultTier;
				this.moveItemToSection(item, defaultTier);
			}


			if (card.unread_count !== undefined) {
				const avatar = item.querySelector('.inbox-item__avatar');
				let badge = item.querySelector('.inbox-item__unread-badge');

				if (card.unread_count > 0) {
					// Cap display at 9+ (iOS style)
					const displayCount = card.unread_count > 9 ? '9+' : card.unread_count;

					if (badge) {

						badge.textContent = displayCount;
						badge.style.display = 'flex';
					} else if (avatar) {

						badge = document.createElement('span');
						badge.className = 'inbox-item__unread-badge';
						badge.textContent = displayCount;
						avatar.appendChild(badge);
					}

					// Pulse animation
					if (badge) {
						badge.classList.add('pulse');
						setTimeout(() => badge.classList.remove('pulse'), 300);
					}
				} else {

					if (badge) {
						badge.style.display = 'none';
					}
				}
			}


			if (card.current_page && card.current_page !== "") {

				const url = new URL(card.current_page);
				const domain = url.hostname;
				const path = url.pathname;

				// Current template: .inbox-item__tags with .inbox-item__tag spans
				// Tags structure: [domain] [path] - update the second tag (path)
				const tagsDiv = item.querySelector(".inbox-item__tags");
				if (tagsDiv) {
					const tags = tagsDiv.querySelectorAll(".inbox-item__tag");
					// First tag is domain, second is path
					if (tags.length >= 2) {
						tags[0].textContent = domain;
						tags[1].textContent = path;
					} else if (tags.length === 1) {
						// Only path tag exists
						tags[0].textContent = path;
					}
				}

				// Legacy: .inbox-item__meta with .inbox-item__page (older template)
				const metaDiv = item.querySelector(".inbox-item__meta");
				if (metaDiv) {
					const domainSpan = metaDiv.querySelector(".inbox-item__domain");
					const pageSpan = metaDiv.querySelector(".inbox-item__page");

					if (domainSpan) domainSpan.textContent = domain;
					if (pageSpan) {
						const pageLink = pageSpan.querySelector("a");
						if (pageLink) {
							pageLink.href = card.current_page;
							pageLink.textContent = path;
							pageLink.title = card.current_page;
						}
					}
				}

				// Legacy: .visitor-current-page
				const currentPageDiv = item.querySelector(".visitor-current-page");
				if (currentPageDiv) {
					const domainSpan = currentPageDiv.querySelector(".domain");
					const pageLink = currentPageDiv.querySelector(".page-link");

					if (domainSpan) domainSpan.textContent = domain;
					if (pageLink) {
						pageLink.href = card.current_page;
						pageLink.textContent = path;
						pageLink.title = card.current_page;
					}
				}

				// Legacy: .visitor-flow
				const visitorFlow = item.querySelector(".visitor-flow");
				if (visitorFlow) {
					const domainSpan = visitorFlow.querySelector(".domain");
					const pageLink = visitorFlow.querySelector(".page-link");

					if (domainSpan) domainSpan.textContent = domain;
					if (pageLink) {
						pageLink.href = card.current_page;
						pageLink.textContent = path;
						pageLink.title = card.current_page;
					}
				}
			}

		}
	};

	// Expose to global scope for Pro plugin extensions
	window.CnvrseDashboardV2 = DashboardV2;


	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => DashboardV2.init());
	} else {
		DashboardV2.init();
	}

})(); // GUARDIAN FIX (High #1): Pure IIFE, no jQuery

// =============================================================================
// PRO EXTENSIONS MODULE (Only loads if Cnvrse Pro is active)
// =============================================================================
if (typeof window.CnvrseDashboardV2 !== 'undefined') {
(function() {
	'use strict';


	document.addEventListener('DOMContentLoaded', function() {
		// Extend Lite's renderProfile method
		if (window.CnvrseDashboardV2 && typeof window.CnvrseDashboardV2.renderProfile === 'function') {
			extendProfileRendering();
		}
	});


	function extendProfileRendering() {
		const originalRenderProfile = window.CnvrseDashboardV2.renderProfile.bind(window.CnvrseDashboardV2);

		window.CnvrseDashboardV2.renderProfile = function(conversation) {
			// Call original Lite rendering first
			originalRenderProfile(conversation);


			// Page journey rendering requires Pro - Lite shows upsell text in PHP template
			if (window.CnvrseProActive && conversation && conversation.page_journey) {
				renderPageJourney(conversation.page_journey);
			}
		};
	}


	function renderPageJourney(pageJourney) {
		if (!Array.isArray(pageJourney) || pageJourney.length === 0) {
			return;
		}

		const container = document.getElementById('profile-content');
		if (!container) {
			return;
		}


		const journeyField = container.querySelector('[data-field="journey"]');
		if (!journeyField) {
			return;
		}

		const valueSpan = journeyField.querySelector('.profile-value');
		if (!valueSpan) {
			return;
		}

		// Clear existing content
		valueSpan.innerHTML = '';


		const reversedJourney = [...pageJourney].reverse();


		reversedJourney.forEach((visit, index) => {

			const item = document.createElement('div');
			item.className = 'journey-item';


			const link = document.createElement('a');
			link.href = visit.url;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.className = 'journey-url';
			link.textContent = window.CnvrseDashboardV2.formatUrl(visit.url);

			if (visit.title) {
				link.title = visit.title;
			}

			item.appendChild(link);


			const time = document.createElement('span');
			time.className = 'journey-time';
			if (visit.timestamp) {
				// Timestamp is MySQL datetime string (UTC), add 'Z' for proper parsing
				const date = new Date(visit.timestamp.replace(' ', 'T') + 'Z');
				const timeStr = date.toLocaleTimeString('en-US', {
					hour: 'numeric',
					minute: '2-digit',
					hour12: true
				});
				// First item (reversed) is current page
				time.textContent = index === 0 ? `${timeStr} - Current` : timeStr;
			}
			item.appendChild(time);

			valueSpan.appendChild(item);
		});


		journeyField.classList.add('has-value');
	}

})();
}

// =============================================================================

// =============================================================================
if (typeof cnvrseSettings !== 'undefined') {
(function () {
	'use strict';

	// Note: debounce available via CnvrseUtils.debounce (loaded from cnvrse-core.js)


	function showLoading(elementId, message) {
		const el = document.getElementById( elementId );
		if (el) {

			if ( ! el.getAttribute( 'data-original-text' )) {
				el.setAttribute( 'data-original-text', el.textContent );
			}
			// Restore original and append loading message
			el.innerHTML = el.getAttribute( 'data-original-text' ) + ' <span style="color: #72aee6;">⏳ ' + message + '</span>';
		}
	}


	function showSuccess(elementId, message) {
		const el = document.getElementById( elementId );
		if (el) {

			if ( ! el.getAttribute( 'data-original-text' )) {
				el.setAttribute( 'data-original-text', el.textContent );
			}
			// Restore original and append success message
			el.innerHTML = el.getAttribute( 'data-original-text' ) + ' <span style="color: #28a745;">✓ ' + message + '</span>';
		}
	}


	function showError(elementId, message) {
		const el = document.getElementById( elementId );
		if (el) {

			if ( ! el.getAttribute( 'data-original-text' )) {
				el.setAttribute( 'data-original-text', el.textContent );
			}
			// Restore original and append error message
			el.innerHTML = el.getAttribute( 'data-original-text' ) + ' <span style="color: #dc3545;">✕ ' + message + '</span>';
		}
	}


	async function validateBotToken(token) {
		if ( ! token || token.length < 20) {
			return; // Don't validate incomplete tokens
		}

		showLoading( 'cnvrse-token-description', 'Validating bot token...' );

		try {
			const response = await fetch(
				cnvrseSettings.apiUrl + 'telegram/validate-token',
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cnvrseSettings.nonce
					},
					body: JSON.stringify( { bot_token: token } )
				}
			);

			const data = await response.json();

			if (data.success) {
				const username = data.bot_username ? '@' + data.bot_username : '';
				showSuccess( 'cnvrse-token-description', 'Connected to bot: ' + data.bot_name + ' ' + username );

				// Check webhook status after token validation
				loadWebhookStatus();
			} else {
				showError( 'cnvrse-token-description', data.message || 'Invalid bot token' );
			}
		} catch (error) {
			showError( 'cnvrse-token-description', 'Validation failed. Check your connection.' );
			console.error( 'Token validation error:', error );
		}
	}


	async function validateChatId(chatId) {
		if ( ! chatId || chatId.length < 5) {
			return; // Don't validate incomplete chat IDs
		}


		const botToken = document.getElementById( 'cnvrse_telegram_bot_token' ).value;
		if ( ! botToken) {
			showError( 'cnvrse-chat-description', 'Please configure Bot Token first' );
			return;
		}

		showLoading( 'cnvrse-chat-description', 'Verifying chat access...' );

		try {
			const response = await fetch(
				cnvrseSettings.apiUrl + 'telegram/validate-chat',
				{
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cnvrseSettings.nonce
					},
					body: JSON.stringify( { chat_id: chatId } )
				}
			);

			const data = await response.json();

			if (data.success) {
				showSuccess( 'cnvrse-chat-description', 'Chat verified! Test message sent.' );


				if (data.webhook_active) {
					setTimeout( loadWebhookStatus, 500 );
				}
			} else {
				showError( 'cnvrse-chat-description', data.message || 'Cannot access this chat' );
			}
		} catch (error) {
			showError( 'cnvrse-chat-description', 'Validation failed. Check your connection.' );
			console.error( 'Chat validation error:', error );
		}
	}


	async function loadWebhookStatus() {
		const statusEl = document.getElementById( 'cnvrse-webhook-status' );
		if ( ! statusEl) {
			return;
		}

		try {
			const response = await fetch(
				cnvrseSettings.apiUrl + 'telegram/webhook-status',
				{
					method: 'GET',
					headers: {
						'X-WP-Nonce': cnvrseSettings.nonce
					}
				}
			);

			const data = await response.json();

			if (data.active) {
				let html = '<p style="color: #28a745;">✓ ';
				html    += 'Webhook is active: <code>' + data.url + '</code></p>';

				if (data.pending_update_count > 0) {
					html += '<p style="color: #666;">Pending updates: ' + data.pending_update_count + '</p>';
				}

				statusEl.innerHTML = html;
			} else {
				statusEl.innerHTML = '<p style="color: #dc3545;">✕ Webhook is not configured. Configure Bot Token and Chat ID above.</p>';
			}
		} catch (error) {
			console.error( 'Webhook status error:', error );
			statusEl.innerHTML = '<p style="color: #999;">Unable to load webhook status</p>';
		}
	}


	document.addEventListener(
		'DOMContentLoaded',
		function () {
			// Bot token field
			const tokenField = document.getElementById( 'cnvrse_telegram_bot_token' );
			if (tokenField) {

				tokenField.addEventListener(
					'blur',
					function () {
						validateBotToken( this.value.trim() );
					}
				);

				// Also validate with debounce on input (but with longer delay)
				const debouncedTokenValidation = CnvrseUtils.debounce(
					function (value) {
						validateBotToken( value );
					},
					1500
				);

				tokenField.addEventListener(
					'input',
					function () {
						debouncedTokenValidation( this.value.trim() );
					}
				);

				// DO NOT auto-validate on page load (would spam Telegram API)
			}

			// Chat ID field
			const chatField = document.getElementById( 'cnvrse_telegram_chat_id' );
			if (chatField) {

				chatField.addEventListener(
					'blur',
					function () {
						validateChatId( this.value.trim() );
					}
				);

				// Also validate with debounce on input
				const debouncedChatValidation = CnvrseUtils.debounce(
					function (value) {
						validateChatId( value );
					},
					1500
				);

				chatField.addEventListener(
					'input',
					function () {
						debouncedChatValidation( this.value.trim() );
					}
				);

				// DO NOT auto-validate on page load (would send test messages on every reload!)
			}

			// ONLY load webhook status on page load (this is safe - just reads from WP, doesn't call Telegram)
			loadWebhookStatus();
		}
	);

})();
}
