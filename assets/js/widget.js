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
	var NOTICE_KEY = 'woassistcart-ai.notice.v1';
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
		chat: CHAT_PATH,
		link: 'M3.9 12c0-1.71 1.39-3.1 3.1-3.1h4V7H7c-2.76 0-5 2.24-5 5s2.24 5 5 5h4v-1.9H7c-1.71 0-3.1-1.39-3.1-3.1zM8 13h8v-2H8v2zm9-6h-4v1.9h4c1.71 0 3.1 1.39 3.1 3.1s-1.39 3.1-3.1 3.1h-4V17h4c2.76 0 5-2.24 5-5s-2.24-5-5-5z',
		mail: 'M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z',
		bolt: 'M11 21h-1l1-7H7.5c-.88 0-.33-.75-.31-.78C10.31 8.27 11.5 3.5 11.5 3.5H13l-1 7h3.5c.4 0 .62.19.4.66L11 21z',
	};
	var instanceId = 0;

	function boot() {
		var roots = document.querySelectorAll('[data-woassistcart-ai-root]');
		for (var i = 0; i < roots.length; i++) {
			if (!roots[i].getAttribute('data-woassistcart-ai-ready')) {
				new Assistant(roots[i]);
			}
		}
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
		this.form = null;
		this.input = null;
		this.errorBox = null;
		this.errorTimer = null;
		this.cartBtn = null;
		this.cartBadge = null;
		this.menuBtn = null;
		this.menuWrap = null;
		this.menuPanel = null;
		this.menuOpen = false;
		this.cartView = null;
		this.cartViewOpen = false;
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
		this.variationPickerSeq = 0;
		this.launcher = null;
		this.headerMark = null;
		this.lastFocus = null;
		this.recsLoaded = false;
		this.responseLang = '';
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

		this.menuPanel = el(
			'div',
			{
				className: 'woassistcart-ai-header-menu-panel',
				id: this.id + '-menu',
				role: 'menu',
				hidden: true,
			},
			[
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
							el('span', {
								className: 'woassistcart-ai-header-menu-item-label',
								text: this.t('clearChat', 'Clear chat'),
							}),
							el('span', {
								className: 'woassistcart-ai-header-menu-item-help',
								text: this.t(
									'clearChatHelp',
									'Resets your chat and improves responses.'
								),
							}),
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

		var header = el('div', { className: 'woassistcart-ai-header' }, [
			this.headerMark,
			el('div', { className: 'woassistcart-ai-header-copy' }, [
				el('h2', { className: 'woassistcart-ai-title', id: this.id + '-title', text: title || 'WoAssistCart AI' }),
			]),
			el('div', { className: 'woassistcart-ai-header-actions' }, [this.searchBtn, this.cartBtn, this.menuWrap, closeBtn].filter(Boolean)),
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

		this.sendBtn = el(
			'button',
			{ className: 'woassistcart-ai-btn woassistcart-ai-btn-primary', type: 'submit' },
			this.t('send', 'Send')
		);

		this.form = el('form', { className: 'woassistcart-ai-composer' }, [this.input, this.sendBtn]);
		this.form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.submit();
		});

		this.compareBar = el('div', { className: 'woassistcart-ai-compare-bar', hidden: true });

		this.privacy = el('p', { className: 'woassistcart-ai-privacy', hidden: true });
		this.quickBar = el('div', {
			className: 'woassistcart-ai-quick-actions',
			role: 'group',
			hidden: true,
		});

		this.panel.appendChild(header);
		this.panel.appendChild(this.transcript);
		this.panel.appendChild(this.cartView);
		this.panel.appendChild(this.compareBar);
		this.panel.appendChild(this.errorBox);
		this.panel.appendChild(this.privacy);
		this.panel.appendChild(this.quickBar);
		this.panel.appendChild(this.form);
		this.root.appendChild(this.panel);

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && self.menuOpen) {
				event.preventDefault();
				self.setMenuOpen(false);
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
				if (!config.enabled) {
					self.showUnavailable();
					return;
				}
				self.restoreSession();
				self.showGreeting();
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
			});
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
		this.input.setAttribute('placeholder', this.t('placeholder', 'Ask about products…'));
		this.input.setAttribute(
			'aria-label',
			this.t('placeholder', 'Ask about products…')
		);
		this.sendBtn.textContent = this.t('send', 'Send');
		var max = this.config.limits && this.config.limits.max_message_length;
		if (max) {
			this.input.setAttribute('maxlength', String(max));
		}
		if (this.config.appearance) {
			this.applyColors(this.config.appearance);
		}
		this.applyAvatar();
		this.applyCartButton();
		if (this.menuBtn) {
			this.menuBtn.setAttribute('aria-label', this.t('chatMenu', 'Chat options'));
		}
		if (this.menuPanel) {
			var label = this.menuPanel.querySelector('.woassistcart-ai-header-menu-item-label');
			var help = this.menuPanel.querySelector('.woassistcart-ai-header-menu-item-help');
			if (label) {
				label.textContent = this.t('clearChat', 'Clear chat');
			}
			if (help) {
				help.textContent = this.t(
					'clearChatHelp',
					'Resets your chat and improves responses.'
				);
			}
		}
		try {
			if (!sessionStorage.getItem(NOTICE_KEY)) {
				this.privacy.hidden = false;
				this.privacy.textContent = this.t(
					'privacy',
					'Messages are sent to the store’s AI provider to answer shopping questions. Order lookups may include details you type, such as an order number or billing email.'
				);
			}
		} catch (e) {
			this.privacy.hidden = false;
			this.privacy.textContent = this.t('privacy', '');
		}
		this.renderQuickActions();
		this.syncComposerDir();
		this.syncNlSearch();
	};

	Assistant.prototype.syncComposerDir = function (dir) {
		if (!this.input) {
			return;
		}
		var mode = this.config && this.config.language ? this.config.language.code : '';
		var rtl = mode === 'ar' || dir === 'rtl';
		this.input.setAttribute('dir', rtl ? 'rtl' : 'auto');
	};

	Assistant.prototype.applyColors = function (appearance) {
		if (!appearance || !this.root) {
			return;
		}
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

	Assistant.prototype.showUnavailable = function () {
		this.form.hidden = true;
		if (this.quickBar) {
			this.quickBar.hidden = true;
		}
		if (this.cartBtn) {
			this.cartBtn.hidden = true;
		}
		if (this.searchBtn) {
			this.searchBtn.hidden = true;
		}
		if (this.cartView) {
			this.cartView.hidden = true;
			this.cartViewOpen = false;
		}
		this.transcript.appendChild(
			el('div', { className: 'woassistcart-ai-status', text: this.t('unavailable', 'The assistant is unavailable right now.') })
		);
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
			dir: language.rtl ? 'rtl' : code === 'ar' ? 'rtl' : 'auto',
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
			this.lastFocus = document.activeElement;
			if (this.cartViewOpen) {
				this.focusCartView();
			} else {
				this.input.focus();
			}
			this.maybeLoadRecommendations();
		} else {
			this.setMenuOpen(false);
			this.setCartViewOpen(false, { skipFocus: true });
			if (this.lastFocus && this.lastFocus.focus) {
				this.lastFocus.focus();
			}
		}
	};

	Assistant.prototype.setMenuOpen = function (open) {
		this.menuOpen = !!open;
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
		this.uuid = '';
		this.token = '';
		this.responseLang = '';
		this.dismissCompareBar();
		if (this.transcript) {
			this.transcript.replaceChildren();
		}
		this.showGreeting();
		if (this.input) {
			this.input.value = '';
			this.input.focus();
		}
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

	Assistant.prototype.submit = function () {
		var message = (this.input.value || '').trim();
		if (!message) {
			this.showError(this.t('empty', 'Please type a message.'));
			return;
		}
		if (this.busy) {
			return;
		}
		this.input.value = '';
		this.sendTurn(message, { message: message });
	};

	Assistant.prototype.sendTurn = function (displayText, body) {
		var self = this;
		if (this.busy) {
			return;
		}

		try {
			sessionStorage.setItem(NOTICE_KEY, '1');
		} catch (e) {
			/* ignore */
		}
		this.privacy.hidden = true;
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
		this.sendTurn(message, { message: message });
	};

	Assistant.prototype.ensureConversation = function () {
		var self = this;
		if (this.uuid && this.token) {
			return Promise.resolve();
		}
		return this.request('POST', '/conversations', { channel: this.channel }).then(function (payload) {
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
		};
		if (ui.cart) {
			this.updateCart(ui.cart);
		}
		this.appendAssistant(ui);
		this.refreshProductCards(ui.products);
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
		if (text) {
			var bubble = el('div', {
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
		if (ui.searchExamples && ui.searchExamples.length) {
			article.appendChild(this.renderSearchExamples(ui.searchExamples));
		}
		this.transcript.appendChild(article);
		this.scrollToEnd();
		return article;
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
		var stockOk = !!product.in_stock;
		var index = options.index ? parseInt(options.index, 10) : 0;
		var badges = el('div', { className: 'woassistcart-ai-card-meta' }, [
			product.regular_price
				? el('span', { className: 'woassistcart-ai-price woassistcart-ai-price--was', text: decodeText(product.regular_price) })
				: null,
			product.price ? el('span', { className: 'woassistcart-ai-price', text: decodeText(product.price) }) : null,
			el('span', {
				className: 'woassistcart-ai-badge ' + (stockOk ? 'woassistcart-ai-badge--ok' : 'woassistcart-ai-badge--warn'),
				text: stockOk ? this.t('inStock', 'In stock') : this.t('outOfStock', 'Out of stock'),
			}),
			product.on_sale ? el('span', { className: 'woassistcart-ai-badge woassistcart-ai-badge--sale', text: this.t('onSale', 'Sale') }) : null,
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
		var self = this;
		var ids = Object.keys(this.selected).slice(0, 2);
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
							return !attributes[slug] || attrs[slug] === attributes[slug];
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
							Object.keys(selects).forEach(function (slug) {
								if (selects[slug].value) {
									attributes[slug] = selects[slug].value;
								}
							});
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
				if (payload && payload.ui && payload.ui.cart) {
					self.updateCart(payload.ui.cart);
					self.emitCartUpdated(payload.ui.cart);
				} else if (payload && payload.result && payload.result.data && payload.result.data.item_count !== undefined) {
					self.updateCart(payload.result.data);
					self.emitCartUpdated(payload.result.data);
				}
				self.clearCartConfirmation();
				if (self.cartViewOpen) {
					self.refreshCart({ forceView: true });
					self.loadCartRecommendations(true);
				} else {
					self.appendAssistant({
						text: self.t('added', 'Added to your cart.'),
						cart: payload && payload.ui && payload.ui.cart,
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
		} else if (this.privacy && !next) {
			try {
				this.privacy.hidden = !!sessionStorage.getItem(NOTICE_KEY);
			} catch (e) {
				this.privacy.hidden = false;
			}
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

	Assistant.prototype.checkoutButton = function (cart) {
		var self = this;
		var url = safeUrl((cart && cart.checkout_url) || this.checkoutUrl);
		var count = cart && cart.item_count !== undefined ? cart.item_count : this.cartCount;
		if (!url || !count) {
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

	Assistant.prototype.refreshProductCards = function (products) {
		var self = this;
		if (!products || !products.length) {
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
					var node = self.transcript.querySelector('[data-product-id="' + card.id + '"]');
					if (node && node.parentNode) {
						node.parentNode.replaceChild(
							self.productCard(card, {
								index: parseInt(node.getAttribute('data-product-index') || '0', 10) || 0,
							}),
							node
						);
					}
				});
			})
			.catch(function () {
				/* keep structured cards already rendered */
			});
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

	Assistant.prototype.request = function (method, path, body, allowRetry) {
		var self = this;
		var headers = {
			Accept: 'application/json',
		};
		if (this.nonce) {
			headers['X-WP-Nonce'] = this.nonce;
		}
		if (this.cartProof && (path === '/cart/update' || path === '/cart/remove')) {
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
						(path === '/cart/update' || path === '/cart/remove');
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
						(data && (data.message || (data.data && data.data.message))) ||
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
		this.searchResults.replaceChildren();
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
		}
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
