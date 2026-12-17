/**
 * Catazilo — All Products screen: Import | Export | Demo CSV controls,
 * export dialog and the selected-products count for the bulk export.
 */
(function () {
	'use strict';

	var cfg = window.cataziloListTools || {};

	function selectedIds() {
		return Array.prototype.slice.call(document.querySelectorAll('#the-list input[name="post[]"]:checked')).map(function (el) { return el.value; });
	}

	function boot() {
		var tpl = document.getElementById('catazilo-list-toolbar');
		var anchor = document.querySelector('.wrap .page-title-action') || document.querySelector('.wrap .wp-heading-inline');
		if (tpl && anchor && !document.querySelector('.catazilo-list-toolbar')) {
			anchor.insertAdjacentElement('afterend', tpl.content.firstElementChild.cloneNode(true));
		}

		var dialog = document.getElementById('catazilo-export-dialog');
		if (dialog) {
			var form = dialog.querySelector('form');
			var idsField = dialog.querySelector('[data-catazilo-export-ids]');
			var selectedRadio = dialog.querySelector('[data-catazilo-export-selected]');
			var selectedLabel = dialog.querySelector('[data-catazilo-export-selected-label]');
			var status = dialog.querySelector('select[name="status"]');
			var error = dialog.querySelector('[data-catazilo-export-error]');

			var sync = function () {
				var n = selectedIds().length;
				selectedLabel.textContent = selectedLabel.textContent.replace(/\(\d+\)/, '(' + n + ')');
				selectedRadio.disabled = n === 0;
				if (n === 0 && selectedRadio.checked) dialog.querySelector('input[value="all"]').checked = true;
				status.disabled = selectedRadio.checked;
				error.hidden = true;
			};

			document.addEventListener('click', function (e) {
				if (e.target.closest('[data-catazilo-export-open]')) {
					e.preventDefault();
					sync();
					if (selectedIds().length) selectedRadio.checked = true;
					sync();
					if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', '');
				}
				if (e.target.closest('[data-catazilo-export-close]')) {
					if (dialog.close) dialog.close(); else dialog.removeAttribute('open');
				}
			});
			dialog.addEventListener('change', sync);
			form.addEventListener('submit', function (e) {
				var ids = selectedIds();
				if (selectedRadio.checked) {
					if (!ids.length) {
						e.preventDefault();
						error.textContent = cfg.none || '';
						error.hidden = false;
						return;
					}
					idsField.value = ids.join(',');
				} else {
					idsField.value = '';
				}
				idsField.disabled = !idsField.value;
				window.setTimeout(function () {
					idsField.disabled = false;
					if (dialog.close) dialog.close(); else dialog.removeAttribute('open');
				}, 300);
			});
		}

		// Bulk action: show how many products will be exported; block empty selections.
		document.querySelectorAll('#bulk-action-selector-top, #bulk-action-selector-bottom').forEach(function (select) {
			var note = document.createElement('span');
			note.className = 'catazilo-bulk-count';
			note.setAttribute('aria-live', 'polite');
			var apply = select.parentNode.querySelector('input[type="submit"], .button.action');
			(apply || select).insertAdjacentElement('afterend', note);
			var update = function () {
				var n = selectedIds().length;
				note.textContent = select.value === 'catazilo_export' ? (cfg.selected || '%d selected').replace('%d', String(n)) : '';
			};
			select.addEventListener('change', update);
			document.addEventListener('change', function (e) { if (e.target.matches('#the-list input[name="post[]"], #cb-select-all-1, #cb-select-all-2')) window.setTimeout(update, 0); });
			if (apply) {
				apply.addEventListener('click', function (e) {
					if (select.value === 'catazilo_export' && !selectedIds().length) {
						e.preventDefault();
						note.textContent = cfg.none || '';
					}
				});
			}
		});
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
