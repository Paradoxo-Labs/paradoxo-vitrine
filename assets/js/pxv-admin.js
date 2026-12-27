/* Paradoxo Vitrine — Interações do WP Admin (sem scripts inline) */
(function () {
	'use strict';

	var cfg = window.pxvAdmin || {};
	var i18n = cfg.i18n || {};
	var recMap = cfg.recMap || {};

	// Botões de cópia com feedback temporário.
	document.addEventListener('click', function (ev) {
		var copyBtn = ev.target && ev.target.closest('[data-pxv-copy],[data-pxv-copy-target]');
		if (copyBtn) {
			var text = copyBtn.getAttribute('data-pxv-copy');
			if (!text) {
				var targetId = copyBtn.getAttribute('data-pxv-copy-target');
				var targetEl = targetId ? document.getElementById(targetId) : null;
				text = targetEl ? (targetEl.value || targetEl.textContent || '') : '';
			}
			if (text && navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).catch(function () {});
			}
			var label = copyBtn.getAttribute('data-pxv-label') || copyBtn.textContent;
			var copied = copyBtn.getAttribute('data-pxv-copied') || i18n.copied || 'Copiado!';
			if (!copyBtn.getAttribute('data-pxv-label')) {
				copyBtn.setAttribute('data-pxv-label', label);
			}
			copyBtn.textContent = copied;
			setTimeout(function () {
				copyBtn.textContent = copyBtn.getAttribute('data-pxv-label') || label;
			}, 1800);
			return;
		}

		var confirmEl = ev.target && ev.target.closest('[data-pxv-confirm]');
		if (confirmEl) {
			var msg = confirmEl.getAttribute('data-pxv-confirm');
			if (msg && !window.confirm(msg)) {
				ev.preventDefault();
			}
			return;
		}

		var selInput = ev.target && ev.target.closest('[data-pxv-select]');
		if (selInput && typeof selInput.select === 'function') {
			selInput.select();
		}
	});

	// Submissão automática dos filtros em Relatórios.
	document.querySelectorAll('[data-pxv-autosubmit]').forEach(function (el) {
		el.addEventListener('change', function () {
			if (el.form) {
				el.form.submit();
			}
		});
	});

	// Metabox de campanha (CPT).
	var slotSel = document.getElementById('pxv_slot');
	var scVal = document.getElementById('pxv_shortcode_val');
	var prevBox = document.getElementById('pxv_preview_desktop');
	var prevMeta = document.getElementById('pxv_preview_meta');

	function updatePreviewMeta() {
		if (!prevMeta) {
			return;
		}
		var img = document.getElementById('pxv_preview_img');
		var rec = (slotSel && recMap[slotSel.value]) ? recMap[slotSel.value] : '';
		var parts = [];
		if (img && img.naturalWidth && img.naturalHeight) {
			parts.push(img.naturalWidth + ' × ' + img.naturalHeight + ' px');
		}
		if (rec) {
			parts.push((i18n.recommended || 'Recomendado:') + ' ' + rec);
		}
		prevMeta.textContent = parts.join(' • ');
	}

	var initImg = document.getElementById('pxv_preview_img');
	if (initImg) {
		if (initImg.complete) {
			updatePreviewMeta();
		} else {
			initImg.addEventListener('load', updatePreviewMeta);
		}
	}

	if (slotSel) {
		slotSel.addEventListener('change', function () {
			if (scVal) {
				scVal.textContent = '[paradoxo_vitrine slot="' + slotSel.value + '"]';
			}
			updatePreviewMeta();
		});
	}

	var kindRadios = document.querySelectorAll('input[name="pxv_kind"]');
	function syncKind() {
		var checked = document.querySelector('input[name="pxv_kind"]:checked');
		var isCode = checked && checked.value === 'code';
		document.querySelectorAll('.pxv-only-image').forEach(function (el) {
			el.classList.toggle('pxv-is-hidden', isCode);
		});
		document.querySelectorAll('.pxv-only-code').forEach(function (el) {
			el.classList.toggle('pxv-is-hidden', !isCode);
		});
	}
	kindRadios.forEach(function (r) {
		r.addEventListener('change', syncKind);
	});

	document.querySelectorAll('.pxv-pick-media').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!window.wp || !window.wp.media) {
				return;
			}
			var target = document.getElementById(btn.getAttribute('data-target'));
			var frame = window.wp.media({
				title: i18n.selectImage || 'Selecionar imagem',
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				if (!target) {
					return;
				}
				target.value = att.url;
				if (target.id === 'pxv_img_desktop' && prevBox) {
					prevBox.classList.remove('pxv-is-hidden');
					var oldImg = document.getElementById('pxv_preview_img');
					if (!oldImg) {
						oldImg = document.createElement('img');
						oldImg.id = 'pxv_preview_img';
						oldImg.alt = i18n.previewAlt || 'Pré-visualização do criativo';
						prevBox.insertBefore(oldImg, prevMeta);
					}
					oldImg.onload = updatePreviewMeta;
					oldImg.src = att.url;
				}
			});
			frame.open();
		});
	});
})();
