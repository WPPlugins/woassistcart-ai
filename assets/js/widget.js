/**
 * WoAssistCart AI — storefront widget.
 *
 * Vanilla JS. Renders structured API data with DOM APIs only.
 * Assistant text uses text nodes plus a restricted markdown subset (links, bold).
 * Product cards never come from HTML. Never assign innerHTML.
 */
(function () {
	'use strict';

	var STORAGE_KEY = 'woassistcart-ai.session.v1';
	var CHAT_PATH = 'M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z';
	var QA_ICONS = {
		search:
			'M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z',
		sparkles:
			'M12 3l1.2 3.6L17 8l-3.8 1.2L12 13l-1.2-3.8L7 8l3.8-1.4L12 3zm7 6l.7 2.1L22 12l-2.3.8L19 15l-.7-2.2L16 12l2.3-.9L19 9zM5 13l.7 2.1L8 16l-2.3.8L5 19l-.7-2.2L2 16l2.3-.9L5 13z',
		compare:
			'M10 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h5v2h2V1h-2v2zm0 15H5l5-6v6zm9-15h-5v2h5v13l-5-6v9h5c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2z',
		package:
			'M21 16.5c0 .38-.21.71-.53.88l-7.9 4.44c-.16.12-.36.18-.57.18s-.41-.06-.57-.18l-7.9-4.44A.99.99 0 0 1 3 16.5v-9c0-.38.21-.71.53-.88l7.9-4.44c.32-.18.7-.18 1.02 0l7.9 4.44c.32.17.53.5.53.88v9zM12 4.15 6.04 7.5 12 10.85 17.96 7.5 12 4.15z',
		dollar:
			'M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.3c.12 2.24 1.89 3.44 3.72 3.87V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.5-4.4z',
		help: 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z',
		cart: 'M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z',
		heart: 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z',
		chat: CHAT_PATH,
		link: 'M3.9 12c0-1.71 1.39-3.1 3.1-3.1h4V7H7c-2.76 0-5 2.24-5 5s2.24 5 5 5h4v-1.9H7c-1.71 0-3.1-1.39-3.1-3.1zM8 13h8v-2H8v2zm9-6h-4v1.9h4c1.71 0 3.1 1.39 3.1 3.1s-1.39 3.1-3.1 3.1h-4V17h4c2.76 0 5-2.24 5-5s-2.24-5-5-5z',
		mail: 'M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z',
		headset:
			'M12 1c-4.97 0-9 4.03-9 9v7c0 1.66 1.34 3 3 3h3v-8H5v-2c0-3.87 3.13-7 7-7s7 3.13 7 7v2h-4v8h3c1.66 0 3-1.34 3-3v-7c0-4.97-4.03-9-9-9z',
		bolt: 'M11 21h-1l1-7H7.5c-.88 0-.33-.75-.31-.78C10.31 8.27 11.5 3.5 11.5 3.5H13l-1 7h3.5c.4 0 .62.19.4.66L11 21z',
		thumbUp:
			'M1 21h4V9H1v12zm22-11c0-1.1-.9-2-2-2h-6.31l.95-4.57.03-.32c0-.41-.17-.79-.44-1.06L14.17 1 7.59 7.59C7.22 7.95 7 8.45 7 9v10c0 1.1.9 2 2 2h9c.83 0 1.54-.5 1.84-1.22l3.02-7.05c.09-.23.14-.47.14-.73v-2z',
		thumbDown:
			'M15 3H6c-.83 0-1.54.5-1.84 1.22l-3.02 7.05c-.09.23-.14.47-.14.73v2c0 1.1.9 2 2 2h6.31l-.95 4.57-.03.32c0 .41.17.79.44 1.06L9.83 23l6.59-6.59c.36-.36.58-.86.58-1.41V5c0-1.1-.9-2-2-2zm4 0v12h4V3h-4z',
	};
	var instanceId = 0;

	var assistants = [];

	function boot() {
		var roots = document.querySelectorAll('[data-woassistcart-ai-root]');
		for (var i = 0; i < roots.length; i++) {
			if (!roots[i].getAttribute('data-woassistcart-ai-ready')) {
				assistants.push(new Assistant(roots[i]));
			}
		}
	}

	function openAsk(productId) {
		var assistant = null;
		for (var i = 0; i < assistants.length; i++) {
			if (assistants[i].mode === 'floating') {
				assistant = assistants[i];
				break;
			}
		}
		if (!assistant && assistants.length) {
			assistant = assistants[0];
		}
		if (!assistant) {
			return;
		}
		assistant.root.setAttribute('data-woassistcart-ai-product-id', String(productId));
		assistant.root.setAttribute('data-woassistcart-ai-page', 'product');
		assistant.recsLoaded = false;
		assistant.toggle(true);
		assistant.applyComposerLabels();
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		var button = target && target.closest ? target.closest('[data-woassistcart-ai-ask]') : null;
		if (!button) {
			return;
		}
		event.preventDefault();
		var productId = parseInt(button.getAttribute('data-product-id') || '0', 10) || 0;
		if (productId > 0) {
			openAsk(productId);
		}
	});

	function dirFromCode(code) {
		return code === 'ar' ? 'rtl' : 'ltr';
	}

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (key) {
				var value = attrs[key];
				if (value === null || value === undefined || value === false) {
					return;
				}
				if (key === 'className') {
					node.className = value;
				} else if (key === 'text') {
					node.textContent = String(value);
				} else if (key === 'html') {
					return;
				} else if (0 === key.indexOf('on') && typeof value === 'function') {
					node.addEventListener(key.slice(2).toLowerCase(), value);
				} else if (key === 'dataset') {
					Object.keys(value).forEach(function (dataKey) {
						node.dataset[dataKey] = String(value[dataKey]);
					});
				} else {
					node.setAttribute(key, value === true ? '' : String(value));
				}
			});
		}
		if (children) {
			(Array.isArray(children) ? children : [children]).forEach(function (child) {
				if (child === null || child === undefined || child === false) {
					return;
				}
				node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
			});
		}
		return node;
	}

	function playLiveChime() {
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if (!Ctx) {
				return;
			}
			var ctx = playLiveChime.ctx || new Ctx();
			playLiveChime.ctx = ctx;
			if (ctx.state === 'suspended') {
				ctx.resume();
			}
			var now = ctx.currentTime;
			var osc = ctx.createOscillator();
			var gain = ctx.createGain();
			osc.type = 'sine';
			osc.frequency.setValueAtTime(740, now);
			gain.gain.setValueAtTime(0.0001, now);
			gain.gain.exponentialRampToValueAtTime(0.1, now + 0.02);
			gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.18);
			osc.connect(gain);
			gain.connect(ctx.destination);
			osc.start(now);
			osc.stop(now + 0.2);
		} catch (e) {
			/* audio is optional */
		}
	}

	function svgIcon(pathD) {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('width', '16');
		svg.setAttribute('height', '16');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('focusable', 'false');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		path.setAttribute('d', pathD);
		path.setAttribute('fill', 'currentColor');
		svg.appendChild(path);
		return svg;
	}

	function normalizeRestRoot(raw) {
		raw = String(raw || '').trim();
		if (!raw) {
			return '';
		}
		try {
			var url = new URL(raw, window.location.href);
			if (url.origin !== window.location.origin) {
				url.protocol = window.location.protocol;
				url.host = window.location.host;
			}
			return url.toString().replace(/\/$/, '');
		} catch (e) {
			return raw.replace(/\/$/, '');
		}
	}

	function safeUrl(url) {
		if (!url || typeof url !== 'string') {
			return '';
		}
		var trimmed = url.trim();
		if (!/^https?:\/\//i.test(trimmed)) {
			return '';
		}
		return trimmed;
	}

	function decodeText(value) {
		return String(value || '')
			.replace(/&amp;/g, '&')
			.replace(/&#(\d+);/g, function (_, n) {
				var code = parseInt(n, 10);
				return code ? String.fromCharCode(code) : _;
			})
			.replace(/&#x([0-9a-f]+);/gi, function (_, n) {
				var code = parseInt(n, 16);
				return code ? String.fromCharCode(code) : _;
			})
			.replace(/&quot;/g, '"')
			.replace(/&lt;/g, '<')
			.replace(/&gt;/g, '>');
	}

	function safeAccent(value) {
		var hex = String(value || '').trim();
		return /^#[0-9a-fA-F]{6}$/.test(hex) ? hex : '';
	}

	function textParagraphs(text) {
		var wrap = el('div', { className: 'woassistcart-ai-msg-text' });
		String(text || '')
			.split(/\n+/)
			.forEach(function (line) {
				if (line === '') {
					return;
				}
				wrap.appendChild(el('p', {}, formatInline(line)));
			});
		if (!wrap.childNodes.length) {
			wrap.appendChild(el('p', { text: '' }));
		}
		return wrap;
	}

	function formatInline(text) {
		var nodes = [];
		var source = String(text || '');
		var re = /\[([^\]]+)\]\(\s*<?([^)\s>]+)>?\s*(?:["'][^"']*["'])?\s*\)/g;
		var last = 0;
		var match;
		while ((match = re.exec(source)) !== null) {
			if (match.index > last) {
				appendEmphasis(nodes, source.slice(last, match.index));
			}
			var href = safeUrl(match[2]);
			if (href) {
				nodes.push(
					el(
						'a',
						{
							className: 'woassistcart-ai-msg-link',
							href: href,
							target: '_blank',
							rel: 'noopener noreferrer',
						},
						match[1]
					)
				);
			} else {
				appendEmphasis(nodes, match[1]);
			}
			last = match.index + match[0].length;
		}
		if (last < source.length) {
			appendEmphasis(nodes, source.slice(last));
		}
		if (!nodes.length) {
			nodes.push(document.createTextNode(source));
		}
		return nodes;
	}

	function appendEmphasis(nodes, text) {
		var re = /\*\*(.+?)\*\*/g;
		var last = 0;
		var match;
		while ((match = re.exec(text)) !== null) {
			if (match.index > last) {
				nodes.push(document.createTextNode(text.slice(last, match.index)));
			}
			nodes.push(el('strong', {}, match[1]));
			last = match.index + match[0].length;
		}
		if (last < text.length) {
			nodes.push(document.createTextNode(text.slice(last)));
		}
	}

	function normalizeOrders(ui) {
		if (ui && Array.isArray(ui.orders) && ui.orders.length) {
			return ui.orders;
		}
		if (ui && ui.order) {
			return [ui.order];
		}
		return [];
	}

	function narrativeForOrder(text, orders) {
		if (!orders || !orders.length) {
			return String(text || '');
		}
		var t = String(text || '').trim();
		if (t.length <= 140) {
			return t;
		}
		var closer = t.match(/(?:If you need|Would you like|Let me know|Need any)[^.!?]{0,120}[.!?]?\s*$/i);
		return closer ? closer[0].trim() : '';
	}

	function formatOrderDate(iso) {
		if (!iso) {
			return '';
		}
		var date = new Date(iso);
		if (isNaN(date.getTime())) {
			return String(iso);
		}
		try {
			return date.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
		} catch (e) {
			return String(iso);
		}
	}

	function orderStatusBadgeClass(status) {
		var slug = String(status || '').toLowerCase();
		if (/cancel|fail|refund|trash/.test(slug)) {
			return 'woassistcart-ai-badge--warn';
		}
		if (/complete|deliver|shipped/.test(slug)) {
			return 'woassistcart-ai-badge--ok';
		}
		return 'woassistcart-ai-badge--sale';
	}

	function shippingLine(shipping) {
		if (!shipping) {
			return '';
		}
		return [shipping.city, shipping.state, shipping.postcode, shipping.country].filter(Boolean).join(', ');
	}

	function narrativeForCards(text, products) {
		if (!products || !products.length) {
			return String(text || '');
		}
		var kept = [];
		String(text || '')
			.split(/\n/)
			.forEach(function (raw) {
				var line = raw.trim();
				if (!line) {
					if (kept.length && kept[kept.length - 1] !== '') {
						kept.push('');
					}
					return;
				}
				var cleaned = line
					.replace(/\[([^\]]+)\]\(\s*<?https?:\/\/[^)\s>]+>?\s*\)/gi, function (_, label) {
						return /view\s*product/i.test(label) ? '' : label;
					})
					.trim();
				if (!cleaned) {
					return;
				}
				if (/^\d+[.)]\s+/.test(cleaned)) {
					return;
				}
				if (/^[-*•](?:\s+|$)/.test(cleaned)) {
					return;
				}
				if (/^(?:\*\*)?(?:price|stock(?:\s*status)?|availability)(?:\*\*)?\s*:/i.test(cleaned)) {
					return;
				}
				kept.push(cleaned);
			});
		return kept.join('\n').replace(/\n{3,}/g, '\n\n').trim();
	}

	function readSession() {
		try {
			var raw = sessionStorage.getItem(STORAGE_KEY);
			return raw ? JSON.parse(raw) : null;
		} catch (e) {
			return null;
		}
	}

	function writeSession(session) {
		try {
			sessionStorage.setItem(STORAGE_KEY, JSON.stringify(session));
		} catch (e) {
			/* private mode */
		}
	}

	function isCookieAuthError(data, message) {
		if (data && data.code === 'rest_cookie_invalid_nonce') {
			return true;
		}
		return message === 'Cookie check failed' || (data && data.message === 'Cookie check failed');
	}

	function clearSession() {
		try {
			sessionStorage.removeItem(STORAGE_KEY);
		} catch (e) {
			/* ignore */
		}
	}

	function Assistant(root) {
		this.root = root;
		this.root.setAttribute('data-woassistcart-ai-ready', '1');
		this.id = 'woassistcart-ai-' + (++instanceId);
		this.mode = root.getAttribute('data-woassistcart-ai-mode') || 'inline';
		this.channel = root.getAttribute('data-woassistcart-ai-channel') || 'widget';
		this.restRoot = normalizeRestRoot(root.getAttribute('data-woassistcart-ai-rest') || this.bootRest());
		this.config = null;
		this.nonce = this.bootNonce();
		this.cartProof = '';
		this.uuid = '';
		this.token = '';
		this.busy = false;
		this.open = this.mode !== 'floating';
		this.selected = {};
		this.cartCount = 0;
		this.strings = {};
		this.panel = null;
		this.transcript = null;
		this.offlineBanner = null;
		this.form = null;
		this.input = null;
		this.voiceBtn = null;
		this.imageBtn = null;
		this.imageInput = null;
		this.recognition = null;
		this.listening = false;
		this.errorBox = null;
		this.errorTimer = null;
		this.cartBtn = null;
		this.cartBadge = null;
		this.liveChatBtn = null;
		this.wishlistBtn = null;
		this.wishlistView = null;
		this.wishlistViewOpen = false;
		this.wishlistState = null;
		this.wishlistIds = {};
		this.menuBtn = null;
		this.menuWrap = null;
		this.menuPanel = null;
		this.menuOpen = false;
		this.cartView = null;
		this.cartViewOpen = false;
		this.checkoutView = null;
		this.checkoutViewOpen = false;
		this.checkoutBusy = false;
		this.cartState = null;
		this.cartBusy = false;
		this.cartSyncIgnoreUntil = 0;
		this.cartRecsKey = '';
		this.cartRecs = [];
		this.cartRecsLoading = false;
		this.cartConfirm = null;
		this.storefrontBound = false;
		this.checkoutUrl = '';
		this.cartUrl = '';
		this.compareBar = null;
		this.sharedCompareRan = false;
		this.variationPickerSeq = 0;
		this.launcher = null;
		this.invite = null;
		this.inviteTimer = null;
		this.inviteScroll = null;
		this.headerMark = null;
		this.lastFocus = null;
		this.recsLoaded = false;
		this.responseLang = '';
		this.demoRan = false;
		this.pendingDemo = '';
		this.liveChat = '';
		this.liveAfter = 0;
		this.liveTimer = null;
		this.liveSeen = {};
		this.livePrimed = false;
		this.lastUserText = '';
		this.buildShell();
		this.start();
	}

	Assistant.prototype.bootRest = function () {
		if (window.woassistcartAiBoot && window.woassistcartAiBoot.restRoot) {
			return normalizeRestRoot(window.woassistcartAiBoot.restRoot);
		}
		return '';
	};

	Assistant.prototype.bootNonce = function () {
		if (window.woassistcartAiBoot && typeof window.woassistcartAiBoot.nonce === 'string') {
			return window.woassistcartAiBoot.nonce;
		}
		return '';
	};

	Assistant.prototype.fallbackCode = function () {
		var language = this.config && this.config.language ? this.config.language : {};
		if (this.responseLang) {
			return String(this.responseLang);
		}
		if (language.code && language.code !== 'auto') {
			return String(language.code);
		}
		if (language.resolved) {
			return String(language.resolved);
		}
		return 'en';
	};

	Assistant.prototype.fallbackText = function (type) {
		var map = this.config && this.config.fallbackMessages ? this.config.fallbackMessages : {};
		var code = this.fallbackCode();
		if (map[code] && map[code][type]) {
			return map[code][type];
		}
		if (map.en && map.en[type]) {
			return map.en[type];
		}
		return '';
	};

	Assistant.prototype.t = function (key, fallback) {
		var types = {
			unavailable: 'ai_unavailable',
			aiUnavailable: 'ai_unavailable',
			error: 'error',
		};
		if (types[key]) {
			var resolved = this.fallbackText(types[key]);
			if (resolved) {
				return resolved;
			}
		}
		if (this.strings[key]) {
			return this.strings[key];
		}
		return fallback || key;
	};

	Assistant.prototype.buildShell = function () {
		var self = this;
		var title = this.root.getAttribute('data-woassistcart-ai-title') || '';

		if (this.mode === 'floating') {
			this.launcher = el(
				'button',
				{
					className: 'woassistcart-ai-launcher',
					type: 'button',
					'aria-expanded': 'false',
					'aria-controls': this.id + '-panel',
					'aria-label': this.t('open', 'Open shopping assistant'),
					onClick: function () {
						self.toggle(true);
					},
				},
				[
					svgIcon(
						'M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12z'
					),
				]
			);
			this.root.appendChild(this.launcher);
		}

		this.panel = el('div', {
			className: 'woassistcart-ai-panel',
			id: this.id + '-panel',
			role: this.mode === 'floating' ? 'dialog' : 'region',
			'aria-modal': this.mode === 'floating' ? 'true' : 'false',
			'aria-labelledby': this.id + '-title',
		});

		if (this.mode === 'floating') {
			this.panel.hidden = true;
		}

		var closeBtn =
			this.mode === 'floating'
				? el(
						'button',
						{
							className: 'woassistcart-ai-icon-btn',
							type: 'button',
							'aria-label': this.t('close', 'Close shopping assistant'),
							onClick: function () {
								self.toggle(false);
							},
						},
						svgIcon(
							'M18.3 5.71 12 12.01 5.7 5.7 4.29 7.11 10.59 13.4 4.29 19.7 5.7 21.11 12 14.83 18.3 21.11 19.71 19.7 13.41 13.4 19.71 7.11z'
						)
				  )
				: null;

		this.cartBadge = el('span', { className: 'woassistcart-ai-header-cart-badge', hidden: true });
		this.searchBtn = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-header-search',
				type: 'button',
				'aria-label': this.t('searchOpen', 'Search products'),
				title: this.t('searchOpen', 'Search products'),
				'aria-expanded': 'false',
				'aria-controls': this.id + '-search',
				hidden: true,
				onClick: function () {
					self.setMenuOpen(false);
					self.setSearchOpen(true);
				},
			},
			svgIcon(QA_ICONS.search)
		);
		this.cartBtn = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-header-cart',
				type: 'button',
				'aria-label': this.t('viewCart', 'View cart'),
				'aria-pressed': 'false',
				'aria-expanded': 'false',
				'aria-controls': this.id + '-cart',
				hidden: true,
				onClick: function () {
					self.setMenuOpen(false);
					self.setCartViewOpen(!self.cartViewOpen);
				},
			},
			[svgIcon(QA_ICONS.cart), this.cartBadge]
		);
		this.liveChatBtn = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-header-live-chat',
				type: 'button',
				'aria-label': this.t('liveChat', 'Chat with a person'),
				title: this.t('liveChat', 'Chat with a person'),
				hidden: true,
				onClick: function () {
					self.setMenuOpen(false);
					self.startLiveChat();
				},
			},
			svgIcon(QA_ICONS.headset)
		);
		this.wishlistBtn = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-header-wishlist',
				type: 'button',
				'aria-label': this.t('viewWishlist', 'View wishlist'),
				'aria-pressed': 'false',
				'aria-expanded': 'false',
				'aria-controls': this.id + '-wishlist',
				hidden: true,
				onClick: function () {
					self.setMenuOpen(false);
					self.setWishlistViewOpen(!self.wishlistViewOpen);
				},
			},
			svgIcon(QA_ICONS.heart)
		);

		this.whatsappMenuItem = el(
			'a',
			{
				className: 'woassistcart-ai-header-menu-item woassistcart-ai-whatsapp-menu',
				role: 'menuitem',
				href: '#',
				target: '_blank',
				rel: 'noopener noreferrer',
				hidden: true,
			},
			[
				el('span', { className: 'woassistcart-ai-header-menu-item-icon', 'aria-hidden': 'true' }, [
					svgIcon(QA_ICONS.mail),
				]),
				el('span', { className: 'woassistcart-ai-header-menu-item-copy' }, [
					el('span', {
						className: 'woassistcart-ai-header-menu-item-label woassistcart-ai-whatsapp-menu-label',
						text: this.t('whatsapp', 'Continue on WhatsApp'),
					}),
					el('span', {
						className: 'woassistcart-ai-header-menu-item-help woassistcart-ai-whatsapp-menu-help',
						text: this.t('whatsappHelp', 'Open WhatsApp with a message to this store.'),
					}),
				]),
			]
		);

		this.telegramMenuItem = el(
			'a',
			{
				className: 'woassistcart-ai-header-menu-item woassistcart-ai-telegram-menu',
				role: 'menuitem',
				href: '#',
				target: '_blank',
				rel: 'noopener noreferrer',
				hidden: true,
			},
			[
				el('span', { className: 'woassistcart-ai-header-menu-item-icon', 'aria-hidden': 'true' }, [
					svgIcon(QA_ICONS.mail),
				]),
				el('span', { className: 'woassistcart-ai-header-menu-item-copy' }, [
					el('span', {
						className: 'woassistcart-ai-header-menu-item-label woassistcart-ai-telegram-menu-label',
						text: this.t('telegram', 'Continue on Telegram'),
					}),
					el('span', {
						className: 'woassistcart-ai-header-menu-item-help woassistcart-ai-telegram-menu-help',
						text: this.t('telegramHelp', 'Open Telegram with a message to this store.'),
					}),
				]),
			]
		);

		this.handoffMenuItem = el(
			'button',
			{
				type: 'button',
				className: 'woassistcart-ai-header-menu-item woassistcart-ai-handoff-menu',
				role: 'menuitem',
				hidden: true,
				onClick: function () {
					self.setMenuOpen(false);
					self.showHandoffForm();
				},
			},
			[
				el('span', { className: 'woassistcart-ai-header-menu-item-icon', 'aria-hidden': 'true' }, [
					svgIcon(QA_ICONS.mail),
				]),
				el('span', { className: 'woassistcart-ai-header-menu-item-copy' }, [
					el('span', {
						className: 'woassistcart-ai-header-menu-item-label woassistcart-ai-handoff-menu-label',
						text: this.t('talkToPerson', 'Talk to a person'),
					}),
					el('span', {
						className: 'woassistcart-ai-header-menu-item-help woassistcart-ai-handoff-menu-help',
						text: this.t('talkToPersonHelp', 'Send your question to the store team by email.'),
					}),
				]),
			]
		);

		this.clearChatLabel = el('span', {
			className: 'woassistcart-ai-header-menu-item-label',
			text: this.t('clearChat', 'Clear chat'),
		});
		this.clearChatHelp = el('span', {
			className: 'woassistcart-ai-header-menu-item-help',
			text: this.t('clearChatHelp', 'Resets your chat and improves responses.'),
		});

		this.menuPanel = el(
			'div',
			{
				className: 'woassistcart-ai-header-menu-panel',
				id: this.id + '-menu',
				role: 'menu',
				hidden: true,
			},
			[
				this.whatsappMenuItem,
				this.telegramMenuItem,
				this.handoffMenuItem,
				el(
					'button',
					{
						type: 'button',
						className: 'woassistcart-ai-header-menu-item',
						role: 'menuitem',
						onClick: function () {
							self.clearChat();
						},
					},
					[
						el('span', { className: 'woassistcart-ai-header-menu-item-icon', 'aria-hidden': 'true' }, [
							svgIcon(
								'M18.3 5.71 12 12.01 5.7 5.7 4.29 7.11 10.59 13.4 4.29 19.7 5.7 21.11 12 14.83 18.3 21.11 19.71 19.7 13.41 13.4 19.71 7.11z'
							),
						]),
						el('span', { className: 'woassistcart-ai-header-menu-item-copy' }, [
							this.clearChatLabel,
							this.clearChatHelp,
						]),
					]
				),
			]
		);

		this.menuBtn = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-header-menu-btn',
				type: 'button',
				'aria-label': this.t('chatMenu', 'Chat options'),
				'aria-haspopup': 'menu',
				'aria-expanded': 'false',
				'aria-controls': this.id + '-menu',
				onClick: function (event) {
					event.stopPropagation();
					if (!self.menuOpen) {
						self.setCartViewOpen(false, { skipFocus: true });
					}
					self.setMenuOpen(!self.menuOpen);
				},
			},
			svgIcon(
				'M12 8c1.1 0 2-.9 2-2s-.9-2-2-2-2 .9-2 2 .9 2 2 2zm0 2c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2zm0 6c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2z'
			)
		);

		this.menuWrap = el('div', { className: 'woassistcart-ai-header-menu' }, [this.menuBtn, this.menuPanel]);

		this.headerMark = el('div', { className: 'woassistcart-ai-header-mark', 'aria-hidden': 'true' }, [
			svgIcon(CHAT_PATH),
		]);

		this.disclosure = el('p', { className: 'woassistcart-ai-disclosure', hidden: true });

		var header = el('div', { className: 'woassistcart-ai-header' }, [
			this.headerMark,
			el('div', { className: 'woassistcart-ai-header-copy' }, [
				el('h2', { className: 'woassistcart-ai-title', id: this.id + '-title', text: title || 'WoAssistCart AI' }),
				this.disclosure,
			]),
			el('div', { className: 'woassistcart-ai-header-actions' }, [this.searchBtn, this.wishlistBtn, this.cartBtn, this.liveChatBtn, this.menuWrap, closeBtn].filter(Boolean)),
		]);

		this.transcript = el('div', {
			className: 'woassistcart-ai-transcript',
			id: this.id + '-log',
			role: 'log',
			'aria-live': 'polite',
			'aria-relevant': 'additions',
		});

		this.cartView = el('div', {
			className: 'woassistcart-ai-cart-view',
			id: this.id + '-cart',
			hidden: true,
			role: 'region',
			'aria-labelledby': this.id + '-cart-title',
			'aria-busy': 'false',
		});

		this.checkoutView = el('div', {
			className: 'woassistcart-ai-checkout-view',
			id: this.id + '-checkout',
			hidden: true,
			role: 'region',
			'aria-labelledby': this.id + '-checkout-title',
			'aria-busy': 'false',
		});

		this.wishlistView = el('div', {
			className: 'woassistcart-ai-wishlist-view',
			id: this.id + '-wishlist',
			hidden: true,
			role: 'region',
			'aria-labelledby': this.id + '-wishlist-title',
			'aria-busy': 'false',
		});

		this.errorBox = el('div', { className: 'woassistcart-ai-error', role: 'alert', hidden: true });

		this.input = el('textarea', {
			id: this.id + '-input',
			rows: '1',
			maxlength: '1000',
			enterkeyhint: 'send',
		});

		this.input.addEventListener('keydown', function (event) {
			if (event.key === 'Enter' && !event.shiftKey) {
				event.preventDefault();
				self.submit();
			}
		});
		this.input.addEventListener('input', function () {
			self.resizeComposer();
		});

		this.sendBtn = el(
			'button',
			{ className: 'woassistcart-ai-btn woassistcart-ai-btn-primary', type: 'submit' },
			this.t('send', 'Send')
		);

		this.voiceBtn = el(
			'button',
			{
				className: 'woassistcart-ai-btn woassistcart-ai-composer-icon',
				type: 'button',
				hidden: true,
				'aria-pressed': 'false',
			},
			[svgIcon('M12 14a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v5a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2z')]
		);
		this.voiceBtn.addEventListener('click', function () {
			self.toggleVoice();
		});

		this.imageInput = el('input', {
			type: 'file',
			accept: 'image/jpeg,image/png,image/webp',
			hidden: true,
		});
		this.imageInput.addEventListener('change', function () {
			self.searchImage();
		});

		this.imageBtn = el(
			'button',
			{
				className: 'woassistcart-ai-btn woassistcart-ai-composer-icon',
				type: 'button',
				hidden: true,
			},
			[svgIcon('M21 19V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2zM8.5 13.5l2.5 3.01L14.5 12l4.5 6H5l3.5-4.5z')]
		);
		this.imageBtn.addEventListener('click', function () {
			if (self.busy) {
				return;
			}
			self.imageInput.value = '';
			self.imageInput.click();
		});

		this.form = el('form', { className: 'woassistcart-ai-composer' }, [
			this.voiceBtn,
			this.imageBtn,
			this.imageInput,
			el('div', { className: 'woassistcart-ai-composer-field' }, [this.input, this.sendBtn]),
		]);
		this.form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.submit();
		});

		this.handoffForm = this.buildHandoffForm();
		this.orderRequestForm = this.buildOrderRequestForm();
		this.leadForm = this.buildLeadForm();
		this.consentForm = this.buildConsentForm();

		this.compareBar = el('div', { className: 'woassistcart-ai-compare-bar', hidden: true });

		this.privacy = el('p', { className: 'woassistcart-ai-privacy', hidden: true });
		this.quickBar = el('div', {
			className: 'woassistcart-ai-quick-actions',
			role: 'group',
			hidden: true,
		});
		this.browseBar = el('div', {
			className: 'woassistcart-ai-browse',
			role: 'group',
		});
		this.browsePrev = el(
			'button',
			{
				className: 'woassistcart-ai-browse-nav-btn',
				type: 'button',
				'aria-label': this.t('browsePrev', 'Previous'),
			},
			[svgIcon('M15.41 7.41 14 6l-6 6 6 6 1.41-1.41L10.83 12z')]
		);
		this.browseNext = el(
			'button',
			{
				className: 'woassistcart-ai-browse-nav-btn',
				type: 'button',
				'aria-label': this.t('browseNext', 'Next'),
			},
			[svgIcon('M10 6 8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z')]
		);
		this.browseNav = el('div', { className: 'woassistcart-ai-browse-nav', hidden: true }, [
			this.browsePrev,
			this.browseBar,
			this.browseNext,
		]);
		this.browsePrev.addEventListener('click', function () {
			self.scrollBrowse(-1);
		});
		this.browseNext.addEventListener('click', function () {
			self.scrollBrowse(1);
		});
		this.browseBar.addEventListener('scroll', function () {
			self.updateBrowseNav();
		});
		window.addEventListener('resize', function () {
			self.updateBrowseNav();
		});

		this.offlineBanner = el('div', {
			className: 'woassistcart-ai-offline',
			hidden: true,
			role: 'status',
		});

		this.panel.appendChild(header);
		this.panel.appendChild(this.offlineBanner);
		this.panel.appendChild(this.transcript);
		this.panel.appendChild(this.cartView);
		this.panel.appendChild(this.checkoutView);
		this.panel.appendChild(this.wishlistView);
		this.panel.appendChild(this.compareBar);
		this.panel.appendChild(this.errorBox);
		this.panel.appendChild(this.privacy);
		this.panel.appendChild(this.browseNav);
		this.panel.appendChild(this.quickBar);
		this.panel.appendChild(this.handoffForm);
		this.panel.appendChild(this.orderRequestForm);
		this.panel.appendChild(this.leadForm);
		this.panel.appendChild(this.consentForm);
		this.panel.appendChild(this.form);
		this.resizeComposer();
		this.root.appendChild(this.panel);

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && self.menuOpen) {
				event.preventDefault();
				self.setMenuOpen(false);
				return;
			}
			if (event.key === 'Escape' && self.checkoutViewOpen) {
				event.preventDefault();
				self.setCheckoutViewOpen(false);
				return;
			}
			if (event.key === 'Escape' && self.wishlistViewOpen) {
				event.preventDefault();
				self.setWishlistViewOpen(false);
				return;
			}
			if (event.key === 'Escape' && self.cartViewOpen) {
				event.preventDefault();
				self.setCartViewOpen(false);
				return;
			}
			if (event.key === 'Escape' && self.mode === 'floating' && self.open) {
				self.toggle(false);
			}
			if (event.key === 'Tab' && self.mode === 'floating' && self.open) {
				self.trapFocus(event);
			}
		});

		document.addEventListener('click', function (event) {
			if (!self.menuOpen || !self.menuWrap) {
				return;
			}
			if (self.menuWrap.contains(event.target)) {
				return;
			}
			self.setMenuOpen(false);
		});
	};

	Assistant.prototype.start = function () {
		var self = this;
		this.setBusy(true);
		this.request('GET', '/config')
			.then(function (config) {
				self.config = config || {};
				if (config.nonce) {
					self.nonce = config.nonce;
				}
				if (config.cartProof) {
					self.cartProof = config.cartProof;
				}
				self.strings = config.strings || {};
				self.applyConfig();
				self.bindPriceRefresh();
				if (self.open) {
					self.startPriceRefresh();
				}
				if (!config.enabled) {
					self.showUnavailable();
					return;
				}
				self.restoreSession();
				self.resumeLiveChat();
				self.showGreeting();
				self.showOfflineHours();
				self.rememberCurrentProduct();
				self.maybeOpenSharedCompare();
				self.setupInvite();
				self.bindStorefrontCartEvents();
				self.refreshCart();
				if (self.open) {
					self.maybeLoadRecommendations();
				}
			})
			.catch(function () {
				self.showError(self.t('unavailable', 'The assistant is unavailable right now.'));
			})
			.then(function () {
				self.setBusy(false);
				self.maybeRunDemo();
			});
	};

	Assistant.prototype.maybeRunDemo = function () {
		var boot = window.woassistcartAiBoot || {};
		var question = '';
		var params;
		if (this.demoRan || window.woassistcartAiDemoStarted || !boot.demoAllowed || !this.config || !this.config.enabled || !this.input) {
			return;
		}
		try {
			params = new URLSearchParams(window.location.search);
			question = String(params.get('woassistcart_ai_demo') || '').trim();
		} catch (e) {
			return;
		}
		if (!question) {
			return;
		}
		if (question.length > 200) {
			question = question.slice(0, 200);
		}
		this.demoRan = true;
		window.woassistcartAiDemoStarted = true;
		try {
			params.delete('woassistcart_ai_demo');
			var next = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
			window.history.replaceState({}, document.title, next);
		} catch (err) {
			/* ignore */
		}
		this.toggle(true);
		if (this.consentPending()) {
			this.pendingDemo = question;
			return;
		}
		this.input.value = question;
		this.submit();
	};

	Assistant.prototype.applyConfig = function () {
		var title = this.t('title', 'WoAssistCart AI');
		var heading = this.panel.querySelector('.woassistcart-ai-title');
		if (heading) {
			heading.textContent = title;
		}
		if (this.launcher) {
			this.launcher.setAttribute('aria-label', this.t('open', 'Open shopping assistant'));
		}
		this.applyComposerLabels();
		this.applyDisclosure();
		this.syncVoiceImage();
		this.sendBtn.textContent = this.t('send', 'Send');
		var max = this.config.limits && this.config.limits.max_message_length;
		if (max) {
			this.input.setAttribute('maxlength', String(max));
		}
		if (this.config.appearance) {
			this.applyDarkMode(this.config.appearance);
			this.applyColors(this.config.appearance);
		}
		this.applyAvatar();
		this.applyLauncherIcon();
		this.applyCartButton();
		this.applyLiveChatButton();
		this.applyWishlistButton();
		if (this.wishlistEnabled()) {
			this.refreshWishlist();
		}
		if (this.menuBtn) {
			this.menuBtn.setAttribute('aria-label', this.t('chatMenu', 'Chat options'));
		}
		if (this.clearChatLabel) {
			this.clearChatLabel.textContent = this.t('clearChat', 'Clear chat');
		}
		if (this.clearChatHelp) {
			this.clearChatHelp.textContent = this.t(
				'clearChatHelp',
				'Resets your chat and improves responses.'
			);
		}
		this.applyLiveChatButton();
		this.syncChannelLinks();
		if (this.handoffMenuItem) {
			this.handoffMenuItem.hidden = !this.handoffEnabled();
			var handoffLabel = this.handoffMenuItem.querySelector('.woassistcart-ai-handoff-menu-label');
			var handoffHelp = this.handoffMenuItem.querySelector('.woassistcart-ai-handoff-menu-help');
			if (handoffLabel) {
				handoffLabel.textContent = this.t('talkToPerson', 'Talk to a person');
			}
			if (handoffHelp) {
				handoffHelp.textContent = this.t(
					'talkToPersonHelp',
					'Send your question to the store team by email.'
				);
			}
		}
		this.syncHandoffFormCopy();
		this.syncLeadFormCopy();
		this.syncConsentCopy();
		this.maybeShowConsent();
		this.maybeShowLeadForm();
		this.applyDisclosure();
		this.renderBrowse();
		this.renderQuickActions();
		this.syncComposerDir();
		this.syncNlSearch();
	};

	Assistant.prototype.applyDisclosure = function () {
		var enabled = !!(this.config && this.config.features && this.config.features.disclosure === true);
		var text = enabled ? this.t('disclosure', '') : '';
		if (this.disclosure) {
			this.disclosure.hidden = !text;
			this.disclosure.textContent = text;
		}
		if (this.privacy) {
			this.privacy.hidden = true;
			this.privacy.textContent = '';
		}
	};

	Assistant.prototype.applyComposerLabels = function () {
		if (!this.input) {
			return;
		}
		var ask = this.root.getAttribute('data-woassistcart-ai-page') === 'product';
		var label = ask
			? this.t('askProductPlaceholder', 'Ask about this product…')
			: this.t('placeholder', 'Ask about products…');
		this.input.setAttribute('placeholder', label);
		this.input.setAttribute('aria-label', label);
	};

	Assistant.prototype.syncComposerDir = function (dir) {
		if (!this.input) {
			return;
		}
		var language = this.config && this.config.language ? this.config.language : {};
		var rtl = dir === 'rtl' || !!language.rtl;
		this.input.setAttribute('dir', rtl ? 'rtl' : 'auto');
	};

	Assistant.prototype.applyDarkMode = function (appearance) {
		var self = this;
		if (!this.root) {
			return;
		}
		var mode = appearance && appearance.darkMode ? String(appearance.darkMode) : 'off';
		var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
		var dark = mode === 'on' || (mode === 'auto' && media && media.matches);
		this.root.classList.toggle('woassistcart-ai--dark', !!dark);
		if (mode === 'auto' && media && !this.darkModeWatch) {
			this.darkModeWatch = true;
			var onChange = function () {
				if (!self.config || !self.config.appearance) {
					return;
				}
				self.applyDarkMode(self.config.appearance);
				self.applyColors(self.config.appearance);
			};
			if (media.addEventListener) {
				media.addEventListener('change', onChange);
			} else if (media.addListener) {
				media.addListener(onChange);
			}
		}
	};

	Assistant.prototype.applyColors = function (appearance) {
		if (!appearance || !this.root) {
			return;
		}
		var dark = this.root.classList.contains('woassistcart-ai--dark');
		var map = {
			'--woassistcart-ai-accent': appearance.accent,
			'--woassistcart-ai-user': appearance.user,
			'--woassistcart-ai-user-text': appearance.userText,
			'--woassistcart-ai-assistant': appearance.assistant,
			'--woassistcart-ai-assistant-text': appearance.assistantText,
			'--woassistcart-ai-send': appearance.send,
			'--woassistcart-ai-send-text': appearance.sendText,
			'--woassistcart-ai-launcher': appearance.launcher,
			'--woassistcart-ai-launcher-icon': appearance.launcherIcon,
		};
		Object.keys(map).forEach(function (prop) {
			if (dark && prop === '--woassistcart-ai-assistant' && !appearance.assistantCustom) {
				this.root.style.removeProperty(prop);
				return;
			}
			if (dark && prop === '--woassistcart-ai-assistant-text' && !appearance.assistantTextCustom) {
				this.root.style.removeProperty(prop);
				return;
			}
			var hex = safeAccent(map[prop]);
			if (hex) {
				this.root.style.setProperty(prop, hex);
			}
		}, this);
	};

	Assistant.prototype.applyAvatar = function () {
		if (!this.headerMark) {
			return;
		}
		var url =
			this.config && this.config.appearance && this.config.appearance.avatar
				? safeUrl(this.config.appearance.avatar)
				: '';
		this.headerMark.replaceChildren();
		if (url) {
			var img = el('img', { className: 'woassistcart-ai-header-avatar', alt: '' });
			img.src = url;
			this.headerMark.appendChild(img);
			this.headerMark.classList.add('has-avatar');
		} else {
			this.headerMark.appendChild(svgIcon(CHAT_PATH));
			this.headerMark.classList.remove('has-avatar');
		}
	};

	Assistant.prototype.applyLauncherIcon = function () {
		if (!this.launcher) {
			return;
		}
		var url =
			this.config && this.config.appearance && this.config.appearance.launcherImage
				? safeUrl(this.config.appearance.launcherImage)
				: '';
		var badge = this.launcher.querySelector('.woassistcart-ai-launcher-badge');
		this.launcher.replaceChildren();
		if (url) {
			var img = el('img', { className: 'woassistcart-ai-launcher-image', alt: '' });
			img.src = url;
			this.launcher.appendChild(img);
			this.launcher.classList.add('has-custom-icon');
		} else {
			this.launcher.appendChild(
				svgIcon(
					'M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12z'
				)
			);
			this.launcher.classList.remove('has-custom-icon');
		}
		if (badge) {
			this.launcher.appendChild(badge);
		}
	};

	Assistant.prototype.showUnavailable = function () {
		this.form.hidden = true;
		if (this.quickBar) {
			this.quickBar.hidden = true;
		}
		if (this.cartBtn) {
			this.cartBtn.hidden = true;
		}
		if (this.liveChatBtn) {
			this.liveChatBtn.hidden = true;
		}
		if (this.wishlistBtn) {
			this.wishlistBtn.hidden = true;
		}
		if (this.searchBtn) {
			this.searchBtn.hidden = true;
		}
		if (this.cartView) {
			this.cartView.hidden = true;
			this.cartViewOpen = false;
		}
		if (this.checkoutView) {
			this.checkoutView.hidden = true;
			this.checkoutViewOpen = false;
		}
		if (this.wishlistView) {
			this.wishlistView.hidden = true;
			this.wishlistViewOpen = false;
		}
		this.transcript.appendChild(
			el('div', { className: 'woassistcart-ai-status', text: this.t('unavailable', 'The assistant is unavailable right now.') })
		);
	};

	Assistant.prototype.inviteState = function () {
		try {
			return window.sessionStorage.getItem('woassistcart-ai.invite.v1') || '';
		} catch (e) {
			return '';
		}
	};

	Assistant.prototype.rememberInvite = function (value) {
		try {
			window.sessionStorage.setItem('woassistcart-ai.invite.v1', value);
		} catch (e) {
			/* ignore */
		}
	};

	Assistant.prototype.inviteMessage = function () {
		var invite = this.config && this.config.invite ? this.config.invite : {};
		if (invite.message) {
			return String(invite.message);
		}
		if (this.root.getAttribute('data-woassistcart-ai-page') === 'product') {
			return this.t('inviteProduct', 'Questions about this product? Ask the shopping assistant.');
		}
		return this.t('invite', 'Need help finding a product? Ask the shopping assistant.');
	};

	Assistant.prototype.setupInvite = function () {
		var self = this;
		var invite = this.config && this.config.invite ? this.config.invite : {};
		if (this.mode !== 'floating' || !invite.enabled || this.open || this.inviteState() === 'dismissed') {
			return;
		}

		var delay = parseInt(invite.delay, 10);
		if (isNaN(delay) || delay < 0) {
			delay = 8;
		}
		var scrollAt = parseInt(invite.scroll, 10);
		if (isNaN(scrollAt) || scrollAt < 0) {
			scrollAt = 0;
		}
		var onProduct = this.root.getAttribute('data-woassistcart-ai-page') === 'product' && invite.product !== false;
		var wait = delay;
		if (onProduct) {
			wait = delay > 0 ? Math.min(delay, 4) : 4;
		}

		if (wait > 0 || onProduct) {
			this.inviteTimer = window.setTimeout(function () {
				self.showInvite();
			}, Math.max(wait, onProduct ? 2 : wait) * 1000);
		}

		if (scrollAt > 0) {
			this.inviteScroll = function () {
				var doc = document.documentElement;
				var max = Math.max(doc.scrollHeight, document.body ? document.body.scrollHeight : 0) - window.innerHeight;
				if (max <= 0) {
					return;
				}
				if ((window.scrollY / max) * 100 >= scrollAt) {
					self.showInvite();
				}
			};
			window.addEventListener('scroll', this.inviteScroll, { passive: true });
		}
	};

	Assistant.prototype.showInvite = function () {
		var self = this;
		if (this.invite || this.open || this.mode !== 'floating' || this.inviteState() === 'dismissed') {
			return;
		}
		this.hideInvite(false);

		var text = el('button', {
			className: 'woassistcart-ai-invite-text',
			type: 'button',
			text: this.inviteMessage(),
			onClick: function () {
				self.hideInvite(true);
				self.toggle(true);
			},
		});
		var dismiss = el('button', {
			className: 'woassistcart-ai-invite-dismiss',
			type: 'button',
			'aria-label': this.t('inviteDismiss', 'Dismiss invitation'),
			text: '×',
			onClick: function (event) {
				event.preventDefault();
				event.stopPropagation();
				self.hideInvite(true);
			},
		});
		this.invite = el(
			'div',
			{
				className: 'woassistcart-ai-invite',
				role: 'status',
			},
			[text, dismiss]
		);
		this.root.appendChild(this.invite);
		this.rememberInvite('shown');
	};

	Assistant.prototype.hideInvite = function (persist) {
		if (this.inviteTimer) {
			window.clearTimeout(this.inviteTimer);
			this.inviteTimer = null;
		}
		if (this.inviteScroll) {
			window.removeEventListener('scroll', this.inviteScroll);
			this.inviteScroll = null;
		}
		if (this.invite && this.invite.parentNode) {
			this.invite.parentNode.removeChild(this.invite);
		}
		this.invite = null;
		if (persist) {
			this.rememberInvite('dismissed');
		}
	};

	Assistant.prototype.showOfflineHours = function () {
		var offline = this.config && this.config.offline ? this.config.offline : null;
		var lines;
		var i;
		var list;

		if (!this.offlineBanner) {
			return;
		}

		this.offlineBanner.replaceChildren();

		if (!offline || !offline.enabled || offline.open) {
			this.offlineBanner.hidden = true;
			return;
		}

		if (offline.message) {
			this.offlineBanner.appendChild(el('p', { className: 'woassistcart-ai-offline-message', text: String(offline.message) }));
		}

		lines = Array.isArray(offline.schedule) ? offline.schedule : [];
		if (lines.length) {
			list = el('ul', { className: 'woassistcart-ai-offline-hours' });
			for (i = 0; i < lines.length; i++) {
				list.appendChild(el('li', { text: String(lines[i]) }));
			}
			this.offlineBanner.appendChild(list);
		}

		this.offlineBanner.hidden = false;
	};

	Assistant.prototype.showGreeting = function () {
		if (this.transcript.childNodes.length) {
			return;
		}
		var language = this.config && this.config.language ? this.config.language : {};
		var code =
			language.code && language.code !== 'auto'
				? String(language.code)
				: language.resolved
					? String(language.resolved)
					: '';
		this.responseLang = code;
		this.appendAssistant({
			text: this.t('greeting', 'Hi! How can I help you find the right product?'),
			products: [],
			lang: code,
			dir: language.rtl || dirFromCode(code) === 'rtl' ? 'rtl' : 'auto',
		});
	};

	Assistant.prototype.restoreSession = function () {
		var stored = readSession();
		if (stored && stored.uuid && stored.token) {
			this.uuid = stored.uuid;
			this.token = stored.token;
		}
	};

	Assistant.prototype.toggle = function (open) {
		this.open = !!open;
		this.panel.hidden = !this.open;
		if (!this.open && this.searchOpen) {
			this.setSearchOpen(false);
		}
		if (this.launcher) {
			this.launcher.setAttribute('aria-expanded', this.open ? 'true' : 'false');
		}
		if (this.open) {
			this.hideInvite(true);
			this.lastFocus = document.activeElement;
			this.maybeShowConsent();
			this.maybeShowLeadForm();
			if (this.cartViewOpen) {
				this.focusCartView();
			} else if (this.consentForm && !this.consentForm.hidden && this.consentAcceptBtn) {
				this.consentAcceptBtn.focus();
			} else if (this.leadForm && !this.leadForm.hidden && this.leadName) {
				this.leadName.focus();
			} else {
				this.input.focus();
			}
			this.maybeLoadRecommendations();
			this.maybeShowRecentlyViewed();
			this.startPriceRefresh();
			this.refreshVisibleProductCards();
			this.updateBrowseNav();
		} else {
			this.stopPriceRefresh();
			this.setMenuOpen(false);
			this.setCartViewOpen(false, { skipFocus: true });
			if (this.lastFocus && this.lastFocus.focus) {
				this.lastFocus.focus();
			}
		}
	};

	Assistant.prototype.setMenuOpen = function (open) {
		this.menuOpen = !!open;
		if (this.menuOpen) {
			this.syncChannelLinks();
		}
		if (this.menuPanel) {
			this.menuPanel.hidden = !this.menuOpen;
		}
		if (this.menuBtn) {
			this.menuBtn.setAttribute('aria-expanded', this.menuOpen ? 'true' : 'false');
			if (this.menuOpen) {
				this.menuBtn.classList.add('is-open');
			} else {
				this.menuBtn.classList.remove('is-open');
			}
		}
		if (this.menuWrap) {
			if (this.menuOpen) {
				this.menuWrap.classList.add('is-open');
			} else {
				this.menuWrap.classList.remove('is-open');
			}
		}
	};

	Assistant.prototype.clearChat = function () {
		if (this.busy) {
			return;
		}
		this.setMenuOpen(false);
		this.setCartViewOpen(false, { skipFocus: true });
		this.showError('');
		clearSession();
		this.stopLivePoll();
		this.liveChat = '';
		this.liveAfter = 0;
		this.liveSeen = {};
		this.livePrimed = false;
		this.applyLiveChatButton();
		this.uuid = '';
		this.token = '';
		this.responseLang = '';
		this.dismissCompareBar();
		if (this.transcript) {
			this.transcript.replaceChildren();
		}
		this.showGreeting();
		this.hideHandoffForm();
		this.hideOrderRequestForm();
		if (this.input) {
			this.input.value = '';
			this.resizeComposer();
			this.input.focus();
		}
	};

	Assistant.prototype.resizeComposer = function () {
		if (!this.input) {
			return;
		}
		this.input.style.height = '36px';
		this.input.style.height = Math.min(88, Math.max(36, this.input.scrollHeight)) + 'px';
	};

	Assistant.prototype.trapFocus = function (event) {
		var nodes = this.panel.querySelectorAll(
			'button:not([disabled]), [href], textarea, select, input'
		);
		var focusable = [];
		for (var i = 0; i < nodes.length; i++) {
			if (!nodes[i].hidden && !nodes[i].closest('[hidden]')) {
				focusable.push(nodes[i]);
			}
		}
		if (!focusable.length) {
			return;
		}
		var first = focusable[0];
		var last = focusable[focusable.length - 1];
		if (event.shiftKey && document.activeElement === first) {
			event.preventDefault();
			last.focus();
		} else if (!event.shiftKey && document.activeElement === last) {
			event.preventDefault();
			first.focus();
		}
	};

	Assistant.prototype.setBusy = function (busy) {
		this.busy = !!busy;
		this.input.disabled = this.busy;
		this.sendBtn.disabled = this.busy;
		if (this.voiceBtn) {
			this.voiceBtn.disabled = this.busy;
		}
		if (this.imageBtn) {
			this.imageBtn.disabled = this.busy;
		}
		this.sendBtn.replaceChildren();
		if (this.quickBar) {
			var chips = this.quickBar.querySelectorAll('button');
			for (var i = 0; i < chips.length; i++) {
				chips[i].disabled = this.busy;
			}
		}
		if (this.transcript) {
			var examples = this.transcript.querySelectorAll('.woassistcart-ai-search-example');
			for (var j = 0; j < examples.length; j++) {
				examples[j].disabled = this.busy;
			}
		}
		if (this.busy) {
			this.sendBtn.appendChild(el('span', { className: 'woassistcart-ai-spinner', 'aria-hidden': 'true' }));
			this.sendBtn.appendChild(document.createTextNode(' ' + this.t('loading', 'Loading…')));
		} else {
			this.sendBtn.appendChild(document.createTextNode(this.t('send', 'Send')));
		}
	};

	Assistant.prototype.showError = function (message) {
		var self = this;
		if (this.errorTimer) {
			clearTimeout(this.errorTimer);
			this.errorTimer = null;
		}
		this.errorBox.hidden = !message;
		this.errorBox.textContent = message || '';
		if (!message) {
			return;
		}
		this.errorTimer = setTimeout(function () {
			self.errorTimer = null;
			if (!self.errorBox) {
				return;
			}
			self.errorBox.hidden = true;
			self.errorBox.textContent = '';
		}, 5000);
	};

	Assistant.prototype.syncVoiceImage = function () {
		var features = this.config && this.config.features ? this.config.features : {};
		if (this.voiceBtn) {
			this.voiceBtn.hidden = !features.voice;
			this.voiceBtn.setAttribute('aria-label', this.listening ? this.t('voiceStop', 'Stop listening') : this.t('voiceStart', 'Speak a shopping request'));
			this.voiceBtn.setAttribute('title', this.voiceBtn.getAttribute('aria-label'));
			this.voiceBtn.setAttribute('aria-pressed', this.listening ? 'true' : 'false');
			this.voiceBtn.classList.toggle('is-listening', this.listening);
		}
		if (this.imageBtn) {
			this.imageBtn.hidden = !features.imageSearch;
			this.imageBtn.setAttribute('aria-label', this.t('imageSearch', 'Search with a photo'));
			this.imageBtn.setAttribute('title', this.t('imageSearch', 'Search with a photo'));
		}
	};

	Assistant.prototype.speechApi = function () {
		return window.SpeechRecognition || window.webkitSpeechRecognition || null;
	};

	Assistant.prototype.toggleVoice = function () {
		var self = this;
		var Speech = this.speechApi();
		if (this.busy) {
			return;
		}
		if (!Speech) {
			this.showError(this.t('voiceUnsupported', 'Voice input is not available in this browser. Type your request instead.'));
			return;
		}
		if (this.listening && this.recognition) {
			this.recognition.stop();
			return;
		}
		this.recognition = new Speech();
		this.recognition.lang = document.documentElement.lang || navigator.language || 'en-US';
		this.recognition.interimResults = false;
		this.recognition.maxAlternatives = 1;
		this.recognition.onstart = function () {
			self.listening = true;
			self.syncVoiceImage();
		};
		this.recognition.onend = function () {
			self.listening = false;
			self.syncVoiceImage();
		};
		this.recognition.onerror = function () {
			self.listening = false;
			self.syncVoiceImage();
			self.showError(self.t('voiceError', 'Could not hear that. Please try again or type your request.'));
		};
		this.recognition.onresult = function (event) {
			var result = event.results && event.results[0] && event.results[0][0] ? event.results[0][0].transcript : '';
			result = String(result || '').trim();
			if (!result) {
				self.showError(self.t('voiceError', 'Could not hear that. Please try again or type your request.'));
				return;
			}
			self.input.value = result;
			self.submit();
		};
		try {
			this.recognition.start();
		} catch (error) {
			this.listening = false;
			this.syncVoiceImage();
			this.showError(this.t('voiceError', 'Could not hear that. Please try again or type your request.'));
		}
	};

	Assistant.prototype.searchImage = function () {
		var self = this;
		var file = this.imageInput && this.imageInput.files && this.imageInput.files[0] ? this.imageInput.files[0] : null;
		if (!file || this.busy) {
			return;
		}
		if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > 1572864) {
			this.showError(this.t('imageSearchInvalid', 'Use a JPG, PNG or WebP photo smaller than 1.5 MB.'));
			return;
		}
		var reader = new FileReader();
		reader.onload = function () {
			var dataUrl = String(reader.result || '');
			var comma = dataUrl.indexOf(',');
			var base64 = comma >= 0 ? dataUrl.slice(comma + 1) : '';
			if (!base64) {
				self.showError(self.t('imageSearchInvalid', 'Use a JPG, PNG or WebP photo smaller than 1.5 MB.'));
				return;
			}
			self.showError('');
			self.appendUser(self.t('imageSearchUser', 'Photo search'));
			self.setBusy(true);
			self
				.request('POST', '/image-search', { mime: file.type, image: base64 })
				.then(function (payload) {
					var products = payload && Array.isArray(payload.products) ? payload.products : [];
					var query = payload && payload.query ? String(payload.query) : '';
					var text = products.length
						? self.t('searchResultsFor', 'Search results for “%s”').replace('%s', query)
						: self.t('searchNoResults', 'No products found.');
					self.appendAssistant({ text: text, products: products });
					if (products.length) {
						self.refreshProductCards(products);
					}
				})
				.catch(function (error) {
					self.showError((error && error.message) || self.t('imageSearchError', 'That photo could not be searched. Please try again or type a product name.'));
				})
				.then(function () {
					self.setBusy(false);
				});
		};
		reader.onerror = function () {
			self.showError(self.t('imageSearchInvalid', 'Use a JPG, PNG or WebP photo smaller than 1.5 MB.'));
		};
		reader.readAsDataURL(file);
	};

	Assistant.prototype.submit = function () {
		if (this.consentPending()) {
			this.showError(this.t('chatConsentNeeded', 'Please accept the privacy notice before chatting.'));
			this.maybeShowConsent();
			return;
		}
		var message = (this.input.value || '').trim();
		if (!message) {
			this.showError(this.t('empty', 'Please type a message.'));
			return;
		}
		if (this.busy) {
			return;
		}
		this.input.value = '';
		this.resizeComposer();
		this.sendTurn(message, this.messageBody(message));
	};

	Assistant.prototype.messageBody = function (message) {
		var body = { message: message };
		var productId = parseInt(this.root.getAttribute('data-woassistcart-ai-product-id') || '0', 10) || 0;
		if (productId > 0) {
			body.product_id = productId;
		}
		if (this.consentAccepted()) {
			body.privacy_consent = true;
		}
		return body;
	};

	Assistant.prototype.sendTurn = function (displayText, body) {
		var self = this;
		if (this.consentPending()) {
			this.showError(this.t('chatConsentNeeded', 'Please accept the privacy notice before chatting.'));
			this.maybeShowConsent();
			return;
		}
		if (this.busy) {
			return;
		}
		body = body || {};
		if (this.consentAccepted()) {
			body.privacy_consent = true;
		}
		this.lastUserText = displayText;

		this.showError('');
		this.appendUser(displayText);
		this.setBusy(true);
		var typing = this.showTyping();

		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/conversations/' + self.uuid + '/messages', body);
			})
			.then(function (payload) {
				self.removeNode(typing);
				self.renderTurn(payload && payload.turn);
				self.syncLiveChat(payload && payload.turn);
			})
			.catch(function (error) {
				self.removeNode(typing);
				self.handleError(error);
			})
			.then(function () {
				self.setBusy(false);
				self.input.focus();
			});
	};

	Assistant.prototype.renderBrowse = function () {
		var self = this;
		if (!this.browseBar) {
			return;
		}
		this.browseBar.replaceChildren();
		var browse = (this.config && this.config.browse) || {};
		var chips = [];
		if (browse.sale && browse.sale.message) {
			chips.push(browse.sale);
		}
		if (browse.featured && browse.featured.message) {
			chips.push(browse.featured);
		}
		if (browse.popular && browse.popular.message) {
			chips.push(browse.popular);
		}
		if (browse.newest && browse.newest.message) {
			chips.push(browse.newest);
		}
		if (browse.gift && browse.gift.message) {
			chips.push(browse.gift);
		}
		if (browse.coupons && browse.coupons.message) {
			chips.push(browse.coupons);
		}
		(browse.categories || []).forEach(function (category) {
			if (category && category.message) {
				chips.push(category);
			}
		});
		if (!chips.length) {
			this.setBrowseHidden(true);
			return;
		}
		chips.forEach(function (chip) {
			self.browseBar.appendChild(
				el('button', {
					className: 'woassistcart-ai-btn woassistcart-ai-browse-chip',
					type: 'button',
					text: chip.label || chip.message,
					onClick: function () {
						if (self.busy) {
							return;
						}
						self.sendTurn(chip.label || chip.message, self.messageBody(chip.message));
					},
				})
			);
		});
		this.setBrowseHidden(false);
		this.browseBar.scrollLeft = 0;
		this.updateBrowseNav();
	};

	Assistant.prototype.setBrowseHidden = function (hidden) {
		if (this.browseNav) {
			this.browseNav.hidden = !!hidden;
		}
		if (this.browseBar) {
			this.browseBar.hidden = !!hidden;
		}
	};

	Assistant.prototype.scrollBrowse = function (direction) {
		if (!this.browseBar) {
			return;
		}
		var amount = Math.max(120, Math.round(this.browseBar.clientWidth * 0.7));
		this.browseBar.scrollBy({ left: direction * amount, behavior: 'smooth' });
	};

	Assistant.prototype.updateBrowseNav = function () {
		if (!this.browseBar || !this.browsePrev || !this.browseNext || !this.browseNav) {
			return;
		}
		var max = Math.max(0, this.browseBar.scrollWidth - this.browseBar.clientWidth);
		var left = Math.abs(this.browseBar.scrollLeft);
		var scrollable = max > 2;
		this.browseNav.classList.toggle('is-scrollable', scrollable);
		this.browsePrev.disabled = !scrollable || left <= 2;
		this.browseNext.disabled = !scrollable || left >= max - 2;
		this.browsePrev.setAttribute('aria-label', this.t('browsePrev', 'Previous'));
		this.browseNext.setAttribute('aria-label', this.t('browseNext', 'Next'));
	};

	Assistant.prototype.renderQuickActions = function () {
		var self = this;
		if (!this.quickBar) {
			return;
		}
		this.quickBar.replaceChildren();
		var buttons = (this.config && this.config.quickActions) || [];
		if (!buttons.length) {
			this.quickBar.hidden = true;
			return;
		}

		buttons.forEach(function (button) {
			if (!button || !button.id || !button.label) {
				return;
			}
			var type = button.type || 'chat_message';
			var iconPath = QA_ICONS[button.icon] || QA_ICONS.chat;
			var className = 'woassistcart-ai-btn woassistcart-ai-quick-action';
			if (type === 'ai_action') {
				className += ' woassistcart-ai-quick-action--ai';
			}
			var chip = el(
				'button',
				{
					className: className,
					type: 'button',
					onClick: function () {
						self.onQuickAction(button);
					},
				},
				[svgIcon(iconPath), el('span', { text: button.label })]
			);
			if (type === 'ai_action') {
				chip.appendChild(
					el('span', { className: 'woassistcart-ai-quick-action-mark', 'aria-hidden': 'true' }, svgIcon(QA_ICONS.bolt))
				);
			}
			self.quickBar.appendChild(chip);
		});

		this.quickBar.hidden = !this.quickBar.childNodes.length;
	};

	Assistant.prototype.onQuickAction = function (button) {
		if (this.busy || !button) {
			return;
		}
		var type = button.type || 'chat_message';
		if (type === 'contact_form' && this.handoffEnabled()) {
			this.showHandoffForm();
			return;
		}
		if (type === 'link' || type === 'contact_form') {
			var url = safeUrl(button.url);
			if (!url) {
				this.showError(this.t('error', 'Something went wrong. Please try again.'));
				return;
			}
			window.open(url, '_blank', 'noopener,noreferrer');
			return;
		}
		if (type === 'ai_action') {
			this.sendTurn(button.label, { action_id: button.id });
			return;
		}
		var message = (button.message || button.label || '').trim();
		if (!message) {
			return;
		}
		this.sendTurn(message, this.messageBody(message));
	};

	Assistant.prototype.ensureConversation = function () {
		var self = this;
		if (this.uuid && this.token) {
			return Promise.resolve();
		}
		var body = { channel: this.channel };
		if (this.consentAccepted()) {
			body.privacy_consent = true;
		}
		return this.request('POST', '/conversations', body).then(function (payload) {
			self.uuid = payload.conversation && payload.conversation.uuid;
			self.token = payload.token;
			writeSession({ uuid: self.uuid, token: self.token });
		});
	};

	Assistant.prototype.renderTurn = function (turn) {
		if (!turn) {
			this.showError(this.t('error', 'Something went wrong. Please try again.'));
			return;
		}
		var ui = turn.ui || {
			status: turn.status,
			text: turn.text,
			products: turn.products || [],
			orders: (turn.meta && turn.meta.orders) || (turn.meta && turn.meta.order ? [turn.meta.order] : []),
			comparison: turn.meta && turn.meta.comparison,
			confirmation: turn.meta && turn.meta.confirmation,
			cart: turn.meta && turn.meta.cart,
			coupons: (turn.meta && turn.meta.coupons) || [],
		};
		if (ui.cart) {
			this.updateCart(ui.cart);
		}
		if (turn.message_id) {
			ui.messageId = turn.message_id;
		}
		if (ui.text || (ui.products && ui.products.length) || ui.confirmation || ui.comparison || (ui.orders && ui.orders.length) || (ui.coupons && ui.coupons.length)) {
			this.appendAssistant(ui);
		}
		this.appendLiveMessages((ui && ui.live_messages) || (turn.meta && turn.meta.live_messages) || []);
		this.refreshProductCards(ui.products);
		if (ui.handoff || (turn.meta && turn.meta.handoff)) {
			this.showHandoffForm();
		}
		if (ui.openOrderRequest || (turn.meta && turn.meta.open_order_request)) {
			this.showOrderRequestForm(
				ui.orderRequestType || (turn.meta && turn.meta.order_request_type) || 'cancel',
				ui.orderNumber || (turn.meta && turn.meta.order_number) || ''
			);
		}
		if (ui.openCheckout || (turn.meta && turn.meta.open_checkout)) {
			this.openCheckout();
		}
		if (ui.wishlist) {
			this.applyWishlist(ui.wishlist);
		}
		if (ui.openWishlist || (turn.meta && turn.meta.open_wishlist)) {
			this.setWishlistViewOpen(true);
		}
	};

	Assistant.prototype.syncChannelLinks = function () {
		var channels = (this.config && this.config.channels) || {};
		var prefill = this.lastUserText ? String(this.lastUserText) : '';
		this.setChannelLink(
			this.whatsappMenuItem,
			channels.whatsapp,
			prefill,
			'whatsapp',
			'Continue on WhatsApp',
			'whatsappHelp',
			'Open WhatsApp with a message to this store.'
		);
		this.setChannelLink(
			this.telegramMenuItem,
			channels.telegram,
			prefill,
			'telegram',
			'Continue on Telegram',
			'telegramHelp',
			'Open Telegram with a message to this store.'
		);
	};

	Assistant.prototype.setChannelLink = function (item, url, prefill, labelKey, labelFallback, helpKey, helpFallback) {
		if (!item) {
			return;
		}
		var href = url ? String(url) : '';
		if (href && prefill) {
			href = href.replace(/([?&])text=[^&]*/, '$1text=' + encodeURIComponent(prefill));
			if (href.indexOf('text=') === -1) {
				href += (href.indexOf('?') === -1 ? '?' : '&') + 'text=' + encodeURIComponent(prefill);
			}
		}
		item.hidden = !href;
		item.setAttribute('href', href || '#');
		var label = item.querySelector('.woassistcart-ai-header-menu-item-label');
		var help = item.querySelector('.woassistcart-ai-header-menu-item-help');
		if (label) {
			label.textContent = this.t(labelKey, labelFallback);
		}
		if (help) {
			help.textContent = this.t(helpKey, helpFallback);
		}
	};

	Assistant.prototype.liveChatEnabled = function () {
		return !!(this.config && this.config.features && this.config.features.liveChat);
	};

	Assistant.prototype.applyLiveChatButton = function () {
		if (!this.liveChatBtn) {
			return;
		}
		var on = this.liveChatEnabled();
		var active = this.liveChat === 'waiting' || this.liveChat === 'active';
		var label = this.t('liveChat', 'Chat with a person');
		this.liveChatBtn.hidden = !on;
		this.liveChatBtn.setAttribute('aria-label', label);
		this.liveChatBtn.setAttribute('title', label);
		this.liveChatBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
		this.liveChatBtn.classList.toggle('is-open', active);
	};

	Assistant.prototype.startLiveChat = function () {
		var self = this;
		if (!this.liveChatEnabled() || this.busy) {
			return;
		}
		if (this.liveChat === 'waiting' || this.liveChat === 'active') {
			this.applyLiveChatButton();
			return;
		}
		this.setBusy(true);
		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/conversations/' + self.uuid + '/live-chat', {});
			})
			.catch(function (error) {
				if (!error || (error.status !== 404 && error.status !== 401)) {
					throw error;
				}
				clearSession();
				self.uuid = '';
				self.token = '';
				return self.ensureConversation().then(function () {
					return self.request('POST', '/conversations/' + self.uuid + '/live-chat', {});
				});
			})
			.then(function (payload) {
				if (!self.uuid) {
					return;
				}
				self.renderTurn(payload && payload.turn);
				self.syncLiveChat(payload && payload.turn);
			})
			.catch(function () {
				self.showError(self.t('liveChatError', 'Could not start live chat. Please try again.'));
			})
			.then(function () {
				self.setBusy(false);
			});
	};

	Assistant.prototype.resumeLiveChat = function () {
		var self = this;
		if (!this.liveChatEnabled() || !this.uuid || !this.token) {
			return;
		}
		this.request('GET', '/conversations/' + this.uuid + '/live-chat?after=0')
			.then(function (payload) {
				if (!self.uuid) {
					return;
				}
				var status = payload && payload.live_chat ? String(payload.live_chat) : '';
				if (status !== 'waiting' && status !== 'active') {
					return;
				}
				self.liveChat = status;
				self.livePrimed = false;
				self.applyLiveChatButton();
				self.startLivePoll();
			})
			.catch(function () {
				/* shopper can start live chat again from the header */
			});
	};

	Assistant.prototype.syncLiveChat = function (turn) {
		var status = '';
		if (turn && turn.ui && turn.ui.live_chat) {
			status = String(turn.ui.live_chat);
		} else if (turn && turn.meta && turn.meta.live_chat) {
			status = String(turn.meta.live_chat);
		} else if (turn && turn.live_chat) {
			status = String(turn.live_chat);
		}
		if (status === 'waiting' || status === 'active') {
			this.liveChat = status;
			this.livePrimed = false;
			this.applyLiveChatButton();
			this.startLivePoll();
			return;
		}
		if (status === 'closed') {
			this.liveChat = 'closed';
			this.stopLivePoll();
			this.applyLiveChatButton();
		}
	};

	Assistant.prototype.startLivePoll = function () {
		var self = this;
		if (this.liveTimer) {
			return;
		}
		this.liveTimer = window.setInterval(function () {
			self.pollLiveChat();
		}, 3000);
		this.pollLiveChat();
	};

	Assistant.prototype.stopLivePoll = function () {
		if (this.liveTimer) {
			window.clearInterval(this.liveTimer);
			this.liveTimer = null;
		}
	};

	Assistant.prototype.pollLiveChat = function () {
		var self = this;
		if (!this.uuid || (this.liveChat !== 'waiting' && this.liveChat !== 'active')) {
			return;
		}
		var uuid = this.uuid;
		this.request('GET', '/conversations/' + uuid + '/live-chat?after=' + encodeURIComponent(String(this.liveAfter || 0)))
			.then(function (payload) {
				if (!self.uuid || self.uuid !== uuid || (self.liveChat !== 'waiting' && self.liveChat !== 'active')) {
					return;
				}
				var status = payload && payload.live_chat ? String(payload.live_chat) : '';
				var rows = (payload && payload.messages) || [];
				if (!self.livePrimed) {
					rows.forEach(function (row) {
						var seq = parseInt(row && row.seq, 10) || 0;
						var role = row && row.role ? String(row.role) : '';
						if (seq && role !== 'agent') {
							self.liveSeen[seq] = true;
						}
						if (seq > self.liveAfter) {
							self.liveAfter = seq;
						}
					});
					self.livePrimed = true;
					rows = rows.filter(function (row) {
						return row && row.role === 'agent';
					});
					self.appendLiveMessages(rows, true);
				} else {
					self.appendLiveMessages(rows, true);
				}
				if (status === 'closed') {
					self.liveChat = 'closed';
					self.stopLivePoll();
					self.applyLiveChatButton();
				} else if (status) {
					self.liveChat = status;
					self.applyLiveChatButton();
				}
			})
			.catch(function () {
				/* keep polling */
			});
	};

	Assistant.prototype.appendLiveMessages = function (messages, beep) {
		var self = this;
		var heard = false;
		(messages || []).forEach(function (row) {
			var seq = parseInt(row && row.seq, 10) || 0;
			var role = row && row.role ? String(row.role) : '';
			var text = row && row.content ? String(row.content) : '';
			if (!seq || self.liveSeen[seq] || !text) {
				return;
			}
			self.liveSeen[seq] = true;
			if (seq > self.liveAfter) {
				self.liveAfter = seq;
			}
			if (role === 'agent') {
				heard = true;
				self.transcript.appendChild(
					el('article', { className: 'woassistcart-ai-msg woassistcart-ai-msg--assistant woassistcart-ai-msg--agent', dir: 'auto' }, [
						el('span', { className: 'woassistcart-ai-msg-label', text: self.t('storeTeam', 'Store team') }),
						el('div', { className: 'woassistcart-ai-msg-bubble' }, [textParagraphs(text)]),
					])
				);
				self.scrollToEnd();
			} else if (role === 'assistant' && self.liveChat) {
				self.appendAssistant({ text: text });
			} else if (role === 'user' && self.liveChat) {
				/* shopper messages are already shown locally */
			}
		});
		if (beep && heard) {
			playLiveChime();
			if (self.root) {
				self.root.setAttribute('data-live-beep', '1');
			}
		}
	};

	Assistant.prototype.appendUser = function (text) {
		this.transcript.appendChild(
			el('article', { className: 'woassistcart-ai-msg woassistcart-ai-msg--user', dir: 'auto' }, [
				el('span', { className: 'woassistcart-ai-msg-label', text: this.t('you', 'You') }),
				el('div', { className: 'woassistcart-ai-msg-bubble' }, [textParagraphs(text)]),
			])
		);
		this.scrollToEnd();
	};

	Assistant.prototype.appendAssistant = function (ui) {
		var products = ui.products && ui.products.length ? ui.products : [];
		var orders = normalizeOrders(ui);
		var text = narrativeForOrder(narrativeForCards(ui.text, products), orders);
		var dir = ui.dir === 'rtl' ? 'rtl' : ui.dir === 'ltr' ? 'ltr' : 'auto';
		var alert = ui.notice === 'ai_api';
		var attrs = {
			className: 'woassistcart-ai-msg woassistcart-ai-msg--assistant' + (alert ? ' woassistcart-ai-msg--alert' : ''),
			dir: dir,
		};
		if (ui.lang) {
			attrs.lang = String(ui.lang);
			this.responseLang = String(ui.lang);
		}
		this.syncComposerDir(dir);
		var article = el('article', attrs, [
			el('span', { className: 'woassistcart-ai-msg-label', text: this.t('assistant', 'Assistant') }),
		]);
		var bubble = null;
		if (text) {
			bubble = el('div', {
				className: alert ? 'woassistcart-ai-msg-bubble woassistcart-ai-alert' : 'woassistcart-ai-msg-bubble',
			}, [textParagraphs(text)]);
			var checkout = ui.cart ? this.checkoutButton(ui.cart) : null;
			if (checkout) {
				article.appendChild(el('div', { className: 'woassistcart-ai-msg-row' }, [bubble, checkout]));
			} else {
				article.appendChild(bubble);
			}
		}
		if (products.length) {
			article.appendChild(this.renderCards(products, ui.cardsLabel || ''));
		}
		if (ui.searchFilters && ui.searchFilters.length) {
			var chatFilters = this.renderSearchFilters(ui.searchFilters, 'chat');
			if (chatFilters) {
				article.appendChild(chatFilters);
			}
		}
		if (ui.coupons && ui.coupons.length) {
			article.appendChild(this.renderCoupons(ui.coupons));
		}
		var orderWrap = orders.length ? this.renderOrders(orders) : null;
		if (orderWrap) {
			article.appendChild(orderWrap);
		}
		if (ui.comparison) {
			article.appendChild(this.renderComparison(ui.comparison));
		}
		if (ui.confirmation) {
			article.appendChild(this.renderConfirmation(ui.confirmation));
		}
		if (ui.receipt && ui.cart) {
			article.appendChild(this.renderCartReceipt(ui.cart));
		}
		if (ui.searchExamples && ui.searchExamples.length) {
			article.appendChild(this.renderSearchExamples(ui.searchExamples));
		}
		if (ui.messageId && this.feedbackEnabled()) {
			if (!bubble) {
				bubble = el('div', { className: 'woassistcart-ai-msg-bubble' });
				article.appendChild(bubble);
			}
			bubble.classList.add('woassistcart-ai-msg-bubble--feedback');
			bubble.appendChild(this.renderFeedback(ui.messageId));
		}
		this.transcript.appendChild(article);
		this.scrollToEnd();
		return article;
	};

	Assistant.prototype.feedbackEnabled = function () {
		return !!(this.config && this.config.features && this.config.features.feedback);
	};

	Assistant.prototype.renderFeedback = function (messageId) {
		var self = this;
		var wrap = el('div', { className: 'woassistcart-ai-feedback' });
		var upLabel = this.t('feedbackUp', 'Helpful');
		var downLabel = this.t('feedbackDown', 'Not helpful');
		var up = el('button', {
			className: 'woassistcart-ai-feedback-btn',
			type: 'button',
			'aria-label': upLabel,
			title: upLabel,
		}, [svgIcon(QA_ICONS.thumbUp)]);
		var down = el('button', {
			className: 'woassistcart-ai-feedback-btn',
			type: 'button',
			'aria-label': downLabel,
			title: downLabel,
		}, [svgIcon(QA_ICONS.thumbDown)]);
		up.addEventListener('click', function () {
			up.classList.add('is-on');
			self.submitFeedback(messageId, 'up', wrap);
		});
		down.addEventListener('click', function () {
			down.classList.add('is-on');
			self.submitFeedback(messageId, 'down', wrap);
		});
		wrap.appendChild(up);
		wrap.appendChild(down);
		return wrap;
	};

	Assistant.prototype.submitFeedback = function (messageId, rating, wrap) {
		var self = this;
		if (!this.uuid || wrap.getAttribute('data-rated') === '1') {
			return;
		}
		wrap.setAttribute('data-rated', '1');
		Array.prototype.forEach.call(wrap.querySelectorAll('button'), function (btn) {
			btn.disabled = true;
		});
		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/conversations/' + self.uuid + '/feedback', {
					message_id: messageId,
					rating: rating,
				});
			})
			.then(function (payload) {
				if (rating === 'down') {
					self.appendAssistant({
						text: payload && payload.handoff
							? self.t('feedbackHandoff', 'Sorry that answer missed. You can send this to the store team.')
							: self.t('feedbackReview', 'Thanks. The store will review this answer.'),
					});
					if (payload && payload.handoff) {
						self.showHandoffForm();
					}
					return;
				}
				self.appendAssistant({ text: self.t('feedbackThanks', 'Thanks for the feedback.') });
			})
			.catch(function () {
				wrap.setAttribute('data-rated', '0');
				Array.prototype.forEach.call(wrap.querySelectorAll('button'), function (btn) {
					btn.disabled = false;
				});
				self.showError(self.t('feedbackError', 'Could not save that rating. Please try again.'));
			});
	};

	Assistant.prototype.renderCoupons = function (coupons) {
		var self = this;
		var list = el('div', { className: 'woassistcart-ai-coupons' });
		(coupons || []).forEach(function (coupon) {
			if (!coupon || !coupon.code) {
				return;
			}
			var card = el('div', { className: 'woassistcart-ai-coupon' });
			card.appendChild(el('strong', { text: coupon.code }));
			if (coupon.label) {
				card.appendChild(el('span', { className: 'woassistcart-ai-coupon-label', text: coupon.label }));
			}
			if (coupon.description) {
				card.appendChild(el('p', { className: 'woassistcart-ai-coupon-desc', text: coupon.description }));
			}
			card.appendChild(
				el('button', {
					className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
					type: 'button',
					text: self.t('applyCoupon', 'Apply'),
					onClick: function () {
						if (self.busy) {
							return;
						}
						self.sendTurn('apply coupon ' + coupon.code, self.messageBody('apply coupon ' + coupon.code));
					},
				})
			);
			list.appendChild(card);
		});
		return list;
	};

	Assistant.prototype.renderSearchFilters = function (filters, mode) {
		var self = this;
		if (!filters || !filters.length) {
			return null;
		}
		var list = el('div', {
			className: 'woassistcart-ai-search-filters-list',
			role: 'group',
			'aria-label': this.t('searchFilters', 'Active filters'),
		});
		filters.forEach(function (filter) {
			if (!filter || !filter.label || !filter.query) {
				return;
			}
			var label = String(filter.label);
			var next = String(filter.query);
			list.appendChild(
				el(
					'button',
					{
						type: 'button',
						className: 'woassistcart-ai-search-filter',
						'aria-label': self.t('filterRemove', 'Remove %s').replace('%s', label),
						onClick: function () {
							if (mode === 'search') {
								if (self.searchInput) {
									self.searchInput.value = next;
								}
								self.runNlSearch(next);
								return;
							}
							if (self.busy) {
								return;
							}
							self.sendTurn(next, { message: next });
						},
					},
					[
						el('span', { className: 'woassistcart-ai-search-filter-label', text: label }),
						el('span', { className: 'woassistcart-ai-search-filter-x', 'aria-hidden': 'true', text: '×' }),
					]
				)
			);
		});
		return list.childNodes.length ? list : null;
	};

	Assistant.prototype.renderSearchExamples = function (examples) {
		var self = this;
		var list = el('div', {
			className: 'woassistcart-ai-search-examples',
			role: 'group',
			'aria-label': this.t('searchExamples', 'Suggested searches'),
		});
		(examples || []).forEach(function (example) {
			var text = String(example || '').trim();
			if (!text) {
				return;
			}
			list.appendChild(
				el(
					'button',
					{
						type: 'button',
						className: 'woassistcart-ai-search-example',
						onClick: function () {
							if (self.busy) {
								return;
							}
							self.sendTurn(text, { message: text });
						},
					},
					[
						el('span', { className: 'woassistcart-ai-search-example-icon', 'aria-hidden': 'true' }, [
							svgIcon(QA_ICONS.search),
						]),
						el('span', { className: 'woassistcart-ai-search-example-label', text: text }),
					]
				)
			);
		});
		return list;
	};

	Assistant.prototype.showTyping = function () {
		var node = el('article', { className: 'woassistcart-ai-msg woassistcart-ai-msg--assistant' }, [
			el('span', { className: 'woassistcart-ai-msg-label', text: this.t('assistant', 'Assistant') }),
			el(
				'div',
				{ className: 'woassistcart-ai-msg-bubble woassistcart-ai-typing', 'aria-label': this.t('typing', 'Assistant is typing') },
				[el('span'), el('span'), el('span')]
			),
		]);
		this.transcript.appendChild(node);
		this.scrollToEnd();
		return node;
	};

	Assistant.prototype.removeNode = function (node) {
		if (node && node.parentNode) {
			node.parentNode.removeChild(node);
		}
	};

	Assistant.prototype.renderCards = function (products, cardsLabel, options) {
		var self = this;
		options = options || {};
		var wrap = el('div', { className: 'woassistcart-ai-products' });
		var list = el('div', { className: 'woassistcart-ai-cards' });
		var index = 0;
		products.forEach(function (product) {
			if (!product || !product.id) {
				return;
			}
			index += 1;
			list.appendChild(
				self.productCard(product, {
					index: index,
					hideCompare: !!options.hideCompare,
				})
			);
		});
		if (!list.childNodes.length) {
			return wrap;
		}
		if (cardsLabel) {
			wrap.appendChild(
				el('p', {
					className: 'woassistcart-ai-cards-label',
					text: cardsLabel,
				})
			);
		} else if (!options.hideCountLabel && index > 1) {
			wrap.appendChild(
				el('p', {
					className: 'woassistcart-ai-cards-label',
					text: this.t('nProducts', '%d products').replace('%d', String(index)),
				})
			);
		}
		wrap.appendChild(list);
		if (!options.hideCompare) {
			this.updateCompareBar();
		}
		return wrap;
	};

	Assistant.prototype.recentlyViewedOn = function () {
		return !!(this.config && this.config.features && this.config.features.recentlyViewed);
	};

	Assistant.prototype.rememberCurrentProduct = function () {
		if (!this.recentlyViewedOn()) {
			return;
		}
		var productId = parseInt(this.root.getAttribute('data-woassistcart-ai-product-id') || '0', 10) || 0;
		if (productId < 1) {
			return;
		}
		this.request('POST', '/recently-viewed', { product_id: productId }).catch(function () {});
	};

	Assistant.prototype.maybeShowRecentlyViewed = function () {
		var self = this;
		if (!this.recentlyViewedOn() || this.recentlyViewedShown || this.cartViewOpen || this.checkoutViewOpen || this.wishlistViewOpen) {
			return;
		}
		this.recentlyViewedShown = true;
		this.request('GET', '/recently-viewed')
			.then(function (payload) {
				var products = payload && Array.isArray(payload.products) ? payload.products : [];
				if (!products.length || !self.open) {
					return;
				}
				self.appendAssistant({
					text: self.t('recentlyViewed', 'Recently viewed'),
					products: products,
				});
			})
			.catch(function () {});
	};

	Assistant.prototype.maybeLoadRecommendations = function () {
		if (this.recsLoaded || !this.config || !this.config.features) {
			return;
		}
		var page = this.root.getAttribute('data-woassistcart-ai-page') || '';
		var productId = parseInt(this.root.getAttribute('data-woassistcart-ai-product-id') || '0', 10) || 0;
		var features = this.config.features;
		var context = '';
		if (page === 'product' && productId > 0 && features.recommendProductPage) {
			context = 'product';
		} else if (page === 'cart' && features.recommendCart) {
			context = 'cart';
		}
		if (!context) {
			this.recsLoaded = true;
			return;
		}
		this.recsLoaded = true;
		this.loadRecommendations(context, productId);
	};

	Assistant.prototype.loadRecommendations = function (context, productId) {
		var self = this;
		var path = '/recommendations?context=' + encodeURIComponent(context);
		if (context === 'product' && productId > 0) {
			path += '&product_id=' + encodeURIComponent(String(productId));
		}
		this.request('GET', path)
			.then(function (payload) {
				var blocks = payload && Array.isArray(payload.blocks) ? payload.blocks : [];
				blocks.forEach(function (block) {
					if (!block || !Array.isArray(block.products) || !block.products.length) {
						return;
					}
					self.appendAssistant({
						text: '',
						products: block.products,
						cardsLabel: block.headline || '',
					});
					self.refreshProductCards(block.products);
				});
			})
			.catch(function () {
				/* Optional catalog suggestions; never surface API/search errors. */
			});
	};

	Assistant.prototype.renderOrders = function (orders) {
		var self = this;
		var list = [];
		orders.forEach(function (order) {
			if (!order || !order.id) {
				return;
			}
			list.push(order);
		});
		if (!list.length) {
			return null;
		}
		var wrap = el('div', { className: 'woassistcart-ai-orders' });
		if (list.length > 1) {
			wrap.appendChild(
				el('p', {
					className: 'woassistcart-ai-cards-label',
					text: this.t('nOrders', '%d orders').replace('%d', String(list.length)),
				})
			);
		}
		list.forEach(function (order) {
			wrap.appendChild(self.orderCard(order));
		});
		return wrap;
	};

	Assistant.prototype.orderCard = function (order) {
		var number = String(order.number || order.id || '').replace(/^#+/, '');
		var statusLabel = order.status_label || order.status || '';
		var paymentBits = [];
		if (order.payment_status) {
			paymentBits.push(order.payment_status.charAt(0).toUpperCase() + order.payment_status.slice(1));
		}
		if (order.payment_method) {
			paymentBits.push(order.payment_method);
		}
		var ship = shippingLine(order.shipping);
		if (order.shipping && order.shipping.method) {
			ship = ship ? order.shipping.method + ' · ' + ship : order.shipping.method;
		}

		var header = el('div', { className: 'woassistcart-ai-order-head' }, [
			el('div', { className: 'woassistcart-ai-order-title' }, [
				el('p', { className: 'woassistcart-ai-order-kicker', text: this.t('order', 'Order') }),
				el('h3', { className: 'woassistcart-ai-order-number', text: '#' + number }),
			]),
			statusLabel
				? el('span', { className: 'woassistcart-ai-badge ' + orderStatusBadgeClass(order.status), text: statusLabel })
				: null,
		]);

		var rows = el('dl', { className: 'woassistcart-ai-order-rows' });
		var date = formatOrderDate(order.date_created);
		if (date) {
			rows.appendChild(el('div', { className: 'woassistcart-ai-order-row' }, [
				el('dt', { text: this.t('orderDate', 'Date') }),
				el('dd', { text: date }),
			]));
		}
		if (order.total) {
			rows.appendChild(el('div', { className: 'woassistcart-ai-order-row' }, [
				el('dt', { text: this.t('orderTotal', 'Total') }),
				el('dd', { className: 'woassistcart-ai-price', text: order.total }),
			]));
		}
		if (paymentBits.length) {
			rows.appendChild(el('div', { className: 'woassistcart-ai-order-row' }, [
				el('dt', { text: this.t('orderPayment', 'Payment') }),
				el('dd', { text: paymentBits.join(' · ') }),
			]));
		}
		if (ship) {
			rows.appendChild(el('div', { className: 'woassistcart-ai-order-row' }, [
				el('dt', { text: this.t('orderShipping', 'Shipping') }),
				el('dd', { text: ship }),
			]));
		}

		var items = el('ul', { className: 'woassistcart-ai-order-items' });
		(order.items || []).forEach(function (item) {
			if (!item || !item.name) {
				return;
			}
			var qty = item.quantity ? item.quantity + ' × ' : '';
			items.appendChild(
				el('li', { className: 'woassistcart-ai-order-item' }, [
					el('span', { className: 'woassistcart-ai-order-item-name', text: qty + item.name }),
					item.total ? el('span', { className: 'woassistcart-ai-price', text: item.total }) : null,
				])
			);
		});

		var body = [header];
		if (items.childNodes.length) {
			body.push(el('p', { className: 'woassistcart-ai-order-kicker', text: this.t('orderItems', 'Items') }));
			body.push(items);
		}
		if (rows.childNodes.length) {
			body.push(rows);
		}

		if (order.progress && Array.isArray(order.progress.steps) && order.progress.steps.length) {
			var progress = el('ol', {
				className: 'woassistcart-ai-order-progress',
				'aria-label': this.t('orderProgress', 'Order progress'),
			});
			order.progress.steps.forEach(function (step) {
				if (!step || !step.label) {
					return;
				}
				var state = step.state === 'done' || step.state === 'current' ? step.state : 'upcoming';
				progress.appendChild(
					el('li', {
						className: 'woassistcart-ai-order-step is-' + state,
						text: String(step.label),
					})
				);
			});
			if (progress.childNodes.length) {
				body.push(progress);
			}
		}

		if (order.tracking && (order.tracking.number || order.tracking.provider || order.tracking.url)) {
			var trackLabel =
				[order.tracking.provider, order.tracking.number].filter(Boolean).join(' · ') ||
				this.t('orderTracking', 'Tracking');
			var trackHref = safeUrl(order.tracking.url);
			body.push(
				el('div', { className: 'woassistcart-ai-order-track' }, [
					el('span', { className: 'woassistcart-ai-order-kicker', text: this.t('orderTracking', 'Tracking') }),
					trackHref
						? el('a', { className: 'woassistcart-ai-msg-link', href: trackHref, target: '_blank', rel: 'noopener noreferrer' }, [
								trackLabel,
							])
						: el('span', { text: trackLabel }),
				])
			);
		}

		return el('article', { className: 'woassistcart-ai-order', dataset: { orderId: String(order.id || '') } }, body);
	};

	Assistant.prototype.productCard = function (product, options) {
		var self = this;
		options = options || {};
		var imageWrap = el('div', { className: 'woassistcart-ai-card-image' });
		var src = safeUrl(product.image_url);
		if (src) {
			var img = el('img', { alt: product.name || '' });
			img.src = src;
			imageWrap.appendChild(img);
		}
		var backorder = !!(product && (product.backorder || product.stock_status === 'onbackorder'));
		var stockOk = !!product.in_stock || (this.backorderMessageOn() && backorder);
		var stockBadge = this.stockBadge(product, stockOk);
		var index = options.index ? parseInt(options.index, 10) : 0;
		var badges = el('div', { className: 'woassistcart-ai-card-meta' }, [
			product.regular_price
				? el('span', { className: 'woassistcart-ai-price woassistcart-ai-price--was', text: decodeText(product.regular_price) })
				: null,
			product.price ? el('span', { className: 'woassistcart-ai-price', text: decodeText(product.price) }) : null,
			el('span', {
				className: 'woassistcart-ai-badge ' + stockBadge.className,
				text: stockBadge.text,
			}),
			product.on_sale ? el('span', { className: 'woassistcart-ai-badge woassistcart-ai-badge--sale', text: this.t('onSale', 'Sale') }) : null,
			this.cardRatingBadge(product),
		]);

		var isVariable = product.type === 'variable';
		var addLabel = isVariable ? this.t('chooseOptions', 'Choose options') : this.t('addToCart', 'Add to cart');
		var canCart = this.config && this.config.features && this.config.features.cart;

		var actions = el('div', { className: 'woassistcart-ai-card-actions' });
		var qty = null;
		if (!options.displayOnly && canCart && stockOk && product.purchasable !== false) {
			if (!isVariable) {
				qty = this.quantityStepper(product);
				actions.appendChild(qty);
			}
			actions.appendChild(
				el(
					'button',
					{
						className: 'woassistcart-ai-btn woassistcart-ai-btn-primary' + (isVariable ? ' woassistcart-ai-choose-options' : ''),
						type: 'button',
						'aria-expanded': isVariable ? 'false' : undefined,
						onClick: function (event) {
							var host =
								event.currentTarget && event.currentTarget.closest
									? event.currentTarget.closest('.woassistcart-ai-card')
									: null;
							self.addProduct(product, host, qty ? qty.getValue() : 1);
						},
					},
					addLabel
				)
			);
		}
		var permalink = safeUrl(product.permalink);
		if (permalink) {
			actions.appendChild(
				el('a', { className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost', href: permalink, target: '_blank', rel: 'noopener noreferrer' }, [
					this.t('viewProduct', 'View product'),
				])
			);
		}
		if (!options.displayOnly && !stockOk && this.config && this.config.features && this.config.features.stockAlerts) {
			actions.appendChild(this.stockAlertForm(product));
		}
		if (!options.displayOnly && this.wishlistEnabled()) {
			actions.appendChild(this.wishlistSaveButton(product));
		}
		if (!options.displayOnly && !options.hideCompare && this.config && this.config.features && this.config.features.compare) {
			var box = el('input', {
				type: 'checkbox',
				value: String(product.id),
			});
			box.checked = !!this.selected[product.id];
			box.addEventListener('change', function () {
				if (box.checked) {
					if (Object.keys(self.selected).length >= 2) {
						box.checked = false;
						return;
					}
					self.selected[product.id] = product;
				} else {
					delete self.selected[product.id];
				}
				self.updateCompareBar();
			});
			actions.appendChild(
				el('label', { className: 'woassistcart-ai-check' }, [
					box,
					this.t('selectToCompare', 'Select for comparison'),
				])
			);
		}

		var title = el('div', { className: 'woassistcart-ai-card-title-row' }, [
			index > 0 ? el('span', { className: 'woassistcart-ai-card-index', text: String(index) }) : null,
			el('h3', { className: 'woassistcart-ai-card-name', text: product.name || '' }),
		]);

		return el(
			'article',
			{
				className: 'woassistcart-ai-card' + (stockOk ? '' : ' woassistcart-ai-card--oos'),
				dataset: {
					productId: String(product.id),
					productIndex: index > 0 ? String(index) : '',
				},
			},
			[
				imageWrap,
				el('div', { className: 'woassistcart-ai-card-body' }, [
					title,
					product.reason ? el('p', { className: 'woassistcart-ai-card-reason', text: product.reason }) : null,
					badges,
					actions,
				]),
			]
		);
	};

	Assistant.prototype.stockAlertForm = function (product) {
		var self = this;
		var wrap = el('div', { className: 'woassistcart-ai-stock-alert' });
		var email = el('input', {
			className: 'woassistcart-ai-stock-alert-input',
			type: 'email',
			placeholder: this.t('notifyEmail', 'Your email'),
			'aria-label': this.t('notifyEmail', 'Your email'),
		});
		var status = el('p', { className: 'woassistcart-ai-stock-alert-status' });
		var button = el(
			'button',
			{
				className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
				type: 'button',
				onClick: function () {
					var value = String(email.value || '').trim();
					if (!value || value.indexOf('@') < 1) {
						status.textContent = self.t('notifyInvalidEmail', 'Enter a valid email address.');
						return;
					}
					button.disabled = true;
					self
						.request('POST', '/stock-alerts', {
							product_id: product.id,
							variation_id: product.variation_id || 0,
							email: value,
						})
						.then(function (payload) {
							status.textContent =
								(payload && payload.message) || self.t('notifySuccess', 'We’ll email you when this product is back in stock.');
							email.disabled = true;
						})
						.catch(function (error) {
							button.disabled = false;
							status.textContent =
								(error && error.message) || self.t('notifyError', 'Could not save that alert. Please try again.');
						});
				},
			},
			this.t('notifySubmit', 'Notify me')
		);
		wrap.appendChild(el('p', { className: 'woassistcart-ai-stock-alert-title', text: this.t('notifyTitle', 'Notify when available') }));
		wrap.appendChild(email);
		wrap.appendChild(button);
		wrap.appendChild(status);
		return wrap;
	};

	Assistant.prototype.updateCompareBar = function () {
		var self = this;
		var ids = Object.keys(this.selected);
		this.compareBar.replaceChildren();
		if (ids.length < 2 || !(this.config && this.config.features && this.config.features.compare)) {
			this.compareBar.hidden = true;
			return;
		}
		this.compareBar.hidden = false;
		this.compareBar.appendChild(
			el('span', {
				className: 'woassistcart-ai-compare-bar-text',
				text: ids.length + ' · ' + this.t('compareNeedTwo', 'Select two products to compare.'),
			})
		);
		var actions = el('div', { className: 'woassistcart-ai-compare-bar-actions' }, [
			el(
				'button',
				{
					className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
					type: 'button',
					disabled: ids.length !== 2,
					onClick: function () {
						self.compareSelected();
					},
				},
				this.t('compareSelected', 'Compare selected')
			),
			el(
				'button',
				{
					className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost',
					type: 'button',
					disabled: ids.length !== 2,
					onClick: function () {
						self.copyCompareLink(ids.slice(0, 2));
					},
				},
				this.t('copyCompareLink', 'Copy comparison link')
			),
			el(
				'button',
				{
					className: 'woassistcart-ai-icon-btn woassistcart-ai-compare-close',
					type: 'button',
					'aria-label': this.t('closeCompare', 'Close comparison'),
					onClick: function () {
						self.dismissCompareBar();
					},
				},
				svgIcon(
					'M18.3 5.71 12 12.01 5.7 5.7 4.29 7.11 10.59 13.4 4.29 19.7 5.7 21.11 12 14.83 18.3 21.11 19.71 19.7 13.41 13.4 19.71 7.11z'
				)
			),
		]);
		this.compareBar.appendChild(actions);
	};

	Assistant.prototype.dismissCompareBar = function () {
		this.selected = {};
		if (this.root) {
			var boxes = this.root.querySelectorAll('.woassistcart-ai-check input[type="checkbox"]');
			for (var i = 0; i < boxes.length; i++) {
				boxes[i].checked = false;
			}
		}
		this.updateCompareBar();
	};

	Assistant.prototype.compareSelected = function () {
		this.compareIds(Object.keys(this.selected).slice(0, 2));
	};

	Assistant.prototype.compareIds = function (ids) {
		var self = this;
		ids = (ids || []).map(function (id) {
			return String(parseInt(id, 10) || '');
		}).filter(function (id) {
			return id !== '';
		}).slice(0, 2);
		if (ids.length < 2) {
			return;
		}
		this.setBusy(true);
		this.request('GET', '/products/compare?ids=' + encodeURIComponent(ids.join(',')))
			.then(function (payload) {
				var ui = (payload && payload.ui) || {};
				self.appendAssistant({
					text: '',
					products: [],
					comparison: ui.comparison || payload.comparison,
				});
			})
			.catch(function (error) {
				self.handleError(error);
			})
			.then(function () {
				self.setBusy(false);
			});
	};

	Assistant.prototype.compareShareUrl = function (ids) {
		var url;
		try {
			url = new URL(window.location.href);
		} catch (error) {
			return '';
		}
		url.searchParams.set('woassistcart_ai_compare', ids.join(','));
		return url.toString();
	};

	Assistant.prototype.copyCompareLink = function (ids) {
		var self = this;
		var url = this.compareShareUrl(ids || []);
		if (!url) {
			this.showError(this.t('compareLinkFailed', 'Could not copy the comparison link.'));
			return;
		}
		var done = function () {
			self.appendAssistant({
				text: self.t('compareLinkCopied', 'Comparison link copied.'),
				products: [],
			});
		};
		var fail = function () {
			self.showError(self.t('compareLinkFailed', 'Could not copy the comparison link.'));
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(done).catch(function () {
				self.copyCompareLinkFallback(url, done, fail);
			});
			return;
		}
		this.copyCompareLinkFallback(url, done, fail);
	};

	Assistant.prototype.copyCompareLinkFallback = function (url, done, fail) {
		var field = document.createElement('textarea');
		field.value = url;
		field.setAttribute('readonly', 'readonly');
		field.style.position = 'fixed';
		field.style.left = '-9999px';
		document.body.appendChild(field);
		field.select();
		var ok = false;
		try {
			ok = document.execCommand('copy');
		} catch (error) {
			ok = false;
		}
		document.body.removeChild(field);
		if (ok) {
			done();
		} else {
			fail();
		}
	};

	Assistant.prototype.maybeOpenSharedCompare = function () {
		if (this.sharedCompareRan) {
			return;
		}
		if (!(this.config && this.config.features && this.config.features.compare)) {
			return;
		}
		var raw = '';
		try {
			raw = new URLSearchParams(window.location.search).get('woassistcart_ai_compare') || '';
		} catch (error) {
			raw = '';
		}
		var ids = raw.split(/[,\s]+/).map(function (id) {
			return String(parseInt(id, 10) || '');
		}).filter(function (id) {
			return id !== '';
		}).slice(0, 2);
		if (ids.length < 2) {
			return;
		}
		this.sharedCompareRan = true;
		this.toggle(true);
		this.compareIds(ids);
	};

	Assistant.prototype.renderComparison = function (comparison) {
		if (!comparison || !comparison.rows || !comparison.rows.length) {
			return el('div');
		}
		var wrap = el('div', { className: 'woassistcart-ai-table-wrap' });
		var table = el('table', { className: 'woassistcart-ai-table' });
		var head = el('thead');
		var headRow = el('tr', {}, [el('th', { text: this.t('compare', 'Compare') })]);
		(comparison.cards || []).forEach(function (card) {
			headRow.appendChild(el('th', { text: card.name || '' }));
		});
		head.appendChild(headRow);
		var body = el('tbody');
		comparison.rows.forEach(function (row) {
			var tr = el('tr', { className: row.differs ? 'woassistcart-ai-row-diff' : '' });
			tr.appendChild(el('th', { scope: 'row', text: row.label || row.key || '' }));
			(row.values || []).forEach(function (value) {
				tr.appendChild(el('td', { text: value === '' ? '—' : value }));
			});
			body.appendChild(tr);
		});
		table.appendChild(head);
		table.appendChild(body);
		wrap.appendChild(table);
		var ids = [];
		(comparison.cards || []).forEach(function (card) {
			if (card && card.id) {
				ids.push(String(card.id));
			}
		});
		if (ids.length >= 2) {
			var self = this;
			wrap.appendChild(
				el(
					'button',
					{
						className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost woassistcart-ai-compare-copy',
						type: 'button',
						onClick: function () {
							self.copyCompareLink(ids.slice(0, 2));
						},
					},
					this.t('copyCompareLink', 'Copy comparison link')
				)
			);
		}
		return wrap;
	};

	Assistant.prototype.cartReceiptText = function (tool, cart) {
		if (tool === 'apply_coupon') {
			return this.t('couponApplied', 'Coupon applied to your cart.');
		}
		if (tool === 'remove_coupon') {
			return this.t('couponRemoved', 'Coupon removed from your cart.');
		}
		if (tool === 'remove_from_cart') {
			return this.t('cartUpdated', 'Your cart was updated.');
		}
		if (tool === 'update_quantity') {
			return this.t('cartUpdated', 'Your cart was updated.');
		}
		if (cart && cart.item_count) {
			return this.t('cartReceipt', 'Here is your cart from WooCommerce.');
		}
		return this.t('cartUpdated', 'Your cart was updated.');
	};

	Assistant.prototype.renderCartReceipt = function (cart) {
		var wrap = el('div', { className: 'woassistcart-ai-receipt' });
		var items = cart && Array.isArray(cart.cards) ? cart.cards : [];
		wrap.appendChild(
			el('p', {
				className: 'woassistcart-ai-receipt-title',
				text: this.t('cartReceiptTitle', 'Cart receipt'),
			})
		);
		if (!items.length) {
			wrap.appendChild(el('p', { text: this.t('cartEmpty', 'Your cart is empty.') }));
			return wrap;
		}
		var list = el('ul', { className: 'woassistcart-ai-receipt-lines' });
		items.forEach(function (item) {
			var qty = item.quantity ? parseInt(item.quantity, 10) : 1;
			if (isNaN(qty) || qty < 1) {
				qty = 1;
			}
			var price = item.price ? decodeText(item.price) : '';
			var attrs =
				item.attribute_labels && item.attribute_labels.length
					? item.attribute_labels.join(', ')
					: '';
			var line = [item.name || '', attrs, price ? qty + ' × ' + price : String(qty)]
				.filter(Boolean)
				.join(' · ');
			list.appendChild(el('li', { text: line }));
		});
		wrap.appendChild(list);
		if (cart.total) {
			wrap.appendChild(
				el('p', {
					className: 'woassistcart-ai-receipt-total',
					text: this.t('cartTotal', 'Total') + ': ' + decodeText(cart.total),
				})
			);
		}
		wrap.appendChild(
			el('p', {
				className: 'woassistcart-ai-receipt-note',
				text: this.t('cartReceiptNote', 'These amounts come from your live WooCommerce cart.'),
			})
		);
		return wrap;
	};

	Assistant.prototype.renderConfirmation = function (confirmation) {
		var self = this;
		var box = el('div', { className: 'woassistcart-ai-confirm' });
		if (confirmation.summary) {
			box.appendChild(el('p', { text: confirmation.summary }));
		}
		if (confirmation.card) {
			box.appendChild(this.productCard(confirmation.card, { displayOnly: true }));
		}
		var actions = el('div', { className: 'woassistcart-ai-confirm-actions' }, [
			el(
				'button',
				{
					className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
					type: 'button',
					onClick: function () {
						self.confirmIntent(confirmation.intent_uuid, false);
					},
				},
				this.t('confirm', 'Confirm')
			),
			el(
				'button',
				{
					className: 'woassistcart-ai-btn',
					type: 'button',
					onClick: function () {
						self.confirmIntent(confirmation.intent_uuid, true);
					},
				},
				this.t('cancel', 'Cancel')
			),
		]);
		box.appendChild(actions);
		return box;
	};

	Assistant.prototype.cardRatingsOn = function () {
		return !!(this.config && this.config.features && this.config.features.cardRatings);
	};

	Assistant.prototype.cardRatingBadge = function (product) {
		if (!this.cardRatingsOn() || !product) {
			return null;
		}
		var count = parseInt(product.review_count, 10);
		var rating = parseFloat(product.average_rating);
		if (isNaN(count) || count < 1 || isNaN(rating) || rating <= 0) {
			return null;
		}
		var label =
			count === 1
				? String(this.t('cardRatingOne', '%s · 1 review')).replace('%s', rating.toFixed(1))
				: String(this.t('cardRating', '%1$s · %2$d reviews'))
						.replace('%1$s', rating.toFixed(1))
						.replace('%2$d', String(count));
		return el('span', {
			className: 'woassistcart-ai-badge woassistcart-ai-badge--rating',
			text: label,
		});
	};

	Assistant.prototype.lowStockBadgeOn = function () {
		return !!(this.config && this.config.features && this.config.features.lowStockBadge);
	};

	Assistant.prototype.backorderMessageOn = function () {
		return !!(this.config && this.config.features && this.config.features.backorderMessage);
	};

	Assistant.prototype.stockBadge = function (product, stockOk) {
		var backorder = !!(product && (product.backorder || product.stock_status === 'onbackorder'));
		if (this.backorderMessageOn() && backorder) {
			return {
				className: 'woassistcart-ai-badge--backorder',
				text: this.t('backorder', 'Available on backorder'),
			};
		}
		if (!stockOk) {
			return {
				className: 'woassistcart-ai-badge--warn',
				text: this.t('outOfStock', 'Out of stock'),
			};
		}
		var qty = product && product.stock_quantity != null ? parseInt(product.stock_quantity, 10) : NaN;
		var threshold = this.config && this.config.lowStockThreshold != null ? parseInt(this.config.lowStockThreshold, 10) : 0;
		if (this.lowStockBadgeOn() && !isNaN(qty) && qty > 0 && !isNaN(threshold) && threshold > 0 && qty <= threshold) {
			return {
				className: 'woassistcart-ai-badge--low',
				text: String(this.t('onlyLeft', 'Only %d left')).replace('%d', String(qty)),
			};
		}
		return {
			className: 'woassistcart-ai-badge--ok',
			text: this.t('inStock', 'In stock'),
		};
	};

	Assistant.prototype.maxAddQuantity = function (product) {
		var max = 99;
		var stock = product && product.stock_quantity != null ? parseInt(product.stock_quantity, 10) : 0;
		if (!isNaN(stock) && stock > 0) {
			max = Math.min(max, stock);
		}
		return Math.max(1, max);
	};

	Assistant.prototype.quantityStepper = function (product) {
		var max = this.maxAddQuantity(product);
		var value = 1;
		var input = el('input', {
			className: 'woassistcart-ai-qty-input',
			type: 'number',
			min: '1',
			max: String(max),
			value: '1',
			inputmode: 'numeric',
			'aria-label': this.t('quantity', 'Quantity'),
		});
		var minus = el(
			'button',
			{
				className: 'woassistcart-ai-qty-btn',
				type: 'button',
				'aria-label': this.t('decreaseQty', 'Decrease quantity'),
				onClick: function (event) {
					event.preventDefault();
					setQty(value - 1);
				},
			},
			'−'
		);
		var plus = el(
			'button',
			{
				className: 'woassistcart-ai-qty-btn',
				type: 'button',
				'aria-label': this.t('increaseQty', 'Increase quantity'),
				onClick: function (event) {
					event.preventDefault();
					setQty(value + 1);
				},
			},
			'+'
		);

		function setQty(next) {
			var n = parseInt(next, 10);
			if (isNaN(n) || n < 1) {
				n = 1;
			}
			if (n > max) {
				n = max;
			}
			value = n;
			input.value = String(n);
			minus.disabled = n <= 1;
			plus.disabled = n >= max;
		}

		function setMax(nextMax) {
			max = Math.max(1, parseInt(nextMax, 10) || 1);
			input.setAttribute('max', String(max));
			setQty(value);
		}

		input.addEventListener('change', function () {
			setQty(input.value);
		});
		input.addEventListener('blur', function () {
			setQty(input.value);
		});
		setQty(1);

		var wrap = el('div', { className: 'woassistcart-ai-qty', role: 'group', 'aria-label': this.t('quantity', 'Quantity') }, [
			minus,
			input,
			plus,
		]);
		wrap.getValue = function () {
			return value;
		};
		wrap.setMax = setMax;
		return wrap;
	};

	Assistant.prototype.addProduct = function (product, card, quantity) {
		if (product.type === 'variable' && !product.variation_id) {
			this.openVariationPicker(product, card);
			return;
		}
		this.stageAdd({
			product_id: product.product_id || product.id,
			quantity: this.clampQuantity(quantity, product),
			variation_id: product.variation_id || 0,
		});
	};

	Assistant.prototype.clampQuantity = function (quantity, product) {
		var n = parseInt(quantity, 10);
		if (isNaN(n) || n < 1) {
			n = 1;
		}
		return Math.min(n, this.maxAddQuantity(product));
	};

	Assistant.prototype.closeVariationSheets = function () {
		var root = this.root;
		if (!root) {
			return;
		}
		var sheets = root.querySelectorAll('.woassistcart-ai-sheet');
		for (var i = 0; i < sheets.length; i++) {
			this.removeNode(sheets[i]);
		}
		var cards = root.querySelectorAll('.woassistcart-ai-card.is-options-open');
		for (var j = 0; j < cards.length; j++) {
			cards[j].classList.remove('is-options-open');
		}
		var buttons = root.querySelectorAll('.woassistcart-ai-choose-options[aria-expanded="true"]');
		for (var k = 0; k < buttons.length; k++) {
			buttons[k].setAttribute('aria-expanded', 'false');
		}
	};

	Assistant.prototype.openVariationPicker = function (product, card) {
		var self = this;
		var productId = String(product.id || '');
		var alreadyOpen = false;
		if (card && card.nextElementSibling && card.nextElementSibling.classList.contains('woassistcart-ai-sheet')) {
			alreadyOpen = card.nextElementSibling.getAttribute('data-product-id') === productId;
		} else if (this.root) {
			var openSheets = this.root.querySelectorAll('.woassistcart-ai-sheet');
			for (var i = 0; i < openSheets.length; i++) {
				if (openSheets[i].getAttribute('data-product-id') === productId) {
					alreadyOpen = true;
					break;
				}
			}
		}

		this.variationPickerSeq += 1;
		var seq = this.variationPickerSeq;
		this.closeVariationSheets();
		if (alreadyOpen) {
			return;
		}

		var sheet = el(
			'div',
			{
				className: 'woassistcart-ai-sheet is-loading',
				dataset: { productId: productId },
				'aria-busy': 'true',
			},
			[
				el(
					'div',
					{
						className: 'woassistcart-ai-sheet-loader',
						role: 'status',
						'aria-live': 'polite',
					},
					[
						el('span', { className: 'woassistcart-ai-spinner', 'aria-hidden': 'true' }),
						el('span', { className: 'woassistcart-ai-sheet-loader-text', text: this.t('loading', 'Loading…') }),
					]
				),
			]
		);
		if (card && card.parentNode) {
			card.parentNode.insertBefore(sheet, card.nextSibling);
			card.classList.add('is-options-open');
			var trigger = card.querySelector('.woassistcart-ai-choose-options');
			if (trigger) {
				trigger.setAttribute('aria-expanded', 'true');
			}
		} else {
			this.transcript.appendChild(sheet);
		}
		if (typeof sheet.scrollIntoView === 'function') {
			try {
				sheet.scrollIntoView({ block: 'nearest', inline: 'nearest' });
			} catch (err) {
				sheet.scrollIntoView(false);
			}
		} else {
			this.scrollToEnd();
		}
		this.request('GET', '/products/' + encodeURIComponent(product.id) + '/variations')
			.then(function (payload) {
				if (seq !== self.variationPickerSeq || !sheet.parentNode) {
					return;
				}
				sheet.classList.remove('is-loading');
				sheet.removeAttribute('aria-busy');
				sheet.replaceChildren();
				sheet.appendChild(el('h3', { className: 'woassistcart-ai-card-name', text: product.name || '' }));
				var selects = {};
				(payload.attributes || []).forEach(function (attribute) {
					var select = el('select', { id: self.id + '-' + productId + '-' + attribute.slug });
					select.appendChild(el('option', { value: '', text: attribute.label }));
					(attribute.options || []).forEach(function (option) {
						select.appendChild(el('option', { value: option, text: option }));
					});
					selects[attribute.slug] = select;
					sheet.appendChild(
						el('div', { className: 'woassistcart-ai-field' }, [
							el('label', { for: select.id, text: attribute.label }),
							select,
						])
					);
				});
				var qty = self.quantityStepper(product);
				var syncQtyMax = function () {
					var attributes = {};
					Object.keys(selects).forEach(function (slug) {
						if (selects[slug].value) {
							attributes[slug] = selects[slug].value;
						}
					});
					var match = (payload.variations || []).find(function (variation) {
						var attrs = variation.attributes || {};
						return Object.keys(selects).every(function (slug) {
							return !attributes[slug] || !attrs[slug] || attrs[slug] === attributes[slug];
						});
					});
					qty.setMax(self.maxAddQuantity(match || product));
					return match;
				};
				Object.keys(selects).forEach(function (slug) {
					selects[slug].addEventListener('change', syncQtyMax);
				});
				var addBtn = el(
					'button',
					{
						className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
						type: 'button',
						onClick: function () {
							var match = syncQtyMax();
							var attributes = {};
							var missing = false;
							Object.keys(selects).forEach(function (slug) {
								if (selects[slug].value) {
									attributes[slug] = selects[slug].value;
								} else {
									missing = true;
								}
							});
							if (missing) {
								self.showError(self.t('chooseOptions', 'Choose options'));
								return;
							}
							self.stageAdd({
								product_id: product.id,
								quantity: self.clampQuantity(qty.getValue(), match || product),
								variation_id: match ? match.id : 0,
								attributes: attributes,
							});
						},
					},
					self.t('addToCart', 'Add to cart')
				);
				sheet.appendChild(
					el('div', { className: 'woassistcart-ai-sheet-cart' }, [
						el('div', { className: 'woassistcart-ai-field' }, [
							el('span', { className: 'woassistcart-ai-qty-label', text: self.t('quantity', 'Quantity') }),
							qty,
						]),
						addBtn,
					])
				);
			})
			.catch(function (error) {
				if (seq !== self.variationPickerSeq) {
					return;
				}
				self.removeNode(sheet);
				if (card) {
					card.classList.remove('is-options-open');
					var failedTrigger = card.querySelector('.woassistcart-ai-choose-options');
					if (failedTrigger) {
						failedTrigger.setAttribute('aria-expanded', 'false');
					}
				}
				self.handleError(error);
			});
	};

	Assistant.prototype.stageAdd = function (args) {
		var self = this;
		this.setBusy(true);
		this.ensureConversation()
			.then(function () {
				args.uuid = self.uuid;
				return self.request('POST', '/cart/add', args);
			})
			.then(function (payload) {
				if (payload && payload.ui) {
					if (self.searchOpen) {
						self.searchReturn = self.input || self.searchBtn;
						self.setSearchOpen(false);
					}
					if (self.cartViewOpen && payload.ui.confirmation) {
						self.showCartConfirmation(payload.ui.confirmation);
					} else {
						self.appendAssistant(payload.ui);
					}
				} else if (payload && payload.result && payload.result.message) {
					self.showError(payload.result.message);
				}
			})
			.catch(function (error) {
				self.handleError(error);
			})
			.then(function () {
				self.setBusy(false);
			});
	};

	Assistant.prototype.confirmIntent = function (intentUuid, cancel) {
		var self = this;
		this.setBusy(true);
		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/confirm', {
					intent_uuid: intentUuid,
					uuid: self.uuid,
					cancel: !!cancel,
				});
			})
			.then(function (payload) {
				if (payload && payload.cancelled) {
					self.clearCartConfirmation();
					if (!self.cartViewOpen) {
						self.appendAssistant({ text: self.t('cancelled', 'Cancelled.') });
					}
					return;
				}
				if (payload && payload.result && payload.result.ok === false) {
					self.showError(
						(payload.result && payload.result.message) ||
							payload.message ||
							self.t('error', 'Something went wrong. Please try again.')
					);
					return;
				}
				if (payload && payload.ui && payload.ui.cart) {
					self.updateCart(payload.ui.cart);
					self.emitCartUpdated(payload.ui.cart);
				} else if (payload && payload.result && payload.result.data && payload.result.data.item_count !== undefined) {
					self.updateCart(payload.result.data);
					self.emitCartUpdated(payload.result.data);
				}
				self.clearCartConfirmation();
				var liveCart = payload && payload.ui && payload.ui.cart ? payload.ui.cart : null;
				var receiptText = self.cartReceiptText(payload && payload.tool, liveCart);
				if (self.cartViewOpen) {
					self.refreshCart({ forceView: true });
					self.loadCartRecommendations(true);
					self.appendAssistant({
						text: receiptText,
						cart: liveCart,
						receipt: !!liveCart,
					});
				} else {
					self.appendAssistant({
						text: receiptText,
						cart: liveCart,
						receipt: !!liveCart,
					});
					self.appendCartRecommendations();
				}
			})
			.catch(function (error) {
				self.handleError(error);
			})
			.then(function () {
				self.setBusy(false);
			});
	};

	Assistant.prototype.emitCartUpdated = function (cart) {
		this.cartSyncIgnoreUntil = Date.now() + 800;
		try {
			document.body.dispatchEvent(new CustomEvent('wc_fragment_refresh'));
		} catch (e) {
			/* ignore */
		}
		document.dispatchEvent(new CustomEvent('woassistcart-ai.cart.updated', { detail: { cart: cart } }));
		if (window.wp && wp.data && wp.data.dispatch) {
			try {
				var store = wp.data.dispatch('wc/store/cart');
				if (store && store.invalidateResolution) {
					store.invalidateResolution('getCartData');
				}
			} catch (err) {
				/* Blocks cart may be absent */
			}
		}
	};

	Assistant.prototype.bindStorefrontCartEvents = function () {
		var self = this;
		if (this.storefrontBound) {
			return;
		}
		this.storefrontBound = true;
		document.addEventListener('woassistcart-ai.cart.updated', function () {
			self.onExternalCartChange();
		});
		if (window.jQuery && jQuery(document.body) && jQuery(document.body).on) {
			jQuery(document.body).on(
				'added_to_cart removed_from_cart updated_cart_totals updated_wc_div wc_fragments_refreshed wc_fragments_loaded',
				function () {
					self.onExternalCartChange();
				}
			);
		}
		if (window.wp && wp.data && wp.data.subscribe) {
			var lastHash = '';
			wp.data.subscribe(function () {
				try {
					var select = wp.data.select('wc/store/cart');
					if (!select || !select.getCartData) {
						return;
					}
					var data = select.getCartData();
					var hash = data && data.items ? String(data.items.length) + ':' + String(data.itemsQuantityCount || '') : '';
					if (hash && hash !== lastHash) {
						lastHash = hash;
						self.onExternalCartChange();
					}
				} catch (err) {
					/* Blocks cart may be absent */
				}
			});
		}
	};

	Assistant.prototype.onExternalCartChange = function () {
		if (Date.now() < this.cartSyncIgnoreUntil) {
			return;
		}
		this.refreshCart({ forceView: this.cartViewOpen });
	};

	Assistant.prototype.canUseCart = function () {
		return !!(this.config && this.config.features && this.config.features.cart && this.nonce);
	};

	Assistant.prototype.canUpdateCartQty = function () {
		return !!(this.config && this.config.features && this.config.features.cartUpdate);
	};

	Assistant.prototype.canRemoveCartItem = function () {
		return !!(this.config && this.config.features && this.config.features.cartRemove);
	};

	Assistant.prototype.canApplyCartCoupon = function () {
		return !!(this.config && this.config.features && this.config.features.cartCoupon);
	};

	Assistant.prototype.cartCouponForm = function (cart) {
		var self = this;
		var wrap = el('div', { className: 'woassistcart-ai-cart-coupon' });
		var applied = cart && Array.isArray(cart.applied_coupons) ? cart.applied_coupons : [];

		if (applied.length) {
			var list = el('ul', { className: 'woassistcart-ai-cart-coupon-list' });
			applied.forEach(function (coupon) {
				if (!coupon || !coupon.code) {
					return;
				}
				var row = el('li', { className: 'woassistcart-ai-cart-coupon-applied' });
				var label = coupon.code;
				if (coupon.discount) {
					label += ' (−' + decodeText(coupon.discount) + ')';
				}
				row.appendChild(el('span', { text: label }));
				row.appendChild(
					el(
						'button',
						{
							className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost',
							type: 'button',
							'aria-label': self.t('removeCoupon', 'Remove coupon') + ' ' + coupon.code,
							onClick: function () {
								self.removeCartCoupon(coupon.code);
							},
						},
						self.t('removeCoupon', 'Remove coupon')
					)
				);
				list.appendChild(row);
			});
			wrap.appendChild(list);
		}

		var inputId = this.id + '-cart-coupon';
		var input = el('input', {
			id: inputId,
			className: 'woassistcart-ai-cart-coupon-input',
			type: 'text',
			autocomplete: 'off',
			spellcheck: 'false',
			maxlength: '40',
			placeholder: this.t('couponPlaceholder', 'Enter coupon code'),
			'aria-label': this.t('couponCode', 'Coupon code'),
		});
		input.value = this.cartCouponDraft || '';
		input.addEventListener('input', function () {
			self.cartCouponDraft = input.value;
		});
		var form = el('form', { className: 'woassistcart-ai-cart-coupon-form' }, [
			el('label', { className: 'woassistcart-ai-cart-coupon-label', for: inputId, text: this.t('couponCode', 'Coupon code') }),
			el('div', { className: 'woassistcart-ai-cart-coupon-row' }, [
				input,
				el(
					'button',
					{
						className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
						type: 'submit',
					},
					this.t('applyCoupon', 'Apply')
				),
			]),
		]);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.applyCartCoupon(input.value);
		});
		wrap.appendChild(form);
		if (this.cartCouponError) {
			wrap.appendChild(
				el('p', {
					className: 'woassistcart-ai-cart-coupon-error',
					role: 'alert',
					text: this.cartCouponError,
				})
			);
		}
		return wrap;
	};

	Assistant.prototype.applyCartCoupon = function (code) {
		code = String(code || '').trim();
		this.cartCouponDraft = code;
		if (!code || this.cartBusy) {
			return;
		}
		this.cartCouponError = '';
		this.cartCouponMutation('/cart/coupon', { code: code }, this.t('couponApplied', 'Coupon applied to your cart.'), true);
	};

	Assistant.prototype.removeCartCoupon = function (code) {
		code = String(code || '').trim();
		if (!code || this.cartBusy) {
			return;
		}
		this.cartCouponError = '';
		this.cartCouponMutation('/cart/coupon/remove', { code: code }, this.t('couponRemoved', 'Coupon removed from your cart.'), false);
	};

	Assistant.prototype.cartCouponMutation = function (path, body, successText, clearDraft) {
		var self = this;
		this.setCartBusy(true);
		this.showError('');
		return this.request('POST', path, body)
			.then(function (payload) {
				var cart = payload && payload.ui && payload.ui.cart ? payload.ui.cart : null;
				if (!cart) {
					throw new Error(self.t('couponApplyError', 'That coupon could not be applied.'));
				}
				if (clearDraft) {
					self.cartCouponDraft = '';
				}
				self.cartCouponError = '';
				self.updateCart(cart);
				self.emitCartUpdated(cart);
				self.renderCartView(cart, { status: 'ready' });
				var live = self.cartView ? self.cartView.querySelector('.woassistcart-ai-cart-live') : null;
				if (live && successText) {
					live.textContent = successText;
				}
				self.loadCartRecommendations(false);
			})
			.catch(function (error) {
				self.cartCouponError =
					(error && error.message) ||
					self.t('couponApplyError', 'That coupon could not be applied.');
				if (self.cartState) {
					self.renderCartView(self.cartState, { status: 'ready' });
				}
			})
			.then(function () {
				self.setCartBusy(false);
			});
	};

	Assistant.prototype.setCartViewOpen = function (open, options) {
		options = options || {};
		var next = !!open && this.canUseCart();
		if (next === this.cartViewOpen && this.cartView && this.cartView.hidden === !next) {
			if (next && !options.skipRefresh) {
				this.refreshCart({ forceView: true, loading: !this.cartState });
			}
			return;
		}
		this.cartViewOpen = next;
		if (next) {
			this.setMenuOpen(false);
			this.setCheckoutViewOpen(false, { skipFocus: true, keepTranscript: true });
			this.setWishlistViewOpen(false, { skipFocus: true, keepTranscript: true });
		}
		if (this.transcript) {
			this.transcript.hidden = next;
		}
		if (this.cartView) {
			this.cartView.hidden = !next;
		}
		if (this.form) {
			this.form.hidden = next;
		}
		if (this.browseBar && next) {
			this.setBrowseHidden(true);
		} else if (!next) {
			this.renderBrowse();
		}
		if (this.quickBar && next) {
			this.quickBar.hidden = true;
		} else if (!next) {
			this.renderQuickActions();
		}
		if (this.compareBar && next) {
			this.compareBar.hidden = true;
		} else if (!next) {
			this.updateCompareBar();
		}
		if (this.privacy && next) {
			this.privacy.hidden = true;
		} else if (!next) {
			this.applyDisclosure();
		}
		if (this.cartBtn) {
			this.cartBtn.setAttribute('aria-pressed', next ? 'true' : 'false');
			this.cartBtn.setAttribute('aria-expanded', next ? 'true' : 'false');
			this.cartBtn.classList.toggle('is-open', next);
		}
		this.panel.classList.toggle('woassistcart-ai-panel--cart', next);
		if (next) {
			if (this.cartState) {
				this.renderCartView(this.cartState, { status: 'ready' });
				this.loadCartRecommendations(false);
			}
			if (!options.skipFocus) {
				this.focusCartView();
			}
			this.refreshCart({ forceView: true, loading: !this.cartState });
		} else {
			this.clearCartConfirmation();
			if (!options.skipFocus && this.cartBtn && this.cartBtn.focus) {
				this.cartBtn.focus();
			}
		}
		this.applyCartButton();
	};

	Assistant.prototype.focusCartView = function () {
		if (!this.cartView) {
			return;
		}
		var heading = this.cartView.querySelector('#' + this.id + '-cart-title');
		if (heading && heading.focus) {
			heading.focus();
			return;
		}
		this.cartView.focus();
	};

	Assistant.prototype.refreshCart = function (options) {
		var self = this;
		options = options || {};
		if (!this.canUseCart()) {
			return Promise.resolve();
		}
		if (options.loading && this.cartViewOpen) {
			this.renderCartView(this.cartState, { status: 'loading' });
		}
		return this.request('GET', '/cart')
			.then(function (payload) {
				if (payload && payload.ui && payload.ui.cart) {
					self.updateCart(payload.ui.cart);
					if (self.cartViewOpen || options.forceView) {
						self.renderCartView(payload.ui.cart, { status: 'ready' });
						self.loadCartRecommendations(false);
					}
				}
			})
			.catch(function () {
				if (self.cartViewOpen || options.forceView) {
					self.renderCartView(null, { status: 'error', error: self.t('cartLoadError', 'Sorry, we couldn\'t load your cart. Please try again.') });
				}
			});
	};

	Assistant.prototype.applyCartButton = function () {
		if (!this.cartBtn) {
			return;
		}
		var cartOn = this.canUseCart();
		this.cartBtn.hidden = !cartOn;
		if (!cartOn) {
			return;
		}
		var label = this.cartViewOpen
			? this.t('backToChat', 'Back to chat')
			: this.cartCount
				? this.t('cartItems', '%d in cart').replace('%d', String(this.cartCount))
				: this.t('viewCart', 'View cart');
		this.cartBtn.setAttribute('aria-label', label);
		this.cartBtn.setAttribute('title', label);
	};

	Assistant.prototype.inChatCheckout = function () {
		return !!(this.config && this.config.features && this.config.features.inChatCheckout);
	};

	Assistant.prototype.checkoutButton = function (cart) {
		var self = this;
		var url = safeUrl((cart && cart.checkout_url) || this.checkoutUrl);
		var count = cart && cart.item_count !== undefined ? cart.item_count : this.cartCount;
		if (!count) {
			return null;
		}
		if (this.inChatCheckout()) {
			return el('button', {
				className: 'woassistcart-ai-btn woassistcart-ai-btn-primary woassistcart-ai-checkout-btn',
				type: 'button',
				text: this.t('proceedToCheckout', 'Proceed to Checkout'),
				onClick: function () {
					if (!self.cartBusy) {
						self.openCheckout();
					}
				},
			});
		}
		if (!url) {
			return null;
		}
		return el('a', {
			className: 'woassistcart-ai-btn woassistcart-ai-btn-primary woassistcart-ai-checkout-btn',
			href: url,
			text: this.t('proceedToCheckout', 'Proceed to Checkout'),
			onClick: function (event) {
				if (self.cartBusy) {
					event.preventDefault();
				}
			},
		});
	};

	Assistant.prototype.openCheckout = function () {
		if (!this.inChatCheckout()) {
			return;
		}
		this.setCheckoutViewOpen(true);
	};

	Assistant.prototype.setCheckoutViewOpen = function (open, options) {
		options = options || {};
		var next = !!open && this.inChatCheckout();
		this.checkoutViewOpen = next;
		if (next) {
			this.setMenuOpen(false);
			if (this.cartViewOpen) {
				this.cartViewOpen = false;
				if (this.cartView) {
					this.cartView.hidden = true;
				}
			}
			if (this.wishlistViewOpen) {
				this.wishlistViewOpen = false;
				if (this.wishlistView) {
					this.wishlistView.hidden = true;
				}
			}
		}
		if (this.transcript && !options.keepTranscript) {
			this.transcript.hidden = next;
		}
		if (this.checkoutView) {
			this.checkoutView.hidden = !next;
		}
		if (this.form && !options.keepTranscript) {
			this.form.hidden = next || this.cartViewOpen;
		}
		if (this.browseBar && next) {
			this.setBrowseHidden(true);
		} else if (!next && !this.cartViewOpen) {
			this.renderBrowse();
		}
		if (this.quickBar && next) {
			this.quickBar.hidden = true;
		} else if (!next && !this.cartViewOpen) {
			this.renderQuickActions();
		}
		if (this.compareBar && next) {
			this.compareBar.hidden = true;
		} else if (!next && !this.cartViewOpen) {
			this.updateCompareBar();
		}
		if (this.privacy && next) {
			this.privacy.hidden = true;
		} else if (!next && !this.cartViewOpen) {
			this.applyDisclosure();
		}
		this.panel.classList.toggle('woassistcart-ai-panel--checkout', next);
		if (next) {
			this.loadCheckout();
		} else if (!options.skipFocus && this.input && this.input.focus) {
			this.input.focus();
		}
	};

	Assistant.prototype.loadCheckout = function () {
		var self = this;
		if (!this.checkoutView) {
			return;
		}
		this.checkoutView.setAttribute('aria-busy', 'true');
		this.checkoutView.replaceChildren(
			el('p', { className: 'woassistcart-ai-checkout-status', text: this.t('checkoutLoading', 'Loading checkout…') })
		);
		this.request('GET', '/checkout')
			.then(function (payload) {
				self.renderCheckout(payload || {});
			})
			.catch(function (error) {
				self.renderCheckout({
					error: (error && error.message) || self.t('checkoutError', 'Sorry, we couldn\'t load checkout. Please try again.'),
				});
			});
	};

	Assistant.prototype.checkoutField = function (name, label, value, type) {
		var id = this.id + '-co-' + name;
		var input = el(type === 'select' ? 'select' : 'input', {
			id: id,
			name: name,
			type: type === 'select' ? null : type || 'text',
			value: type === 'select' ? null : value || '',
		});
		if (type !== 'select') {
			input.value = value || '';
		}
		return {
			wrap: el('label', { className: 'woassistcart-ai-checkout-field', for: id }, [
				el('span', { text: label }),
				input,
			]),
			input: input,
		};
	};

	Assistant.prototype.renderCheckout = function (payload) {
		var self = this;
		if (!this.checkoutView) {
			return;
		}
		this.checkoutView.setAttribute('aria-busy', 'false');
		var title = el('h2', {
			className: 'woassistcart-ai-cart-title',
			id: this.id + '-checkout-title',
			tabindex: '-1',
			text: this.t('checkout', 'Checkout'),
		});
		var body = [];
		if (payload.error) {
			body.push(el('p', { className: 'woassistcart-ai-checkout-status', role: 'alert', text: payload.error }));
		} else if (payload.needs_login) {
			body.push(el('p', { text: this.t('checkoutLogin', 'Please sign in to check out.') }));
		} else if (!payload.cart || !payload.cart.item_count) {
			body.push(el('p', { text: this.t('checkoutEmpty', 'Your cart is empty.') }));
		} else {
			var fields = payload.fields || {};
			var first = this.checkoutField('billing_first_name', this.t('billingFirstName', 'First name'), fields.billing_first_name);
			var last = this.checkoutField('billing_last_name', this.t('billingLastName', 'Last name'), fields.billing_last_name);
			var email = this.checkoutField('billing_email', this.t('billingEmail', 'Email'), fields.billing_email, 'email');
			var phone = this.checkoutField('billing_phone', this.t('billingPhone', 'Phone'), fields.billing_phone, 'tel');
			var country = this.checkoutField('billing_country', this.t('billingCountry', 'Country'), fields.billing_country, 'select');
			(payload.countries || []).forEach(function (row) {
				country.input.appendChild(el('option', { value: row.code, text: row.name }));
			});
			if (fields.billing_country) {
				country.input.value = fields.billing_country;
			}
			var address = this.checkoutField('billing_address_1', this.t('billingAddress', 'Address'), fields.billing_address_1);
			var city = this.checkoutField('billing_city', this.t('billingCity', 'City'), fields.billing_city);
			var state = this.checkoutField('billing_state', this.t('billingState', 'State'), fields.billing_state);
			var postcode = this.checkoutField('billing_postcode', this.t('billingPostcode', 'Postcode'), fields.billing_postcode);
			body.push(first.wrap, last.wrap, email.wrap, phone.wrap, country.wrap, address.wrap, city.wrap, state.wrap, postcode.wrap);
			var shipping = null;
			if (payload.shipping && payload.shipping.length) {
				shipping = this.checkoutField('shipping_method', this.t('shippingMethod', 'Shipping'), payload.shipping[0].id, 'select');
				payload.shipping.forEach(function (row) {
					shipping.input.appendChild(el('option', { value: row.id, text: row.label }));
				});
				body.push(shipping.wrap);
			}
			var payment = this.checkoutField('payment_method', this.t('paymentMethod', 'Payment method'), '', 'select');
			(payload.gateways || []).forEach(function (row) {
				payment.input.appendChild(el('option', { value: row.id, text: row.title }));
			});
			body.push(payment.wrap);
			var terms = null;
			if (payload.terms) {
				terms = el('input', { type: 'checkbox', id: this.id + '-co-terms' });
				body.push(
					el('label', { className: 'woassistcart-ai-checkout-terms', for: this.id + '-co-terms' }, [
						terms,
						el('span', { text: this.t('acceptTerms', 'I agree to the terms and conditions') }),
					])
				);
			}
			if (payload.cart.total) {
				body.push(el('p', { className: 'woassistcart-ai-checkout-total', text: this.t('cartTotal', 'Total') + ': ' + payload.cart.total }));
			}
			if (!payload.gateways || !payload.gateways.length) {
				body.push(el('p', { text: this.t('checkoutNoPay', 'No payment method is available in chat. Continue on the checkout page.') }));
				var checkoutUrl = safeUrl(payload.checkout_url || (payload.cart && payload.cart.checkout_url) || this.checkoutUrl);
				if (checkoutUrl) {
					body.push(
						el('a', {
							className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
							href: checkoutUrl,
							text: this.t('openCheckoutPage', 'Open checkout page'),
						})
					);
				}
			} else {
				body.push(
					el(
						'button',
						{
							className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
							type: 'button',
							onClick: function () {
								self.placeCheckout({
									billing_first_name: first.input.value,
									billing_last_name: last.input.value,
									billing_email: email.input.value,
									billing_phone: phone.input.value,
									billing_country: country.input.value,
									billing_address_1: address.input.value,
									billing_city: city.input.value,
									billing_state: state.input.value,
									billing_postcode: postcode.input.value,
									shipping_method: shipping ? shipping.input.value : '',
									payment_method: payment.input.value,
									terms: terms ? !!terms.checked : true,
								});
							},
						},
						this.t('placeOrder', 'Place order')
					)
				);
			}
		}
		body.push(
			el(
				'button',
				{
					className: 'woassistcart-ai-btn',
					type: 'button',
					onClick: function () {
						self.setCheckoutViewOpen(false);
					},
				},
				this.t('backToChat', 'Back to chat')
			)
		);
		this.checkoutView.replaceChildren(
			el('div', { className: 'woassistcart-ai-cart-head' }, [title]),
			el('div', { className: 'woassistcart-ai-checkout-body' }, body)
		);
		if (title.focus) {
			title.focus();
		}
	};

	Assistant.prototype.placeCheckout = function (fields) {
		var self = this;
		if (this.checkoutBusy) {
			return;
		}
		this.checkoutBusy = true;
		this.request('POST', '/checkout', fields)
			.then(function (payload) {
				self.checkoutBusy = false;
				self.updateCart({ item_count: 0, cards: [], checkout_url: self.checkoutUrl });
				var text = self.t('checkoutSuccess', 'Order placed.');
				if (payload && payload.order_number) {
					text += ' #' + payload.order_number;
				}
				if (payload && payload.total) {
					text += ' · ' + payload.total;
				}
				self.setCheckoutViewOpen(false, { skipFocus: true });
				self.appendAssistant({ text: text });
				var links = [];
				var pay = safeUrl(payload && payload.pay_url);
				var thanks = safeUrl(payload && payload.thankyou_url);
				if (payload && payload.needs_pay && pay) {
					links.push(el('a', { className: 'woassistcart-ai-btn woassistcart-ai-btn-primary', href: pay, text: self.t('checkoutPay', 'Continue to payment') }));
				} else if (thanks) {
					links.push(el('a', { className: 'woassistcart-ai-btn', href: thanks, text: self.t('checkoutThanks', 'View order') }));
				}
				if (links.length && self.transcript) {
					self.transcript.appendChild(el('div', { className: 'woassistcart-ai-checkout-links' }, links));
				}
			})
			.catch(function (error) {
				self.checkoutBusy = false;
				self.loadCheckout();
				self.showError((error && error.message) || self.t('checkoutError', 'Sorry, we couldn\'t load checkout. Please try again.'));
			});
	};

	Assistant.prototype.wishlistEnabled = function () {
		return !!(this.config && this.config.features && this.config.features.wishlist);
	};

	Assistant.prototype.applyWishlistButton = function () {
		if (!this.wishlistBtn) {
			return;
		}
		var on = this.wishlistEnabled();
		this.wishlistBtn.hidden = !on;
		if (!on) {
			return;
		}
		var label = this.wishlistViewOpen ? this.t('backToChat', 'Back to chat') : this.t('viewWishlist', 'View wishlist');
		this.wishlistBtn.setAttribute('aria-label', label);
		this.wishlistBtn.setAttribute('title', label);
		this.wishlistBtn.setAttribute('aria-pressed', this.wishlistViewOpen ? 'true' : 'false');
		this.wishlistBtn.setAttribute('aria-expanded', this.wishlistViewOpen ? 'true' : 'false');
	};

	Assistant.prototype.applyWishlist = function (wishlist) {
		this.wishlistState = wishlist || { count: 0, items: [] };
		this.wishlistIds = {};
		(this.wishlistState.items || []).forEach(function (item) {
			if (item && item.product_id) {
				this.wishlistIds[item.product_id] = item;
			}
		}, this);
		this.applyWishlistButton();
		this.syncWishlistSaveButtons();
		if (this.wishlistViewOpen) {
			this.renderWishlist(this.wishlistState);
		}
	};

	Assistant.prototype.syncWishlistSaveButtons = function () {
		var self = this;
		if (!this.panel) {
			return;
		}
		Array.prototype.forEach.call(this.panel.querySelectorAll('.woassistcart-ai-wishlist-save'), function (btn) {
			var id = parseInt(btn.getAttribute('data-product-id') || '0', 10);
			var saved = !!(id && self.wishlistIds[id]);
			btn.textContent = saved ? self.t('savedToWishlist', 'Saved') : self.t('saveToWishlist', 'Save');
		});
	};

	Assistant.prototype.setWishlistViewOpen = function (open, options) {
		options = options || {};
		var next = !!open && this.wishlistEnabled();
		this.wishlistViewOpen = next;
		if (next) {
			this.setMenuOpen(false);
			if (this.cartViewOpen) {
				this.cartViewOpen = false;
				if (this.cartView) {
					this.cartView.hidden = true;
				}
			}
			if (this.checkoutViewOpen) {
				this.checkoutViewOpen = false;
				if (this.checkoutView) {
					this.checkoutView.hidden = true;
				}
			}
		}
		if (this.transcript && !options.keepTranscript) {
			this.transcript.hidden = next;
		}
		if (this.wishlistView) {
			this.wishlistView.hidden = !next;
		}
		if (this.form && !options.keepTranscript) {
			this.form.hidden = next || this.cartViewOpen || this.checkoutViewOpen;
		}
		if (this.browseBar && next) {
			this.setBrowseHidden(true);
		} else if (!next && !this.cartViewOpen && !this.checkoutViewOpen) {
			this.renderBrowse();
		}
		if (this.quickBar && next) {
			this.quickBar.hidden = true;
		} else if (!next && !this.cartViewOpen && !this.checkoutViewOpen) {
			this.renderQuickActions();
		}
		if (this.compareBar && next) {
			this.compareBar.hidden = true;
		} else if (!next && !this.cartViewOpen && !this.checkoutViewOpen) {
			this.updateCompareBar();
		}
		if (this.privacy && next) {
			this.privacy.hidden = true;
		} else if (!next && !this.cartViewOpen && !this.checkoutViewOpen) {
			this.applyDisclosure();
		}
		this.panel.classList.toggle('woassistcart-ai-panel--wishlist', next);
		this.applyWishlistButton();
		if (next) {
			this.loadWishlist();
		} else if (!options.skipFocus && this.input && this.input.focus) {
			this.input.focus();
		}
	};

	Assistant.prototype.refreshWishlist = function () {
		var self = this;
		if (!this.wishlistEnabled()) {
			return Promise.resolve();
		}
		return this.request('GET', '/wishlist')
			.then(function (payload) {
				self.applyWishlist(payload || {});
			})
			.catch(function () {});
	};

	Assistant.prototype.loadWishlist = function () {
		var self = this;
		if (!this.wishlistView) {
			return;
		}
		this.wishlistView.setAttribute('aria-busy', 'true');
		this.wishlistView.replaceChildren(
			el('p', { className: 'woassistcart-ai-wishlist-status', text: this.t('wishlistLoading', 'Loading wishlist…') })
		);
		this.request('GET', '/wishlist')
			.then(function (payload) {
				self.applyWishlist(payload || {});
				self.renderWishlist(payload || {});
			})
			.catch(function (error) {
				self.renderWishlist({
					error: (error && error.message) || self.t('wishlistError', 'Sorry, we couldn\'t load your wishlist. Please try again.'),
				});
			});
	};

	Assistant.prototype.wishlistSaveButton = function (product) {
		var self = this;
		var saved = !!(product && this.wishlistIds[product.id]);
		return el(
			'button',
			{
				className: 'woassistcart-ai-btn woassistcart-ai-wishlist-save',
				type: 'button',
				'data-product-id': String(product.id || ''),
				text: saved ? this.t('savedToWishlist', 'Saved') : this.t('saveToWishlist', 'Save'),
				onClick: function () {
					self.request('POST', '/wishlist', { product_id: product.id, variation_id: product.variation_id || 0 })
						.then(function (payload) {
							if (payload && payload.wishlist) {
								self.applyWishlist(payload.wishlist);
							} else {
								self.refreshWishlist();
							}
						})
						.catch(function (error) {
							self.showError((error && error.message) || self.t('wishlistError', 'Sorry, we couldn\'t load your wishlist. Please try again.'));
						});
				},
			}
		);
	};

	Assistant.prototype.renderWishlist = function (payload) {
		var self = this;
		if (!this.wishlistView) {
			return;
		}
		this.wishlistView.setAttribute('aria-busy', 'false');
		var title = el('h2', {
			className: 'woassistcart-ai-cart-title',
			id: this.id + '-wishlist-title',
			tabindex: '-1',
			text: this.t('wishlist', 'Wishlist'),
		});
		var body = [];
		if (payload.error) {
			body.push(el('p', { className: 'woassistcart-ai-wishlist-status', role: 'alert', text: payload.error }));
		} else if (!payload.items || !payload.items.length) {
			body.push(el('p', { text: this.t('wishlistEmpty', 'Your wishlist is empty.') }));
		} else {
			payload.items.forEach(function (item) {
				var row = [
					el('strong', { text: item.name || '' }),
					el('span', { text: item.price || '' }),
				];
				if (item.dropped) {
					row.push(el('span', { className: 'woassistcart-ai-wishlist-drop', text: self.t('priceDropped', 'Price dropped') }));
				}
				var permalink = safeUrl(item.permalink);
				if (permalink) {
					row.push(el('a', { className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost', href: permalink, target: '_blank', rel: 'noopener noreferrer' }, self.t('viewProduct', 'View product')));
				}
				row.push(
					el(
						'button',
						{
							className: 'woassistcart-ai-btn',
							type: 'button',
							text: self.t('wishlistRemove', 'Remove'),
							onClick: function () {
								self.request('POST', '/wishlist/remove', { id: item.id }).then(function (result) {
									self.applyWishlist((result && result.wishlist) || {});
								});
							},
						}
					)
				);
				if (item.watching) {
					row.push(el('p', { className: 'woassistcart-ai-wishlist-watch', text: self.t('watchingPrice', 'Watching for a price drop') }));
				} else {
					var email = el('input', {
						type: 'email',
						placeholder: self.t('wishlistEmail', 'Your email'),
						'aria-label': self.t('wishlistEmail', 'Your email'),
					});
					row.push(email);
					row.push(
						el(
							'button',
							{
								className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
								type: 'button',
								text: self.t('watchPriceDrop', 'Watch price drop'),
								onClick: function () {
									self.request('POST', '/wishlist/watch', { id: item.id, email: String(email.value || '').trim() })
										.then(function (result) {
											self.applyWishlist((result && result.wishlist) || {});
										})
										.catch(function (error) {
											self.showError((error && error.message) || self.t('wishlistError', 'Sorry, we couldn\'t load your wishlist. Please try again.'));
										});
								},
							}
						)
					);
				}
				body.push(el('div', { className: 'woassistcart-ai-wishlist-item' }, row));
			});
		}
		body.push(
			el(
				'button',
				{
					className: 'woassistcart-ai-btn',
					type: 'button',
					onClick: function () {
						self.setWishlistViewOpen(false);
					},
				},
				this.t('backToChat', 'Back to chat')
			)
		);
		this.wishlistView.replaceChildren(
			el('div', { className: 'woassistcart-ai-cart-head' }, [title]),
			el('div', { className: 'woassistcart-ai-wishlist-body' }, body)
		);
		if (title.focus) {
			title.focus();
		}
	};

	Assistant.prototype.updateCart = function (cart) {
		if (!cart) {
			return;
		}
		this.cartState = cart;
		this.cartCount = cart.item_count || 0;
		this.checkoutUrl = safeUrl(cart.checkout_url);
		this.cartUrl = safeUrl(cart.cart_url) || this.checkoutUrl;
		this.applyCartButton();
		if (this.cartBadge) {
			if (this.cartCount) {
				this.cartBadge.hidden = false;
				this.cartBadge.textContent = this.cartCount > 99 ? '99+' : String(this.cartCount);
			} else {
				this.cartBadge.hidden = true;
				this.cartBadge.textContent = '';
			}
		}
		if (this.launcher) {
			var badge = this.launcher.querySelector('.woassistcart-ai-launcher-badge');
			if (this.cartCount) {
				if (!badge) {
					badge = el('span', { className: 'woassistcart-ai-launcher-badge' });
					this.launcher.appendChild(badge);
				}
				badge.textContent = String(this.cartCount);
			} else if (badge) {
				this.removeNode(badge);
			}
		}
	};

	Assistant.prototype.setCartBusy = function (busy) {
		this.cartBusy = !!busy;
		if (this.cartView) {
			this.cartView.setAttribute('aria-busy', this.cartBusy ? 'true' : 'false');
			this.cartView.classList.toggle('is-updating', this.cartBusy);
		}
		if (this.cartViewOpen && this.cartState && this.cartBusy) {
			var live = this.cartView ? this.cartView.querySelector('.woassistcart-ai-cart-live') : null;
			if (live) {
				live.textContent = this.t('cartUpdating', 'Updating cart…');
			}
		}
	};

	Assistant.prototype.cartMutation = function (path, body) {
		var self = this;
		this.setCartBusy(true);
		this.showError('');
		return this.request('POST', path, body)
			.then(function (payload) {
				var cart = payload && payload.ui && payload.ui.cart ? payload.ui.cart : null;
				if (!cart) {
					throw new Error(self.t('cartUpdateError', 'Sorry, we couldn\'t update your cart. Please try again.'));
				}
				self.updateCart(cart);
				self.emitCartUpdated(cart);
				self.renderCartView(cart, { status: 'ready' });
				self.loadCartRecommendations(false);
			})
			.catch(function (error) {
				var message =
					(error && error.message) ||
					self.t('cartUpdateError', 'Sorry, we couldn\'t update your cart. Please try again.');
				self.renderCartView(null, { status: 'error', error: message });
			})
			.then(function () {
				self.setCartBusy(false);
			});
	};

	Assistant.prototype.updateCartQuantity = function (key, quantity) {
		if (!key || this.cartBusy) {
			return;
		}
		this.cartMutation('/cart/update', { cart_item_key: key, quantity: quantity });
	};

	Assistant.prototype.removeCartLine = function (key) {
		if (!key || this.cartBusy) {
			return;
		}
		this.cartMutation('/cart/remove', { cart_item_key: key });
	};

	Assistant.prototype.renderCartView = function (cart, meta) {
		if (!this.cartView) {
			return;
		}
		meta = meta || {};
		var self = this;
		var keepFocus = this.cartView.contains(document.activeElement);
		var status = meta.status || 'ready';
		var headingId = this.id + '-cart-title';
		var title = el('h2', {
			className: 'woassistcart-ai-cart-title',
			id: headingId,
			tabindex: '-1',
			text: this.t('yourCart', 'Your Cart'),
		});
		var live = el('span', { className: 'woassistcart-ai-cart-live', 'aria-live': 'polite' });
		var body = [];

		if (this.cartConfirm) {
			body.push(this.renderConfirmation(this.cartConfirm));
		}

		if (status === 'loading') {
			live.textContent = this.t('cartLoading', 'Loading cart…');
			body.push(
				el('div', { className: 'woassistcart-ai-cart-state woassistcart-ai-cart-state--loading' }, [
					el('span', { className: 'woassistcart-ai-spinner', 'aria-hidden': 'true' }),
					el('p', { text: this.t('cartLoading', 'Loading cart…') }),
				])
			);
		} else if (status === 'error') {
			live.textContent = meta.error || this.t('cartLoadError', 'Sorry, we couldn\'t load your cart. Please try again.');
			body.push(
				el('div', { className: 'woassistcart-ai-cart-state woassistcart-ai-cart-state--error', role: 'alert' }, [
					el('p', {
						text: meta.error || this.t('cartUpdateError', 'Sorry, we couldn\'t update your cart. Please try again.'),
					}),
					el(
						'button',
						{
							className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
							type: 'button',
							onClick: function () {
								self.refreshCart({ forceView: true, loading: true });
							},
						},
						this.t('retry', 'Retry')
					),
					el(
						'button',
						{
							className: 'woassistcart-ai-btn',
							type: 'button',
							onClick: function () {
								self.setCartViewOpen(false);
							},
						},
						this.t('continueShopping', 'Continue Shopping')
					),
				])
			);
			} else {
				var items = cart && Array.isArray(cart.cards) ? cart.cards : [];
				if (!items.length) {
					this.cartRecs = [];
					this.cartRecsKey = '';
					body.push(
						el('div', { className: 'woassistcart-ai-cart-state woassistcart-ai-cart-state--empty' }, [
							el('p', { text: this.t('cartEmpty', 'Your cart is empty.') }),
						])
					);
				} else {
					var list = el('ul', { className: 'woassistcart-ai-cart-lines' });
					items.forEach(function (item) {
						list.appendChild(self.cartLine(item));
					});
					body.push(list);
					body.push(this.cartTotals(cart));
					if (this.canApplyCartCoupon()) {
						body.push(this.cartCouponForm(cart));
					}
				}
			body.push(this.cartActions(cart, items.length));
			if (items.length) {
				body.push(this.cartRecsMount());
			}
		}

		this.cartView.replaceChildren(
			el('div', { className: 'woassistcart-ai-cart-head' }, [title, live]),
			el('div', { className: 'woassistcart-ai-cart-body' }, body)
		);
		if (keepFocus) {
			this.focusCartView();
		}
	};

	Assistant.prototype.cartLine = function (item) {
		var self = this;
		var imageWrap = el('div', { className: 'woassistcart-ai-cart-line-image' });
		var src = safeUrl(item.image_url);
		if (src) {
			var img = el('img', { alt: item.name || '' });
			img.src = src;
			imageWrap.appendChild(img);
		}
		var name = item.name || '';
		var permalink = safeUrl(item.permalink);
		var title = permalink
			? el('a', { className: 'woassistcart-ai-cart-line-name', href: permalink, target: '_blank', rel: 'noopener noreferrer' }, name)
			: el('p', { className: 'woassistcart-ai-cart-line-name', text: name });
		var priceText = item.price ? decodeText(item.price) : '';
		var qty = item.quantity ? parseInt(item.quantity, 10) : 1;
		if (isNaN(qty) || qty < 1) {
			qty = 1;
		}
		var meta = el('p', {
			className: 'woassistcart-ai-cart-line-meta',
			text: priceText ? priceText + ' × ' + String(qty) : String(qty),
		});
		var attrs =
			item.attribute_labels && item.attribute_labels.length
				? el('p', { className: 'woassistcart-ai-cart-line-attrs', text: item.attribute_labels.join(', ') })
				: null;
		var controls = el('div', { className: 'woassistcart-ai-cart-line-controls' });
		if (this.canUpdateCartQty() && item.cart_item_key) {
			controls.appendChild(this.cartQuantityStepper(item, qty));
		}
		if (this.canRemoveCartItem() && item.cart_item_key) {
			controls.appendChild(
				el(
					'button',
					{
						className: 'woassistcart-ai-btn woassistcart-ai-btn-ghost woassistcart-ai-cart-remove',
						type: 'button',
						'aria-label': this.t('removeNamedItem', 'Remove %s from cart').replace('%s', name),
						onClick: function () {
							self.removeCartLine(item.cart_item_key);
						},
					},
					this.t('removeItem', 'Remove')
				)
			);
		}
		return el(
			'li',
			{ className: 'woassistcart-ai-cart-line', dataset: { cartItemKey: item.cart_item_key || '' } },
			[
				imageWrap,
				el('div', { className: 'woassistcart-ai-cart-line-body' }, [title, attrs, meta, controls]),
			]
		);
	};

	Assistant.prototype.cartQuantityStepper = function (item, value) {
		var self = this;
		var key = item.cart_item_key;
		var max = this.maxAddQuantity(item);
		var input = el('input', {
			className: 'woassistcart-ai-qty-input',
			type: 'number',
			min: this.canRemoveCartItem() ? '0' : '1',
			max: String(max),
			value: String(value),
			inputmode: 'numeric',
			'aria-label': this.t('quantity', 'Quantity') + ' — ' + (item.name || ''),
		});

		function commit(next) {
			var n = parseInt(next, 10);
			if (isNaN(n)) {
				n = value;
			}
			if (n < 1) {
				if (self.canRemoveCartItem()) {
					self.removeCartLine(key);
					return;
				}
				n = 1;
			}
			if (n > max) {
				n = max;
			}
			input.value = String(n);
			if (n === value || self.cartBusy) {
				return;
			}
			self.updateCartQuantity(key, n);
		}

		var minus = el(
			'button',
			{
				className: 'woassistcart-ai-qty-btn',
				type: 'button',
				'aria-label': this.t('decreaseQty', 'Decrease quantity') + ' — ' + (item.name || ''),
				onClick: function (event) {
					event.preventDefault();
					commit(value - 1);
				},
			},
			'−'
		);
		var plus = el(
			'button',
			{
				className: 'woassistcart-ai-qty-btn',
				type: 'button',
				'aria-label': this.t('increaseQty', 'Increase quantity') + ' — ' + (item.name || ''),
				onClick: function (event) {
					event.preventDefault();
					commit(value + 1);
				},
			},
			'+'
		);
		minus.disabled = value <= 1 && !this.canRemoveCartItem();
		plus.disabled = value >= max;
		input.addEventListener('change', function () {
			commit(input.value);
		});
		return el('div', { className: 'woassistcart-ai-qty', role: 'group', 'aria-label': this.t('quantity', 'Quantity') }, [
			minus,
			input,
			plus,
		]);
	};

	Assistant.prototype.cartTotals = function (cart) {
		var rows = [];
		if (cart.subtotal) {
			rows.push(
				el('div', { className: 'woassistcart-ai-cart-total-row' }, [
					el('span', { text: this.t('subtotal', 'Subtotal') }),
					el('span', { text: decodeText(cart.subtotal) }),
				])
			);
		}
		if (cart.discount && cart.applied_coupons && cart.applied_coupons.length) {
			rows.push(
				el('div', { className: 'woassistcart-ai-cart-total-row' }, [
					el('span', { text: this.t('cartDiscount', 'Discount') }),
					el('span', { text: '−' + decodeText(cart.discount) }),
				])
			);
		}
		if (cart.total && cart.total !== cart.subtotal) {
			rows.push(
				el('div', { className: 'woassistcart-ai-cart-total-row woassistcart-ai-cart-total-row--grand' }, [
					el('span', { text: this.t('cartTotal', 'Total') }),
					el('span', { text: decodeText(cart.total) }),
				])
			);
		} else if (cart.total && !cart.subtotal) {
			rows.push(
				el('div', { className: 'woassistcart-ai-cart-total-row woassistcart-ai-cart-total-row--grand' }, [
					el('span', { text: this.t('cartTotal', 'Total') }),
					el('span', { text: decodeText(cart.total) }),
				])
			);
		}
		var shipping = cart && cart.free_shipping ? cart.free_shipping : null;
		var shippingText = '';
		if (shipping && shipping.message) {
			shippingText = decodeText(shipping.message);
		} else if (shipping && shipping.qualified) {
			shippingText = this.t('freeShippingReached', 'Your cart qualifies for free shipping.');
		} else if (shipping && shipping.remaining) {
			shippingText = this.t('freeShippingLeft', 'Add %s more for free shipping.').replace('%s', decodeText(shipping.remaining));
		}
		if (shippingText) {
			rows.push(el('p', { className: 'woassistcart-ai-cart-free-shipping', text: shippingText }));
		}
		var budget = cart && cart.budget ? cart.budget : null;
		var budgetText = '';
		if (budget && budget.message) {
			budgetText = decodeText(budget.message);
		} else if (budget && budget.remaining && budget.budget) {
			budgetText = this.t('budgetLeft', '%1$s left of your %2$s budget.')
				.replace('%1$s', decodeText(budget.remaining))
				.replace('%2$s', decodeText(budget.budget));
		}
		if (budgetText) {
			rows.push(el('p', { className: 'woassistcart-ai-cart-budget', text: budgetText }));
		}
		if (!rows.length) {
			return null;
		}
		return el('div', { className: 'woassistcart-ai-cart-totals' }, rows);
	};

	Assistant.prototype.cartActions = function (cart, count) {
		var self = this;
		var checkout = count ? this.checkoutButton(cart) : null;
		return el('div', { className: 'woassistcart-ai-cart-actions' }, [
			el(
				'button',
				{
					className: 'woassistcart-ai-btn' + (count ? '' : ' woassistcart-ai-btn-primary'),
					type: 'button',
					onClick: function () {
						self.setCartViewOpen(false);
					},
				},
				this.t('continueShopping', 'Continue Shopping')
			),
			checkout,
		]);
	};

	Assistant.prototype.canShowCartRecs = function () {
		return !!(this.config && this.config.features && this.config.features.recommendCart);
	};

	Assistant.prototype.canShowChatRecs = function () {
		if (!this.config || !this.config.features) {
			return false;
		}
		return !!(this.config.features.recommendChat || this.config.features.recommendCart);
	};

	Assistant.prototype.cartRecsMount = function () {
		var mount = el('div', { className: 'woassistcart-ai-cart-recs' });
		if (this.cartRecs && this.cartRecs.length) {
			this.cartRecs.forEach(function (block) {
				mount.appendChild(block);
			});
		} else if (this.cartRecsLoading) {
			mount.appendChild(
				el('p', {
					className: 'woassistcart-ai-cart-recs-status',
					text: this.t('loading', 'Loading…'),
				})
			);
		}
		return mount;
	};

	Assistant.prototype.loadCartRecommendations = function (force) {
		var self = this;
		if (!this.cartViewOpen || !this.canShowCartRecs()) {
			return;
		}
		var items = this.cartState && Array.isArray(this.cartState.cards) ? this.cartState.cards : [];
		if (!items.length) {
			this.cartRecs = [];
			this.cartRecsKey = '';
			this.cartRecsLoading = false;
			return;
		}
		var key = items
			.map(function (item) {
				return String(item.product_id || item.id || '');
			})
			.filter(Boolean)
			.sort()
			.join(',');
		if (!force && key && key === this.cartRecsKey && !this.cartRecsLoading) {
			return;
		}
		this.cartRecsKey = key;
		this.cartRecsLoading = true;
		var mount = this.cartView ? this.cartView.querySelector('.woassistcart-ai-cart-recs') : null;
		if (mount && !this.cartRecs.length) {
			mount.replaceChildren(
				el('p', {
					className: 'woassistcart-ai-cart-recs-status',
					text: this.t('loading', 'Loading…'),
				})
			);
		}
		this.request('GET', '/recommendations?context=cart')
			.then(function (payload) {
				self.cartRecsLoading = false;
				if (!self.cartViewOpen) {
					return;
				}
				var blocks = payload && Array.isArray(payload.blocks) ? payload.blocks : [];
				self.cartRecs = self.buildRecommendationNodes(blocks);
				var host = self.cartView.querySelector('.woassistcart-ai-cart-recs');
				if (!host) {
					return;
				}
				host.replaceChildren();
				if (!self.cartRecs.length) {
					return;
				}
				self.cartRecs.forEach(function (node) {
					host.appendChild(node);
				});
			})
			.catch(function () {
				self.cartRecsLoading = false;
				var host = self.cartView ? self.cartView.querySelector('.woassistcart-ai-cart-recs') : null;
				if (host && !self.cartRecs.length) {
					host.replaceChildren();
				}
			});
	};

	Assistant.prototype.buildRecommendationNodes = function (blocks) {
		var self = this;
		var nodes = [];
		(blocks || []).forEach(function (block) {
			if (!block || !Array.isArray(block.products) || !block.products.length) {
				return;
			}
			var headline =
				block.headline ||
				self.t('completeYourPurchase', 'Complete your purchase') ||
				self.t('youMayAlsoNeed', 'You may also need');
			nodes.push(
				el('div', { className: 'woassistcart-ai-cart-rec-block' }, [
					el('p', { className: 'woassistcart-ai-cards-label', text: headline }),
					self.renderCards(block.products, '', { hideCompare: true, hideCountLabel: true }),
				])
			);
		});
		return nodes;
	};

	Assistant.prototype.appendCartRecommendations = function () {
		var self = this;
		if (this.cartViewOpen || !this.canShowChatRecs()) {
			return;
		}
		this.request('GET', '/recommendations?context=cart')
			.then(function (payload) {
				if (self.cartViewOpen) {
					return;
				}
				var blocks = payload && Array.isArray(payload.blocks) ? payload.blocks : [];
				blocks.forEach(function (block) {
					if (!block || !Array.isArray(block.products) || !block.products.length) {
						return;
					}
					self.appendAssistant({
						text: '',
						products: block.products,
						cardsLabel:
							block.headline ||
							self.t('youMayAlsoNeed', 'You may also need'),
					});
					self.refreshProductCards(block.products);
				});
			})
			.catch(function () {
				/* Optional suggestions after add-to-cart. */
			});
	};

	Assistant.prototype.showCartConfirmation = function (confirmation) {
		this.cartConfirm = confirmation;
		if (this.cartViewOpen) {
			this.renderCartView(this.cartState, { status: this.cartState ? 'ready' : 'loading' });
			if (this.cartState && this.cartState.cards && this.cartState.cards.length) {
				this.loadCartRecommendations(false);
			}
		} else {
			this.appendAssistant({ confirmation: confirmation });
		}
	};

	Assistant.prototype.clearCartConfirmation = function () {
		this.cartConfirm = null;
	};

	Assistant.prototype.bindPriceRefresh = function () {
		var self = this;
		if (this.priceRefreshBound) {
			return;
		}
		this.priceRefreshBound = true;
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && self.open) {
				self.refreshVisibleProductCards();
			}
		});
	};

	Assistant.prototype.startPriceRefresh = function () {
		var self = this;
		if (this.priceRefreshTimer) {
			return;
		}
		this.priceRefreshTimer = window.setInterval(function () {
			if (self.open && !document.hidden) {
				self.refreshVisibleProductCards();
			}
		}, 30000);
	};

	Assistant.prototype.stopPriceRefresh = function () {
		if (this.priceRefreshTimer) {
			window.clearInterval(this.priceRefreshTimer);
			this.priceRefreshTimer = null;
		}
	};

	Assistant.prototype.refreshVisibleProductCards = function () {
		if (!this.root) {
			return;
		}
		var nodes = this.root.querySelectorAll('.woassistcart-ai-card[data-product-id]');
		var products = [];
		var seen = {};
		for (var i = 0; i < nodes.length; i += 1) {
			var id = parseInt(nodes[i].getAttribute('data-product-id') || '0', 10) || 0;
			if (id && !seen[id]) {
				seen[id] = true;
				products.push({ id: id });
			}
		}
		this.refreshProductCards(products);
	};

	Assistant.prototype.refreshProductCards = function (products) {
		var self = this;
		if (!products || !products.length || !this.root) {
			return;
		}
		var ids = products
			.map(function (product) {
				return product && product.id;
			})
			.filter(Boolean);
		if (!ids.length) {
			return;
		}
		this.request('GET', '/products/refresh?ids=' + encodeURIComponent(ids.join(',')))
			.then(function (payload) {
				if (!payload || !payload.cards) {
					return;
				}
				payload.cards.forEach(function (card) {
					var nodes = self.root.querySelectorAll('.woassistcart-ai-card[data-product-id="' + card.id + '"]');
					for (var i = 0; i < nodes.length; i += 1) {
						self.replaceLiveProductCard(nodes[i], card);
					}
				});
			})
			.catch(function () {
				/* keep structured cards already rendered */
			});
	};

	Assistant.prototype.replaceLiveProductCard = function (node, card) {
		if (!node || !node.parentNode || !card) {
			return;
		}
		if (node.classList.contains('is-options-open')) {
			return;
		}
		var next = {
			id: card.id,
			name: card.name,
			type: card.type,
			permalink: card.permalink,
			image_url: card.image_url,
			price: card.price,
			regular_price: card.regular_price,
			stock_status: card.stock_status,
			in_stock: card.in_stock,
			backorder: card.backorder,
			on_sale: card.on_sale,
			stock_quantity: card.stock_quantity,
			average_rating: card.average_rating,
			review_count: card.review_count,
			purchasable: card.purchasable,
			variation_id: card.variation_id,
			ref: card.ref,
		};
		var reasonNode = node.querySelector('.woassistcart-ai-card-reason');
		if (reasonNode && reasonNode.textContent) {
			next.reason = reasonNode.textContent;
		} else if (card.reason) {
			next.reason = card.reason;
		}
		var qtyNode = node.querySelector('.woassistcart-ai-qty-input');
		var qtyValue = qtyNode ? qtyNode.value : '';
		var hideCompare = !!node.closest('.woassistcart-ai-search-grid');
		var replacement = this.productCard(next, {
			index: parseInt(node.getAttribute('data-product-index') || '0', 10) || 0,
			hideCompare: hideCompare,
		});
		var nextQty = replacement.querySelector('.woassistcart-ai-qty-input');
		if (nextQty && qtyValue) {
			nextQty.value = qtyValue;
		}
		node.parentNode.replaceChild(replacement, node);
	};

	Assistant.prototype.handleError = function (error) {
		if (
			error &&
			(error.status === 401 ||
				error.status === 404 ||
				isCookieAuthError(error.payload, error.message))
		) {
			clearSession();
			this.uuid = '';
			this.token = '';
		}
		var message = this.t('error', 'Something went wrong. Please try again.');
		if (isCookieAuthError(error && error.payload, error && error.message)) {
			message = this.t('sessionExpired', 'Your session expired. Please reload the page.');
		} else if (error && error.message) {
			message = error.message;
		}
		this.showError(message);
	};

	Assistant.prototype.scrollToEnd = function () {
		this.transcript.scrollTop = this.transcript.scrollHeight;
	};

	Assistant.prototype.rebootstrap = function () {
		var self = this;
		this.nonce = '';
		return this.request('GET', '/config', null, false).then(function (config) {
			self.config = config || self.config || {};
			if (config && config.nonce) {
				self.nonce = config.nonce;
			}
			if (config && config.cartProof) {
				self.cartProof = config.cartProof;
			}
			if (config && config.strings) {
				self.strings = config.strings;
			}
			return config;
		});
	};

	Assistant.prototype.handoffEnabled = function () {
		return !!(this.config && this.config.features && this.config.features.handoff);
	};

	Assistant.prototype.orderRequestsEnabled = function () {
		return !!(this.config && this.config.features && this.config.features.orderRequests);
	};

	Assistant.prototype.leadSettings = function () {
		return (this.config && this.config.leads) || {};
	};

	Assistant.prototype.leadEnabled = function () {
		return !!(this.leadSettings().enabled);
	};

	Assistant.prototype.leadStorageKey = function () {
		return 'woassistcart-ai.lead.v1';
	};

	Assistant.prototype.leadDone = function () {
		try {
			return !!window.sessionStorage.getItem(this.leadStorageKey());
		} catch (e) {
			return false;
		}
	};

	Assistant.prototype.markLeadDone = function (value) {
		try {
			window.sessionStorage.setItem(this.leadStorageKey(), value || 'saved');
		} catch (e) {
			/* ignore */
		}
	};

	Assistant.prototype.buildLeadForm = function () {
		var self = this;
		this.leadName = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'text',
			autocomplete: 'name',
			maxLength: 80,
		});
		this.leadEmail = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'email',
			autocomplete: 'email',
		});
		this.leadConsent = el('input', { type: 'checkbox' });
		this.leadError = el('p', { className: 'woassistcart-ai-handoff-error', hidden: true });
		this.leadTitle = el('p', { className: 'woassistcart-ai-handoff-title' });
		this.leadHelp = el('p', { className: 'woassistcart-ai-lead-help' });
		this.leadNameLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.leadEmailLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.leadConsentLabel = el('label', { className: 'woassistcart-ai-lead-consent' }, [
			this.leadConsent,
			el('span'),
		]);
		this.leadSubmitBtn = el('button', {
			className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
			type: 'button',
			onClick: function () {
				self.submitLead();
			},
		});
		this.leadSkipBtn = el('button', {
			className: 'woassistcart-ai-btn',
			type: 'button',
			onClick: function () {
				self.skipLead();
			},
		});
		return el(
			'div',
			{ className: 'woassistcart-ai-lead', hidden: true },
			[
				this.leadTitle,
				this.leadHelp,
				this.leadNameLabel,
				this.leadName,
				this.leadEmailLabel,
				this.leadEmail,
				this.leadConsentLabel,
				this.leadError,
				el('div', { className: 'woassistcart-ai-handoff-actions' }, [
					this.leadSkipBtn,
					this.leadSubmitBtn,
				]),
			]
		);
	};

	Assistant.prototype.syncLeadFormCopy = function () {
		if (!this.leadForm) {
			return;
		}
		this.leadTitle.textContent = this.t('leadTitle', 'Stay in touch');
		this.leadHelp.textContent = this.t('leadHelp', 'Leave your name and email so the store can follow up.');
		this.leadNameLabel.textContent = this.t('leadName', 'Your name');
		this.leadEmailLabel.textContent = this.t('leadEmail', 'Your email');
		var consentText = this.leadConsentLabel.querySelector('span');
		if (consentText) {
			consentText.textContent = this.t('leadConsent', 'Email me about products and offers');
		}
		this.leadSubmitBtn.textContent = this.t('leadSubmit', 'Save');
		this.leadSkipBtn.textContent = this.t('leadSkip', 'Skip');
		this.leadConsentLabel.hidden = !this.leadSettings().consent;
		this.leadSkipBtn.hidden = !!this.leadSettings().required;
	};

	Assistant.prototype.setLeadLocked = function (locked) {
		if (this.form) {
			this.form.hidden = !!locked;
		}
		if (this.browseBar && locked) {
			this.setBrowseHidden(true);
		}
		if (this.quickBar && locked) {
			this.quickBar.hidden = true;
		}
		if (!locked) {
			this.renderBrowse();
			this.renderQuickActions();
		}
	};

	Assistant.prototype.consentSettings = function () {
		return (this.config && this.config.consent) || {};
	};

	Assistant.prototype.consentEnabled = function () {
		return !!this.consentSettings().enabled;
	};

	Assistant.prototype.consentStorageKey = function () {
		return 'woassistcart-ai.consent.v1';
	};

	Assistant.prototype.consentAccepted = function () {
		if (!this.consentEnabled()) {
			return true;
		}
		try {
			return window.localStorage.getItem(this.consentStorageKey()) === 'accepted';
		} catch (e) {
			return false;
		}
	};

	Assistant.prototype.consentPending = function () {
		return this.consentEnabled() && !this.consentAccepted();
	};

	Assistant.prototype.buildConsentForm = function () {
		var self = this;
		this.consentText = el('p', { className: 'woassistcart-ai-consent-text' });
		this.consentPolicy = el('a', {
			className: 'woassistcart-ai-consent-policy',
			href: '#',
			target: '_blank',
			rel: 'noopener noreferrer',
			hidden: true,
		});
		this.consentAcceptBtn = el(
			'button',
			{
				className: 'woassistcart-ai-btn woassistcart-ai-consent-accept',
				type: 'button',
			},
			[]
		);
		this.consentAcceptBtn.addEventListener('click', function () {
			self.acceptConsent();
		});
		return el('div', { className: 'woassistcart-ai-consent', hidden: true }, [
			this.consentText,
			this.consentPolicy,
			this.consentAcceptBtn,
		]);
	};

	Assistant.prototype.syncConsentCopy = function () {
		if (!this.consentForm) {
			return;
		}
		var settings = this.consentSettings();
		this.consentText.textContent = settings.text || this.t('chatConsent', 'This chat stores your messages so the store can answer and review them. Accept to start chatting.');
		this.consentAcceptBtn.textContent = this.t('chatConsentAccept', 'Accept and continue');
		var url = settings.policyUrl || '';
		if (url) {
			this.consentPolicy.hidden = false;
			this.consentPolicy.setAttribute('href', url);
			this.consentPolicy.textContent = settings.policyLabel || this.t('chatConsentPolicy', 'Privacy policy');
		} else {
			this.consentPolicy.hidden = true;
			this.consentPolicy.removeAttribute('href');
			this.consentPolicy.textContent = '';
		}
	};

	Assistant.prototype.maybeShowConsent = function () {
		if (!this.consentForm) {
			return;
		}
		this.syncConsentCopy();
		if (!this.consentPending() || !this.open) {
			this.consentForm.hidden = true;
			if (!this.leadForm || this.leadForm.hidden) {
				this.setLeadLocked(false);
			}
			return;
		}
		if (this.leadForm) {
			this.leadForm.hidden = true;
		}
		this.consentForm.hidden = false;
		this.setLeadLocked(true);
	};

	Assistant.prototype.acceptConsent = function () {
		try {
			window.localStorage.setItem(this.consentStorageKey(), 'accepted');
		} catch (e) {
			/* ignore */
		}
		this.showError('');
		this.maybeShowConsent();
		this.maybeShowLeadForm();
		if (this.pendingDemo) {
			var question = this.pendingDemo;
			this.pendingDemo = '';
			this.input.value = question;
			this.submit();
			return;
		}
		if (this.leadForm && !this.leadForm.hidden && this.leadName) {
			this.leadName.focus();
			return;
		}
		if (this.input) {
			this.input.focus();
		}
	};

	Assistant.prototype.maybeShowLeadForm = function () {
		if (!this.leadForm) {
			return;
		}
		this.syncLeadFormCopy();
		if (this.consentPending()) {
			this.leadForm.hidden = true;
			return;
		}
		if (!this.leadEnabled() || this.leadDone() || !this.open) {
			this.leadForm.hidden = true;
			this.setLeadLocked(false);
			return;
		}
		var actor = (this.config && this.config.actor) || {};
		if (!this.leadName.value && actor.name) {
			this.leadName.value = actor.name;
		}
		if (!this.leadEmail.value && actor.email) {
			this.leadEmail.value = actor.email;
		}
		this.leadError.hidden = true;
		this.leadError.textContent = '';
		this.leadForm.hidden = false;
		this.setLeadLocked(!!this.leadSettings().required);
	};

	Assistant.prototype.hideLeadForm = function () {
		if (this.leadForm) {
			this.leadForm.hidden = true;
		}
		this.setLeadLocked(false);
	};

	Assistant.prototype.skipLead = function () {
		if (this.leadSettings().required) {
			return;
		}
		this.markLeadDone('skipped');
		this.hideLeadForm();
		if (this.input) {
			this.input.focus();
		}
	};

	Assistant.prototype.submitLead = function () {
		var self = this;
		var name = (this.leadName.value || '').trim();
		var email = (this.leadEmail.value || '').trim();
		if (!name || !email || email.indexOf('@') < 1) {
			this.leadError.hidden = false;
			this.leadError.textContent = this.t('leadInvalid', 'Enter your name and a valid email.');
			return;
		}
		this.leadSubmitBtn.disabled = true;
		this.request('POST', '/leads', {
			name: name,
			email: email,
			consent: !!(this.leadSettings().consent && this.leadConsent.checked),
		})
			.then(function () {
				self.markLeadDone('saved');
				self.hideLeadForm();
				self.appendAssistant({ text: self.t('leadSuccess', 'Thanks. The store has your details.') });
				if (self.input) {
					self.input.focus();
				}
			})
			.catch(function () {
				self.leadError.hidden = false;
				self.leadError.textContent = self.t('leadError', 'Could not save those details. Please try again.');
			})
			.then(function () {
				self.leadSubmitBtn.disabled = false;
			});
	};

	Assistant.prototype.buildHandoffForm = function () {
		var self = this;
		this.handoffName = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'text',
			maxlength: '80',
			autocomplete: 'name',
		});
		this.handoffEmail = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'email',
			maxlength: '120',
			autocomplete: 'email',
		});
		this.handoffQuestion = el('textarea', {
			className: 'woassistcart-ai-handoff-input',
			rows: '3',
			maxlength: '1000',
		});
		this.handoffError = el('p', { className: 'woassistcart-ai-handoff-error', hidden: true });
		this.handoffTitle = el('p', { className: 'woassistcart-ai-handoff-title' });
		this.handoffNameLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.handoffEmailLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.handoffQuestionLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.handoffSubmitBtn = el('button', {
			className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
			type: 'submit',
		});
		this.handoffCancelBtn = el('button', {
			className: 'woassistcart-ai-btn',
			type: 'button',
			onClick: function () {
				self.hideHandoffForm();
			},
		});

		var form = el(
			'form',
			{ className: 'woassistcart-ai-handoff', hidden: true },
			[
				this.handoffTitle,
				this.handoffNameLabel,
				this.handoffName,
				this.handoffEmailLabel,
				this.handoffEmail,
				this.handoffQuestionLabel,
				this.handoffQuestion,
				this.handoffError,
				el('div', { className: 'woassistcart-ai-handoff-actions' }, [
					this.handoffCancelBtn,
					this.handoffSubmitBtn,
				]),
			]
		);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.submitHandoff();
		});
		this.syncHandoffFormCopy();
		return form;
	};

	Assistant.prototype.syncHandoffFormCopy = function () {
		if (!this.handoffForm) {
			return;
		}
		this.handoffTitle.textContent = this.t('handoffTitle', 'Talk to a person');
		this.handoffNameLabel.textContent = this.t('handoffName', 'Your name');
		this.handoffEmailLabel.textContent = this.t('handoffEmail', 'Your email');
		this.handoffQuestionLabel.textContent = this.t('handoffQuestion', 'How can we help?');
		this.handoffSubmitBtn.textContent = this.t('handoffSubmit', 'Send to the store');
		this.handoffCancelBtn.textContent = this.t('handoffCancel', 'Cancel');
	};

	Assistant.prototype.showHandoffForm = function () {
		if (!this.handoffEnabled() || !this.handoffForm) {
			return;
		}
		this.hideOrderRequestForm();
		this.syncHandoffFormCopy();
		if (!this.handoffQuestion.value && this.lastUserText) {
			this.handoffQuestion.value = this.lastUserText;
		}
		this.handoffError.hidden = true;
		this.handoffError.textContent = '';
		this.handoffForm.hidden = false;
		this.form.hidden = true;
		this.handoffName.focus();
		this.scrollToEnd();
	};

	Assistant.prototype.hideHandoffForm = function () {
		if (!this.handoffForm) {
			return;
		}
		this.handoffForm.hidden = true;
		if (!this.orderRequestForm || this.orderRequestForm.hidden) {
			this.form.hidden = false;
			this.input.focus();
		}
	};

	Assistant.prototype.buildOrderRequestForm = function () {
		var self = this;
		this.orderRequestType = el('select', { className: 'woassistcart-ai-handoff-input' });
		this.orderRequestTypeCancel = el('option', { value: 'cancel' });
		this.orderRequestTypeRefund = el('option', { value: 'refund' });
		this.orderRequestType.appendChild(this.orderRequestTypeCancel);
		this.orderRequestType.appendChild(this.orderRequestTypeRefund);
		this.orderRequestNumber = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'text',
			maxlength: '32',
			autocomplete: 'off',
		});
		this.orderRequestName = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'text',
			maxlength: '80',
			autocomplete: 'name',
		});
		this.orderRequestEmail = el('input', {
			className: 'woassistcart-ai-handoff-input',
			type: 'email',
			maxlength: '120',
			autocomplete: 'email',
		});
		this.orderRequestReason = el('textarea', {
			className: 'woassistcart-ai-handoff-input',
			rows: '3',
			maxlength: '1000',
		});
		this.orderRequestError = el('p', { className: 'woassistcart-ai-handoff-error', hidden: true });
		this.orderRequestTitle = el('p', { className: 'woassistcart-ai-handoff-title' });
		this.orderRequestHelp = el('p', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestTypeLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestNumberLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestNameLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestEmailLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestReasonLabel = el('label', { className: 'woassistcart-ai-handoff-label' });
		this.orderRequestSubmitBtn = el('button', {
			className: 'woassistcart-ai-btn woassistcart-ai-btn-primary',
			type: 'submit',
		});
		this.orderRequestDismissBtn = el('button', {
			className: 'woassistcart-ai-btn',
			type: 'button',
			onClick: function () {
				self.hideOrderRequestForm();
			},
		});

		var form = el(
			'form',
			{ className: 'woassistcart-ai-handoff', hidden: true },
			[
				this.orderRequestTitle,
				this.orderRequestHelp,
				this.orderRequestTypeLabel,
				this.orderRequestType,
				this.orderRequestNumberLabel,
				this.orderRequestNumber,
				this.orderRequestNameLabel,
				this.orderRequestName,
				this.orderRequestEmailLabel,
				this.orderRequestEmail,
				this.orderRequestReasonLabel,
				this.orderRequestReason,
				this.orderRequestError,
				el('div', { className: 'woassistcart-ai-handoff-actions' }, [
					this.orderRequestDismissBtn,
					this.orderRequestSubmitBtn,
				]),
			]
		);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.submitOrderRequest();
		});
		this.syncOrderRequestFormCopy();
		return form;
	};

	Assistant.prototype.syncOrderRequestFormCopy = function () {
		if (!this.orderRequestForm) {
			return;
		}
		this.orderRequestTitle.textContent = this.t('orderRequestTitle', 'Ask the store to review this order');
		this.orderRequestHelp.textContent = this.t(
			'orderRequestHelp',
			'A person will review this. The assistant will not cancel or refund the order.'
		);
		this.orderRequestTypeLabel.textContent = this.t('orderRequestType', 'Request');
		this.orderRequestTypeCancel.textContent = this.t('orderRequestCancel', 'Cancel order');
		this.orderRequestTypeRefund.textContent = this.t('orderRequestRefund', 'Refund order');
		this.orderRequestNumberLabel.textContent = this.t('orderRequestNumber', 'Order number');
		this.orderRequestNameLabel.textContent = this.t('orderRequestName', 'Your name');
		this.orderRequestEmailLabel.textContent = this.t('orderRequestEmail', 'Billing email');
		this.orderRequestReasonLabel.textContent = this.t('orderRequestReason', 'Why do you want this?');
		this.orderRequestSubmitBtn.textContent = this.t('orderRequestSubmit', 'Send to the store');
		this.orderRequestDismissBtn.textContent = this.t('orderRequestDismiss', 'Cancel');
	};

	Assistant.prototype.showOrderRequestForm = function (type, number) {
		if (!this.orderRequestsEnabled() || !this.orderRequestForm) {
			return;
		}
		this.hideHandoffForm();
		this.syncOrderRequestFormCopy();
		this.orderRequestType.value = type === 'refund' ? 'refund' : 'cancel';
		if (number) {
			this.orderRequestNumber.value = String(number);
		}
		if (!this.orderRequestReason.value && this.lastUserText) {
			this.orderRequestReason.value = this.lastUserText;
		}
		this.orderRequestError.hidden = true;
		this.orderRequestError.textContent = '';
		this.orderRequestForm.hidden = false;
		this.form.hidden = true;
		this.orderRequestNumber.focus();
		this.scrollToEnd();
	};

	Assistant.prototype.hideOrderRequestForm = function () {
		if (!this.orderRequestForm) {
			return;
		}
		this.orderRequestForm.hidden = true;
		if (!this.handoffForm || this.handoffForm.hidden) {
			this.form.hidden = false;
		}
	};

	Assistant.prototype.submitOrderRequest = function () {
		var self = this;
		var type = this.orderRequestType.value === 'refund' ? 'refund' : 'cancel';
		var number = (this.orderRequestNumber.value || '').trim();
		var name = (this.orderRequestName.value || '').trim();
		var email = (this.orderRequestEmail.value || '').trim();
		var reason = (this.orderRequestReason.value || '').trim();
		if (!number || !name || !email || email.indexOf('@') < 1 || reason.length < 3) {
			this.orderRequestError.hidden = false;
			this.orderRequestError.textContent = this.t(
				'orderRequestInvalid',
				'Enter the order number, your name, billing email, and a short reason.'
			);
			return;
		}
		this.orderRequestSubmitBtn.disabled = true;
		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/conversations/' + self.uuid + '/order-request', {
					type: type,
					order_number: number,
					name: name,
					email: email,
					reason: reason,
				});
			})
			.then(function (payload) {
				self.hideOrderRequestForm();
				self.appendAssistant({
					text:
						(payload && payload.message) ||
						self.t(
							'orderRequestSuccess',
							'Thanks. The store team has your request and will review it. This order was not cancelled or refunded.'
						),
				});
			})
			.catch(function (error) {
				self.orderRequestError.hidden = false;
				self.orderRequestError.textContent =
					(error && error.message) || self.t('orderRequestError', 'Could not send that request. Please try again.');
			})
			.then(function () {
				self.orderRequestSubmitBtn.disabled = false;
			});
	};

	Assistant.prototype.submitHandoff = function () {
		var self = this;
		var name = (this.handoffName.value || '').trim();
		var email = (this.handoffEmail.value || '').trim();
		var question = (this.handoffQuestion.value || '').trim();
		if (!name || !email || email.indexOf('@') < 1 || question.length < 3) {
			this.handoffError.hidden = false;
			this.handoffError.textContent = this.t(
				'handoffInvalid',
				'Enter your name, a valid email, and a short question.'
			);
			return;
		}
		this.handoffSubmitBtn.disabled = true;
		this.ensureConversation()
			.then(function () {
				return self.request('POST', '/conversations/' + self.uuid + '/handoff', {
					name: name,
					email: email,
					question: question,
				});
			})
			.then(function (payload) {
				self.hideHandoffForm();
				self.appendAssistant({
					text: (payload && payload.message) || self.t('handoffSuccess', 'Thanks. The store team has your message and will reply by email.'),
				});
			})
			.catch(function (error) {
				self.handoffError.hidden = false;
				self.handoffError.textContent =
					(error && error.message) || self.t('handoffError', 'Could not send that message. Please try again.');
			})
			.then(function () {
				self.handoffSubmitBtn.disabled = false;
			});
	};

	Assistant.prototype.request = function (method, path, body, allowRetry) {
		var self = this;
		var headers = {
			Accept: 'application/json',
		};
		if (this.nonce) {
			headers['X-WP-Nonce'] = this.nonce;
		}
		if (this.cartProof && (path === '/cart/update' || path === '/cart/remove' || path === '/cart/coupon' || path === '/cart/coupon/remove' || (method === 'POST' && path === '/checkout'))) {
			headers['X-Woassistcart-Ai-Cart-Proof'] = this.cartProof;
		}
		if (this.token) {
			headers['X-Woassistcart-Ai-Conversation-Token'] = this.token;
		}
		var options = { method: method, headers: headers, credentials: 'same-origin' };
		if (body && method !== 'GET') {
			headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(body);
		}
		return fetch(this.restRoot + path, options).then(function (response) {
			var refreshed = response.headers.get('X-WP-Nonce');
			if (refreshed) {
				self.nonce = refreshed;
			}
			var cartProof = response.headers.get('X-Woassistcart-Ai-Cart-Proof');
			if (cartProof) {
				self.cartProof = cartProof;
			}
			return response.json().catch(function () {
				return {};
			}).then(function (data) {
				if (!response.ok) {
					var cartSessionExpired =
						data &&
						data.code === 'woassistcart_ai_cart_session' &&
						(path === '/cart/update' || path === '/cart/remove' || path === '/cart/coupon' || path === '/cart/coupon/remove');
					if (
						allowRetry !== false &&
						path !== '/config' &&
						(isCookieAuthError(data, data && data.message) || cartSessionExpired)
					) {
						if (!cartSessionExpired) {
							clearSession();
							self.uuid = '';
							self.token = '';
						}
						return self.rebootstrap().then(function () {
							return self.request(method, path, body, false);
						});
					}
					var err = new Error(
						(data &&
							(data.message ||
								(data.result && data.result.message) ||
								(data.data && data.data.message))) ||
							self.t('error', 'Something went wrong. Please try again.')
					);
					err.status = response.status;
					err.payload = data;
					throw err;
				}
				return data;
			});
		});
	};

	Assistant.prototype.syncNlSearch = function () {
		if (!this.searchBtn) {
			return;
		}
		var on = !!(this.config && this.config.features && this.config.features.nlSearch);
		this.searchBtn.hidden = !on;
		this.searchBtn.setAttribute('aria-label', this.t('searchOpen', 'Search products'));
		this.searchBtn.setAttribute('title', this.t('searchOpen', 'Search products'));
		if (!on) {
			this.setSearchOpen(false);
		}
	};

	Assistant.prototype.ensureSearchLayer = function () {
		if (this.searchLayer) {
			return;
		}
		var self = this;
		var copy = (this.config && this.config.nlSearch) || {};
		this.searchInput = el('input', {
			className: 'woassistcart-ai-search-input',
			type: 'search',
			id: this.id + '-search-input',
			placeholder: this.t('searchPlaceholder', 'Search for products…'),
			enterkeyhint: 'search',
			autocomplete: 'off',
			maxlength: '200',
		});
		this.searchStatus = el('p', {
			className: 'woassistcart-ai-search-status',
			role: 'status',
			'aria-live': 'polite',
			hidden: true,
		});
		this.searchResults = el('div', { className: 'woassistcart-ai-search-results' });
		this.searchFilters = el('div', { className: 'woassistcart-ai-search-filters', hidden: true });
		this.searchChips = el('div', { className: 'woassistcart-ai-search-chips' });
		var form = el('form', { className: 'woassistcart-ai-search-form' }, [
			el('label', { className: 'woassistcart-ai-sr', for: this.id + '-search-input', text: this.t('searchPlaceholder', 'Search for products…') }),
			this.searchInput,
			el('button', { className: 'woassistcart-ai-btn woassistcart-ai-btn-primary', type: 'submit' }, this.t('searchSubmit', 'Search')),
		]);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.runNlSearch(self.searchInput.value);
		});
		var close = el(
			'button',
			{
				className: 'woassistcart-ai-icon-btn woassistcart-ai-search-close',
				type: 'button',
				'aria-label': this.t('searchClose', 'Close search'),
				onClick: function () {
					self.setSearchOpen(false);
				},
			},
			svgIcon('M18.3 5.71 12 12.01 5.7 5.7 4.29 7.11 10.59 13.4 4.29 19.7 5.7 21.11 12 14.83 18.3 21.11 19.71 19.7 13.41 13.4 19.71 7.11z')
		);
		var dialog = el(
			'div',
			{
				className: 'woassistcart-ai-search-dialog',
				id: this.id + '-search',
				role: 'dialog',
				'aria-modal': 'true',
				'aria-labelledby': this.id + '-search-title',
			},
			[
				el('div', { className: 'woassistcart-ai-search-dialog-head' }, [
					el('div', {}, [
						el('h2', { className: 'woassistcart-ai-search-title', id: this.id + '-search-title', text: copy.heading || this.t('searchOpen', 'Search products') }),
						el('p', { className: 'woassistcart-ai-search-lead', text: copy.description || '' }),
					]),
					close,
				]),
				form,
				el('p', { className: 'woassistcart-ai-search-try', text: this.t('searchTry', 'Try one of these') }),
				this.searchChips,
				this.searchFilters,
				this.searchStatus,
				this.searchResults,
			]
		);
		this.searchLayer = el('div', { className: 'woassistcart-ai-search-layer', hidden: true }, [
			el('button', {
				className: 'woassistcart-ai-search-backdrop',
				type: 'button',
				'aria-label': this.t('searchClose', 'Close search'),
				onClick: function () {
					self.setSearchOpen(false);
				},
			}),
			dialog,
		]);
		this.searchDialog = dialog;
		this.root.appendChild(this.searchLayer);
		this.fillSearchChips(copy.examples || []);
		this.searchKeyHandler = function (event) {
			if (!self.searchOpen) {
				return;
			}
			if (event.key === 'Escape') {
				event.preventDefault();
				event.stopImmediatePropagation();
				self.setSearchOpen(false);
				return;
			}
			if (event.key !== 'Tab' || !self.searchLayer) {
				return;
			}
			var nodes = self.searchLayer.querySelectorAll('button, input, a[href], select, textarea');
			var focusable = [];
			for (var i = 0; i < nodes.length; i++) {
				if (!nodes[i].disabled && nodes[i].offsetParent !== null) {
					focusable.push(nodes[i]);
				}
			}
			if (!focusable.length) {
				return;
			}
			var first = focusable[0];
			var last = focusable[focusable.length - 1];
			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		};
		document.addEventListener('keydown', this.searchKeyHandler, true);
	};

	Assistant.prototype.fillSearchChips = function (examples) {
		var self = this;
		if (!this.searchChips) {
			return;
		}
		this.searchChips.replaceChildren();
		examples.forEach(function (text) {
			text = String(text || '').trim();
			if (!text) {
				return;
			}
			self.searchChips.appendChild(
				el(
					'button',
					{
						className: 'woassistcart-ai-search-chip',
						type: 'button',
						onClick: function () {
							self.searchInput.value = text;
							self.runNlSearch(text);
						},
					},
					text
				)
			);
		});
		var tryLabel = this.searchDialog ? this.searchDialog.querySelector('.woassistcart-ai-search-try') : null;
		if (tryLabel) {
			tryLabel.hidden = !this.searchChips.childNodes.length;
		}
	};

	Assistant.prototype.setSearchOpen = function (open) {
		var next = !!open && !!(this.config && this.config.features && this.config.features.nlSearch);
		if (next) {
			this.ensureSearchLayer();
		}
		if (!this.searchLayer) {
			return;
		}
		this.searchOpen = next;
		this.searchLayer.hidden = !next;
		if (this.searchBtn) {
			this.searchBtn.setAttribute('aria-expanded', next ? 'true' : 'false');
		}
		if (next) {
			var copy = (this.config && this.config.nlSearch) || {};
			var title = this.searchDialog.querySelector('.woassistcart-ai-search-title');
			var lead = this.searchDialog.querySelector('.woassistcart-ai-search-lead');
			if (title) {
				title.textContent = copy.heading || '';
			}
			if (lead) {
				lead.textContent = copy.description || '';
			}
			this.fillSearchChips(copy.examples || []);
			this.searchInput.placeholder = this.t('searchPlaceholder', 'Search for products…');
			this.searchReturn = document.activeElement;
			this.searchInput.focus();
		} else if (this.searchReturn && this.searchReturn.focus) {
			this.searchReturn.focus();
			this.searchReturn = null;
		}
	};

	Assistant.prototype.runNlSearch = function (raw) {
		var self = this;
		var query = String(raw || '').trim();
		if (!query || !this.searchResults) {
			return;
		}
		this.searchSeq = (this.searchSeq || 0) + 1;
		var seq = this.searchSeq;
		this.searchStatus.hidden = false;
		this.searchStatus.textContent = this.t('searchLoading', 'Searching the catalog…');
		if (this.searchFilters) {
			this.searchFilters.hidden = true;
			this.searchFilters.replaceChildren();
		}
		this.searchResults.replaceChildren();
		for (var skeleton = 0; skeleton < 3; skeleton++) {
			this.searchResults.appendChild(el('div', { className: 'woassistcart-ai-search-skeleton', 'aria-hidden': 'true' }));
		}
		this.searchDialog.setAttribute('aria-busy', 'true');
		this.request('GET', '/product-search?q=' + encodeURIComponent(query))
			.then(function (payload) {
				if (seq !== self.searchSeq) {
					return;
				}
				self.renderNlResults(query, payload || {});
			})
			.catch(function () {
				if (seq !== self.searchSeq) {
					return;
				}
				self.searchStatus.hidden = false;
				self.searchStatus.textContent = self.t('searchError', 'Search could not be completed. Please try again.');
			})
			.then(function () {
				if (seq === self.searchSeq && self.searchDialog) {
					self.searchDialog.setAttribute('aria-busy', 'false');
				}
			});
	};

	Assistant.prototype.renderNlResults = function (query, payload) {
		var products = Array.isArray(payload.products) ? payload.products : [];
		var suggestions = Array.isArray(payload.suggestions) ? payload.suggestions : [];
		var filters = Array.isArray(payload.filters) ? payload.filters : [];
		this.searchResults.replaceChildren();
		if (this.searchFilters) {
			this.searchFilters.replaceChildren();
			var filterBar = this.renderSearchFilters(filters, 'search');
			if (filterBar) {
				this.searchFilters.appendChild(filterBar);
				this.searchFilters.hidden = false;
			} else {
				this.searchFilters.hidden = true;
			}
		}
		if (!products.length) {
			this.searchStatus.hidden = false;
			this.searchStatus.textContent = this.t('searchNoResults', 'No products found.') + ' ' + this.t('searchNoHint', 'Try a broader search or remove a price or color restriction.');
			if (suggestions.length) {
				var alt = el('div', { className: 'woassistcart-ai-search-alt' }, [
					el('p', { text: this.t('searchAlt', 'Try these alternatives') }),
				]);
				var self = this;
				suggestions.forEach(function (text) {
					alt.appendChild(
						el(
							'button',
							{
								className: 'woassistcart-ai-search-chip',
								type: 'button',
								onClick: function () {
									self.searchInput.value = text;
									self.runNlSearch(text);
								},
							},
							String(text)
						)
					);
				});
				this.searchResults.appendChild(alt);
			}
			return;
		}
		this.searchStatus.hidden = false;
		this.searchStatus.textContent = payload.similar
			? this.t('searchSimilar', 'No exact matches. Here are some similar products.')
			: this.t('searchResultsFor', 'Search results for “%s”').replace('%s', query);
		var cards = this.renderCards(products, '', { hideCompare: true, hideCountLabel: true });
		if (cards) {
			cards.classList.add('woassistcart-ai-search-grid');
			this.searchResults.appendChild(cards);
			this.refreshProductCards(products);
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
