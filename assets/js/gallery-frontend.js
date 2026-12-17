/**
 * Catazilo: product gallery, full-screen viewer and product detail tabs.
 *
 * The viewer is a native <dialog> opened with showModal(), which places it in
 * the browser "top layer": theme z-index values, transforms, overflow and
 * stacking contexts cannot cover or clip it. Layout is handled by CSS only.
 */
(function () {
	'use strict';

	var lockCount = 0;

	function lockScroll() {
		lockCount++;
		if (lockCount > 1) {
			return;
		}
		var root = document.documentElement;
		// Keep the page from jumping when the scrollbar disappears.
		var gap = window.innerWidth - root.clientWidth;
		root.style.setProperty('--catazilo-scrollbar-gap', gap > 0 ? gap + 'px' : '0px');
		root.classList.add('catazilo-scroll-locked');
	}

	function unlockScroll() {
		lockCount = Math.max(0, lockCount - 1);
		if (lockCount > 0) {
			return;
		}
		var root = document.documentElement;
		root.classList.remove('catazilo-scroll-locked');
		root.style.removeProperty('--catazilo-scrollbar-gap');
	}

	window.cataziloScrollLock = { lock: lockScroll, unlock: unlockScroll };

	function initGallery(gallery) {
		if (gallery.dataset.cataziloReady) {
			return;
		}
		gallery.dataset.cataziloReady = '1';

		var main = gallery.querySelector('.catazilo-gallery-main');
		if (!main) {
			return;
		}
		var slides = Array.prototype.slice.call(
			gallery.querySelectorAll('.catazilo-gallery-thumb, .catazilo-gallery-slide-data')
		);
		var buttons = slides.filter(function (el) { return el.tagName === 'BUTTON'; });
		var opener = gallery.querySelector('.catazilo-gallery-open');
		var status = gallery.querySelector('[data-catazilo-status]');
		var lightbox = gallery.querySelector('.catazilo-lightbox');
		var thumbList = gallery.querySelector('.catazilo-gallery-thumbs');
		var railPrev = gallery.querySelector('.catazilo-rail-prev');
		var railNext = gallery.querySelector('.catazilo-rail-next');
		var current = gallery.querySelector('[data-catazilo-current]');
		var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var index = 0;
		var swapToken = 0;
		var lastFocus = null;

		function railIsVertical() {
			return !!thumbList && window.getComputedStyle(thumbList).flexDirection === 'column';
		}

		// Scrolls only the rail, never the page (scrollIntoView would move the window).
		function revealThumb(button) {
			if (!thumbList || !button) {
				return;
			}
			var vertical = railIsVertical();
			var listRect = thumbList.getBoundingClientRect();
			var rect = button.getBoundingClientRect();
			var offset = vertical ? rect.top - listRect.top + thumbList.scrollTop : rect.left - listRect.left + thumbList.scrollLeft;
			var size = vertical ? rect.height : rect.width;
			var view = vertical ? thumbList.clientHeight : thumbList.clientWidth;
			var target = Math.max(0, offset - (view - size) / 2);
			var options = { behavior: reducedMotion ? 'auto' : 'smooth' };
			options[vertical ? 'top' : 'left'] = target;
			if (typeof thumbList.scrollTo === 'function') {
				thumbList.scrollTo(options);
			} else if (vertical) {
				thumbList.scrollTop = target;
			} else {
				thumbList.scrollLeft = target;
			}
		}

		function updateRail() {
			if (!thumbList) {
				return;
			}
			var vertical = railIsVertical();
			var pos = vertical ? thumbList.scrollTop : thumbList.scrollLeft;
			var max = vertical ? thumbList.scrollHeight - thumbList.clientHeight : thumbList.scrollWidth - thumbList.clientWidth;
			gallery.classList.toggle('is-rail-overflowing', max > 2);
			if (railPrev) {
				railPrev.disabled = pos <= 1;
			}
			if (railNext) {
				railNext.disabled = pos >= max - 1;
			}
		}

		function scrollRail(direction) {
			if (!thumbList) {
				return;
			}
			var vertical = railIsVertical();
			var amount = (vertical ? thumbList.clientHeight : thumbList.clientWidth) * 0.8 * direction;
			var options = { behavior: reducedMotion ? 'auto' : 'smooth' };
			options[vertical ? 'top' : 'left'] = amount;
			if (typeof thumbList.scrollBy === 'function') {
				thumbList.scrollBy(options);
			} else if (vertical) {
				thumbList.scrollTop += amount;
			} else {
				thumbList.scrollLeft += amount;
			}
		}

		if (thumbList) {
			thumbList.addEventListener('scroll', updateRail, { passive: true });
			if (railPrev) {
				railPrev.addEventListener('click', function () { scrollRail(-1); });
			}
			if (railNext) {
				railNext.addEventListener('click', function () { scrollRail(1); });
			}
			// A vertical mouse wheel scrolls a horizontal rail sideways, but only
			// while the rail can still move; at either end the page scrolls.
			thumbList.addEventListener('wheel', function (event) {
				if (railIsVertical() || Math.abs(event.deltaX) > Math.abs(event.deltaY)) {
					return;
				}
				var max = thumbList.scrollWidth - thumbList.clientWidth;
				if (max <= 2) {
					return;
				}
				var atStart = thumbList.scrollLeft <= 0 && event.deltaY < 0;
				var atEnd = thumbList.scrollLeft >= max - 1 && event.deltaY > 0;
				if (atStart || atEnd) {
					return;
				}
				event.preventDefault();
				thumbList.scrollLeft += event.deltaY;
			}, { passive: false });
			if (typeof window.ResizeObserver === 'function') {
				new window.ResizeObserver(updateRail).observe(thumbList);
			} else {
				window.addEventListener('resize', updateRail);
			}
			updateRail();
		}

		// Image error fallback: never leave an empty stage.
		main.addEventListener('error', function () {
			if (main.dataset.cataziloFallbackTried) {
				return;
			}
			main.dataset.cataziloFallbackTried = '1';
			var fallback = gallery.getAttribute('data-catazilo-fallback');
			if (fallback && main.src !== fallback) {
				main.removeAttribute('srcset');
				main.src = fallback;
			}
		});

		function slideData(i) {
			var el = slides[i];
			if (!el) {
				return null;
			}
			return {
				src: el.getAttribute('data-src') || '',
				srcset: el.getAttribute('data-srcset') || '',
				full: el.getAttribute('data-full') || el.getAttribute('data-src') || '',
				alt: el.getAttribute('data-alt') || '',
				caption: el.getAttribute('data-caption') || '',
				width: el.getAttribute('data-width'),
				height: el.getAttribute('data-height')
			};
		}

		function applyMain(data) {
			delete main.dataset.cataziloFallbackTried;
			if (data.srcset) {
				main.setAttribute('srcset', data.srcset);
			} else {
				main.removeAttribute('srcset');
			}
			main.src = data.src;
			main.alt = data.alt;
			if (data.width && data.height) {
				main.width = data.width;
				main.height = data.height;
			}
		}

		// The new picture is downloaded and decoded off-screen first, so the
		// stage never shows a blank or half-painted frame. A newer request
		// cancels an older one that is still loading.
		function swapMain(data) {
			var token = ++swapToken;
			var probe = new Image();
			if (data.srcset) {
				probe.sizes = main.getAttribute('sizes') || '';
				probe.srcset = data.srcset;
			}
			probe.src = data.src;
			var done = function () {
				if (token === swapToken) {
					applyMain(data);
				}
			};
			if (typeof probe.decode === 'function') {
				probe.decode().then(done, done);
			} else {
				probe.onload = done;
				probe.onerror = done;
			}
		}

		function show(next, announceChange) {
			if (!slides.length) {
				return;
			}
			var target = (next + slides.length) % slides.length;
			if (target === index && main.getAttribute('src') === slideData(target).src) {
				return;
			}
			index = target;
			var data = slideData(index);
			swapMain(data);
			if (opener && opener.getAttribute('data-label')) {
				opener.setAttribute('aria-label', opener.getAttribute('data-label').replace('%s', data.alt));
			}
			buttons.forEach(function (button, i) {
				var active = i === index;
				button.classList.toggle('is-active', active);
				button.setAttribute('aria-pressed', active ? 'true' : 'false');
				button.setAttribute('tabindex', active ? '0' : '-1');
			});
			if (current) {
				current.textContent = String(index + 1);
			}
			revealThumb(buttons[index]);
			if (lightbox && lightbox.open) {
				renderLightbox();
			}
			if (announceChange && status && buttons[index]) {
				status.textContent = buttons[index].getAttribute('aria-label') || '';
			}
		}

		buttons.forEach(function (button, i) {
			button.addEventListener('click', function () {
				show(i, true);
			});
		});

		gallery.querySelectorAll('.catazilo-gallery-nav').forEach(function (nav) {
			nav.addEventListener('click', function () {
				show(nav.classList.contains('catazilo-gallery-prev') ? index - 1 : index + 1, true);
			});
		});

		// Thumbnails form one tab stop; arrow keys, Home and End move within it.
		if (thumbList) {
			thumbList.addEventListener('keydown', function (event) {
				var next = null;
				if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
					next = index + 1;
				} else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
					next = index - 1;
				} else if (event.key === 'Home') {
					next = 0;
				} else if (event.key === 'End') {
					next = buttons.length - 1;
				}
				if (next === null) {
					return;
				}
				event.preventDefault();
				show(next, true);
				if (buttons[index]) {
					buttons[index].focus({ preventScroll: true });
				}
			});
		}

		// Left/right arrows also work while the main image has focus.
		if (opener && buttons.length > 1) {
			opener.addEventListener('keydown', function (event) {
				if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
					event.preventDefault();
					show(event.key === 'ArrowRight' ? index + 1 : index - 1, true);
				}
			});
		}

		// Swipe on the main image (mobile).
		var stage = gallery.querySelector('.catazilo-gallery-stage');
		addSwipe(stage, function (direction) {
			if (slides.length > 1) {
				show(index + direction, true);
			}
		});

		// The image opens full screen on click.

		if (!lightbox || !opener) {
			return;
		}

		var lbImage = lightbox.querySelector('.catazilo-lightbox-image');
		var lbFigure = lightbox.querySelector('.catazilo-lightbox-figure');
		var lbCounter = lightbox.querySelector('.catazilo-lightbox-counter');
		var lbCaption = lightbox.querySelector('.catazilo-lightbox-caption');
		var lbPrev = lightbox.querySelector('.catazilo-lightbox-prev');
		var lbNext = lightbox.querySelector('.catazilo-lightbox-next');
		var lbClose = lightbox.querySelector('.catazilo-lightbox-close');
		var native = typeof lightbox.showModal === 'function';

		function preload(i) {
			var data = slideData((i + slides.length) % slides.length);
			if (data && data.full) {
				var img = new Image();
				img.src = data.full;
			}
		}

		function renderLightbox() {
			var data = slideData(index);
			if (!data) {
				return;
			}
			lightbox.classList.add('is-loading');
			lbImage.onload = function () { lightbox.classList.remove('is-loading'); };
			lbImage.onerror = function () { lightbox.classList.remove('is-loading'); };
			lbImage.src = data.full;
			lbImage.alt = data.alt;
			if (lbCaption) {
				lbCaption.textContent = data.caption;
				lbCaption.hidden = !data.caption;
			}
			if (lbCounter) {
				lbCounter.textContent = (index + 1) + ' / ' + slides.length;
			}
			if (slides.length > 1) {
				preload(index + 1);
				preload(index - 1);
			}
		}

		function openLightbox() {
			lastFocus = document.activeElement;
			renderLightbox();
			if (native) {
				if (!lightbox.open) {
					lightbox.showModal();
				}
			} else {
				lightbox.setAttribute('open', '');
				lightbox.classList.add('is-fallback-open');
			}
			lockScroll();
			lightbox.classList.add('is-visible');
			if (lbClose) {
				lbClose.focus({ preventScroll: true });
			}
		}

		function closeLightbox() {
			if (!lightbox.open && !lightbox.classList.contains('is-fallback-open')) {
				return;
			}
			if (native && lightbox.open) {
				lightbox.close();
			} else {
				afterClose();
			}
		}

		function afterClose() {
			lightbox.removeAttribute('open');
			lightbox.classList.remove('is-visible', 'is-fallback-open');
			unlockScroll();
			if (lastFocus && document.contains(lastFocus)) {
				lastFocus.focus({ preventScroll: true });
			}
		}

		opener.addEventListener('click', openLightbox);
		lightbox.addEventListener('close', afterClose);
		// Other close requests (e.g. the Android back gesture) fire "cancel".
		lightbox.addEventListener('cancel', function (event) {
			event.preventDefault();
			closeLightbox();
		});
		if (lbClose) {
			lbClose.addEventListener('click', closeLightbox);
		}
		if (lbPrev) {
			lbPrev.addEventListener('click', function () { show(index - 1, false); });
		}
		if (lbNext) {
			lbNext.addEventListener('click', function () { show(index + 1, false); });
		}

		// Any click that is not on the picture or a control closes the viewer
		// (the dark backdrop, the frame padding, or the empty figure area).
		lightbox.addEventListener('click', function (event) {
			if (event.target.closest('button, .catazilo-lightbox-caption')) {
				return;
			}
			if (event.target === lbImage) {
				var rect = lbImage.getBoundingClientRect();
				// object-fit: contain leaves transparent bands; treat them as outside.
				var nw = lbImage.naturalWidth;
				var nh = lbImage.naturalHeight;
				if (nw && nh) {
					var scale = Math.min(rect.width / nw, rect.height / nh);
					var w = nw * scale;
					var h = nh * scale;
					var left = rect.left + (rect.width - w) / 2;
					var top = rect.top + (rect.height - h) / 2;
					if (event.clientX >= left && event.clientX <= left + w && event.clientY >= top && event.clientY <= top + h) {
						return;
					}
				} else {
					return;
				}
			}
			closeLightbox();
		});

		lightbox.addEventListener('keydown', function (event) {
			if (event.key === 'Escape') {
				event.preventDefault();
				closeLightbox();
			} else if (event.key === 'ArrowRight' && slides.length > 1) {
				event.preventDefault();
				show(index + 1, false);
			} else if (event.key === 'ArrowLeft' && slides.length > 1) {
				event.preventDefault();
				show(index - 1, false);
			} else if (event.key === 'Tab') {
				// Keep focus inside the viewer (needed for the non-native fallback).
				var focusable = Array.prototype.filter.call(lightbox.querySelectorAll('button'), function (b) { return !b.hidden && b.offsetParent !== null; });
				if (!focusable.length) {
					return;
				}
				var first = focusable[0];
				var last = focusable[focusable.length - 1];
				if (event.shiftKey && document.activeElement === first) {
					event.preventDefault();
					last.focus();
				} else if (!event.shiftKey && document.activeElement === last) {
					event.preventDefault();
					first.focus();
				}
			}
		});

		addSwipe(lbFigure, function (direction) {
			if (slides.length > 1) {
				show(index + direction, false);
			}
		});
	}

	function addSwipe(element, callback) {
		if (!element) {
			return;
		}
		var startX = 0;
		var startY = 0;
		element.addEventListener('touchstart', function (event) {
			startX = event.changedTouches[0].clientX;
			startY = event.changedTouches[0].clientY;
		}, { passive: true });
		element.addEventListener('touchend', function (event) {
			var dx = event.changedTouches[0].clientX - startX;
			var dy = event.changedTouches[0].clientY - startY;
			if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy)) {
				return;
			}
			callback(dx < 0 ? 1 : -1);
		}, { passive: true });
	}

	function initTabs(root) {
		if (root.dataset.cataziloTabsReady) {
			return;
		}
		root.dataset.cataziloTabsReady = '1';
		var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
		if (tabs.length < 2) {
			return;
		}
		function select(tab, focus) {
			tabs.forEach(function (item) {
				var active = item === tab;
				item.classList.toggle('is-active', active);
				item.setAttribute('aria-selected', active ? 'true' : 'false');
				item.setAttribute('tabindex', active ? '0' : '-1');
				var panel = document.getElementById(item.getAttribute('aria-controls'));
				if (panel) {
					panel.hidden = !active;
				}
			});
			if (focus) {
				tab.focus();
			}
		}
		tabs.forEach(function (tab, i) {
			tab.addEventListener('click', function () { select(tab, false); });
			tab.addEventListener('keydown', function (event) {
				var target = null;
				if (event.key === 'ArrowRight') {
					target = tabs[(i + 1) % tabs.length];
				} else if (event.key === 'ArrowLeft') {
					target = tabs[(i - 1 + tabs.length) % tabs.length];
				} else if (event.key === 'Home') {
					target = tabs[0];
				} else if (event.key === 'End') {
					target = tabs[tabs.length - 1];
				}
				if (target) {
					event.preventDefault();
					select(target, true);
				}
			});
		});
	}

	// Short description box: it is a scroll container only when its content
	// really overflows the cap. Content that fits gets .is-fit (no overflow,
	// no max-height), so the wheel and touch go straight to the page. A real
	// scroll box becomes a focusable region, so keyboard users can scroll it.
	// No wheel/touch handlers: scrolling stays native.
	function fitDescription(el) {
		el.classList.remove('is-fit');
		var overflowing = el.scrollHeight - el.clientHeight > 4;
		el.classList.toggle('is-fit', !overflowing);
		el.classList.toggle('is-scrollable', overflowing);
		if (overflowing) {
			el.setAttribute('tabindex', '0');
			el.setAttribute('role', 'region');
			el.setAttribute('aria-label', el.getAttribute('data-scroll-label') || '');
		} else {
			el.removeAttribute('tabindex');
			el.removeAttribute('role');
			el.removeAttribute('aria-label');
		}
	}

	var descriptions = [];
	var fitTimer = null;

	function refitDescriptions() {
		descriptions.forEach(fitDescription);
	}

	function initDescription(el) {
		if (el.dataset.cataziloFitReady) {
			return;
		}
		el.dataset.cataziloFitReady = '1';
		descriptions.push(el);
		fitDescription(el);
		el.querySelectorAll('img').forEach(function (img) {
			if (!img.complete) {
				img.addEventListener('load', function () { fitDescription(el); }, { once: true });
			}
		});
	}

	function init() {
		document.querySelectorAll('.catazilo-gallery').forEach(initGallery);
		document.querySelectorAll('.catazilo-details[data-catazilo-tabs]').forEach(initTabs);
		var hadDescriptions = descriptions.length > 0;
		document.querySelectorAll('.catazilo-single .catazilo-short-description').forEach(initDescription);
		if (!hadDescriptions && descriptions.length) {
			window.addEventListener('resize', function () {
				clearTimeout(fitTimer);
				fitTimer = setTimeout(refitDescriptions, 150);
			}, { passive: true });
			// Web fonts can change the text height after first paint.
			if (document.fonts && document.fonts.ready) {
				document.fonts.ready.then(refitDescriptions);
			}
			window.addEventListener('load', refitDescriptions, { once: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
