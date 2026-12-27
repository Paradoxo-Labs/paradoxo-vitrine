/* Paradoxo Vitrine — Tracking leve, cache-safe e sem cookies */
(function () {
	'use strict';

	if (!window.pxvConfig || !window.pxvConfig.endpoint) return;

	var endpoint = window.pxvConfig.endpoint;
	var device = window.matchMedia('(max-width: 767px)').matches ? 'mobile' : 'desktop';

	function sendHit(eventName, itemId, slot) {
		var payload = JSON.stringify({
			event: eventName,
			item_id: parseInt(itemId, 10),
			slot: slot,
			device: device
		});

		if (navigator.sendBeacon) {
			var blob = new Blob([payload], { type: 'application/json' });
			navigator.sendBeacon(endpoint, blob);
		} else if (window.fetch) {
			fetch(endpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: payload,
				keepalive: true
			}).catch(function () {});
		}

		// Integração opcional e automática com GA4 (quando gtag estiver presente).
		if (typeof window.gtag === 'function' && (eventName === 'viewable' || eventName === 'click')) {
			window.gtag('event', eventName === 'click' ? 'pxv_click' : 'pxv_view', {
				pxv_item_id: parseInt(itemId, 10),
				pxv_slot: slot,
				pxv_device: device
			});
		}
	}

	var slots = document.querySelectorAll('.pxv-slot[data-pxv-item]');
	if (!slots.length) return;

	var viewableSent = new WeakSet();
	var timers = new WeakMap();

	slots.forEach(function (el) {
		var itemId = el.getAttribute('data-pxv-item');
		var slot = el.getAttribute('data-pxv-slot');
		if (!itemId || !slot) return;

		// Impressão ao carregar (respeita display:none de dispositivo).
		if (el.offsetParent !== null) {
			sendHit('impression', itemId, slot);
		}

		// Clique em qualquer link dentro do espaço.
		el.addEventListener('click', function (ev) {
			if (ev.target && ev.target.closest('a')) {
				sendHit('click', itemId, slot);
			}
		});
	});

	// Visualização real (MRC: >= 50% visível por >= 1 segundo).
	if ('IntersectionObserver' in window) {
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				var el = entry.target;
				if (viewableSent.has(el)) return;
				if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
					if (!timers.has(el)) {
						var tid = setTimeout(function () {
							if (!viewableSent.has(el)) {
								viewableSent.add(el);
								sendHit('viewable', el.getAttribute('data-pxv-item'), el.getAttribute('data-pxv-slot'));
								io.unobserve(el);
							}
						}, 1000);
						timers.set(el, tid);
					}
				} else if (timers.has(el)) {
					clearTimeout(timers.get(el));
					timers.delete(el);
				}
			});
		}, { threshold: [0.5] });

		slots.forEach(function (el) {
			io.observe(el);
		});
	}
})();
