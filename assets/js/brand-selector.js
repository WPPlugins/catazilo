/**
 * Catazilo — brand checkbox box: search and inline "Add new brand".
 */
(function () {
	'use strict';

	function init(box) {
		var list = box.querySelector('.catazilo-brand-list');
		var search = box.querySelector('.catazilo-brand-search');
		var none = box.querySelector('.catazilo-brand-none');
		var input = box.querySelector('.catazilo-new-brand');
		var button = box.querySelector('.catazilo-brand-add-btn');
		var message = box.querySelector('.catazilo-brand-message');
		var toggle = box.querySelector('.catazilo-brand-add-toggle');
		var panel = box.querySelector('.catazilo-brand-add-panel');

		function say(text, isError) {
			if (!message) return;
			message.textContent = text || '';
			message.classList.toggle('is-error', !!isError);
		}

		if (toggle && panel) {
			toggle.addEventListener('click', function () {
				var open = panel.hidden;
				panel.hidden = !open;
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open && input) input.focus();
				if (!open) say('');
			});
		}
		var cfg = window.cataziloBrandBox || {};
		var empty = null;

		function normalize(text) {
			return (text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
		}

		function applySearch() {
			if (!search || !list) return;
			var q = normalize(search.value.trim());
			var shown = 0;
			list.querySelectorAll('li').forEach(function (li) {
				var match = !q || (li.getAttribute('data-name') || '').indexOf(q) !== -1;
				li.hidden = !match;
				if (match) shown++;
			});
			if (!empty) {
				empty = document.createElement('li');
				empty.className = 'catazilo-brand-empty';
				empty.textContent = list.getAttribute('data-empty-text') || '';
				list.appendChild(empty);
			}
			empty.hidden = shown > 0;
		}

		function insertSorted(id, name) {
			var existing = list.querySelector('input[value="' + id + '"]');
			if (existing) {
				existing.checked = true;
				var li = existing.closest('li');
				if (li) li.hidden = false;
				return;
			}
			var li = document.createElement('li');
			li.setAttribute('data-name', normalize(name));
			var label = document.createElement('label');
			var box = document.createElement('input');
			box.type = 'checkbox';
			box.name = 'tax_input[' + ((window.cataziloBrandBox && window.cataziloBrandBox.taxonomy) || 'catazilo_brand') + '][]';
			box.value = String(id);
			box.checked = true;
			var span = document.createElement('span');
			span.textContent = name;
			label.appendChild(box);
			label.appendChild(document.createTextNode(' '));
			label.appendChild(span);
			li.appendChild(label);
			var collator = window.Intl && Intl.Collator ? new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }) : null;
			var before = null;
			list.querySelectorAll('li:not(.catazilo-brand-empty)').forEach(function (other) {
				if (before) return;
				var otherName = (other.querySelector('span') || {}).textContent || '';
				var cmp = collator ? collator.compare(name, otherName) : name.localeCompare(otherName);
				if (cmp < 0) before = other;
			});
			list.insertBefore(li, before || (empty && empty.parentNode === list ? empty : null));
			if (none) none.hidden = true;
		}

		if (search) {
			search.addEventListener('input', applySearch);
			search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
		}

		function add() {
			if (!input || !button) return;
			var name = input.value.trim();
			if (!name) {
				say(cfg.empty || '', true);
				input.focus();
				return;
			}
			var body = new FormData();
			body.append('action', 'catazilo_add_brand');
			body.append('nonce', button.getAttribute('data-nonce'));
			body.append('name', name);
			button.disabled = true;
			var label = button.textContent;
			button.textContent = cfg.adding || label;
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) throw new Error(res && res.data && res.data.message ? res.data.message : '');
					insertSorted(res.data.id, res.data.name);
					say(res.data.message || '', false);
					var added = list.querySelector('input[value="' + res.data.id + '"]');
					var row = added && added.closest('li');
					if (row) {
						row.classList.add('is-new');
						if (typeof row.scrollIntoView === 'function') row.scrollIntoView({ block: 'nearest' });
						setTimeout(function () { row.classList.remove('is-new'); }, 1600);
					}
					input.focus();
					input.value = '';
					if (search) { search.value = ''; applySearch(); }
				})
				.catch(function (err) {
					say((err && err.message) || cfg.failed || '', true);
				})
				.finally(function () {
					button.disabled = false;
					button.textContent = label;
				});
		}

		if (button) button.addEventListener('click', add);
		if (input) {
			input.addEventListener('keydown', function (e) {
				// Enter must add the brand, never submit the whole post form.
				if (e.key === 'Enter') { e.preventDefault(); add(); }
			});
		}
	}

	function boot() {
		document.querySelectorAll('[data-catazilo-brand-box]').forEach(function (box) {
			if (box.dataset.cataziloReady) return;
			box.dataset.cataziloReady = '1';
			init(box);
		});
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
