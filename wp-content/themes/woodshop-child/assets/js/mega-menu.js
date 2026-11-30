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
