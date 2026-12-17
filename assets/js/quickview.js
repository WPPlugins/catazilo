/**
 * Catazilo: product card quick view (native modal dialog).
 */
(function () {
	'use strict';

	var lastFocus = null;

	function dialog() {
		return document.getElementById('catazilo-quickview');
	}

	function lock() {
		var root = document.documentElement;
		var gap = window.innerWidth - root.clientWidth;
		root.style.setProperty('--catazilo-scrollbar-gap', gap > 0 ? gap + 'px' : '0px');
		root.classList.add('catazilo-scroll-locked');
	}

	function unlock() {
		var root = document.documentElement;
		root.classList.remove('catazilo-scroll-locked');
		root.style.removeProperty('--catazilo-scrollbar-gap');
	}

	function closeDialog() {
		var modal = dialog();
		if (!modal) {
			return;
		}
		if (modal.open && typeof modal.close === 'function') {
			modal.close();
		} else {
			modal.removeAttribute('open');
			onClose();
		}
	}

	function onClose() {
		unlock();
		if (lastFocus && document.contains(lastFocus)) {
			lastFocus.focus({ preventScroll: true });
		}
	}

	document.addEventListener('click', function (event) {
		var opener = event.target.closest('.catazilo-btn-quickview');
		var modal = dialog();
		if (opener) {
			var card = opener.closest('.catazilo-card');
			var source = card ? card.querySelector('.catazilo-quickview-template') : null;
			if (!card || !source || !modal) {
				return;
			}
			lastFocus = opener;
			modal.querySelector('.catazilo-modal-body').replaceChildren(source.content.cloneNode(true));
			if (!modal.dataset.cataziloBound) {
				modal.dataset.cataziloBound = '1';
				modal.addEventListener('close', onClose);
				modal.addEventListener('cancel', function (e) { e.preventDefault(); closeDialog(); });
			}
			if (typeof modal.showModal === 'function') {
				modal.showModal();
			} else {
				modal.setAttribute('open', 'open');
			}
			lock();
			var close = modal.querySelector('[data-catazilo-close]');
			if (close) {
				close.focus({ preventScroll: true });
			}
			return;
		}
		if (!modal || !modal.open) {
			return;
		}
		// Close button, or a click on the backdrop (the dialog element itself).
		if (event.target.closest('[data-catazilo-close]') || event.target === modal) {
			closeDialog();
		}
	});

	document.addEventListener('keydown', function (event) {
		var modal = dialog();
		if (event.key === 'Escape' && modal && modal.open && typeof modal.showModal !== 'function') {
			closeDialog();
		}
	});
})();
