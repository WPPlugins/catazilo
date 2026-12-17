/**
 * Catazilo — Settings → Shortcode Generator.
 * Builds a [catazilo] shortcode from the controls and shows a live preview
 * with the real number of matching published products.
 *
 * Restriction groups (brand, category, tag, every attribute) are multi-select
 * dropdowns with checkboxes. Selected values are written as term slugs,
 * comma-separated: values in one group match any of them (OR), different
 * groups must all match (AND). Generator controls have no name attribute, so
 * they are never submitted with the settings form.
 */
(function () {
	'use strict';

	function normalize(text) {
		return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}

	// One dropdown with checkboxes, search, Select all / Clear selected.
	function MultiSelect(root, onChange) {
		this.root = root;
		this.key = root.getAttribute('data-sg-group');
		this.label = root.getAttribute('data-group-label') || this.key;
		this.allLabel = root.getAttribute('data-all-label') || '';
		this.trigger = root.querySelector('.catazilo-admin-ms-trigger');
		this.pop = root.querySelector('.catazilo-admin-ms-pop');
		this.valueEl = root.querySelector('[data-ms-value]');
		this.badge = root.querySelector('[data-ms-badge]');
		this.countEl = root.querySelector('[data-ms-count]');
		this.search = root.querySelector('.catazilo-admin-ms-search');
		this.empty = root.querySelector('.catazilo-admin-ms-empty');
		this.boxes = Array.prototype.slice.call(root.querySelectorAll('.catazilo-admin-ms-list input[type="checkbox"]'));
		this.onChange = onChange;
		this.bind();
		this.render();
	}

	MultiSelect.prototype.selected = function () {
		return this.boxes.filter(function (box) { return box.checked; });
	};

	MultiSelect.prototype.values = function () {
		var seen = {};
		return this.selected().map(function (box) { return box.value; }).filter(function (v) {
			if (!v || seen[v]) return false;
			seen[v] = true;
			return true;
		});
	};

	MultiSelect.prototype.names = function () {
		return this.selected().map(function (box) { return box.getAttribute('data-label') || box.value; });
	};

	MultiSelect.prototype.visibleBoxes = function () {
		return this.boxes.filter(function (box) { return !box.closest('li').hidden; });
	};

	MultiSelect.prototype.render = function () {
		var names = this.names();
		var n = names.length;
		this.root.classList.toggle('has-value', n > 0);
		if (this.valueEl) {
			this.valueEl.textContent = n === 0 ? this.allLabel : (n <= 2 ? names.join(', ') : names.slice(0, 2).join(', ') + ' +' + (n - 2));
		}
		if (this.badge) {
			this.badge.hidden = n === 0;
			this.badge.textContent = String(n);
		}
		if (this.countEl) {
			this.countEl.textContent = n ? n + ' / ' + this.boxes.length : '';
		}
		this.boxes.forEach(function (box) {
			box.closest('li').classList.toggle('is-checked', box.checked);
		});
	};

	MultiSelect.prototype.open = function () {
		if (!this.pop.hidden) return;
		if (MultiSelect.current && MultiSelect.current !== this) MultiSelect.current.close(false);
		MultiSelect.current = this;
		this.pop.hidden = false;
		this.trigger.setAttribute('aria-expanded', 'true');
		this.root.classList.add('is-open');
		this.position();
		var first = this.search || this.visibleBoxes()[0];
		if (first) first.focus();
	};

	MultiSelect.prototype.close = function (returnFocus) {
		if (this.pop.hidden) return;
		this.pop.hidden = true;
		this.trigger.setAttribute('aria-expanded', 'false');
		this.root.classList.remove('is-open', 'opens-up', 'opens-left');
		if (MultiSelect.current === this) MultiSelect.current = null;
		if (returnFocus) this.trigger.focus();
	};

	// Opens upward or aligns right when there is no room below / to the right.
	MultiSelect.prototype.position = function () {
		this.root.classList.remove('opens-up', 'opens-left');
		var rect = this.pop.getBoundingClientRect();
		if (rect.bottom > window.innerHeight - 8 && this.root.getBoundingClientRect().top > rect.height + 16) {
			this.root.classList.add('opens-up');
		}
		if (rect.right > document.documentElement.clientWidth - 8) {
			this.root.classList.add('opens-left');
		}
	};

	MultiSelect.prototype.clear = function () {
		this.boxes.forEach(function (box) { box.checked = false; });
		this.render();
		this.onChange();
	};

	MultiSelect.prototype.setValue = function (value, checked) {
		this.boxes.forEach(function (box) {
			if (box.value === value) box.checked = checked;
		});
		this.render();
		this.onChange();
	};

	MultiSelect.prototype.bind = function () {
		var self = this;
		this.trigger.addEventListener('click', function () {
			if (self.pop.hidden) self.open(); else self.close(false);
		});
		this.trigger.addEventListener('keydown', function (event) {
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				self.open();
			}
		});
		this.pop.addEventListener('change', function (event) {
			if (event.target.matches('.catazilo-admin-ms-list input')) {
				self.render();
				self.onChange();
			}
		});
		var all = this.root.querySelector('[data-ms-all]');
		var clear = this.root.querySelector('[data-ms-clear]');
		if (all) {
			all.addEventListener('click', function () {
				// Only the values currently shown by the search are selected.
				self.visibleBoxes().forEach(function (box) { box.checked = true; });
				self.render();
				self.onChange();
			});
		}
		if (clear) {
			clear.addEventListener('click', function () { self.clear(); });
		}
		if (this.search) {
			this.search.addEventListener('input', function () {
				var q = normalize(self.search.value.trim());
				var shown = 0;
				self.boxes.forEach(function (box) {
					var li = box.closest('li');
					var match = !q || (li.getAttribute('data-name') || '').indexOf(q) !== -1;
					li.hidden = !match;
					if (match) shown++;
				});
				if (self.empty) self.empty.hidden = shown > 0;
			});
		}
		this.pop.addEventListener('keydown', function (event) {
			if (event.key === 'Escape') {
				event.preventDefault();
				event.stopPropagation();
				self.close(true);
				return;
			}
			if (event.key === 'Enter' && event.target === self.search) {
				event.preventDefault();
				return;
			}
			if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
			var list = self.visibleBoxes();
			if (!list.length) return;
			event.preventDefault();
			var i = list.indexOf(document.activeElement);
			var next = event.key === 'ArrowDown' ? (i < 0 ? 0 : Math.min(list.length - 1, i + 1)) : (i <= 0 ? -1 : i - 1);
			if (next < 0) {
				if (self.search) self.search.focus();
				return;
			}
			list[next].focus();
		});
		// Leaving the dropdown with Tab closes it.
		this.root.addEventListener('focusout', function (event) {
			if (!self.pop.hidden && event.relatedTarget && !self.root.contains(event.relatedTarget)) {
				self.close(false);
			}
		});
	};

	MultiSelect.current = null;

	document.addEventListener('mousedown', function (event) {
		var cur = MultiSelect.current;
		if (cur && !cur.root.contains(event.target)) cur.close(false);
	});
	window.addEventListener('resize', function () {
		if (MultiSelect.current) MultiSelect.current.position();
	});

	function init(root) {
		var code = root.querySelector('[data-sg-code]');
		var copy = root.querySelector('[data-sg-copy]');
		var summary = root.querySelector('[data-sg-summary]');
		var count = root.querySelector('[data-sg-count]');
		var miniGrid = root.querySelector('[data-sg-mini-grid]');
		var mini = root.querySelector('[data-sg-mini]');
		var nonce = root.querySelector('[data-sg-nonce]');
		var chips = root.querySelector('[data-sg-chips]');
		var cfg = window.cataziloGenerator || {};
		var t = cfg.i18n || {};
		var timer = null;
		var pending = null;
		var defaultWidth = (root.getAttribute('data-default-width') || '1280') + 'px';
		var groups = [];

		function field(name) { return root.querySelector('[data-sg="' + name + '"]'); }
		function val(name) {
			var el = field(name);
			if (!el) return '';
			if (el.type === 'checkbox') return el.checked ? 'yes' : 'no';
			return String(el.value || '').trim();
		}
		function attrs() {
			var a = {};
			// Restrictions first, in the order the groups are shown. Each key
			// appears once; values are unique term slugs.
			groups.forEach(function (group) {
				var values = group.values();
				if (values.length && !Object.prototype.hasOwnProperty.call(a, group.key)) {
					a[group.key] = values.join(',');
				}
			});
			a.filters = val('filters');
			var limit = parseInt(val('limit'), 10);
			if (limit > 0) a.limit = String(Math.min(100, limit));
			var cols = parseInt(val('columns'), 10);
			if (cols > 0) a.columns = String(Math.min(6, cols));
			if (val('layout')) a.layout = val('layout');
			if (val('orderby')) { a.orderby = val('orderby'); a.order = val('order') || 'ASC'; }
			if (val('container') === 'full') a.container = 'full';
			else if (val('max_width') && val('max_width') !== defaultWidth) a.max_width = val('max_width');
			if (val('pagination') === 'no') a.pagination = 'no';
			return a;
		}
		function shortcode(a) {
			var parts = ['catazilo'];
			Object.keys(a).forEach(function (k) {
				// Shortcode attribute values cannot contain quotes or brackets.
				parts.push(k + '="' + String(a[k]).replace(/["\[\]<>]/g, '') + '"');
			});
			return '[' + parts.join(' ') + ']';
		}
		function li(text) { var el = document.createElement('li'); el.textContent = text; return el; }

		function renderChips() {
			if (!chips) return;
			chips.replaceChildren();
			var any = false;
			groups.forEach(function (group) {
				group.selected().forEach(function (box) {
					any = true;
					var chip = document.createElement('button');
					chip.type = 'button';
					chip.className = 'catazilo-admin-sg-chip';
					var name = box.getAttribute('data-label') || box.value;
					chip.setAttribute('aria-label', (chips.getAttribute('data-remove-label') || 'Remove %1$s: %2$s').replace('%1$s', group.label).replace('%2$s', name));
					var g = document.createElement('span');
					g.className = 'catazilo-admin-sg-chip-group';
					g.textContent = group.label + ':';
					var v = document.createElement('span');
					v.textContent = name;
					var x = document.createElement('span');
					x.className = 'catazilo-admin-sg-chip-x';
					x.setAttribute('aria-hidden', 'true');
					x.textContent = '×';
					chip.appendChild(g);
					chip.appendChild(v);
					chip.appendChild(x);
					chip.addEventListener('click', function () {
						group.setValue(box.value, false);
						var nextChip = chips.querySelector('.catazilo-admin-sg-chip');
						if (nextChip) nextChip.focus(); else group.trigger.focus();
					});
					chips.appendChild(chip);
				});
			});
			if (any) {
				var clearAll = document.createElement('button');
				clearAll.type = 'button';
				clearAll.className = 'catazilo-admin-sg-chip-clear';
				clearAll.textContent = chips.getAttribute('data-clear-label') || 'Clear all';
				clearAll.addEventListener('click', function () {
					groups.forEach(function (group) {
						group.boxes.forEach(function (box) { box.checked = false; });
						group.render();
					});
					render();
					if (groups[0]) groups[0].trigger.focus();
				});
				chips.appendChild(clearAll);
			}
			chips.hidden = !any;
		}

		function render() {
			var a = attrs();
			var sc = shortcode(a);
			code.textContent = sc;
			if (copy) copy.setAttribute('data-catazilo-admin-copy', sc);

			summary.replaceChildren();
			var scope = [];
			groups.forEach(function (group) {
				var names = group.names();
				if (names.length) scope.push(group.label + ': ' + names.join(', '));
			});
			summary.appendChild(li(scope.length ? (t.only || 'Only') + ' ' + scope.join(' · ') : (t.all || 'All published products')));
			summary.appendChild(li((a.filters === 'yes' ? (t.filtersOn || 'Filter sidebar on the left') : (t.filtersOff || 'No filter sidebar; products use the full width'))));
			var cols = parseInt(a.columns || '3', 10);
			summary.appendChild(li((t.grid || '%1$s per page, %2$s columns on desktop').replace('%1$s', a.limit || (t.defaultLimit || 'default')).replace('%2$s', String(cols))));
			summary.appendChild(li(a.container === 'full' ? (t.full || 'Full width') : (t.boxed || 'Boxed, centered, maximum %s').replace('%s', a.max_width || defaultWidth)));
			if (a.pagination === 'no') summary.appendChild(li(t.noPages || 'No pagination'));

			mini.classList.toggle('no-filters', a.filters !== 'yes');
			miniGrid.style.setProperty('--sg-cols', String(cols));
			miniGrid.replaceChildren();
			for (var i = 0; i < cols * 2; i++) miniGrid.appendChild(document.createElement('span'));

			renderChips();

			if (timer) clearTimeout(timer);
			timer = setTimeout(function () { fetchCount(a); }, 300);
		}
		function fetchCount(a) {
			if (!cfg.ajaxUrl || !nonce) return;
			if (pending) pending.abort();
			pending = new AbortController();
			var body = new FormData();
			body.append('action', 'catazilo_hub_preview');
			body.append('nonce', nonce.value);
			Object.keys(a).forEach(function (k) { body.append('atts[' + k + ']', a[k]); });
			count.textContent = t.counting || '';
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body, signal: pending.signal })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) throw new Error();
					var n = res.data.total;
					count.textContent = n === 1 ? (t.one || '1 matching published product') : (t.many || '%d matching published products').replace('%d', String(n));
					count.classList.toggle('is-empty', n === 0);
				})
				.catch(function (e) { if (e && e.name === 'AbortError') return; count.textContent = ''; });
		}

		root.querySelectorAll('[data-catazilo-admin-ms]').forEach(function (el) {
			groups.push(new MultiSelect(el, render));
		});

		// Group checkboxes report through MultiSelect; other controls here.
		function onControl(event) {
			if (event.target.closest('[data-catazilo-admin-ms]')) return;
			render();
		}
		root.addEventListener('input', onControl);
		root.addEventListener('change', onControl);
		var container = field('container');
		var width = field('max_width');
		function syncWidth() { if (width) width.disabled = container && container.value === 'full'; }
		if (container) container.addEventListener('change', syncWidth);
		syncWidth();
		render();
	}

	function boot() {
		document.querySelectorAll('[data-catazilo-admin-sg]').forEach(function (el) {
			if (el.dataset.ready) return;
			el.dataset.ready = '1';
			init(el);
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
	else boot();
})();
