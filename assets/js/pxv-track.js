/* Paradoxo Vitrine — Tracking leve, cache-safe e sem cookies */
(function () {
	'use strict';

	if (!window.pxvConfig || !window.pxvConfig.endpoint) return;

	var endpoint = window.pxvConfig.endpoint;
	var ga4Enabled = window.pxvConfig.ga4Enabled === true;
	var device = window.matchMedia('(max-width: 767px)').matches ? 'mobile' : 'desktop';

	function isVisible(el) {
		if (!el || !el.isConnected) return false;
		if (document.hidden) return false;
		var style = window.getComputedStyle(el);
		if (!style || style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') {
			return false;
		}
		return el.getClientRects().length > 0;
	}

	function sendHit(eventName, itemId, slot) {
		var numericId = parseInt(itemId, 10);
		if (!numericId || !slot) return;

		var payload = JSON.stringify({
			event: eventName,
			item_id: numericId,
			slot: slot,
			device: device
		});

		var sent = false;
		if (navigator.sendBeacon) {
			try {
				var blob = new Blob([payload], { type: 'application/json' });
				sent = navigator.sendBeacon(endpoint, blob);
			} catch (e) {
				sent = false;
			}
		}

		// Fallback apenas quando sendBeacon não estiver disponível ou retornar false (evita duplicação).
		if (!sent && window.fetch) {
			fetch(endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: payload,
				keepalive: true
			}).catch(function () {});
		}

		// Integração GA4 explicitamente opcional (preserva a gestão de consentimento do site).
		if (ga4Enabled && typeof window.gtag === 'function' && (eventName === 'viewable' || eventName === 'click')) {
			window.gtag('event', eventName === 'click' ? 'pxv_click' : 'pxv_view', {
				pxv_item_id: numericId,
				pxv_slot: slot,
				pxv_device: device
			});
		}
	}

	var slots = document.querySelectorAll('.pxv-slot[data-pxv-item]');
	if (!slots.length) return;

	var impressionSent = new WeakSet();
	var viewableSent = new WeakSet();
	var timers = new WeakMap();
	var isIntersecting50 = new WeakMap();
	var lastClickAt = new WeakMap();

	function clearViewTimer(el) {
		if (timers.has(el)) {
			clearTimeout(timers.get(el));
			timers.delete(el);
		}
	}

	function startViewTimer(el, io) {
		if (viewableSent.has(el) || timers.has(el) || document.hidden || !isVisible(el)) {
			return;
		}
		var tid = setTimeout(function () {
			timers.delete(el);
			if (viewableSent.has(el) || document.hidden || !isIntersecting50.get(el) || !isVisible(el)) {
				return;
			}
			viewableSent.add(el);
			sendHit('viewable', el.getAttribute('data-pxv-item'), el.getAttribute('data-pxv-slot'));
			if (io) {
				io.unobserve(el);
			}
		}, 1000);
		timers.set(el, tid);
	}

	function maybeSendImpression(el) {
		if (impressionSent.has(el) || !isVisible(el)) return;
		impressionSent.add(el);
		sendHit('impression', el.getAttribute('data-pxv-item'), el.getAttribute('data-pxv-slot'));
	}

	slots.forEach(function (el) {
		var itemId = el.getAttribute('data-pxv-item');
		var slot = el.getAttribute('data-pxv-slot');
		if (!itemId || !slot) return;

		maybeSendImpression(el);

		// Clique em qualquer link próprio dentro do espaço (iframes externos exigem integração do adserver).
		el.addEventListener('click', function (ev) {
			if (!isVisible(el) || !ev.target || !ev.target.closest('a')) return;
			var now = Date.now();
			var prev = lastClickAt.get(el) || 0;
			if (now - prev < 500) return;
			lastClickAt.set(el, now);
			sendHit('click', itemId, slot);
		});
	});

	// Visualização real do contêiner (MRC: >= 50% visível por 1s contínuo, pausado se a aba ficar oculta).
	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				var el = entry.target;
				if (viewableSent.has(el)) return;

				if (!isVisible(el)) {
					isIntersecting50.set(el, false);
					clearViewTimer(el);
					return;
				}

				if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
					maybeSendImpression(el);
					isIntersecting50.set(el, true);
					startViewTimer(el, io);
				} else {
					isIntersecting50.set(el, false);
					clearViewTimer(el);
				}
			});
		}, { threshold: [0, 0.5, 1] });

		slots.forEach(function (el) {
			io.observe(el);
		});

		document.addEventListener('visibilitychange', function () {
			if (document.hidden) {
				slots.forEach(function (el) {
					clearViewTimer(el);
				});
			} else {
				slots.forEach(function (el) {
					maybeSendImpression(el);
					if (isIntersecting50.get(el)) {
						startViewTimer(el, io);
					}
				});
			}
		});
	}
})();
