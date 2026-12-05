(function () {
	'use strict';

	/* ---------- Barre de menu (toutes les pages) ---------- */
	var bar = document.getElementById('cifeb-bar');
	if (bar) {
		var toggle = bar.querySelector('.cifeb-bar-toggle');
		var sBtn = bar.querySelector('.cifeb-bar-search-btn');
		var sForm = bar.querySelector('.cifeb-bar-search');
		toggle.addEventListener('click', function () {
			var open = bar.classList.toggle('is-open');
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
		sBtn.addEventListener('click', function () {
			var show = sForm.hidden;
			sForm.hidden = !show;
			sBtn.setAttribute('aria-expanded', show ? 'true' : 'false');
			if (show) { sForm.querySelector('input').focus(); }
		});
		// Colle la barre sous la barre d'admin uniquement tant qu'elle est visible (sinon, plus d'espace vide).
		var adminBar = document.getElementById('wpadminbar');
		var ticking = false;
		function placeBar() {
			ticking = false;
			var top = 0;
			if (adminBar) {
				var r = adminBar.getBoundingClientRect();
				top = Math.max(0, Math.round(r.bottom));
			}
			bar.style.top = top + 'px';
		}
		function onScroll() {
			if (!ticking) { ticking = true; window.requestAnimationFrame(placeBar); }
		}
		if (adminBar) {
			window.addEventListener('scroll', onScroll, { passive: true });
			window.addEventListener('resize', onScroll);
			placeBar();
		}
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				bar.classList.remove('is-open'); toggle.setAttribute('aria-expanded', 'false');
				sForm.hidden = true; sBtn.setAttribute('aria-expanded', 'false');
			}
		});
	}

	/* ---------- Animations (page d'accueil) ---------- */
	if (!document.body.classList.contains('cifeb-home')) { return; }
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	document.documentElement.classList.add('cifeb-js');
	var targets = [];
	function add(sel, cls, stagger) {
		document.querySelectorAll(sel).forEach(function (el, i) {
			el.classList.add('cifeb-reveal');
			if (cls) { el.classList.add(cls); }
			if (stagger) { el.style.setProperty('--cifeb-delay', (i % 4) * 0.12 + 's'); }
			targets.push(el);
		});
	}
	// Les 3 blocs AVANTAGES : entrée gauche / bas / droite avec décalage.
	document.querySelectorAll('.cifeb-adv-card').forEach(function (el, i) {
		el.classList.add('cifeb-reveal', ['cifeb-from-left', 'cifeb-from-up', 'cifeb-reveal-right'][i % 3]);
		el.style.setProperty('--cifeb-delay', (i * 0.18) + 's');
		targets.push(el);
	});
	add('.elementor-widget-icon-box:not(.cifeb-adv-card)', null, true);
	add('.elementor-widget-counter', null, true);
	add('.elementor-widget-heading, .elementor-widget-vc_custom_heading, .elementor-widget-text-editor', null, false);
	add('.elementor-widget-button', null, false);
	add('.elementor-widget-icon', 'cifeb-reveal-right', false);
	add('.cifeb-posts-head', null, false);
	add('.cifeb-post-card', null, true);

	if (reduce || !('IntersectionObserver' in window)) {
		targets.forEach(function (el) { el.classList.add('cifeb-in'); });
		return;
	}
	var io = new IntersectionObserver(function (entries) {
		entries.forEach(function (e) {
			if (e.isIntersecting) { e.target.classList.add('cifeb-in'); io.unobserve(e.target); }
		});
	}, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
	targets.forEach(function (el) { io.observe(el); });
})();
