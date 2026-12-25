/**
 * Admin UI for WoAssistCart AI.
 *
 * @package WoassistcartAi
 */
(function () {
	'use strict';

	var config = window.woassistcartAiAdmin || {};
	var root = document.querySelector('.woassistcart-ai-admin');

	if (!root) {
		return;
	}

	function on(el, event, selector, handler) {
		el.addEventListener(event, function (e) {
			var target = e.target.closest(selector);
			if (target && root.contains(target)) {
				handler.call(target, e);
			}
		});
	}

	function setBusy(button, busy, busyLabel) {
		if (!button) {
			return;
		}
		button.disabled = !!busy;
		button.setAttribute('aria-busy', busy ? 'true' : 'false');
		var label = button.querySelector('.woassistcart-ai-btn-label');
		var waiting = button.querySelector('.woassistcart-ai-btn-busy');
		if (label && waiting) {
			label.hidden = !!busy;
			waiting.hidden = !busy;
			if (busy && busyLabel) {
				waiting.textContent = busyLabel;
			}
		}
	}

	function statusEl() {
		return root.querySelector('[data-woassistcart-ai-key-status]') || root.querySelector('[data-woassistcart-ai-recovery-status]');
	}

	function showStatus(message, ok) {
		var el = statusEl();
		if (!el) {
			return;
		}
		el.textContent = message || '';
		el.classList.toggle('is-success', !!ok);
		el.classList.toggle('is-error', !ok && !!message);
	}

	function selectedProvider() {
		var input = document.getElementById('woassistcart-ai-primary');
		return input ? input.value : '';
	}

	function providerMeta(id) {
		return (config.providers && config.providers[id]) || null;
	}

	function rebuildModels(id) {
		var select = root.querySelector('[data-woassistcart-ai-model]');
		var meta = providerMeta(id);
		if (!select || !meta) {
			return;
		}
		var current = select.value;
		select.innerHTML = '';
		(meta.models || []).forEach(function (model) {
			var option = document.createElement('option');
			option.value = model.id;
			option.textContent = model.label;
			select.appendChild(option);
		});
		if (current && Array.prototype.some.call(select.options, function (opt) { return opt.value === current; })) {
			select.value = current;
		} else if (select.options.length) {
			select.selectedIndex = 0;
		}
	}

	function updateProviderHints(id) {
		var base = root.querySelector('[name$="[base_url]"]');
		var custom = root.querySelector('[name$="[custom_model]"]');
		if (base) {
			base.required = id === 'openai_compatible';
		}
		if (custom && custom.closest('.woassistcart-ai-field')) {
			custom.closest('.woassistcart-ai-field').hidden = !(id === 'openrouter' || id === 'openai_compatible' || id === 'claude');
		}
	}

	function updateKeyField(id) {
		var meta = providerMeta(id);
		var field = document.getElementById('woassistcart-ai-woassistcart-ai-provider-settings-api-key');
		var note = root.querySelector('[data-woassistcart-ai-constant-note]');
		var fields = root.querySelector('[data-woassistcart-ai-key-fields]');
		if (!meta) {
			return;
		}
		if (field) {
			field.value = '';
			field.placeholder = meta.masked || '';
		}
		if (note) {
			note.hidden = !meta.from_constant;
			if (meta.constant && config.strings && config.strings.constantNote) {
				note.textContent = config.strings.constantNote.replace('%s', meta.constant);
			}
		}
		if (fields) {
			fields.hidden = !!meta.from_constant;
		}
	}

	on(root, 'click', '[data-woassistcart-ai-provider]', function () {
		var id = this.getAttribute('data-woassistcart-ai-provider');
		var input = document.getElementById('woassistcart-ai-primary');
		if (!id || !input) {
			return;
		}
		input.value = id;
		root.querySelectorAll('[data-woassistcart-ai-provider]').forEach(function (btn) {
			var active = btn.getAttribute('data-woassistcart-ai-provider') === id;
			btn.classList.toggle('is-active', active);
			btn.setAttribute('aria-selected', active ? 'true' : 'false');
		});
		rebuildModels(id);
		updateKeyField(id);
		updateProviderHints(id);
		var custom = root.querySelector('[name$="[custom_model]"]');
		if (custom) {
			custom.value = '';
		}
		showStatus('', true);
	});

	updateProviderHints(selectedProvider());

	on(root, 'click', '.woassistcart-ai-accordion-toggle', function () {
		var accordion = this.closest('.woassistcart-ai-accordion');
		var panel = accordion ? accordion.querySelector('.woassistcart-ai-accordion-panel') : null;
		if (!accordion || !panel) {
			return;
		}
		var open = !accordion.classList.contains('is-open');
		accordion.classList.toggle('is-open', open);
		this.setAttribute('aria-expanded', open ? 'true' : 'false');
		panel.hidden = !open;
	});

	function mediaPreview(wrap, id, url) {
		var preview = wrap.querySelector('[data-woassistcart-ai-media-preview]');
		var input = wrap.querySelector('input[type="hidden"]');
		var remove = wrap.querySelector('[data-woassistcart-ai-media-remove]');
		if (input) {
			input.value = String(id || 0);
		}
		if (!preview) {
			return;
		}
		var img = preview.querySelector('img');
		if (url) {
			if (!img) {
				img = document.createElement('img');
				img.alt = '';
				preview.appendChild(img);
			}
			img.src = url;
		} else if (img) {
			img.remove();
		}
		if (remove) {
			remove.hidden = !url;
		}
	}

	on(root, 'click', '[data-woassistcart-ai-media-upload]', function (e) {
		e.preventDefault();
		if (typeof window.wp === 'undefined' || !window.wp.media) {
			return;
		}
		var wrap = this.closest('[data-woassistcart-ai-media]');
		if (!wrap) {
			return;
		}
		var frame = window.wp.media({
			title: (config.strings && config.strings.chooseAvatar) || 'Choose chatbot avatar',
			button: { text: (config.strings && config.strings.useAvatar) || 'Use image' },
			library: { type: 'image' },
			multiple: false,
		});
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			var url = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
			mediaPreview(wrap, att.id || 0, url || '');
		});
		frame.open();
	});

	on(root, 'click', '[data-woassistcart-ai-media-remove]', function (e) {
		e.preventDefault();
		var wrap = this.closest('[data-woassistcart-ai-media]');
		if (wrap) {
			mediaPreview(wrap, 0, '');
		}
	});

	root.querySelectorAll('.woassistcart-ai-form').forEach(function (form) {
		form.addEventListener('submit', function () {
			var button = form.querySelector('[data-woassistcart-ai-save]');
			if (button && button.disabled) {
				return;
			}
			setBusy(button, true, config.strings && config.strings.saving);
		});
	});

	function post(action, extra) {
		var body = new window.URLSearchParams();
		body.set('action', action);
		body.set('nonce', config.nonce || '');
		body.set('provider', selectedProvider());
		Object.keys(extra || {}).forEach(function (key) {
			body.set(key, extra[key]);
		});
		return window.fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (response) {
			return response.json().then(function (payload) {
				payload.httpOk = response.ok;
				return payload;
			});
		});
	}

	on(root, 'click', '[data-woassistcart-ai-test-key]', function () {
		var button = this;
		var field = document.getElementById('woassistcart-ai-woassistcart-ai-provider-settings-api-key');
		setBusy(button, true, config.strings && config.strings.testing);
		showStatus(config.strings && config.strings.testing, true);
		post('woassistcart_ai_test_api_key', { api_key: field ? field.value : '' })
			.then(function (payload) {
				var data = payload.data || {};
				var ok = !!(payload.success && data.ok);
				showStatus(data.message || (config.strings && config.strings.testFailed), ok);
			})
			.catch(function () {
				showStatus(config.strings && config.strings.genericError, false);
			})
			.then(function () {
				setBusy(button, false);
			});
	});

	on(root, 'click', '[data-woassistcart-ai-remove-key]', function () {
		var confirmMsg = config.strings && config.strings.removeConfirm;
		if (confirmMsg && !window.confirm(confirmMsg)) {
			return;
		}
		var button = this;
		var field = document.getElementById('woassistcart-ai-woassistcart-ai-provider-settings-api-key');
		setBusy(button, true, config.strings && config.strings.removing);
		post('woassistcart_ai_remove_api_key')
			.then(function (payload) {
				var data = payload.data || {};
				var ok = !!payload.success;
				showStatus(data.message || (config.strings && config.strings.genericError), ok);
				if (ok && field) {
					field.value = '';
					field.placeholder = '';
					var id = selectedProvider();
					if (config.providers && config.providers[id]) {
						config.providers[id].masked = '';
						config.providers[id].has_key = false;
					}
				}
			})
			.catch(function () {
				showStatus(config.strings && config.strings.genericError, false);
			})
			.then(function () {
				setBusy(button, false);
			});
	});

	(function bindQuickActions() {
		var host = root.querySelector('[data-woassistcart-ai-quick-actions]');
		if (!host) {
			return;
		}

		var qa = (config.strings && config.strings.quickActions) || {};
		var max = qa.max || 3;
		var list = host.querySelector('[data-woassistcart-ai-qa-list]');
		var blank = host.querySelector('[data-woassistcart-ai-qa-blank]');
		var addBtn = host.querySelector('[data-woassistcart-ai-qa-add]');
		var templateSelect = host.querySelector('[data-woassistcart-ai-qa-template]');

		function rowNodes() {
			return list ? Array.prototype.slice.call(list.querySelectorAll('[data-woassistcart-ai-qa-row]')) : [];
		}

		function reindex() {
			rowNodes().forEach(function (row, index) {
				row.querySelectorAll('[name]').forEach(function (field) {
					field.name = field.name.replace(/\[quick_actions\]\[[^\]]+\]/, '[quick_actions][' + index + ']');
				});
			});
			if (addBtn) {
				addBtn.disabled = rowNodes().length >= max;
				if (addBtn.disabled && qa.proHint && max <= (qa.freeMax || 3)) {
					addBtn.title = qa.proHint;
				} else {
					addBtn.title = '';
				}
			}
		}

		function setNamed(row, key, value) {
			var field = row.querySelector('[name$="[' + key + ']"]');
			if (!field) {
				return;
			}
			if (field.type === 'checkbox') {
				field.checked = !!value;
			} else {
				field.value = value == null ? '' : String(value);
			}
		}

		function applyType(row, type) {
			row.setAttribute('data-qa-type', type);
			setNamed(row, 'type', type);
		}

		function addRow(preset) {
			if (!list || !blank || !blank.content) {
				return;
			}
			if (rowNodes().length >= max) {
				return;
			}
			var node = blank.content.querySelector('[data-woassistcart-ai-qa-row]');
			if (!node) {
				return;
			}
			var row = node.cloneNode(true);
			list.appendChild(row);
			reindex();

			var type = (preset && preset.type) || 'chat_message';
			applyType(row, type);

			if (preset) {
				if (preset.label) {
					setNamed(row, 'label', preset.label);
					var title = row.querySelector('.woassistcart-ai-qa-row-title');
					if (title) {
						title.textContent = preset.label;
					}
				}
				if (preset.icon) {
					setNamed(row, 'icon', preset.icon);
				}
				if (preset.message) {
					setNamed(row, 'message', preset.message);
				}
				if (preset.url) {
					setNamed(row, 'url', preset.url);
				}
				if (preset.action_type) {
					setNamed(row, 'action_type', preset.action_type);
				}
				if (preset.instruction) {
					setNamed(row, 'instruction', preset.instruction);
				}
			}

			if ('link' === type || 'contact_form' === type) {
				setNamed(row, 'icon', preset && preset.icon ? preset.icon : ('contact_form' === type ? 'mail' : 'link'));
			}
			if ('ai_action' === type && !(preset && preset.icon)) {
				setNamed(row, 'icon', 'bolt');
			}

			var labelField = row.querySelector('[name$="[label]"]');
			if (labelField) {
				labelField.focus();
			}
		}

		if (addBtn) {
			addBtn.addEventListener('click', function () {
				var choice = templateSelect ? templateSelect.value : 'chat_message';
				var preset = { type: 'chat_message', icon: 'chat' };

				if (0 === choice.indexOf('ai:')) {
					var tid = choice.slice(3);
					var tpl = (qa.templates && qa.templates[tid]) || {};
					preset = {
						type: 'ai_action',
						label: tpl.label || '',
						icon: tpl.icon || 'bolt',
						action_type: tpl.action_type || 'custom',
						instruction: tpl.instruction || '',
					};
				} else if ('link' === choice) {
					preset = { type: 'link', icon: 'link' };
				} else if ('contact_form' === choice) {
					preset = { type: 'contact_form', icon: 'mail' };
				} else if ('ai_action' === choice) {
					preset = { type: 'ai_action', icon: 'bolt', action_type: 'custom' };
				}

				addRow(preset);
				if (templateSelect) {
					templateSelect.value = '';
				}
			});
		}

		on(host, 'click', '[data-woassistcart-ai-qa-remove]', function () {
			var row = this.closest('[data-woassistcart-ai-qa-row]');
			if (row) {
				row.remove();
				reindex();
			}
		});

		on(host, 'click', '[data-woassistcart-ai-qa-up]', function () {
			var row = this.closest('[data-woassistcart-ai-qa-row]');
			if (row && row.previousElementSibling) {
				list.insertBefore(row, row.previousElementSibling);
				reindex();
			}
		});

		on(host, 'click', '[data-woassistcart-ai-qa-down]', function () {
			var row = this.closest('[data-woassistcart-ai-qa-row]');
			if (row && row.nextElementSibling) {
				list.insertBefore(row.nextElementSibling, row);
				reindex();
			}
		});

		on(host, 'change', '[data-woassistcart-ai-qa-type]', function () {
			var row = this.closest('[data-woassistcart-ai-qa-row]');
			if (row) {
				applyType(row, this.value);
			}
		});

		on(host, 'input', '[name$="[label]"]', function () {
			var row = this.closest('[data-woassistcart-ai-qa-row]');
			var title = row && row.querySelector('.woassistcart-ai-qa-row-title');
			if (title) {
				title.textContent = this.value || 'New button';
			}
		});

		reindex();
	})();

	function closeEmojiPicker(wrap) {
		if (!wrap) {
			return;
		}
		var picker = wrap.querySelector('[data-woassistcart-ai-emoji-picker]');
		var toggle = wrap.querySelector('[data-woassistcart-ai-emoji-toggle]');
		wrap.classList.remove('is-open');
		if (picker) {
			picker.hidden = true;
		}
		if (toggle) {
			toggle.setAttribute('aria-expanded', 'false');
		}
	}

	function insertEmoji(textarea, emoji) {
		if (!textarea || !emoji) {
			return;
		}
		var start = textarea.selectionStart;
		var end = textarea.selectionEnd;
		if (typeof start !== 'number' || typeof end !== 'number') {
			textarea.value += emoji;
			return;
		}
		var max = parseInt(textarea.getAttribute('maxlength') || '0', 10);
		var next = textarea.value.slice(0, start) + emoji + textarea.value.slice(end);
		if (max > 0 && next.length > max) {
			return;
		}
		textarea.value = next;
		var pos = start + emoji.length;
		textarea.setSelectionRange(pos, pos);
		textarea.focus();
	}

	on(root, 'click', '[data-woassistcart-ai-emoji-toggle]', function (e) {
		e.preventDefault();
		e.stopPropagation();
		var wrap = this.closest('[data-woassistcart-ai-emoji]');
		if (!wrap) {
			return;
		}
		var picker = wrap.querySelector('[data-woassistcart-ai-emoji-picker]');
		var open = wrap.classList.contains('is-open');
		root.querySelectorAll('[data-woassistcart-ai-emoji].is-open').forEach(function (other) {
			if (other !== wrap) {
				closeEmojiPicker(other);
			}
		});
		if (open) {
			closeEmojiPicker(wrap);
			return;
		}
		wrap.classList.add('is-open');
		if (picker) {
			picker.hidden = false;
		}
		this.setAttribute('aria-expanded', 'true');
	});

	on(root, 'click', '[data-woassistcart-ai-emoji-insert]', function (e) {
		e.preventDefault();
		e.stopPropagation();
		var wrap = this.closest('[data-woassistcart-ai-emoji]');
		var textarea = wrap && wrap.querySelector('textarea');
		insertEmoji(textarea, this.getAttribute('data-woassistcart-ai-emoji-insert') || '');
		closeEmojiPicker(wrap);
	});

	document.addEventListener('click', function (e) {
		if (root.contains(e.target) && e.target.closest('[data-woassistcart-ai-emoji]')) {
			return;
		}
		root.querySelectorAll('[data-woassistcart-ai-emoji].is-open').forEach(closeEmojiPicker);
	});

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') {
			return;
		}
		root.querySelectorAll('[data-woassistcart-ai-emoji].is-open').forEach(closeEmojiPicker);
	});

	on(root, 'input', '.woassistcart-ai-input-color', function () {
		var hex = this.parentNode && this.parentNode.querySelector('.woassistcart-ai-input-hex');
		if (hex) {
			hex.value = this.value;
		}
	});

	on(root, 'input', '.woassistcart-ai-input-hex', function () {
		var value = String(this.value || '').trim();
		if (!/^#[0-9a-fA-F]{6}$/.test(value)) {
			return;
		}
		var color = this.parentNode && this.parentNode.querySelector('.woassistcart-ai-input-color');
		if (color) {
			color.value = value.toLowerCase();
		}
		this.value = value.toLowerCase();
	});

	(function initFallbackMessages() {
		var host = root.querySelector('[data-woassistcart-ai-fallback-messages]');
		if (!host) {
			return;
		}
		var select = host.querySelector('[data-woassistcart-ai-fallback-lang]');
		var panels = host.querySelectorAll('[data-woassistcart-ai-fallback-panel]');
		function show(code) {
			panels.forEach(function (panel) {
				panel.hidden = panel.getAttribute('data-woassistcart-ai-fallback-panel') !== code;
			});
		}
		if (select) {
			show(select.value);
			select.addEventListener('change', function () {
				show(select.value);
			});
		}
	})();

	on(root, 'click', '[data-woassistcart-ai-fallback-reset]', function (e) {
		e.preventDefault();
		var host = this.closest('[data-woassistcart-ai-fallback-messages]');
		var form = this.closest('form');
		if (!host || !form) {
			return;
		}
		var defaults = config.fallbackDefaults || {};
		host.querySelectorAll('[data-woassistcart-ai-fallback-input]').forEach(function (field) {
			var lang = field.getAttribute('data-lang');
			var key = field.getAttribute('data-key');
			field.value = (defaults[lang] && defaults[lang][key]) || '';
		});
		var flag = form.querySelector('[data-woassistcart-ai-fallback-reset-flag]');
		if (flag) {
			flag.value = '1';
		}
		if (typeof form.requestSubmit === 'function') {
			form.requestSubmit(form.querySelector('[data-woassistcart-ai-save]') || undefined);
		} else {
			form.submit();
		}
	});

	on(root, 'click', '[data-woassistcart-ai-reset-colors]', function (e) {
		e.preventDefault();
		var form = this.closest('form');
		var scope = form || root;
		var defaults = config.widgetColorDefaults || {};
		Object.keys(defaults).forEach(function (key) {
			var color = scope.querySelector('[name="woassistcart_ai_settings[' + key + ']"]');
			if (!color) {
				return;
			}
			color.value = defaults[key];
			var hex = color.parentNode && color.parentNode.querySelector('.woassistcart-ai-input-hex');
			if (hex) {
				hex.value = defaults[key];
			}
		});
		var flag = form && form.querySelector('[data-woassistcart-ai-reset-flag]');
		if (flag) {
			flag.value = '1';
		}
		if (!form) {
			return;
		}
		if (typeof form.requestSubmit === 'function') {
			form.requestSubmit(form.querySelector('[data-woassistcart-ai-save]') || undefined);
		} else {
			form.submit();
		}
	});

	on(root, 'submit', 'form[data-woassistcart-ai-confirm]', function (event) {
		var msg = this.getAttribute('data-woassistcart-ai-confirm');
		if (msg && !window.confirm(msg)) {
			event.preventDefault();
		}
	});

	(function bindRecoveryTest() {
		var host = root.querySelector('[data-woassistcart-ai-recovery-test]');
		if (!host) {
			return;
		}
		var email = host.querySelector('#woassistcart-ai-recovery-test-email');
		var ai = host.querySelector('#woassistcart-ai-recovery-test-ai');
		var frame = host.querySelector('[data-woassistcart-ai-recovery-preview-frame]');
		function extra() {
			return {
				email: email ? email.value : '',
				ai: ai && ai.checked ? '1' : ''
			};
		}
		on(host, 'click', '[data-woassistcart-ai-recovery-send]', function () {
			var button = this;
			setBusy(button, true, config.strings && config.strings.testing);
			post('woassistcart_ai_recovery_test_email', extra())
				.then(function (payload) {
					var data = payload.data || {};
					showStatus(data.message || (config.strings && config.strings.genericError), !!payload.success);
				})
				.catch(function () {
					showStatus(config.strings && config.strings.genericError, false);
				})
				.then(function () {
					setBusy(button, false);
				});
		});
		on(host, 'click', '[data-woassistcart-ai-recovery-preview]', function () {
			var button = this;
			setBusy(button, true, config.strings && config.strings.testing);
			post('woassistcart_ai_recovery_preview', extra())
				.then(function (payload) {
					var data = payload.data || {};
					if (payload.success && frame) {
						frame.hidden = false;
						frame.textContent = '';
						var title = document.createElement('p');
						title.textContent = data.subject || '';
						frame.appendChild(title);
						var iframe = document.createElement('iframe');
						iframe.setAttribute('sandbox', '');
						iframe.setAttribute('title', data.subject || 'preview');
						iframe.style.width = '100%';
						iframe.style.minHeight = '280px';
						iframe.style.border = '0';
						iframe.srcdoc = data.html || '';
						frame.appendChild(iframe);
					} else {
						showStatus((payload.data && payload.data.message) || (config.strings && config.strings.previewFailed), false);
					}
				})
				.catch(function () {
					showStatus(config.strings && config.strings.genericError, false);
				})
				.then(function () {
					setBusy(button, false);
				});
		});
	})();

	(function () {
		var thread = root.querySelector('[data-woassistcart-ai-live-thread]');
		var messages = root.querySelector('[data-woassistcart-ai-live-messages]');
		if (!thread || !messages || !config.restRoot) {
			return;
		}
		var uuid = thread.getAttribute('data-uuid') || '';
		var after = parseInt(thread.getAttribute('data-after') || '0', 10) || 0;
		if (!uuid) {
			return;
		}
		window.setInterval(function () {
			fetch(config.restRoot.replace(/\/$/, '') + '/admin/live-chat/' + uuid + '?after=' + after, {
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'X-WP-Nonce': config.restNonce || '',
				},
			})
				.then(function (response) {
					return response.json();
				})
				.then(function (payload) {
					(payload.messages || []).forEach(function (row) {
						var seq = parseInt(row.seq, 10) || 0;
						if (!seq || seq <= after) {
							return;
						}
						after = seq;
						var article = document.createElement('article');
						article.className = 'woassistcart-ai-inbox-msg ' + (row.role === 'user' ? 'is-user' : row.role === 'agent' ? 'is-agent' : 'is-assistant');
						var label = document.createElement('strong');
						label.textContent = row.role === 'user' ? 'Shopper' : row.role === 'agent' ? 'Store team' : 'Assistant';
						var body = document.createElement('p');
						body.textContent = row.content || '';
						article.appendChild(label);
						article.appendChild(body);
						messages.appendChild(article);
					});
					if (payload.live_chat === 'closed') {
						thread.hidden = true;
					}
				})
				.catch(function () {
					/* keep the transcript as rendered */
				});
		}, 4000);
	})();

	on(root, 'click', '[data-woassistcart-ai-copy-demo]', function () {
		var text = this.getAttribute('data-question') || '';
		var status = root.querySelector('[data-woassistcart-ai-demo-copy-status]');
		if (!text) {
			return;
		}
		var done = function (ok) {
			if (status) {
				status.textContent = ok
					? (config.strings && config.strings.copied) || 'Copied.'
					: (config.strings && config.strings.copyFailed) || 'Could not copy.';
			}
		};
		var fallback = function () {
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', 'readonly');
			area.style.position = 'fixed';
			area.style.left = '-9999px';
			document.body.appendChild(area);
			area.select();
			try {
				done(document.execCommand('copy'));
			} catch (err) {
				done(false);
			}
			document.body.removeChild(area);
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(function () {
				done(true);
			}).catch(function () {
				fallback();
			});
			return;
		}
		fallback();
	});

	on(root, 'click', '[data-woassistcart-ai-copy-report]', function () {
		var report = root.querySelector('[data-woassistcart-ai-support-report]');
		var status = root.querySelector('[data-woassistcart-ai-copy-status]');
		var text = report ? report.value : '';
		if (!text) {
			return;
		}
		var done = function (ok) {
			if (status) {
				status.textContent = ok
					? (config.strings && config.strings.copied) || 'Copied.'
					: (config.strings && config.strings.copyFailed) || 'Could not copy.';
			}
		};
		var fallback = function () {
			report.focus();
			report.select();
			try {
				done(document.execCommand('copy'));
			} catch (err) {
				done(false);
			}
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			var settled = false;
			var finish = function (ok) {
				if (settled) {
					return;
				}
				settled = true;
				if (ok) {
					done(true);
					return;
				}
				fallback();
			};
			navigator.clipboard.writeText(text).then(function () {
				finish(true);
			}).catch(function () {
				finish(false);
			});
			window.setTimeout(function () {
				finish(false);
			}, 400);
			return;
		}
		fallback();
	});

	function testChatResult() {
		return root.querySelector('[data-woassistcart-ai-test-chat-result]');
	}

	function renderTestChat(payload, ok) {
		var box = testChatResult();
		if (!box) {
			return;
		}
		box.hidden = false;
		box.replaceChildren();
		box.classList.toggle('is-error', !ok);
		var text = document.createElement('p');
		text.className = 'woassistcart-ai-test-chat-text';
		text.textContent = (payload && payload.text) || (payload && payload.message) || (config.strings && config.strings.testChatFail) || '';
		box.appendChild(text);
		var products = payload && Array.isArray(payload.products) ? payload.products : [];
		if (products.length) {
			var list = document.createElement('ul');
			list.className = 'woassistcart-ai-test-chat-products';
			products.forEach(function (product) {
				if (!product || !product.name) {
					return;
				}
				var item = document.createElement('li');
				var line = product.name;
				if (product.price) {
					line += ' · ' + product.price;
				}
				if (product.stock) {
					line += ' · ' + product.stock;
				}
				item.textContent = line;
				list.appendChild(item);
			});
			box.appendChild(list);
		}
	}

	function postTestChat(action, extra) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', config.nonce || '');
		Object.keys(extra || {}).forEach(function (key) {
			body.append(key, extra[key]);
		});
		return fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		}).then(function (response) {
			return response.json().catch(function () {
				return {};
			});
		});
	}

	on(root, 'submit', '[data-woassistcart-ai-test-chat]', function (event) {
		event.preventDefault();
		var form = this;
		var field = form.querySelector('#woassistcart-ai-test-chat-message');
		var button = form.querySelector('[type="submit"]');
		var message = field ? String(field.value || '').trim() : '';
		if (!message) {
			renderTestChat({ message: (config.strings && config.strings.testChatEmpty) || '' }, false);
			return;
		}
		if (button) {
			button.disabled = true;
		}
		renderTestChat({ text: (config.strings && config.strings.testChatAsk) || '' }, true);
		postTestChat('woassistcart_ai_test_chat', { message: message })
			.then(function (payload) {
				if (payload && payload.success && payload.data) {
					renderTestChat(payload.data, true);
					return;
				}
				renderTestChat((payload && payload.data) || {}, false);
			})
			.catch(function () {
				renderTestChat({ message: (config.strings && config.strings.testChatFail) || '' }, false);
			})
			.then(function () {
				if (button) {
					button.disabled = false;
				}
			});
	});

	on(root, 'click', '[data-woassistcart-ai-test-chat-reset]', function () {
		var button = this;
		button.disabled = true;
		postTestChat('woassistcart_ai_test_chat_reset', {})
			.then(function (payload) {
				var box = testChatResult();
				if (box) {
					box.hidden = false;
					box.replaceChildren();
					box.classList.remove('is-error');
					var text = document.createElement('p');
					text.textContent =
						(payload && payload.data && payload.data.message) ||
						(config.strings && config.strings.testChatClear) ||
						'';
					box.appendChild(text);
				}
			})
			.catch(function () {
				renderTestChat({ message: (config.strings && config.strings.testChatFail) || '' }, false);
			})
			.then(function () {
				button.disabled = false;
			});
	});

	function renderHealth(checks) {
		var list = root.querySelector('[data-woassistcart-ai-health-list]');
		if (!list) {
			return;
		}
		list.replaceChildren();
		(checks || []).forEach(function (check) {
			if (!check) {
				return;
			}
			var item = document.createElement('li');
			item.className = 'woassistcart-ai-health-item is-' + String(check.status || 'recommended');
			item.setAttribute('data-health-id', String(check.id || ''));
			var label = document.createElement('strong');
			label.textContent = check.label || '';
			var text = document.createElement('span');
			text.textContent = check.text || '';
			item.appendChild(label);
			item.appendChild(text);
			list.appendChild(item);
		});
	}

	on(root, 'click', '[data-woassistcart-ai-health-run]', function () {
		var button = this;
		var status = root.querySelector('[data-woassistcart-ai-health-status]');
		button.disabled = true;
		if (status) {
			status.textContent = (config.strings && config.strings.healthRunning) || '';
		}
		postTestChat('woassistcart_ai_site_health', {})
			.then(function (payload) {
				if (payload && payload.success && payload.data && payload.data.checks) {
					renderHealth(payload.data.checks);
					if (status) {
						status.textContent = (config.strings && config.strings.healthDone) || '';
					}
					return;
				}
				if (status) {
					status.textContent = (config.strings && config.strings.healthFail) || '';
				}
			})
			.catch(function () {
				if (status) {
					status.textContent = (config.strings && config.strings.healthFail) || '';
				}
			})
			.then(function () {
				button.disabled = false;
			});
	});
})();
