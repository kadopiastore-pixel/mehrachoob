/**
 * Collections section ([mw_collections]).
 * - Hover / focus a name  -> the strip scrolls to its image.
 * - Swipe / scroll strip  -> the name of the image at the start edge lights up.
 * Works in RTL and LTR (all positions are measured from the start edge).
 */
(function () {
	'use strict';

	var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

	function init(root) {
		var track = root.querySelector('.mw-coll__track');
		var list = root.querySelector('.mw-coll__list');
		var slides = Array.prototype.slice.call(root.querySelectorAll('.mw-coll__slide'));
		var links = Array.prototype.slice.call(root.querySelectorAll('.mw-coll__link'));
		if (!track || !slides.length || slides.length !== links.length) {
			return;
		}

		var rtl = getComputedStyle(track).direction === 'rtl';
		var current = 0;
		var lockUntil = 0; // Ignore scroll events while we scroll on purpose.
		var ticking = false;

		// Distance from the strip's start edge to the slide's start edge.
		function offsetOf(el, box) {
			var r = el.getBoundingClientRect();
			var b = box.getBoundingClientRect();
			return rtl ? r.right - b.right : r.left - b.left;
		}

		// Where a snapped slide sits: the start edge plus scroll-padding.
		function snapOffset(slide) {
			var pad = parseFloat(getComputedStyle(track).scrollPaddingInlineStart) || 0;
			return offsetOf(slide, track) + (rtl ? pad : -pad);
		}

		function atEnd() {
			return Math.abs(track.scrollLeft) + track.clientWidth >= track.scrollWidth - 2;
		}

		function setCurrent(index, fromStrip) {
			if (index === current) {
				return;
			}
			current = index;
			links.forEach(function (link, i) {
				link.setAttribute('aria-current', i === index ? 'true' : 'false');
			});

			// Phone layout: keep the active name visible in its row.
			if (fromStrip && list && list.scrollWidth > list.clientWidth) {
				var link = links[index];
				var delta = offsetOf(link, list) - (list.clientWidth - link.offsetWidth) / 2 * (rtl ? -1 : 1);
				list.scrollBy({ left: delta, behavior: reduceMotion.matches ? 'auto' : 'smooth' });
			}
		}

		function showSlide(index) {
			setCurrent(index, false);
			var delta = snapOffset(slides[index]);
			if (Math.abs(delta) < 1) {
				return;
			}
			lockUntil = Date.now() + 700;
			track.scrollBy({ left: delta, behavior: reduceMotion.matches ? 'auto' : 'smooth' });
		}

		function onTrackScroll() {
			if (ticking) {
				return;
			}
			ticking = true;
			requestAnimationFrame(function () {
				ticking = false;
				if (Date.now() < lockUntil) {
					return;
				}
				// The last slides cannot reach the start edge: at the end, pick the last.
				if (atEnd()) {
					setCurrent(slides.length - 1, true);
					return;
				}
				var best = 0;
				var bestDist = Infinity;
				slides.forEach(function (slide, i) {
					var d = Math.abs(snapOffset(slide));
					if (d < bestDist) {
						bestDist = d;
						best = i;
					}
				});
				setCurrent(best, true);
			});
		}

		links.forEach(function (link, i) {
			link.addEventListener('mouseenter', function () {
				showSlide(i);
			});
			link.addEventListener('focus', function () {
				showSlide(i);
			});
			link.addEventListener('keydown', function (e) {
				var step = 0;
				if (e.key === 'ArrowDown' || e.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) {
					step = 1;
				} else if (e.key === 'ArrowUp' || e.key === (rtl ? 'ArrowRight' : 'ArrowLeft')) {
					step = -1;
				}
				if (step) {
					e.preventDefault();
					links[(i + step + links.length) % links.length].focus();
				}
			});
		});

		track.addEventListener('scroll', onTrackScroll, { passive: true });
		track.addEventListener('scrollend', function () {
			// A scroll we started ends on the chosen slide: keep that choice.
			if (Date.now() < lockUntil) {
				lockUntil = 0;
				return;
			}
			onTrackScroll();
		});
	}

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('.mw-coll'), init);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
