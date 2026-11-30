<?php
/**
 * Back-to-top button with a ring that fills as the page scrolls (reference:
 * tikamoon.co.uk; owner, 1405/09/07). Replaces Flatsome's #top-link. Sits at
 * the bottom end corner (left in RTL), shows after the first screen.
 *
 * @package woodshop-child
 */

defined( 'ABSPATH' ) || exit;

/** Print the button and its script. */
function mw_back_to_top(): void {
	?>
	<button type="button" class="mw-totop" aria-label="<?php echo esc_attr__( 'بازگشت به بالای صفحه', 'woodshop-child' ); ?>" tabindex="-1">
		<svg class="mw-totop__ring" viewBox="0 0 56 56" aria-hidden="true"><circle class="mw-totop__track" cx="28" cy="28" r="26"/><circle class="mw-totop__bar" cx="28" cy="28" r="26" pathLength="100"/></svg>
		<svg class="mw-totop__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
	</button>
	<script>
	(function () {
		var btn = document.querySelector('.mw-totop');
		if (!btn) { return; }
		var bar = btn.querySelector('.mw-totop__bar');
		var ticking = false;
		function update() {
			var max = document.documentElement.scrollHeight - window.innerHeight;
			var p = max > 0 ? Math.min(1, window.scrollY / max) : 0;
			bar.style.strokeDashoffset = String(100 - p * 100);
			var on = window.scrollY > window.innerHeight * 0.8;
			btn.classList.toggle('is-on', on);
			btn.tabIndex = on ? 0 : -1;
			ticking = false;
		}
		window.addEventListener('scroll', function () {
			if (!ticking) { ticking = true; window.requestAnimationFrame(update); }
		}, { passive: true });
		window.addEventListener('resize', update);
		btn.addEventListener('click', function () {
			var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
		});
		update();
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'mw_back_to_top', 40 );
