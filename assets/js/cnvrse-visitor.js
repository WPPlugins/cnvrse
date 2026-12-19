/**
 * Cnvrse Unified Visitor Tracking
 *
 * Single implementation for both Lite and Pro.
 * Pro-only features guarded by CNVRSE_PRO_VERSION check.
 *
 * Server generates visitor_id on first request.
 * This eliminates race conditions from client-side ID generation.
 *
 * @package Cnvrse
 * @since 2.0.0
 * @consolidated 2025-12-04 (merged visitor-cookie.js, removed Pro/Lite duplication)
 */

(function() {
	'use strict';

	// Helper: Send API request with standard headers
	function apiPost(endpoint, data) {
		const apiUrl = window.cnvrseProTracking?.apiUrl || '/wp-json/cnvrse/v1/';
		return fetch(`${apiUrl}${endpoint}`, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': window.cnvrseProTracking?.nonce || ''
			},
			body: JSON.stringify(data),
			keepalive: true
		});
	}

	const CnvrseVisitor = {
		// ========== CONFIGURATION ==========
		COOKIE_NAME: 'cnvrse_v',
		COOKIE_EXPIRY_DAYS: 730, // 2 years
		SESSION_TIMEOUT: 30 * 60 * 1000, // 30 minutes

		// ========== STATE ==========
		visitorId: null,
		sessionId: null,
		conversationId: null,
		lastActivityTime: null,
		lastPageUrl: null,
		activityTimer: null,
		heartbeatTimer: null,
		heartbeatStartTime: null,
		siteKey: null, // Site-specific key for storage isolation
		maxScrollDepth: 0, // Track maximum scroll depth
		landingPage: null, // First page URL in session
		batteryInfo: null, // Battery status (async)
		platformInfo: null, // UA Client Hints (async)

		// ========== INITIALIZATION ==========


		init() {

			const newVisitorId = this.getOrCreateVisitorId();
			this.visitorId = newVisitorId;

			// VERIFY: If still null somehow, force generate
			if (!this.visitorId) {
				this.visitorId = 'vis_emergency_' + Date.now() + '_' + Math.random().toString(36).substr(2, 8);
				this.setCookie(this.getVisitorCookieName(), this.visitorId, this.COOKIE_EXPIRY_DAYS);
			}


			this.sessionId = this.getOrCreateSessionId();

			// Expose visitor ID globally for widget
			window.cnvrseLiteVisitorId = this.visitorId;

			// Check for existing tab session (Pro feature)
			if (typeof CNVRSE_PRO_VERSION !== 'undefined') {
				this.checkExistingTabSession();
				this.setupCrossTabSync();
			}

			// Track user activity for timeout
			this.trackUserActivity();

			// Monitor session timeout
			this.startSessionMonitoring();


			this.startHeartbeat();

			// Track page changes
			this.trackPageChanges();

			// Listen for visibility changes to pause/resume heartbeat
			this.setupVisibilityTracking();

			// Setup scroll depth tracking
			this.setupScrollTracking();

			// Detect battery (async - for laptop detection)
			this.detectBattery();

			// Detect platform info via UA Client Hints (async - for real OS version)
			this.detectPlatformInfo();
		},

		// ========== SITE ISOLATION ==========


		getSiteKey() {
			if (!this.siteKey) {
				this.siteKey = window.location.hostname.replace(/[^a-zA-Z0-9]/g, '_');
			}
			return this.siteKey;
		},


		getVisitorStorageKey() {
			return 'cnvrse_visitor_id_' + this.getSiteKey();
		},


		getVisitorCookieName() {
			return 'cnvrse_vid_' + this.getSiteKey();
		},

		// ========== COOKIE MANAGEMENT ==========


		getCookie(name) {
			const nameEQ = name + '=';
			const cookies = document.cookie.split(';');

			for (let i = 0; i < cookies.length; i++) {
				let cookie = cookies[i].trim();
				if (cookie.indexOf(nameEQ) === 0) {
					return cookie.substring(nameEQ.length);
				}
			}
			return null;
		},


		setCookie(name, value, days) {
			const date = new Date();
			date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
			const expires = date.toUTCString();

			let cookie = `${name}=${value}; expires=${expires}; path=/; SameSite=Lax`;
			if (window.location.protocol === 'https:') {
				cookie += '; Secure';
			}

			document.cookie = cookie;
		},


		getCookieData() {
			const cookieValue = this.getCookie(this.COOKIE_NAME);
			if (!cookieValue) return null;

			try {
				return JSON.parse(decodeURIComponent(cookieValue));
			} catch (e) {
				return null;
			}
		},


		saveCookieData(data) {
			try {
				const encoded = encodeURIComponent(JSON.stringify(data));
				this.setCookie(this.COOKIE_NAME, encoded, this.COOKIE_EXPIRY_DAYS);

				// Also save to localStorage as fallback
				localStorage.setItem(this.COOKIE_NAME, JSON.stringify(data));
			} catch (e) {
				// Fallback to localStorage only
				localStorage.setItem(this.COOKIE_NAME, JSON.stringify(data));
			}
		},

		// ========== VISITOR ID ==========


		getOrCreateVisitorId() {
			try {
				// Check all storage locations for existing ID
				let visitorId = this.getExistingVisitorId();

				if (visitorId) {
					return visitorId;
				}

				// No existing ID - generate one CLIENT-SIDE
				visitorId = this.generateVisitorId();


				// Cookie write via document.cookie is synchronous
				// Use SITE-SPECIFIC cookie name to prevent cross-site contamination
				this.setCookie(this.getVisitorCookieName(), visitorId, this.COOKIE_EXPIRY_DAYS);

				// Also store to localStorage as backup (SITE-SPECIFIC key)
				try {
					localStorage.setItem(this.getVisitorStorageKey(), visitorId);
				} catch (e) {
					// localStorage may be disabled
				}

				return visitorId;
			} catch (e) {

				return 'vis_fallback_' + Date.now();
			}
		},


		getExistingVisitorId() {
			// Priority 1: Site-specific cookie (cnvrse_vid_[hostname])
			const siteSpecificCookie = this.getCookie(this.getVisitorCookieName());
			if (siteSpecificCookie) {
				return siteSpecificCookie;
			}

			// Priority 2: Site-specific localStorage
			try {
				const siteSpecificId = localStorage.getItem(this.getVisitorStorageKey());
				if (siteSpecificId) return siteSpecificId;
			} catch (e) {

			}

			// Priority 3: JSON cookie (cnvrse_v) - legacy support
			const data = this.getCookieData();
			if (data && data.visitor_id) {
				return data.visitor_id;
			}

			// Priority 4: Legacy generic localStorage - DO NOT USE
			// Old generic keys are intentionally NOT checked to prevent cross-site contamination
			// This breaks backward compat but fixes the security issue

			return null;
		},


		generateVisitorId() {
			const timestamp = Date.now();
			const random = Math.random().toString(36).substring(2, 10);
			return `vis_${timestamp}_${random}`;
		},


		storeVisitorId(visitorId) {
			this.visitorId = visitorId;
			window.cnvrseLiteVisitorId = visitorId;


			let data = this.getCookieData() || {
				session_id: this.sessionId,
				first_seen: new Date().toISOString()
			};

			data.visitor_id = visitorId;
			data.last_seen = new Date().toISOString();

			this.saveCookieData(data);

			// Also save to site-specific localStorage key
			localStorage.setItem(this.getVisitorStorageKey(), visitorId);


			this.setCookie(this.getVisitorCookieName(), visitorId, this.COOKIE_EXPIRY_DAYS);
		},

		// ========== SESSION MANAGEMENT ==========


		getOrCreateSessionId() {
			// Check sessionStorage first (browser session)
			let sessionId = sessionStorage.getItem('cnvrse_session_id');
			if (sessionId) return sessionId;

			// Check cookie data
			const data = this.getCookieData();
			if (data && data.session_id) {
				sessionStorage.setItem('cnvrse_session_id', data.session_id);
				return data.session_id;
			}


			sessionId = 'session_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
			sessionStorage.setItem('cnvrse_session_id', sessionId);
			sessionStorage.setItem('cnvrse_session_start', new Date().toISOString());


			let cookieData = data || { first_seen: new Date().toISOString() };
			cookieData.session_id = sessionId;
			cookieData.last_seen = new Date().toISOString();
			if (this.visitorId) cookieData.visitor_id = this.visitorId;
			this.saveCookieData(cookieData);

			return sessionId;
		},


		trackUserActivity() {
			const updateActivity = () => {
				this.lastActivityTime = Date.now();
				localStorage.setItem('cnvrse_last_activity', this.lastActivityTime.toString());
			};


			['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'].forEach(event => {
				document.addEventListener(event, updateActivity, { passive: true });
			});


			updateActivity();
		},


		startSessionMonitoring() {
			// Check every minute
			this.activityTimer = setInterval(() => {
				const lastActivity = parseInt(localStorage.getItem('cnvrse_last_activity') || '0');
				const timeSinceActivity = Date.now() - lastActivity;

				if (timeSinceActivity > this.SESSION_TIMEOUT) {
					this.handleSessionTimeout();
				}
			}, 60000);
		},


		handleSessionTimeout() {
			// Clear session (keep visitor ID!)
			sessionStorage.removeItem('cnvrse_session_id');
			sessionStorage.removeItem('cnvrse_conversation_id');
			sessionStorage.removeItem('cnvrse_last_page');

			if (this.activityTimer) {
				clearInterval(this.activityTimer);
			}

			this.sessionId = null;
			this.conversationId = null;
		},

		// ========== HEARTBEAT ==========


		startHeartbeat() {
			// Don't start if already running
			if (this.heartbeatTimer) return;

			// Don't start if page is hidden
			if (document.hidden) return;

			// Track when heartbeat started for interval adjustment
			if (!this.heartbeatStartTime) {
				this.heartbeatStartTime = Date.now();
			}

			// Calculate interval based on time on page
			const elapsed = Date.now() - this.heartbeatStartTime;
			let intervalMs = 30000; // Default: 30s
			if (elapsed > 15 * 60 * 1000) {
				intervalMs = 120000; // 2 min after 15 min
			} else if (elapsed > 5 * 60 * 1000) {
				intervalMs = 60000; // 60s after 5 min
			}

			this.heartbeatTimer = setInterval(() => {
				this.sendHeartbeat();
			}, intervalMs);
		},


		stopHeartbeat() {
			if (this.heartbeatTimer) {
				clearInterval(this.heartbeatTimer);
				this.heartbeatTimer = null;
			}
		},


		sendHeartbeat() {
			// Only if page visible
			if (document.hidden) return;

			// Only if recent activity (< 5 min)
			const lastActivity = parseInt(localStorage.getItem('cnvrse_last_activity') || '0');
			const timeSinceActivity = Date.now() - lastActivity;
			if (timeSinceActivity > 5 * 60 * 1000) return;

			// Only if we have visitor ID
			if (!this.visitorId) return;

			const data = {
				visitor_id: this.visitorId,
				current_page: window.location.href,
				page_title: document.title,
				scroll_depth: this.maxScrollDepth
			};

			// Include UA Client Hints if available (may have resolved after first page view)
			if (this.platformInfo) {
				data.ua_platform = this.platformInfo.platform;
				data.ua_platform_version = this.platformInfo.platformVersion;
				data.ua_architecture = this.platformInfo.architecture;
			}

			apiPost('page-view', data).catch(() => {});
		},


		setupVisibilityTracking() {
			document.addEventListener('visibilitychange', () => {
				if (document.visibilityState === 'hidden') {
					// Page hidden - stop heartbeat, server will detect silence
					this.stopHeartbeat();
				} else {
					// Page visible again - resume heartbeat and send immediate ping
					this.startHeartbeat();
					this.sendHeartbeat();
				}
			});
		},

		// ========== CLIENT DATA COLLECTION ==========

		/**
		 * Detect battery status (async)
		 * If device has battery, it's likely a laptop
		 */
		detectBattery() {
			if (navigator.getBattery) {
				navigator.getBattery().then(battery => {
					this.batteryInfo = {
						charging: battery.charging,
						level: Math.round(battery.level * 100)
					};
				}).catch(() => {
					// Battery API not available or blocked
					this.batteryInfo = null;
				});
			}
		},

		/**
		 * Detect platform info via UA Client Hints API (async)
		 * Gets accurate OS version that User-Agent string hides
		 * Supported: Chrome 89+, Edge 89+, Opera 75+
		 */
		detectPlatformInfo() {
			if (navigator.userAgentData && navigator.userAgentData.getHighEntropyValues) {
				navigator.userAgentData.getHighEntropyValues([
					'platform',
					'platformVersion',
					'architecture',
					'model',
					'mobile'
				]).then(ua => {
					this.platformInfo = {
						platform: ua.platform || '',
						platformVersion: ua.platformVersion || '',
						architecture: ua.architecture || '',
						model: ua.model || '',
						mobile: ua.mobile || false
					};
				}).catch(() => {
					// UA Client Hints not available or blocked
					this.platformInfo = null;
				});
			}
		},

		/**
		 * Collect client-side data for enhanced visitor info
		 */
		collectClientData() {
			const data = {};

			// Screen resolution
			if (window.screen) {
				data.screen_resolution = window.screen.width + 'x' + window.screen.height;
			}

			// Network connection type (Network Information API)
			if (navigator.connection && navigator.connection.effectiveType) {
				data.connection_type = navigator.connection.effectiveType;
			}

			// Bot detection: navigator.webdriver (set by Selenium, Puppeteer, etc.)
			data.is_webdriver = !!navigator.webdriver;

			// Landing page (first page in session)
			if (!this.landingPage) {
				this.landingPage = sessionStorage.getItem('cnvrse_landing_page');
				if (!this.landingPage) {
					this.landingPage = window.location.href;
					sessionStorage.setItem('cnvrse_landing_page', this.landingPage);
				}
			}
			data.landing_page = this.landingPage;

			// UTM parameters from URL
			const urlParams = new URLSearchParams(window.location.search);
			if (urlParams.get('utm_source')) data.utm_source = urlParams.get('utm_source');
			if (urlParams.get('utm_medium')) data.utm_medium = urlParams.get('utm_medium');
			if (urlParams.get('utm_campaign')) data.utm_campaign = urlParams.get('utm_campaign');

			// Scroll depth (current max)
			data.scroll_depth = this.maxScrollDepth;

			// Hardware info (for device profiling)
			if (navigator.hardwareConcurrency) {
				data.cpu_cores = navigator.hardwareConcurrency;
			}
			if (navigator.deviceMemory) {
				data.device_memory = navigator.deviceMemory; // GB
			}
			if (typeof navigator.maxTouchPoints !== 'undefined') {
				data.touch_points = navigator.maxTouchPoints;
			}

			// Battery info (if detected - indicates laptop)
			if (this.batteryInfo) {
				data.has_battery = true;
				data.battery_level = this.batteryInfo.level;
				data.battery_charging = this.batteryInfo.charging;
			}

			// Platform info from UA Client Hints (accurate OS version)
			if (this.platformInfo) {
				data.ua_platform = this.platformInfo.platform;
				data.ua_platform_version = this.platformInfo.platformVersion;
				data.ua_architecture = this.platformInfo.architecture;
				data.ua_model = this.platformInfo.model;
				data.ua_mobile = this.platformInfo.mobile;
			}

			return data;
		},

		/**
		 * Setup scroll depth tracking
		 */
		setupScrollTracking() {
			// Debounced scroll handler
			let scrollTimeout = null;

			window.addEventListener('scroll', () => {
				if (scrollTimeout) return;

				scrollTimeout = setTimeout(() => {
					scrollTimeout = null;

					// Calculate scroll depth percentage
					const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
					const docHeight = Math.max(
						document.body.scrollHeight,
						document.body.offsetHeight,
						document.documentElement.clientHeight,
						document.documentElement.scrollHeight,
						document.documentElement.offsetHeight
					);
					const winHeight = window.innerHeight;
					const scrollableHeight = docHeight - winHeight;

					// Skip if page is too short to scroll
					if (scrollableHeight <= 0) return;

					const scrollPercent = Math.round((scrollTop / scrollableHeight) * 100);

					// Only update if new max and valid
					if (!isNaN(scrollPercent) && scrollPercent > this.maxScrollDepth) {
						this.maxScrollDepth = Math.min(scrollPercent, 100); // Cap at 100%
					}
				}, 100); // Debounce 100ms
			}, { passive: true });
		},

		// ========== PAGE TRACKING ==========


		trackPageChanges() {
			// Track initial page
			this.trackPageView(window.location.href);

			// Track popstate (back/forward)
			window.addEventListener('popstate', () => {
				this.trackPageView(window.location.href);
			});

			// Track hash change
			window.addEventListener('hashchange', () => {
				this.trackPageView(window.location.href);
			});

			// Track pushState/replaceState (SPAs)
			const originalPushState = history.pushState;
			const originalReplaceState = history.replaceState;
			const self = this;

			history.pushState = function() {
				originalPushState.apply(this, arguments);
				self.trackPageView(window.location.href);
			};

			history.replaceState = function() {
				originalReplaceState.apply(this, arguments);
				self.trackPageView(window.location.href);
			};
		},


		trackPageView(pageUrl) {

			if (this.lastPageUrl === pageUrl) return;

			// DUPLICATE PREVENTION: Skip if we're already tracking this page
			if (this._trackingInProgress) {
				console.warn('Cnvrse: trackPageView already in progress, skipping');
				return;
			}
			this._trackingInProgress = true;

			this.lastPageUrl = pageUrl;
			sessionStorage.setItem('cnvrse_last_page', pageUrl);

			// SAFETY: If visitorId is somehow null, try to get/create it now
			if (!this.visitorId) {
				this.visitorId = this.getOrCreateVisitorId();
			}


			// Collect client-side data
			const clientData = this.collectClientData();

			// Fire and forget - visitor_id already in cookie, navigation safe
			apiPost('page-view', Object.assign({
				current_page: pageUrl,
				page_title: document.title,
				visitor_id: this.visitorId,
				referrer: document.referrer || ''
			}, clientData))
			.then(response => {
				if (!response.ok) {
					throw new Error('HTTP ' + response.status);
				}
				return response.json();
			})
			.then(data => {

				if (data.conversation_id) {
					this.conversationId = data.conversation_id;
					sessionStorage.setItem('cnvrse_conversation_id', data.conversation_id);
				}

				// Always-on: Check if widget should render (status may have changed)
				if (data.widget_enabled === true && !window.CnvrseWidgetRendered) {
					window.CnvrseWidgetRendered = true;
					// Trigger widget render if core is ready
					if (window.CnvrseWidgetCore && window.CnvrseWidgetCore.init) {
						var phpConfig = window.cnvrseConfig || window.cnvrseChat;
						if (phpConfig) {
							var config = window.CnvrseUtils.buildWidgetConfig(phpConfig);
							window.CnvrseWidgetCore.init(config, window.CnvrseWidgetCore.adapter);
						}
					}
				}
			})
			.catch(() => {
				// Silently ignore page view failures
			})
			.finally(() => {
				// Allow future tracking
				this._trackingInProgress = false;
			});
		},

		// ========== PRO-ONLY FEATURES ==========


		checkExistingTabSession() {
			const syncData = localStorage.getItem('cnvrse_conversation_sync');
			if (!syncData) return false;

			try {
				const data = JSON.parse(syncData);
				const age = Date.now() - new Date(data.created_at).getTime();

				// Use if less than 30 min old
				if (age < 30 * 60 * 1000) {
					if (data.conversation_id) {
						sessionStorage.setItem('cnvrse_conversation_id', data.conversation_id);
						this.conversationId = data.conversation_id;
					}
					if (data.session_id) {
						sessionStorage.setItem('cnvrse_session_id', data.session_id);
						this.sessionId = data.session_id;
					}
					return true;
				}
			} catch (e) {

			}
			return false;
		},


		setupCrossTabSync() {
			// Broadcast current session
			this.broadcastSession();

			// Listen for storage events
			window.addEventListener('storage', (e) => {
				if (e.key === 'cnvrse_conversation_sync' && e.newValue) {
					const data = JSON.parse(e.newValue);
					if (!this.conversationId && data.conversation_id) {
						sessionStorage.setItem('cnvrse_conversation_id', data.conversation_id);
						this.conversationId = data.conversation_id;
					}
				}

				if (e.key === 'cnvrse_last_activity') {
					this.lastActivityTime = parseInt(e.newValue);
				}
			});
		},


		broadcastSession() {
			const syncData = {
				conversation_id: this.conversationId,
				session_id: this.sessionId,
				visitor_id: this.visitorId,
				created_at: new Date().toISOString()
			};
			localStorage.setItem('cnvrse_conversation_sync', JSON.stringify(syncData));
		},

		// ========== PUBLIC API ==========


		getVisitorIdPublic() {
			return this.visitorId;
		},


		getSessionIdPublic() {
			return this.sessionId;
		},


		getConversationId() {
			return this.conversationId || sessionStorage.getItem('cnvrse_conversation_id');
		},


		chatStarted() {
			localStorage.setItem('cnvrse_has_chatted', 'true');

			if (this.conversationId) {
				this.broadcastSession();
			}
		},


		hasChattedBefore() {
			return localStorage.getItem('cnvrse_has_chatted') === 'true';
		},


		clearAllData() {
			// Clear JSON cookie
			this.setCookie(this.COOKIE_NAME, '', -1);

			// Clear site-specific visitor cookie
			this.setCookie(this.getVisitorCookieName(), '', -1);

			// Clear legacy generic cookie (cleanup)
			this.setCookie('cnvrse_vid', '', -1);

			// Clear localStorage - both site-specific and legacy keys
			localStorage.removeItem(this.COOKIE_NAME);
			localStorage.removeItem(this.getVisitorStorageKey()); // Site-specific
			localStorage.removeItem('cnvrse_visitor_id'); // Legacy generic
			localStorage.removeItem('cnvrse_conversation_sync');
			localStorage.removeItem('cnvrse_last_activity');
			localStorage.removeItem('cnvrse_has_chatted');

			// Clear sessionStorage
			sessionStorage.clear();

			// Reload page
			window.location.reload();
		}
	};

	// ========== INITIALIZE ==========

	// Guard against multiple initializations if script loads multiple times
	// Prevents duplicate API calls if script loads multiple times
	if (window.CnvrseVisitorTracking && window.CnvrseVisitorTracking._initialized) {
		console.warn('Cnvrse: Already initialized, skipping duplicate init');
	} else {
		CnvrseVisitor._initialized = true;

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', () => CnvrseVisitor.init());
		} else {
			CnvrseVisitor.init();
		}
	}

	// Expose globally
	window.CnvrseVisitorTracking = CnvrseVisitor;

	// GDPR delete function
	window.cnvrseDeleteMyData = () => {
		if (confirm('Are you sure you want to delete all your chat data from this browser?')) {
			CnvrseVisitor.clearAllData();
		}
	};

})();
