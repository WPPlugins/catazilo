/**
 * Catazilo — Attributes screen: manage values without reloading.
 * Rename, delete, bulk edit, bulk delete, search and add. Every change is
 * sent to the catazilo_attr_values_* AJAX actions and saved immediately.
 */
(function () {
	'use strict';

	var cfg = window.cataziloAttributeValues || {};

	function normalize(text) {
		return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	function format(template, values) {
		return String(template || '').replace(/%(\d)\$[sd]/g, function (m, n) {
			var v = values[Number(n) - 1];
			return v === undefined ? m : String(v);
		}).replace(/%d/g, function () { return String(values[0]); });
	}

	function init(root) {
		var list = root.querySelector('[data-values-list]');
		var all = root.querySelector('[data-values-all]');
		var bulk = root.querySelector('[data-values-bulk]');
		var apply = root.querySelector('[data-values-apply]');
		var selectedOut = root.querySelector('[data-values-selected]');
		var search = root.querySelector('[data-values-search]');
		var bulkbar = root.querySelector('[data-values-bulkbar]');
		var saveAll = root.querySelector('[data-values-save-all]');
		var cancelAll = root.querySelector('[data-values-cancel-all]');
		var empty = root.querySelector('[data-values-empty]');
		var nomatch = root.querySelector('[data-values-nomatch]');
		var total = root.querySelector('[data-values-total]');
		var status = root.querySelector('[data-values-status]');
		var addArea = root.querySelector('#catazilo-attr-new-values');
		var addBtn = root.querySelector('[data-values-add]');
		var attribute = root.getAttribute('data-attribute');
		var nonce = root.getAttribute('data-nonce');
		var L = function (name) { return list.getAttribute('data-' + name) || ''; };

		function rows() {
			return Array.prototype.slice.call(list.querySelectorAll('.catazilo-value'));
		}

		function say(message, isError) {
			status.textContent = message || '';
			status.classList.toggle('is-error', !!isError);
			status.classList.toggle('is-success', !!message && !isError);
		}

		function request(action, data) {
			var body = new FormData();
			body.append('action', action);
			body.append('nonce', nonce);
			body.append('attribute', attribute);
			Object.keys(data).forEach(function (key) {
				var value = data[key];
				if (Array.isArray(value)) {
					value.forEach(function (v) { body.append(key + '[]', v); });
				} else if (value && typeof value === 'object') {
					Object.keys(value).forEach(function (k) { body.append(key + '[' + k + ']', value[k]); });
				} else {
					body.append(key, value);
				}
			});
			return fetch(cfg.ajaxUrl || window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json().catch(function () { throw new Error(cfg.failed || 'Request failed.'); }); })
				.then(function (res) {
					if (!res || !res.success) {
						throw new Error(res && res.data && res.data.message ? res.data.message : (cfg.failed || 'Request failed.'));
					}
					return res.data;
				});
		}

		function countLabel(n) {
			n = Number(n) || 0;
			if (n === 0) return L('products-none');
			return n === 1 ? L('products-one') : format(L('products-many'), [n]);
		}

		function buildRow(term) {
			var li = document.createElement('li');
			li.className = 'catazilo-value is-new';
			li.innerHTML = '<input type="checkbox" class="catazilo-value-select" />' +
				'<span class="catazilo-value-main"><span class="catazilo-value-name"></span>' +
				'<input type="text" class="catazilo-value-input" hidden />' +
				'<span class="catazilo-value-meta"><code></code> · <span class="catazilo-value-count"></span></span></span>' +
				'<span class="catazilo-value-actions">' +
				'<button type="button" class="button-link" data-value-edit></button>' +
				'<button type="button" class="button button-small button-primary" data-value-save hidden></button>' +
				'<button type="button" class="button button-small" data-value-cancel hidden></button>' +
				'<button type="button" class="button-link button-link-delete" data-value-delete></button></span>';
			li.querySelector('[data-value-edit]').textContent = L('edit-label');
			li.querySelector('[data-value-save]').textContent = L('save-label');
			li.querySelector('[data-value-cancel]').textContent = L('cancel-label');
			li.querySelector('[data-value-delete]').textContent = L('delete-label');
			li.querySelector('.catazilo-value-input').setAttribute('aria-label', cfg.nameLabel || 'Value name');
			setRow(li, term);
			setTimeout(function () { li.classList.remove('is-new'); }, 1600);
			return li;
		}

		function setRow(li, term) {
			li.setAttribute('data-id', term.id);
			li.setAttribute('data-name', term.name);
			li.setAttribute('data-slug', term.slug);
			li.setAttribute('data-count', term.count);
			li.querySelector('.catazilo-value-name').textContent = term.name;
			li.querySelector('.catazilo-value-input').value = term.name;
			li.querySelector('.catazilo-value-meta code').textContent = term.slug;
			li.querySelector('.catazilo-value-count').textContent = countLabel(term.count);
			li.querySelector('.catazilo-value-select').setAttribute('aria-label', format(cfg.selectLabel || 'Select %s', [term.name]).replace('%s', term.name));
		}

		// Natural order, like the product editor and the catalog filters.
		var collator = window.Intl && Intl.Collator ? new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' }) : null;
		function insertSorted(li) {
			var name = li.getAttribute('data-name');
			var before = null;
			rows().some(function (other) {
				if (other === li) return false;
				var cmp = collator ? collator.compare(name, other.getAttribute('data-name')) : name.localeCompare(other.getAttribute('data-name'));
				if (cmp < 0) { before = other; return true; }
				return false;
			});
			list.insertBefore(li, before);
		}

		function editing(li, on) {
			li.classList.toggle('is-editing', on);
			li.querySelector('.catazilo-value-name').hidden = on;
			li.querySelector('.catazilo-value-input').hidden = !on;
			li.querySelector('[data-value-edit]').hidden = on;
			li.querySelector('[data-value-delete]').hidden = on;
			var single = on && !root.classList.contains('is-bulk-editing');
			li.querySelector('[data-value-save]').hidden = !single;
			li.querySelector('[data-value-cancel]').hidden = !single;
			if (!on) {
				li.querySelector('.catazilo-value-input').value = li.getAttribute('data-name');
			}
		}

		function selected() {
			return rows().filter(function (li) { return !li.hidden && li.querySelector('.catazilo-value-select').checked; });
		}

		function refresh() {
			var all_ = rows();
			var visible = all_.filter(function (li) { return !li.hidden; });
			var sel = selected();
			total.textContent = String(all_.length);
			empty.hidden = all_.length > 0;
			nomatch.hidden = !(all_.length > 0 && visible.length === 0);
			all.checked = visible.length > 0 && sel.length === visible.length;
			all.indeterminate = sel.length > 0 && sel.length < visible.length;
			selectedOut.textContent = sel.length ? format(L('selected-label'), [sel.length]) : '';
			all_.forEach(function (li) {
				li.classList.toggle('is-selected', li.querySelector('.catazilo-value-select').checked);
			});
			syncListRow(all_);
		}

		// Keep this attribute's row in "Existing attributes" in step.
		function syncListRow(all_) {
			var cell = document.querySelector('.catazilo-attributes-page tr.is-current .catazilo-attr-values-cell');
			if (!cell) return;
			cell.replaceChildren();
			var badge = document.createElement('span');
			badge.className = 'catazilo-attr-values-count';
			badge.textContent = String(all_.length);
			cell.appendChild(badge);
			all_.slice(0, 4).forEach(function (li) {
				var chip = document.createElement('span');
				chip.className = 'catazilo-chip';
				chip.textContent = li.getAttribute('data-name');
				cell.appendChild(document.createTextNode(' '));
				cell.appendChild(chip);
			});
			if (all_.length > 4) {
				var more = document.createElement('span');
				more.className = 'catazilo-chip is-more';
				more.textContent = '+' + (all_.length - 4);
				cell.appendChild(document.createTextNode(' '));
				cell.appendChild(more);
			}
		}

		function busy(button, on) {
			if (!button) return;
			button.disabled = on;
			button.classList.toggle('is-busy', on);
		}

		function rename(map, done) {
			return request('catazilo_attr_values_rename', { renames: map }).then(function (data) {
				(data.updated || []).forEach(function (term) {
					var li = list.querySelector('.catazilo-value[data-id="' + term.id + '"]');
					if (li) {
						setRow(li, term);
						editing(li, false);
						insertSorted(li);
					}
				});
				say(data.message, false);
				if (done) done();
			}).catch(function (err) { say(err.message, true); });
		}

		function remove(items) {
			var ids = items.map(function (li) { return li.getAttribute('data-id'); });
			var products = items.reduce(function (sum, li) { return sum + (Number(li.getAttribute('data-count')) || 0); }, 0);
			var question = items.length === 1
				? format(L('confirm-one'), [items[0].getAttribute('data-name'), products])
				: format(L('confirm-many'), [items.length, products]);
			if (!window.confirm(question)) return Promise.resolve();
			items.forEach(function (li) { li.classList.add('is-removing'); });
			return request('catazilo_attr_values_delete', { ids: ids }).then(function (data) {
				(data.deleted || []).forEach(function (id) {
					var li = list.querySelector('.catazilo-value[data-id="' + id + '"]');
					if (li) li.remove();
				});
				items.forEach(function (li) { li.classList.remove('is-removing'); });
				say(data.message, false);
				clearSelection();
			}).catch(function (err) {
				items.forEach(function (li) { li.classList.remove('is-removing'); });
				say(err.message, true);
			});
		}

		function clearSelection() {
			rows().forEach(function (li) { li.querySelector('.catazilo-value-select').checked = false; });
			bulk.value = '';
			refresh();
		}

		function stopBulkEdit() {
			root.classList.remove('is-bulk-editing');
			bulkbar.hidden = true;
			rows().forEach(function (li) { if (li.classList.contains('is-editing')) editing(li, false); });
			clearSelection();
		}

		// Row buttons.
		list.addEventListener('click', function (event) {
			var li = event.target.closest('.catazilo-value');
			if (!li) return;
			if (event.target.closest('[data-value-edit]')) {
				editing(li, true);
				var input = li.querySelector('.catazilo-value-input');
				input.focus();
				input.select();
			} else if (event.target.closest('[data-value-cancel]')) {
				editing(li, false);
				li.querySelector('[data-value-edit]').focus();
			} else if (event.target.closest('[data-value-save]')) {
				var map = {};
				map[li.getAttribute('data-id')] = li.querySelector('.catazilo-value-input').value;
				busy(event.target, true);
				rename(map).then(function () { busy(event.target, false); });
			} else if (event.target.closest('[data-value-delete]')) {
				remove([li]);
			}
		});

		list.addEventListener('change', function (event) {
			if (event.target.classList.contains('catazilo-value-select')) refresh();
		});

		// Enter saves, Escape cancels; never submit the attribute form.
		list.addEventListener('keydown', function (event) {
			if (!event.target.classList.contains('catazilo-value-input')) return;
			var li = event.target.closest('.catazilo-value');
			if (event.key === 'Enter') {
				event.preventDefault();
				if (root.classList.contains('is-bulk-editing')) {
					saveAll.click();
				} else {
					li.querySelector('[data-value-save]').click();
				}
			} else if (event.key === 'Escape') {
				event.preventDefault();
				if (root.classList.contains('is-bulk-editing')) {
					stopBulkEdit();
				} else {
					editing(li, false);
					li.querySelector('[data-value-edit]').focus();
				}
			}
		});

		all.addEventListener('change', function () {
			rows().forEach(function (li) {
				if (!li.hidden) li.querySelector('.catazilo-value-select').checked = all.checked;
			});
			refresh();
		});

		apply.addEventListener('click', function () {
			var items = selected();
			if (!bulk.value) return;
			if (!items.length) {
				say(L('none-selected'), true);
				return;
			}
			if (bulk.value === 'delete') {
				remove(items);
			} else if (bulk.value === 'edit') {
				root.classList.add('is-bulk-editing');
				bulkbar.hidden = false;
				items.forEach(function (li) { editing(li, true); });
				items[0].querySelector('.catazilo-value-input').focus();
			}
		});

		saveAll.addEventListener('click', function () {
			var map = {};
			var count = 0;
			rows().forEach(function (li) {
				if (!li.classList.contains('is-editing')) return;
				var value = li.querySelector('.catazilo-value-input').value;
				if (value.trim() !== li.getAttribute('data-name')) {
					map[li.getAttribute('data-id')] = value;
					count++;
				}
			});
			if (!count) {
				stopBulkEdit();
				return;
			}
			busy(saveAll, true);
			rename(map, stopBulkEdit).then(function () { busy(saveAll, false); });
		});

		cancelAll.addEventListener('click', stopBulkEdit);

		if (search) {
			search.addEventListener('input', function () {
				var q = normalize(search.value.trim());
				rows().forEach(function (li) {
					li.hidden = !!q && normalize(li.getAttribute('data-name')).indexOf(q) === -1 && normalize(li.getAttribute('data-slug')).indexOf(q) === -1;
				});
				refresh();
			});
			search.addEventListener('keydown', function (event) {
				if (event.key === 'Enter') event.preventDefault();
			});
		}

		if (addBtn && addArea) {
			addBtn.addEventListener('click', function () {
				if (!addArea.value.trim()) {
					say(cfg.emptyAdd || 'Enter at least one value.', true);
					addArea.focus();
					return;
				}
				busy(addBtn, true);
				request('catazilo_attr_values_add', { values: addArea.value }).then(function (data) {
					(data.added || []).forEach(function (term) { insertSorted(buildRow(term)); });
					(data.existed || []).forEach(function (term) {
						var li = list.querySelector('.catazilo-value[data-id="' + term.id + '"]');
						if (li) {
							li.classList.add('is-new');
							setTimeout(function () { li.classList.remove('is-new'); }, 1600);
						}
					});
					// Cleared so the attribute form does not add them a second time.
					addArea.value = '';
					say(data.message, (data.added || []).length === 0 && (data.failed || []).length > 0);
					refresh();
				}).catch(function (err) {
					say(err.message, true);
				}).then(function () {
					busy(addBtn, false);
				});
			});
		}

		refresh();
	}

	function boot() {
		document.querySelectorAll('[data-catazilo-values]').forEach(function (root) {
			if (root.dataset.cataziloReady) return;
			root.dataset.cataziloReady = '1';
			init(root);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
