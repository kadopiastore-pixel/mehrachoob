/**
 * Mega menu row (style.css "Mega menu"): turns each full-width category
 * dropdown into a horizontal track with prev/next arrows that appear only
 * when the row is wider than the panel. Visual only, no data.
 */
( function () {
	'use strict';

	var labels = window.mwMegaMenu || { next: 'Next', prev: 'Previous' };

	function setup( dropdown ) {
		if ( dropdown.dataset.mwMm ) {
			return;
		}
		dropdown.dataset.mwMm = '1';

		// Move the items into a scrollable track inside a positioned wrapper.
		var wrap = document.createElement( 'div' );
		var track = document.createElement( 'ul' );
		wrap.className = 'mw-mm-wrap';
		track.className = 'mw-mm-track';
		while ( dropdown.firstElementChild ) {
			track.appendChild( dropdown.firstElementChild );
		}
		var li = document.createElement( 'li' );
		li.className = 'mw-mm-holder';
		wrap.appendChild( track );
		li.appendChild( wrap );
		dropdown.appendChild( li );

		var prev = button( 'mw-mm-prev', labels.prev );
		var next = button( 'mw-mm-next', labels.next );
		wrap.appendChild( prev );
		wrap.appendChild( next );

		// RTL: scrollLeft is 0 at the start and negative towards the end.
		var rtl = getComputedStyle( track ).direction === 'rtl';
		var step = function () {
			return track.clientWidth * 0.8;
		};
		var update = function () {
			var max = track.scrollWidth - track.clientWidth;
			var pos = Math.abs( track.scrollLeft );
			prev.hidden = pos < 4;
			next.hidden = max - pos < 4;
		};
		next.addEventListener( 'click', function () {
			track.scrollBy( { left: rtl ? -step() : step() } );
		} );
		prev.addEventListener( 'click', function () {
			track.scrollBy( { left: rtl ? step() : -step() } );
		} );
		track.addEventListener( 'scroll', update, { passive: true } );
		window.addEventListener( 'resize', update );

		// The panel is hidden until hover, so measure when it opens.
		dropdown.parentElement.addEventListener( 'mouseenter', function () {
			window.requestAnimationFrame( update );
		} );
		update();
	}

	function button( cls, label ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'mw-mm-arrow ' + cls;
		b.setAttribute( 'aria-label', label );
		b.hidden = true;
		return b;
	}

	function init() {
		document
			.querySelectorAll( '.header-nav > li.menu-item-design-full-width > .nav-dropdown' )
			.forEach( setup );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

/* Round 13: on phones the footer link lists fold under their titles. */
(function () {
	var phone = window.matchMedia('(max-width: 849px)');
	document.querySelectorAll('.mw-footer h3').forEach(function (h, i) {
		var list = h.nextElementSibling;
		if (!list || !list.classList.contains('mw-links')) { return; }
		if (!list.id) { list.id = 'mw-fold-' + i; }
		h.classList.add('mw-fold');
		h.setAttribute('aria-controls', list.id);
		function sync() {
			if (phone.matches) {
				h.setAttribute('role', 'button');
				h.setAttribute('tabindex', '0');
				if (!h.hasAttribute('aria-expanded')) { h.setAttribute('aria-expanded', 'false'); }
			} else {
				h.removeAttribute('role');
				h.removeAttribute('tabindex');
				h.removeAttribute('aria-expanded');
			}
		}
		function toggle() {
			if (!phone.matches) { return; }
			h.setAttribute('aria-expanded', h.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
		}
		h.addEventListener('click', toggle);
		h.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); }
		});
		if (phone.addEventListener) { phone.addEventListener('change', sync); }
		sync();
	});
})();

/* Listing and space pages on phones: the sticky header slides away while
 * scrolling down and comes back on the first scroll up (owner 1405/09/09). */
(function () {
	if (!document.body.classList.contains('mw-plp') && !document.querySelector('.mw-room')) { return; }
	var phone = window.matchMedia('(max-width: 849px)');
	var wrap = document.querySelector('.header-wrapper');
	if (!wrap) { return; }
	var last = window.scrollY;
	var ticking = false;
	function check() {
		ticking = false;
		var y = window.scrollY;
		if (!phone.matches || y < 160) {
			wrap.classList.remove('mw-hdr-up');
		} else if (y > last + 6) {
			wrap.classList.add('mw-hdr-up');
		} else if (y < last - 6) {
			wrap.classList.remove('mw-hdr-up');
		}
		if (Math.abs(y - last) > 6) { last = y; }
	}
	window.addEventListener('scroll', function () {
		if (!ticking) { ticking = true; window.requestAnimationFrame(check); }
	}, { passive: true });
})();

/* Wishlist: hearts on product cards, a count on the header heart, and the
 * /wishlist/ page (owner 1405/09/09). Kept in this browser only. */
(function () {
	var KEY = 'mw_wish';
	function read() { try { return JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { return []; } }
	function write(ids) { try { localStorage.setItem(KEY, JSON.stringify(ids)); } catch (e) {} }
	function fa(n) { return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); }

	function sync() {
		var ids = read();
		document.querySelectorAll('.mw-wish').forEach(function (b) {
			var on = ids.indexOf(parseInt(b.dataset.id, 10)) > -1;
			b.classList.toggle('is-on', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		document.querySelectorAll('a.mw-hic[aria-label="علاقه‌مندی‌ها"]').forEach(function (a) {
			var badge = a.querySelector('.mw-wish-count');
			if (!badge) { badge = document.createElement('span'); badge.className = 'mw-wish-count'; a.appendChild(badge); }
			var text = ids.length ? fa(ids.length) : '';
			if (badge.textContent !== text) { badge.textContent = text; }
			if (badge.hidden !== !ids.length) { badge.hidden = !ids.length; }
		});
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest('.mw-wish');
		if (!b) { return; }
		e.preventDefault();
		e.stopPropagation();
		var id = parseInt(b.dataset.id, 10);
		var ids = read();
		var i = ids.indexOf(id);
		if (i > -1) { ids.splice(i, 1); } else { ids.unshift(id); }
		write(ids);
		sync();
	}, true);

	// New cards (show more, the icon filter): give their hearts the saved state.
	new MutationObserver(function (list) {
		for (var k = 0; k < list.length; k++) {
			var nodes = list[k].addedNodes;
			for (var j = 0; j < nodes.length; j++) {
				var el = nodes[j];
				if (el.nodeType === 1 && (el.classList.contains('mw-wish') || el.querySelector('.mw-wish'))) { sync(); return; }
			}
		}
	}).observe(document.body, { childList: true, subtree: true });
	sync();

	/* The /wishlist/ page. */
	var box = document.getElementById('mw-wishlist');
	if (!box) { return; }
	function render() {
		var ids = read();
		if (!ids.length) {
			box.innerHTML = '<p class="mw-wishlist__note"></p><a class="mw-wishlist__shop"></a>';
			box.querySelector('p').textContent = box.dataset.empty;
			var a = box.querySelector('a'); a.href = box.dataset.shop; a.textContent = box.dataset.shopText;
			return;
		}
		fetch('/wp-json/wc/store/v1/products?per_page=100&include=' + ids.join(','), { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (items) {
				items.sort(function (x, y) { return ids.indexOf(x.id) - ids.indexOf(y.id); });
				var ul = document.createElement('ul');
				ul.className = 'mw-wishlist__grid';
				items.forEach(function (p) {
					var li = document.createElement('li');
					li.className = 'mw-wishlist__item';
					var img = p.images && p.images[0] ? p.images[0] : null;
					var price = p.prices ? Number(p.prices.price) / Math.pow(10, p.prices.currency_minor_unit || 0) : 0;
					li.innerHTML = '<a class="mw-wishlist__media"><img alt="" loading="lazy"></a><div class="mw-wishlist__body"><a class="mw-wishlist__name"></a><p class="mw-wishlist__price"></p><button type="button" class="mw-wishlist__remove"></button></div>';
					var links = li.querySelectorAll('a');
					links[0].href = links[1].href = p.permalink;
					if (img) { li.querySelector('img').src = img.thumbnail || img.src; } else { li.querySelector('img').remove(); }
					links[1].textContent = p.name.replace(/&#8204;/g, '‌');
					li.querySelector('.mw-wishlist__price').textContent = price ? fa(price.toLocaleString('en-US')).replace(/,/g, '٬') + ' تومان' : '';
					var rm = li.querySelector('button');
					rm.textContent = box.dataset.remove;
					rm.addEventListener('click', function () { write(read().filter(function (x) { return x !== p.id; })); sync(); render(); });
					ul.appendChild(li);
				});
				box.innerHTML = '';
				box.appendChild(ul);
			})
			.catch(function () { box.querySelector('.mw-wishlist__note').textContent = box.dataset.empty; });
	}
	render();
})();
