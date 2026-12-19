/**
 * Cnvrse Core - Shared Utilities
 *
 * @package Cnvrse
 * @since 2.0.0
 */
(function () {
	'use strict';

	window.CnvrseUtils     = window.CnvrseUtils || {};
	window.CnvrseConstants = window.CnvrseConstants || {};

	CnvrseConstants.STORAGE_KEYS = {
		VISITOR_ID: 'cnvrse_visitor_id',
		SESSION_ID: 'cnvrse_session_id',
		CONVERSATION_ID: 'cnvrse_conversation_id',
		SESSION_START: 'cnvrse_session_start',
		LAST_ACTIVITY: 'cnvrse_last_activity',
		LAST_PAGE: 'cnvrse_last_page',
		HAS_CHATTED: 'cnvrse_has_chatted'
	};

	CnvrseUtils.escapeHtml = function (str) {
		if ( ! str) {
			return '';
		}
		const div       = document.createElement( 'div' );
		div.textContent = str;
		return div.innerHTML;
	};

	CnvrseUtils.formatTime = function (dateString) {
		const date = new Date( dateString );
		const now  = new Date();
		const diff = now - date;

		if (diff < 60000) {
			return 'just now';
		}
		if (diff < 3600000) {
			const minutes = Math.floor( diff / 60000 );
			return minutes + ' min' + (minutes > 1 ? 's' : '') + ' ago';
		}
		if (diff < 86400000) {
			const hours = Math.floor( diff / 3600000 );
			return hours + ' hour' + (hours > 1 ? 's' : '') + ' ago';
		}
		return date.toLocaleDateString(
			'en-US',
			{
				month: 'short',
				day: 'numeric',
				year: date.getFullYear() !== now.getFullYear() ? 'numeric' : undefined
			}
		);
	};

	CnvrseUtils.debounce = function (func, wait) {
		let timeout;
		return function executedFunction(...args) {
			const later = () => {
				clearTimeout( timeout );
				func( ...args );
			};
			clearTimeout( timeout );
			timeout = setTimeout( later, wait );
		};
	};

	CnvrseUtils.formatAbsoluteTime = function (date) {
		const d = typeof date === 'string' ? new Date( date ) : date;
		return d.toLocaleTimeString(
			'en-US',
			{
				hour: 'numeric',
				minute: '2-digit',
				hour12: true
			}
		);
	};

	CnvrseUtils.getVisitorId = function (storageKey) {
		// Cookie: cnvrse_vid
		try {
			const nameEQ  = 'cnvrse_vid=';
			const cookies = document.cookie.split( ';' );
			for (let i = 0; i < cookies.length; i++) {
				let cookie = cookies[i].trim();
				if (cookie.indexOf( nameEQ ) === 0) {
					return cookie.substring( nameEQ.length );
				}
			}
		} catch (e) {
		}

		// CnvrseVisitor object
		if (window.CnvrseVisitor && window.CnvrseVisitor.visitorId) {
			return window.CnvrseVisitor.visitorId;
		}

		// Global from visitor.js
		if (window.cnvrseLiteVisitorId) {
			return window.cnvrseLiteVisitorId;
		}

		// Satellite mode storage
		if (storageKey) {
			try {
				var existing = localStorage.getItem( storageKey );
				if (existing) {
					return existing;
				}
				var newId = 'sat_' + Date.now() + '_' + Math.random().toString( 36 ).substr( 2, 9 );
				localStorage.setItem( storageKey, newId );
				return newId;
			} catch (e) {
				return 'tmp_' + Date.now() + '_' + Math.random().toString( 36 ).substr( 2, 9 );
			}
		}

		// Legacy JSON cookie
		try {
			const nameEQ  = 'cnvrse_v=';
			const cookies = document.cookie.split( ';' );
			for (let i = 0; i < cookies.length; i++) {
				let cookie = cookies[i].trim();
				if (cookie.indexOf( nameEQ ) === 0) {
					const data = JSON.parse( decodeURIComponent( cookie.substring( nameEQ.length ) ) );
					if (data && data.visitor_id) {
						return data.visitor_id;
					}
				}
			}
		} catch (e) {
		}

		// localStorage fallback
		try {
			const lsData = localStorage.getItem( 'cnvrse_v' );
			if (lsData) {
				const parsed = JSON.parse( lsData );
				if (parsed && parsed.visitor_id) {
					return parsed.visitor_id;
				}
			}
			const oldId = localStorage.getItem( 'cnvrse_visitor_id' );
			if (oldId) {
				return oldId;
			}
		} catch (e) {
		}

		return null;
	};

	CnvrseUtils.validateDependencies = function (deps) {
		for (var i = 0; i < deps.length; i++) {
			if ( ! window[deps[i]]) {
				return false;
			}
		}
		return true;
	};

	CnvrseUtils.buildWidgetConfig = function (userConfig, options) {
		options          = options || {};
		var widgetConfig = userConfig.widget || {};
		var textConfig   = userConfig.text || {};

		// Build teaser config with satellite text overrides
		var teaserConfig = {
			enabled: true,
			delay: 3000,
			autoHide: 10000,
			// Use satellite text overrides if provided, otherwise use defaults
			greeting: textConfig.teaserGreeting || 'Hi there 👋',
			message: textConfig.teaserMessage || 'Let us know if you have any questions, we are here to help.',
			// Button labels for teaser
			buttonTop: textConfig.teaserTop || 'Chat with Sales',
			buttonBottom: textConfig.teaserBottom || "I'm a Paying Customer & Need Help"
		};

		return {
			hub: userConfig.hub || '',
			siteKey: userConfig.siteKey || '',
			// Use satellite text overrides if provided
			title: textConfig.chatTitle || userConfig.title || 'Chat with us',
			subtitle: textConfig.chatSubtitle || userConfig.subtitle || 'We typically reply within minutes',
			welcomeMessage: textConfig.welcomeMessage || userConfig.welcomeMessage || 'Hello! How can we help you today?',
			agentName: userConfig.agentName || 'Support',
			agentPicture: userConfig.agentPicture || '',
			position: widgetConfig.position || userConfig.position || 'bottom-right',
			primaryColor: widgetConfig.color || userConfig.primaryColor || '#0073aa',
			isSatellite: options.isSatellite || false,
			teaser: teaserConfig
		};
	};

})();
