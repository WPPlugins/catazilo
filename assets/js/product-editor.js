/**
 * Catazilo — Product Specifications box in the product editor.
 *
 * Presentation only: expand/collapse, search within values, the selected
 * count and summary, and the "Add new values" panel. The checkboxes and the
 * textarea keep their original names, so saving works exactly as before
 * (and still works without this script).
 */
(function () {
	'use strict';

	function normalize(text) {
		return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function initCard(card) {
		if (card.dataset.cataziloReady) {
			return;
		}
		card.dataset.cataziloReady = '1';

		var toggle = card.querySelector('.catazilo-spec-toggle');
		var body = card.querySelector('.catazilo-spec-body');
		var count = card.querySelector('[data-catazilo-spec-count]');
		var summary = card.querySelector('[data-catazilo-spec-summary]');
		var search = card.querySelector('.catazilo-spec-search');
		var empty = card.querySelector('.catazilo-spec-empty');
		var addToggle = card.querySelector('.catazilo-spec-add-toggle');
		var addPanel = card.querySelector('.catazilo-spec-add-panel');
		var options = Array.prototype.slice.call(card.querySelectorAll('.catazilo-spec-option'));

		function setOpen(open) {
			if (!toggle || !body) {
				return;
			}
			body.hidden = !open;
			card.classList.toggle('is-open', open);
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
		card.cataziloSetOpen = setOpen;

		function refresh() {
			var names = [];
			options.forEach(function (option) {
				var input = option.querySelector('input');
				var checked = !!(input && input.checked);
				option.classList.toggle('is-checked', checked);
				if (checked) {
					names.push((option.querySelector('span') || {}).textContent || '');
				}
			});
			var n = names.length;
			card.classList.toggle('has-selection', n > 0);
			if (count) {
				var label = n === 0 ? count.getAttribute('data-zero') : (n === 1 ? count.getAttribute('data-one') : String(count.getAttribute('data-many') || '%d').replace('%d', String(n)));
				count.textContent = label || '';
			}
			if (summary) {
				summary.textContent = names.join(', ');
			}
		}

		if (toggle) {
			toggle.addEventListener('click', function () {
				setOpen(body.hidden);
			});
		}

		card.addEventListener('change', function (event) {
			if (event.target && event.target.matches('.catazilo-spec-option input')) {
				refresh();
			}
		});

		if (search) {
			search.addEventListener('input', function () {
				var q = normalize(search.value.trim());
				var shown = 0;
				options.forEach(function (option) {
					var match = !q || (option.getAttribute('data-name') || '').indexOf(q) !== -1;
					option.hidden = !match;
					if (match) {
						shown++;
					}
				});
				if (empty) {
					empty.hidden = shown > 0;
				}
			});
			// Enter in the search field must never submit the post form.
			search.addEventListener('keydown', function (event) {
				if (event.key === 'Enter') {
					event.preventDefault();
				}
			});
		}

		if (addToggle && addPanel) {
			addToggle.addEventListener('click', function () {
				var open = addPanel.hidden;
				addPanel.hidden = !open;
				addToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open) {
					var area = addPanel.querySelector('textarea');
					if (area) {
						area.focus();
					}
				}
			});
		}

		// Add values without reloading: they are created at once and appear
		// ticked for this product. The product selection is saved with Update.
		var addBtn = card.querySelector('.catazilo-spec-add-btn');
		var addArea = addPanel ? addPanel.querySelector('textarea') : null;
		var addStatus = card.querySelector('.catazilo-spec-add-status');
		var grid = card.querySelector('.catazilo-spec-options');
		var none = card.querySelector('.catazilo-spec-none');
		var editorCfg = window.cataziloEditor || {};
		var collator = window.Intl && Intl.Collator ? new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }) : null;

		function tick(term) {
			var existing = grid.querySelector('input[value="' + term.id + '"]');
			if (existing) {
				existing.checked = true;
				return existing.closest('.catazilo-spec-option');
			}
			var label = document.createElement('label');
			label.className = 'catazilo-spec-option is-new';
			label.setAttribute('data-name', normalize(term.name));
			var input = document.createElement('input');
			input.type = 'checkbox';
			input.name = grid.getAttribute('data-field-name');
			input.value = String(term.id);
			input.checked = true;
			var span = document.createElement('span');
			span.textContent = term.name;
			label.appendChild(input);
			label.appendChild(document.createTextNode(' '));
			label.appendChild(span);
			var before = null;
			Array.prototype.some.call(grid.querySelectorAll('.catazilo-spec-option'), function (other) {
				var otherName = (other.querySelector('span') || {}).textContent || '';
				var cmp = collator ? collator.compare(term.name, otherName) : term.name.localeCompare(otherName);
				if (cmp < 0) {
					before = other;
					return true;
				}
				return false;
			});
			grid.insertBefore(label, before);
			options.push(label);
			setTimeout(function () { label.classList.remove('is-new'); }, 1600);
			return label;
		}

		function addSay(text, isError) {
			if (!addStatus) {
				return;
			}
			addStatus.textContent = text || '';
			addStatus.classList.toggle('is-error', !!isError);
		}

		if (addBtn && addArea && grid) {
			addBtn.addEventListener('click', function () {
				if (!addArea.value.trim()) {
					addSay(editorCfg.emptyAdd || '', true);
					addArea.focus();
					return;
				}
				var body = new FormData();
				body.append('action', 'catazilo_attr_values_add');
				body.append('nonce', editorCfg.nonce || '');
				body.append('attribute', addBtn.getAttribute('data-attribute'));
				body.append('values', addArea.value);
				addBtn.disabled = true;
				addSay(editorCfg.adding || '', false);
				fetch(editorCfg.ajaxUrl || window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						if (!res || !res.success) {
							throw new Error(res && res.data && res.data.message ? res.data.message : (editorCfg.failed || ''));
						}
						var terms = (res.data.added || []).concat(res.data.existed || []);
						terms.forEach(tick);
						if (terms.length) {
							grid.hidden = false;
							if (none) {
								none.hidden = true;
							}
						}
						// Cleared so saving the product does not add them again.
						addArea.value = '';
						refresh();
						addSay(res.data.message || '', false);
					})
					.catch(function (err) {
						addSay((err && err.message) || editorCfg.failed || '', true);
					})
					.then(function () {
						addBtn.disabled = false;
					});
			});
			// Ctrl/Cmd + Enter adds; plain Enter makes a new line.
			addArea.addEventListener('keydown', function (event) {
				if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
					event.preventDefault();
					addBtn.click();
				}
			});
		}

		refresh();
	}

	function boot() {
		document.querySelectorAll('[data-catazilo-specs]').forEach(function (root) {
			if (root.dataset.cataziloReady) {
				return;
			}
			root.dataset.cataziloReady = '1';
			var cards = Array.prototype.slice.call(root.querySelectorAll('[data-catazilo-spec]'));
			cards.forEach(initCard);
			root.querySelectorAll('[data-catazilo-specs-all]').forEach(function (button) {
				button.addEventListener('click', function () {
					var open = button.getAttribute('data-catazilo-specs-all') === 'open';
					cards.forEach(function (card) {
						if (typeof card.cataziloSetOpen === 'function') {
							card.cataziloSetOpen(open);
						}
					});
				});
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
