/* Product listing pages (inc/plp.php): filter panels, range forms, «مشاهده‌ی بیشتر». */
(function () {
	'use strict';

	var bar = document.querySelector('[data-mw-plp-bar]');
	var backdrop = document.querySelector('.mw-plp-backdrop');
	var mobile = window.matchMedia('(max-width: 849px)');
	document.body.classList.add('mw-plp-js');

	/* ---- Panels ---- */
	function close(except) {
		document.querySelectorAll('.mw-plp-f__btn[aria-expanded="true"]').forEach(function (btn) {
			if (btn === except) { return; }
			btn.setAttribute('aria-expanded', 'false');
			var panel = document.getElementById(btn.getAttribute('aria-controls'));
			if (panel) { panel.hidden = true; }
		});
		if (!except && backdrop) { backdrop.hidden = true; document.body.style.overflow = ''; }
	}

	function open(btn, byKey) {
		var panel = document.getElementById(btn.getAttribute('aria-controls'));
		if (!panel) { return; }
		close(btn);
		btn.setAttribute('aria-expanded', 'true');
		panel.hidden = false;
		panel.classList.remove('is-flip');
		if (mobile.matches) {
			if (backdrop) { backdrop.hidden = false; }
			document.body.style.overflow = 'hidden';
		} else {
			var r = panel.getBoundingClientRect();
			if (r.left < 8 || r.right > window.innerWidth - 8) { panel.classList.add('is-flip'); }
		}
		var first = panel.querySelector('a, input, button:not(.mw-plp-f__close)');
		if (first && byKey) { first.focus({ preventScroll: true }); }
	}

	if (bar) {
		bar.addEventListener('click', function (e) {
			var btn = e.target.closest('.mw-plp-f__btn');
			if (btn) {
				if (btn.getAttribute('aria-expanded') === 'true') { close(); } else { open(btn, e.detail === 0); }
				return;
			}
			if (e.target.closest('.mw-plp-f__close')) { close(); }
		});
	}
	document.addEventListener('click', function (e) {
		if (!e.target.closest('.mw-plp-f')) { close(); }
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			var openBtn = document.querySelector('.mw-plp-f__btn[aria-expanded="true"]');
			close();
			if (openBtn) { openBtn.focus(); }
		}
	});

	/* ---- Range forms: Latin digits, no separators, no empty keys in the URL ---- */
	var fa = '۰۱۲۳۴۵۶۷۸۹', ar = '٠١٢٣٤٥٦٧٨٩';
	function latin(s) {
		return String(s).replace(/[۰-۹٠-٩]/g, function (d) {
			var i = fa.indexOf(d);
			return String(i > -1 ? i : ar.indexOf(d));
		}).replace(/[^\d]/g, '');
	}
	document.querySelectorAll('.mw-plp-range').forEach(function (form) {
		form.addEventListener('submit', function () {
			form.querySelectorAll('input[type="text"]').forEach(function (input) {
				input.value = latin(input.value);
				if (input.value === '') { input.disabled = true; }
			});
		});
	});

	/* ---- Show more ---- */
	var more = document.querySelector('.mw-plp-more');
	var grid = document.querySelector('.mw-plp .products');
	var L = window.mwPlp || {};
	function faNum(n) { return String(n).replace(/\d/g, function (d) { return fa[d]; }); }

	function update(shown, total) {
		var count = more.querySelector('.mw-plp-more__count');
		var fill = more.querySelector('.mw-plp-more__bar span');
		if (count && L.shown) { count.textContent = L.shown.replace('%1$s', faNum(shown)).replace('%2$s', faNum(total)); }
		if (fill) { fill.style.width = Math.round(100 * shown / total) + '%'; }
	}

	if (more && grid) {
		more.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-next]');
			if (!btn) { return; }
			e.preventDefault();
			btn.classList.add('is-loading');
			btn.textContent = L.loading || '…';
			fetch(btn.href, { credentials: 'same-origin' })
				.then(function (r) { return r.text(); })
				.then(function (html) {
					var doc = new DOMParser().parseFromString(html, 'text/html');
					var items = doc.querySelectorAll('.products > .product, .products > .col');
					items.forEach(function (item) { grid.appendChild(document.importNode(item, true)); });
					if (window.Flatsome && typeof window.Flatsome.attach === 'function') { window.Flatsome.attach(grid); }
					var next = doc.querySelector('.mw-plp-more [data-next]');
					var total = parseInt(more.getAttribute('data-total'), 10) || 0;
					update(grid.querySelectorAll('.product').length, total);
					if (next) {
						btn.href = next.href;
						btn.classList.remove('is-loading');
						btn.textContent = L.more || btn.textContent;
					} else {
						btn.remove();
					}
				})
				.catch(function () { window.location.href = btn.href; });
		});
	}
})();
