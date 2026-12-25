(function () {
	'use strict';

	var boot = window.woassistcartAiLiveDock || {};
	var strings = boot.strings || {};
	var knownUnread = null;
	var open = false;
	var activeUuid = '';
	var activeLabel = '';
	var activeSeenAt = 0;
	var audioCtx = null;
	var beeps = 0;
	var onlineWindow = 15 * 60;

	function t(key, fallback) {
		return strings[key] || fallback;
	}

	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (key) {
			var value = attrs[key];
			if (key === 'className') {
				node.className = value;
			} else if (key === 'text') {
				node.textContent = String(value);
			} else if (key.indexOf('on') === 0 && typeof value === 'function') {
				node.addEventListener(key.slice(2).toLowerCase(), value);
			} else if (value !== false && value !== null && value !== undefined) {
				node.setAttribute(key, value === true ? '' : String(value));
			}
		});
		(Array.isArray(children) ? children : children ? [children] : []).forEach(function (child) {
			if (child) {
				node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
			}
		});
		return node;
	}

	function headset() {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		path.setAttribute('d', 'M12 1c-4.97 0-9 4.03-9 9v7c0 1.66 1.34 3 3 3h3v-8H5v-2c0-3.87 3.13-7 7-7s7 3.13 7 7v2h-4v8h3c1.66 0 3-1.34 3-3v-7c0-4.97-4.03-9-9-9z');
		svg.appendChild(path);
		return svg;
	}

	function person() {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		path.setAttribute('d', 'M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z');
		svg.appendChild(path);
		return svg;
	}

	function avatar(kind) {
		var node = el('span', {
			className: 'woassistcart-ai-live-dock__avatar woassistcart-ai-live-dock__avatar--' + kind,
			'aria-hidden': 'true',
		});
		node.appendChild(kind === 'agent' ? headset() : person());
		return node;
	}

	function isOnline(seenAt) {
		var stamp = parseInt(seenAt, 10) || 0;
		return stamp > 0 && Date.now() / 1000 - stamp <= onlineWindow;
	}

	function presence(seenAt) {
		var online = isOnline(seenAt);
		return el('span', {
			className: 'woassistcart-ai-live-dock__presence woassistcart-ai-live-dock__presence--' + (online ? 'online' : 'offline'),
			text: online ? t('online', 'Online') : t('offline', 'Offline'),
		});
	}

	function threadSeenAt(uuid) {
		var i;
		for (i = 0; i < lastThreads.length; i++) {
			if (lastThreads[i] && lastThreads[i].uuid === uuid) {
				return parseInt(lastThreads[i].seen_at, 10) || 0;
			}
		}
		return 0;
	}

	function unlockAudio() {
		if (!audioCtx) {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if (Ctx) {
				audioCtx = new Ctx();
			}
		}
		if (audioCtx && audioCtx.state === 'suspended') {
			audioCtx.resume();
		}
	}

	function beep() {
		unlockAudio();
		if (!audioCtx) {
			return;
		}
		var now = audioCtx.currentTime;
		var osc = audioCtx.createOscillator();
		var gain = audioCtx.createGain();
		osc.type = 'sine';
		osc.frequency.setValueAtTime(880, now);
		osc.frequency.setValueAtTime(1174, now + 0.09);
		gain.gain.setValueAtTime(0.0001, now);
		gain.gain.exponentialRampToValueAtTime(0.12, now + 0.02);
		gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.22);
		osc.connect(gain);
		gain.connect(audioCtx.destination);
		osc.start(now);
		osc.stop(now + 0.24);
		beeps += 1;
		root.setAttribute('data-beeps', String(beeps));
	}

	function request(method, path, body) {
		var headers = {
			'X-WP-Nonce': boot.nonce || '',
		};
		if (body) {
			headers['Content-Type'] = 'application/json';
		}
		return fetch(String(boot.restRoot || '').replace(/\/$/, '') + path, {
			method: method,
			credentials: 'same-origin',
			headers: headers,
			body: body ? JSON.stringify(body) : undefined,
		}).then(function (response) {
			return response.json().then(function (payload) {
				if (!response.ok) {
					throw new Error((payload && payload.message) || t('error', 'Could not send that reply.'));
				}
				return payload;
			});
		});
	}

	var root = el('div', { className: 'woassistcart-ai-live-dock' });
	var badge = el('span', { className: 'woassistcart-ai-live-dock__badge', hidden: true });
	var button = el(
		'button',
		{
			className: 'woassistcart-ai-live-dock__btn',
			type: 'button',
			'aria-label': t('open', 'Live chat'),
			onClick: function () {
				unlockAudio();
				setOpen(!open);
			},
		},
		[headset(), badge]
	);
	var title = el('h2', { className: 'woassistcart-ai-live-dock__title', text: t('open', 'Live chat') });
	var headPresence = el('span', { className: 'woassistcart-ai-live-dock__head-presence', hidden: true });
	var back = el('button', {
		className: 'woassistcart-ai-live-dock__back',
		type: 'button',
		text: t('back', 'All chats'),
		hidden: true,
		onClick: function () {
			activeUuid = '';
			activeLabel = '';
			activeSeenAt = 0;
			renderList(lastThreads);
		},
	});
	var list = el('div', { className: 'woassistcart-ai-live-dock__list' });
	var log = el('div', { className: 'woassistcart-ai-live-dock__log', hidden: true });
	var input = el('textarea', { rows: '2', placeholder: t('reply', 'Write a reply') });
	var send = el('button', { className: 'button button-primary', type: 'submit', text: t('send', 'Send') });
	var form = el('form', { className: 'woassistcart-ai-live-dock__form', hidden: true }, [input, send]);
	var panel = el('div', { className: 'woassistcart-ai-live-dock__panel', hidden: true }, [
		el('div', { className: 'woassistcart-ai-live-dock__head' }, [
			back,
			title,
			headPresence,
			el('button', {
				className: 'woassistcart-ai-live-dock__close',
				type: 'button',
				text: '×',
				'aria-label': 'Close',
				onClick: function () {
					setOpen(false);
				},
			}),
		]),
		list,
		log,
		form,
	]);
	var lastThreads = [];

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		var text = input.value.trim();
		if (!activeUuid || !text) {
			return;
		}
		send.disabled = true;
		request('POST', '/admin/live-chat/' + activeUuid + '/reply', { message: text })
			.then(function (payload) {
				input.value = '';
				renderMessages(payload.messages || []);
				refreshInbox();
			})
			.catch(function () {
				window.alert(t('error', 'Could not send that reply.'));
			})
			.then(function () {
				send.disabled = false;
			});
	});

	function setOpen(next) {
		open = !!next;
		panel.hidden = !open;
		if (open && !activeUuid) {
			renderList(lastThreads);
		}
	}

	function setBadge(count) {
		if (count > 0) {
			badge.hidden = false;
			badge.textContent = count > 9 ? '9+' : String(count);
		} else {
			badge.hidden = true;
			badge.textContent = '';
		}
	}

	function renderList(threads) {
		activeUuid = '';
		activeLabel = '';
		activeSeenAt = 0;
		back.hidden = true;
		headPresence.hidden = true;
		headPresence.replaceChildren();
		title.textContent = t('open', 'Live chat');
		list.hidden = false;
		log.hidden = true;
		form.hidden = true;
		list.replaceChildren();
		if (!threads.length) {
			list.appendChild(el('p', { className: 'woassistcart-ai-live-dock__empty', text: t('empty', 'No live chats right now.') }));
			return;
		}
		threads.forEach(function (thread) {
			var unread = parseInt(thread.unread, 10) || 0;
			var name = thread.label || t('shopper', 'Shopper');
			var online = isOnline(thread.seen_at);
			list.appendChild(
				el(
					'button',
					{
						className: 'woassistcart-ai-live-dock__thread' + (unread ? ' woassistcart-ai-live-dock__thread--unread' : ''),
						type: 'button',
						onClick: function () {
							openThread(thread.uuid, thread.label, thread.seen_at);
						},
					},
					[
						el('span', { className: 'woassistcart-ai-live-dock__thread-avatar' }, [
							avatar('user'),
							el('span', {
								className: 'woassistcart-ai-live-dock__dot woassistcart-ai-live-dock__dot--' + (online ? 'online' : 'offline'),
								'aria-hidden': 'true',
							}),
						]),
						el('span', { className: 'woassistcart-ai-live-dock__thread-copy' }, [
							el('strong', { text: name }),
							el('span', { text: thread.preview || t('waiting', 'Waiting') }),
						]),
						el('span', { className: 'woassistcart-ai-live-dock__thread-side' }, [
							unread ? el('span', { className: 'woassistcart-ai-live-dock__unread', text: unread > 9 ? '9+' : String(unread) }) : null,
							presence(thread.seen_at),
						]),
					]
				)
			);
		});
	}

	function showHeadPresence(seenAt) {
		headPresence.hidden = false;
		headPresence.replaceChildren(presence(seenAt));
	}

	function renderMessages(messages) {
		log.replaceChildren();
		(messages || []).forEach(function (row) {
			if (!row || (row.role !== 'user' && row.role !== 'agent')) {
				return;
			}
			var mine = row.role === 'agent';
			log.appendChild(
				el('div', { className: 'woassistcart-ai-live-dock__row woassistcart-ai-live-dock__row--' + row.role }, [
					avatar(mine ? 'agent' : 'user'),
					el('div', { className: 'woassistcart-ai-live-dock__bubble-wrap' }, [
						el('span', {
							className: 'woassistcart-ai-live-dock__who',
							text: mine ? t('team', 'You') : activeLabel || t('shopper', 'Shopper'),
						}),
						el('div', {
							className: 'woassistcart-ai-live-dock__msg woassistcart-ai-live-dock__msg--' + row.role,
							text: row.content || '',
						}),
					]),
				])
			);
		});
		log.scrollTop = log.scrollHeight;
	}

	function openThread(uuid, label, seenAt) {
		activeUuid = uuid;
		activeLabel = label || t('shopper', 'Shopper');
		activeSeenAt = parseInt(seenAt, 10) || threadSeenAt(uuid);
		back.hidden = false;
		title.textContent = activeLabel;
		showHeadPresence(activeSeenAt);
		list.hidden = true;
		log.hidden = false;
		form.hidden = false;
		request('GET', '/admin/live-chat/' + uuid + '?after=0&seen=1').then(function (payload) {
			renderMessages(payload.messages || []);
			refreshInbox();
		});
	}

	function refreshInbox() {
		request('GET', '/admin/live-inbox')
			.then(function (payload) {
				var unread = parseInt(payload && payload.unread, 10) || 0;
				lastThreads = (payload && payload.threads) || [];
				setBadge(unread);
				if (knownUnread !== null && unread > knownUnread) {
					beep();
				}
				knownUnread = unread;
				if (open && !activeUuid) {
					renderList(lastThreads);
				}
				if (open && activeUuid) {
					activeSeenAt = threadSeenAt(activeUuid) || activeSeenAt;
					showHeadPresence(activeSeenAt);
					request('GET', '/admin/live-chat/' + activeUuid + '?after=0&seen=1').then(function (thread) {
						renderMessages(thread.messages || []);
					});
				}
			})
			.catch(function () {
				/* keep the dock available */
			});
	}

	document.addEventListener('click', unlockAudio, { once: true });
	root.appendChild(panel);
	root.appendChild(button);
	document.body.appendChild(root);
	setBadge(parseInt(boot.unread, 10) || 0);
	refreshInbox();
	window.setInterval(refreshInbox, 4000);
})();
