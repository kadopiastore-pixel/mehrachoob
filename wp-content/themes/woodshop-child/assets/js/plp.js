/* Product listing pages (inc/plp.php): filter panels, range forms, «مشاهده‌ی بیشتر». */
(function () {
	'use strict';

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

	document.addEventListener('click', function (e) {
		if (!e.target.closest('[data-mw-plp-bar]')) { return; }
		var btn = e.target.closest('.mw-plp-f__btn');
		if (btn) {
			if (btn.getAttribute('aria-expanded') === 'true') { close(); } else { open(btn, e.detail === 0); }
			return;
		}
		if (e.target.closest('.mw-plp-f__close')) { close(); }
	});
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
	document.addEventListener('submit', function (e) {
		var form = e.target.closest('.mw-plp-range');
		if (!form) { return; }
		form.querySelectorAll('input[type="text"]').forEach(function (input) {
			input.value = latin(input.value);
			if (input.value === '') { input.disabled = true; }
		});
	});

	/* ---- Range sliders: two handles that never cross, values in Persian digits ---- */
	function faGroup(n) {
		return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬').replace(/\d/g, function (d) { return fa[d]; });
	}
	function paint(form) {
		var box = form.querySelector('.mw-plp-slider');
		var r = box.querySelectorAll('input[type="range"]');
		var min = Number(r[0].min), span = Math.max(1, Number(r[0].max) - min);
		box.style.setProperty('--a', ((r[0].value - min) * 100 / span) + '%');
		box.style.setProperty('--b', ((r[1].value - min) * 100 / span) + '%');
	}
	document.addEventListener('input', function (e) {
		var input = e.target;
		var form = input.closest && input.closest('.mw-plp-range--slider');
		if (!form) { return; }
		var r = form.querySelectorAll('input[type="range"]'), lo = r[0], hi = r[1];
		var bMin = form.querySelector('[data-box="min"]'), bMax = form.querySelector('[data-box="max"]');
		if (input.type === 'range') {
			var step = Number(lo.step) || 1;
			if (Number(lo.value) > Number(hi.value) - step) {
				if (input === lo) { lo.value = Number(hi.value) - step; } else { hi.value = Number(lo.value) + step; }
			}
			bMin.value = faGroup(lo.value);
			bMax.value = faGroup(hi.value);
		} else {
			// Typing in a box: keep Persian grouping, move the handle.
			var v = latin(input.value);
			input.value = v === '' ? '' : faGroup(v);
			if (v !== '') { (input === bMin ? lo : hi).value = v; }
		}
		paint(form);
	});
	document.addEventListener('change', function (e) {
		var input = e.target;
		var form = input.closest && input.closest('.mw-plp-range--slider');
		if (!form || input.type === 'range') { return; }
		var lo = Number(form.dataset.lo), hi = Number(form.dataset.hi);
		var bMin = form.querySelector('[data-box="min"]'), bMax = form.querySelector('[data-box="max"]');
		var a = Number(latin(bMin.value) || lo), b = Number(latin(bMax.value) || hi);
		a = Math.min(Math.max(a, lo), hi); b = Math.min(Math.max(b, a), hi);
		bMin.value = faGroup(a); bMax.value = faGroup(b);
		var r = form.querySelectorAll('input[type="range"]');
		r[0].value = a; r[1].value = b;
		paint(form);
	});
	document.addEventListener('submit', function (e) {
		var form = e.target.closest('.mw-plp-range--slider');
		if (!form) { return; }
		var bMin = form.querySelector('[data-box="min"]'), bMax = form.querySelector('[data-box="max"]');
		bMin.value = latin(bMin.value); bMax.value = latin(bMax.value);
		if (bMin.value === '' || Number(bMin.value) <= Number(form.dataset.lo)) { bMin.disabled = true; }
		if (bMax.value === '' || Number(bMax.value) >= Number(form.dataset.hi)) { bMax.disabled = true; }
	}, true);

	/* ---- Show more ---- */
	var L = window.mwPlp || {};
	function faNum(n) { return String(n).replace(/\d/g, function (d) { return fa[d]; }); }

	function update(more, shown, total) {
		var count = more.querySelector('.mw-plp-more__count');
		var fill = more.querySelector('.mw-plp-more__bar span');
		if (count && L.shown) { count.textContent = L.shown.replace('%1$s', faNum(shown)).replace('%2$s', faNum(total)); }
		if (fill) { fill.style.width = Math.round(100 * shown / total) + '%'; }
	}

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('.mw-plp-more [data-next]');
		var more = btn && btn.closest('.mw-plp-more');
		var grid = document.querySelector('.mw-plp .products');
		if (!btn || !grid) { return; }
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
				update(more, grid.querySelectorAll('.product').length, total);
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

	/* ---- Sub-category icons: a filter on this page, no page change (owner 1405/09/09) ---- */
	document.addEventListener('click', function (e) {
		var a = e.target.closest('.mw-plp-sub');
		var box = document.querySelector('.shop-container');
		if (!a || !box || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
		e.preventDefault();
		var url = a.href;
		var nav = a.closest('.mw-plp-subs');
		var scrollX = nav ? nav.querySelector('ul').scrollLeft : 0;
		box.classList.add('is-loading');
		fetch(url, { credentials: 'same-origin' })
			.then(function (r) { return r.text(); })
			.then(function (html) {
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var fresh = doc.querySelector('.shop-container');
				if (!fresh) { throw new Error('no listing'); }
				close();
				box.innerHTML = fresh.innerHTML;
				box.classList.remove('is-loading');
				history.replaceState(null, '', url);
				var list = box.querySelector('.mw-plp-subs ul');
				if (list) { list.scrollLeft = scrollX; }
				var intro = box.querySelector('#mw-plp-intro');
				if (intro && window.mwPlpIntro) { window.mwPlpIntro(); }
				if (window.Flatsome && typeof window.Flatsome.attach === 'function') { window.Flatsome.attach(box); }
				var on = box.querySelector('.mw-plp-sub.is-on') || box.querySelector('.mw-plp-sub');
				if (on && e.detail === 0) { on.focus({ preventScroll: true }); }
			})
			.catch(function () { window.location.href = url; });
	});
})();

/* Category intro: two lines, the rest behind «بیشتر» (shown only when the text is longer). */
window.mwPlpIntro = function () {
	var box = document.getElementById('mw-plp-intro');
	var btn = document.querySelector('.mw-plp-intro-more');
	if (!box || !btn) { return; }
	box.classList.add('is-clamped');
	if (box.scrollHeight <= box.clientHeight + 2) { box.classList.remove('is-clamped'); return; }
	btn.hidden = false;
	var more = btn.textContent;
	btn.addEventListener('click', function () {
		var open = box.classList.toggle('is-clamped') === false;
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		btn.textContent = open ? btn.dataset.less : more;
	});
};
window.mwPlpIntro();
