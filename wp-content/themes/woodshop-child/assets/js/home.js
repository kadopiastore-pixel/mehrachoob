/* Front page (inc/round5.php): smooth jump to the categories, and the «فضاها»
 * section: photos change by themselves (paused while the pointer is on it);
 * on phones it works like Nkuku's «Shop by room» (tap or swipe). */
(function () {
	'use strict';

	var phone = window.matchMedia('(max-width: 849px)');
	var still = window.matchMedia('(prefers-reduced-motion: reduce)');

	/* ---- «مشاهده‌ی محصولات» scrolls to the categories ---- */
	document.addEventListener('click', function (e) {
		var a = e.target.closest('a[href="#mw-categories"]');
		var target = document.getElementById('mw-categories');
		if (!a || !target) { return; }
		e.preventDefault();
		target.scrollIntoView({ behavior: still.matches ? 'auto' : 'smooth', block: 'start' });
	});

	/* ---- Spaces on phones: photo on top, big names below; tap or swipe ---- */
	document.querySelectorAll('.mw-spaces').forEach(function (box) {
		var links = Array.prototype.slice.call(box.querySelectorAll('.mw-space'));
		var imgs = Array.prototype.slice.call(box.querySelectorAll('.mw-spaces__img'));
		var media = box.querySelector('.mw-spaces__media');
		if (!media || links.length < 2) { return; }

		var dots = document.createElement('div');
		dots.className = 'mw-spaces__dots';
		dots.setAttribute('aria-hidden', 'true');
		links.forEach(function () { dots.appendChild(document.createElement('span')); });
		media.insertAdjacentElement('afterend', dots);

		var current = 0;
		function show(i) {
			current = (i + links.length) % links.length;
			links.forEach(function (a, k) { a.classList.toggle('is-on', k === current); });
			imgs.forEach(function (im, k) { im.classList.toggle('is-on', k === current); });
			Array.prototype.forEach.call(dots.children, function (d, k) { d.classList.toggle('is-on', k === current); });
		}
		var pausedUntil = 0;
		function stop() { pausedUntil = Date.now() + 8000; } // A tap or swipe pauses the autoplay for a while.
		show(0);

		links.forEach(function (a, i) {
			a.addEventListener('click', function (e) {
				if (!phone.matches || i === current) { return; } // Second tap opens the category.
				e.preventDefault();
				stop();
				show(i);
			});
		});

		var x0 = null;
		media.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		media.addEventListener('touchend', function (e) {
			if (x0 === null) { return; }
			var dx = e.changedTouches[0].clientX - x0;
			x0 = null;
			if (Math.abs(dx) < 40) { return; }
			stop();
			show(current + (dx < 0 ? -1 : 1)); // RTL: swipe left goes back.
		});
		media.addEventListener('click', function () {
			if (phone.matches && links[current]) { window.location.href = links[current].href; }
		});

		// Only a real mouse pauses on hover: on phones a tap also fires mouseenter
		// with no mouseleave after it, which used to stop the loop for good.
		var mouse = window.matchMedia('(hover: hover) and (pointer: fine)');
		var hovering = false;
		box.addEventListener('mouseenter', function () { if (mouse.matches) { hovering = true; } });
		box.addEventListener('mouseleave', function () { hovering = false; });
		box.addEventListener('focusin', function (e) { if (e.target.matches(':focus-visible')) { hovering = true; } });
		box.addEventListener('focusout', function () { hovering = false; });
		// Hover on desktop moves the highlight too (mw_spaces_script); keep our index in step.
		links.forEach(function (a, i) {
			a.addEventListener('mouseenter', function () { if (mouse.matches) { current = i; show(i); } });
		});
		// Loop while the section is on screen (owner, round 13g).
		var inView = !('IntersectionObserver' in window);
		if (!inView) {
			new IntersectionObserver(function (entries) {
				entries.forEach(function (e) { inView = e.isIntersecting; });
			}, { threshold: 0.3 }).observe(box);
		}
		if (!still.matches) {
			setInterval(function () {
				if (inView && !document.hidden && !hovering && Date.now() > pausedUntil) { show(current + 1); }
			}, phone.matches ? 2500 : 4000); // Faster on phones, to catch the eye while scrolling (owner, 1405/09/08).
		}
	});

	/* ---- Product bands: arrows scroll one card; countdown to a real sale end ---- */
	document.querySelectorAll('[data-mw-pband]').forEach(function (band) {
		var rail = band.querySelector('.mw-pband__rail');
		var prev = band.querySelector('[data-dir="prev"]');
		var next = band.querySelector('[data-dir="next"]');
		if (!rail) { return; }
		var rtl = getComputedStyle(rail).direction === 'rtl';
		function step() {
			var card = rail.querySelector('.mw-pcard');
			return card ? card.getBoundingClientRect().width + 16 : 240;
		}
		function update() {
			var pos = Math.abs(rail.scrollLeft);
			var max = rail.scrollWidth - rail.clientWidth;
			if (prev) { prev.disabled = pos < 4; }
			if (next) { next.disabled = pos > max - 4; }
		}
		if (prev) { prev.addEventListener('click', function () { rail.scrollBy({ left: (rtl ? 1 : -1) * step() }); }); }
		if (next) { next.addEventListener('click', function () { rail.scrollBy({ left: (rtl ? -1 : 1) * step() }); }); }
		rail.addEventListener('scroll', update, { passive: true });
		window.addEventListener('resize', update);
		update();

		var timer = band.querySelector('.mw-pband__timer');
		if (!timer) { return; }
		var until = parseInt(timer.getAttribute('data-until'), 10) * 1000;
		var fa = '۰۱۲۳۴۵۶۷۸۹';
		function two(n) { return String(n).padStart(2, '0').replace(/\d/g, function (d) { return fa[d]; }); }
		function tick() {
			var left = Math.max(0, Math.floor((until - Date.now()) / 1000));
			var parts = { d: Math.floor(left / 86400), h: Math.floor(left / 3600) % 24, m: Math.floor(left / 60) % 60, s: left % 60 };
			Object.keys(parts).forEach(function (k) {
				var el = timer.querySelector('[data-u="' + k + '"]');
				if (el) { el.textContent = two(parts[k]); }
			});
			if (left === 0) { clearInterval(iv); }
		}
		var iv = setInterval(tick, 1000);
		tick();
	});
})();

/* Round 12: category pills of «تازه‌های مهرآچوب» and the looping videos. */
(function () {
	document.querySelectorAll('[data-mw-newin]').forEach(function (band) {
		var rail = band.querySelector('.mw-pband__rail');
		var tabs = band.querySelectorAll('.mw-newin__tab');
		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				var cat = tab.getAttribute('data-cat');
				tabs.forEach(function (t) {
					var on = t === tab;
					t.classList.toggle('is-on', on);
					t.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				band.querySelectorAll('.mw-pcard').forEach(function (card) {
					var cats = ' ' + (card.getAttribute('data-cats') || '') + ' ';
					card.hidden = !!cat && cats.indexOf(' ' + cat + ' ') < 0;
				});
				if (rail) {
					rail.scrollTo({ left: 0, behavior: 'auto' });
					rail.dispatchEvent(new Event('scroll'));
				}
			});
		});
	});

	var videos = document.querySelectorAll('.mw-reel__video');
	if (!videos.length) { return; }
	var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	if (still || !('IntersectionObserver' in window)) { return; }
	var io = new IntersectionObserver(function (entries) {
		entries.forEach(function (e) {
			var v = e.target;
			if (e.isIntersecting) {
				if (v.preload !== 'auto') { v.preload = 'auto'; }
				var p = v.play();
				if (p && p.catch) { p.catch(function () {}); }
			} else {
				v.pause();
			}
		});
	}, { threshold: 0.35 });
	videos.forEach(function (v) { io.observe(v); });
})();
