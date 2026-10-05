/**
 * TFP Insights: ad rotation, and counting of page views, ad views and link clicks.
 *
 * - Page view: once per page load.
 * - Ad view: once per ad per page load, when at least half the ad (or, for an
 *   ad taller than the screen, half the screen) has been showing for one second.
 * - Click: every click (left or middle button) on any link, with the page it
 *   was on, the address, and the ad it belongs to if any.
 */
(function () {
	'use strict';

	var cfg = window.tfpInsights || {};
	var queue = [];
	var timer = null;
	var seenAds = {};

	/* ---------------- sending ---------------- */

	function flush() {
		clearTimeout(timer);
		while (queue.length) {
			var body = JSON.stringify({ p: cfg.page || 0, e: queue.splice(0, 40) });
			var sent = false;
			try {
				sent = navigator.sendBeacon && navigator.sendBeacon(cfg.endpoint, new Blob([body], { type: 'application/json' }));
			} catch (err) {
				sent = false;
			}
			if (!sent && window.fetch) {
				fetch(cfg.endpoint, { method: 'POST', body: body, keepalive: true, headers: { 'Content-Type': 'application/json' } }).catch(function () {});
			}
		}
	}

	function track(event, now) {
		if (!cfg.track || !cfg.endpoint) {
			return;
		}
		queue.push(event);
		clearTimeout(timer);
		if (now) {
			flush();
		} else {
			timer = setTimeout(flush, 1500);
		}
	}

	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'hidden') {
			flush();
		}
	});
	window.addEventListener('pagehide', flush);

	/* ---------------- page view ---------------- */

	if (cfg.page) {
		track(['v']);
	}

	/* ---------------- link clicks ---------------- */

	function onClick(e) {
		if (e.type === 'auxclick' && e.button !== 1) {
			return;
		}
		if (e.type === 'click' && e.button !== 0) {
			return;
		}
		var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
		if (!link) {
			return;
		}
		var href = link.href;
		if (!/^(https?:|mailto:|tel:)/i.test(href)) {
			return;
		}
		// Jumps within the same page are not visits anywhere.
		if (link.hash && link.origin === location.origin && link.pathname === location.pathname && link.search === location.search) {
			return;
		}
		var ad = link.closest('[data-tfp-ad]');
		track(['c', ad ? parseInt(ad.getAttribute('data-tfp-ad'), 10) || 0 : 0, href.slice(0, 2000)], true);
	}
	document.addEventListener('click', onClick, true);
	document.addEventListener('auxclick', onClick, true);

	/* ---------------- ad views ---------------- */

	function adSeen(el) {
		var id = parseInt(el.getAttribute('data-tfp-ad'), 10);
		if (!id || seenAds[id]) {
			return;
		}
		seenAds[id] = true;
		track(['a', id]);
	}

	var observer = null;
	if ('IntersectionObserver' in window) {
		observer = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				var el = entry.target;
				clearTimeout(el._tfpTimer);
				// Half the ad on screen, or (for ads taller than the screen, e.g. full pages on a phone) half the screen filled by it.
				var screenHalf = entry.rootBounds ? entry.rootBounds.height / 2 : window.innerHeight / 2;
				if (entry.isIntersecting && (entry.intersectionRatio >= 0.5 || entry.intersectionRect.height >= screenHalf)) {
					el._tfpTimer = setTimeout(function () {
						adSeen(el);
					}, 1000);
				}
			});
		}, { threshold: [0, 0.1, 0.2, 0.3, 0.4, 0.5] });
	}

	function watchAds(root) {
		var ads = (root || document).querySelectorAll('[data-tfp-ad]');
		Array.prototype.forEach.call(ads, function (el) {
			if (el._tfpWatched) {
				return;
			}
			el._tfpWatched = true;
			if (observer) {
				observer.observe(el);
			} else {
				adSeen(el);
			}
		});
	}

	/* ---------------- rotation ---------------- */

	function startRotator(box) {
		if (box._tfpRotator) {
			return;
		}
		box._tfpRotator = true;
		var slides = box.querySelectorAll(':scope > .tfp-ad');
		if (slides.length < 2) {
			return;
		}
		var current = Math.floor(Math.random() * slides.length);
		function show(i) {
			Array.prototype.forEach.call(slides, function (s, n) {
				s.classList.toggle('is-active', n === i);
			});
		}
		show(current);
		var seconds = parseInt(box.getAttribute('data-interval'), 10) || 0;
		if (!seconds) {
			return;
		}
		var paused = false;
		box.addEventListener('mouseenter', function () { paused = true; });
		box.addEventListener('mouseleave', function () { paused = false; });
		setInterval(function () {
			if (paused || document.visibilityState === 'hidden') {
				return;
			}
			current = (current + 1) % slides.length;
			show(current);
		}, seconds * 1000);
	}

	function init(root) {
		Array.prototype.forEach.call((root || document).querySelectorAll('.tfp-ad-rotator'), startRotator);
		watchAds(root);
	}

	// Ads added later (listing grids loaded by AJAX, popups).
	if ('MutationObserver' in window) {
		new MutationObserver(function (records) {
			for (var i = 0; i < records.length; i++) {
				if (records[i].addedNodes.length) {
					init(document);
					return;
				}
			}
		}).observe(document.documentElement, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { init(document); });
	} else {
		init(document);
	}
})();
