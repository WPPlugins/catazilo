/**
 * Catazilo admin scripts.
 *
 * Settings workspace:
 * - The active tab comes from ?tab= and is rendered by PHP in the first
 *   paint. This script never switches tabs on load, so the Dashboard can no
 *   longer flash before the saved tab appears.
 * - Tabs update the URL with history.pushState; Back/Forward restore tabs.
 * - Save Changes posts the whole form with AJAX (nonce + capability checked
 *   on the server). The page is not reloaded and the current tab stays.
 */
(function () {
	'use strict';

	function ready(callback) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', callback);
		} else {
			callback();
		}
	}

	function openFrame(title, button, multiple, onSelect) {
		var frame = wp.media({
			title: title,
			button: { text: button },
			multiple: multiple,
			library: { type: 'image' }
		});
		frame.on('select', function () {
			onSelect(frame.state().get('selection'));
		});
		frame.open();
	}

	function notifyChange(element) {
		if (element) {
			element.dispatchEvent(new Event('change', { bubbles: true }));
		}
	}

	function normalizeHex(value) {
		value = String(value || '').trim();
		if (/^#?[0-9a-fA-F]{3}$/.test(value)) {
			value = value.replace(/^#/, '');
			return '#' + value.split('').map(function (ch) { return ch + ch; }).join('').toUpperCase();
		}
		if (/^#?[0-9a-fA-F]{6}$/.test(value)) {
			return '#' + value.replace(/^#/, '').toUpperCase();
		}
		return null;
	}

	/* ---------------------------------------------------------------------
	 * Color pairs: native picker + editable HEX (only HEX is submitted).
	 * ------------------------------------------------------------------ */
	function initColorPair(pair, messages) {
		var picker = pair.querySelector('.catazilo-color-picker');
		var hex = pair.querySelector('.catazilo-color-hex');
		if (!picker || !hex || pair.dataset.phaReady) {
			return;
		}
		pair.dataset.phaReady = '1';
		var swatch = pair.querySelector('.catazilo-admin-color-swatch');
		var error = pair.querySelector('.catazilo-admin-error');
		var reset = pair.querySelector('[data-catazilo-admin-color-reset]');
		var allowEmpty = hex.hasAttribute('data-allow-empty');
		var invalidText = (messages && messages.hexInvalid) || 'Enter a valid HEX color, such as #2563EB.';

		function isBlank() {
			return allowEmpty && String(hex.value || '').trim() === '';
		}
		function setError(message) {
			hex.setCustomValidity(message || '');
			hex.classList.toggle('catazilo-color-invalid', !!message);
			hex.setAttribute('aria-invalid', message ? 'true' : 'false');
			if (error) {
				error.textContent = message || '';
				error.hidden = !message;
			}
		}
		function sync() {
			if (swatch) {
				swatch.classList.toggle('is-auto', isBlank());
			}
		}

		var initial = normalizeHex(hex.value);
		if (initial) {
			picker.value = initial;
			hex.value = initial;
		} else if (!allowEmpty) {
			hex.value = picker.value.toUpperCase();
		} else {
			hex.value = '';
		}
		sync();

		picker.addEventListener('input', function () {
			hex.value = picker.value.toUpperCase();
			setError('');
			sync();
			hex.dispatchEvent(new Event('input', { bubbles: true }));
		});
		hex.addEventListener('input', function () {
			var valid = normalizeHex(hex.value);
			setError('');
			if (valid) {
				picker.value = valid;
			}
			sync();
		});
		hex.addEventListener('blur', function () {
			var valid = normalizeHex(hex.value);
			if (isBlank()) {
				hex.value = '';
				setError('');
			} else if (valid) {
				if (hex.value !== valid) {
					hex.value = valid;
					hex.dispatchEvent(new Event('input', { bubbles: true }));
				}
				picker.value = valid;
				setError('');
			} else {
				setError(invalidText);
			}
			sync();
		});
		if (reset) {
			reset.addEventListener('click', function () {
				var value = reset.getAttribute('data-catazilo-admin-color-reset') || '';
				hex.value = value;
				if (value) {
					picker.value = value;
				}
				setError('');
				sync();
				hex.dispatchEvent(new Event('input', { bubbles: true }));
			});
		}
		// Re-read after form.reset() (Discard changes).
		pair.addEventListener('pha:refresh', function () {
			var valid = normalizeHex(hex.value);
			if (valid) {
				picker.value = valid;
			}
			setError('');
			sync();
		});
		pair.phaValidate = function () {
			if (isBlank()) {
				hex.value = '';
				setError('');
				return true;
			}
			var valid = normalizeHex(hex.value);
			if (valid) {
				hex.value = valid;
				setError('');
				return true;
			}
			setError(invalidText);
			return false;
		};
	}

	/* ---------------------------------------------------------------------
	 * Settings workspace.
	 * ------------------------------------------------------------------ */
	function initSettingsApp(app) {
		var config = window.cataziloSettings || {};
		var i18n = config.i18n || {};
		var form = app.querySelector('[data-catazilo-admin-form]');
		var tabs = Array.prototype.slice.call(app.querySelectorAll('.catazilo-admin-tab[data-tab]'));
		var panels = Array.prototype.slice.call(app.querySelectorAll('.catazilo-admin-panel[data-panel]'));
		var tabSelect = app.querySelector('.catazilo-admin-tab-select');
		var crumb = app.querySelector('[data-catazilo-admin-crumb]');
		var activeInput = document.getElementById('catazilo-active-tab');
		var toastRegion = app.querySelector('[data-catazilo-admin-toasts]');
		var saveButtons = Array.prototype.slice.call(app.querySelectorAll('[data-catazilo-admin-save]'));
		var discardButton = app.querySelector('[data-catazilo-admin-discard]');
		var saveText = app.querySelector('[data-catazilo-admin-save-text]');
		var current = app.getAttribute('data-active-tab') || 'dashboard';
		var saving = false;
		var snapshot = '';
		var dirty = false;

		function t(key, fallback) {
			return i18n[key] || fallback || '';
		}

		/* ---------- Toasts ---------- */
		function toast(message, type, persistent) {
			if (!toastRegion || !message) {
				return;
			}
			var item = document.createElement('div');
			item.className = 'catazilo-admin-toast' + (type ? ' is-' + type : '');
			item.setAttribute('role', type === 'error' ? 'alert' : 'status');
			var text = document.createElement('span');
			text.className = 'catazilo-admin-toast-text';
			text.textContent = message;
			var close = document.createElement('button');
			close.type = 'button';
			close.className = 'catazilo-admin-toast-close';
			close.setAttribute('aria-label', t('dismiss', 'Dismiss'));
			close.textContent = '\u00d7';
			close.addEventListener('click', function () { item.remove(); });
			item.appendChild(text);
			item.appendChild(close);
			toastRegion.appendChild(item);
			if (!persistent) {
				window.setTimeout(function () { item.remove(); }, 4500);
			}
		}

		/* ---------- Tabs ---------- */
		function tabUrl(name) {
			var url = new URL(window.location.href);
			url.searchParams.set('tab', name);
			url.searchParams.delete('settings-updated');
			return url.toString();
		}

		function activate(name, options) {
			options = options || {};
			if (!panels.some(function (panel) { return panel.getAttribute('data-panel') === name; })) {
				return;
			}
			current = name;
			app.setAttribute('data-active-tab', name);
			if (activeInput) {
				activeInput.value = name;
			}
			tabs.forEach(function (tab) {
				var active = tab.getAttribute('data-tab') === name;
				tab.classList.toggle('is-active', active);
				tab.setAttribute('aria-selected', active ? 'true' : 'false');
				tab.tabIndex = active ? 0 : -1;
				if (active && tab.scrollIntoView && options.scrollTab !== false) {
					tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
				}
			});
			panels.forEach(function (panel) {
				panel.hidden = panel.getAttribute('data-panel') !== name;
				panel.classList.toggle('is-active', !panel.hidden);
			});
			if (tabSelect && tabSelect.value !== name) {
				tabSelect.value = name;
			}
			if (crumb && config.tabs && config.tabs[name]) {
				crumb.textContent = config.tabs[name];
			}
			if (options.push && window.history && window.history.pushState) {
				window.history.pushState({ cataziloTab: name }, '', tabUrl(name));
			}
		}

		tabs.forEach(function (tab, index) {
			tab.addEventListener('click', function (event) {
				// Let modified clicks open a new browser tab normally.
				if (event.metaKey || event.ctrlKey || event.shiftKey || event.button === 1) {
					return;
				}
				event.preventDefault();
				var name = tab.getAttribute('data-tab');
				if (name !== current) {
					activate(name, { push: true });
				}
			});
			tab.addEventListener('keydown', function (event) {
				var next = -1;
				if (event.key === 'ArrowRight') {
					next = (index + 1) % tabs.length;
				} else if (event.key === 'ArrowLeft') {
					next = (index - 1 + tabs.length) % tabs.length;
				} else if (event.key === 'Home') {
					next = 0;
				} else if (event.key === 'End') {
					next = tabs.length - 1;
				}
				if (next >= 0) {
					event.preventDefault();
					tabs[next].focus();
					activate(tabs[next].getAttribute('data-tab'), { push: true });
				}
			});
		});

		app.querySelectorAll('[data-catazilo-admin-tab-link]').forEach(function (link) {
			link.addEventListener('click', function (event) {
				if (event.metaKey || event.ctrlKey || event.shiftKey) {
					return;
				}
				event.preventDefault();
				activate(link.getAttribute('data-catazilo-admin-tab-link'), { push: true });
			});
		});

		if (tabSelect) {
			tabSelect.addEventListener('change', function () {
				activate(tabSelect.value, { push: true });
			});
		}

		// Normalize the address once (adds ?tab=, drops settings-updated) without
		// adding a history entry, so Back leaves the screen as expected.
		if (window.history && window.history.replaceState) {
			window.history.replaceState({ cataziloTab: current }, '', tabUrl(current));
		}
		window.addEventListener('popstate', function (event) {
			var name = event.state && event.state.cataziloTab ? event.state.cataziloTab : new URLSearchParams(window.location.search).get('tab');
			activate(name || 'dashboard', { push: false });
		});

		if (!form) {
			return;
		}

		/* ---------- Dirty state ---------- */
		function serialize() {
			var data = new FormData(form);
			var parts = [];
			data.forEach(function (value, key) {
				if (key === 'catazilo_active_tab' || key === '_wpnonce' || key === '_wp_http_referer' || key === 'option_page' || key === 'action') {
					return;
				}
				parts.push(key + '=' + value);
			});
			return parts.join('&');
		}

		function updateDirty() {
			dirty = serialize() !== snapshot;
			app.classList.toggle('is-dirty', dirty);
			if (saveText) {
				saveText.textContent = dirty ? t('unsaved', 'You have unsaved changes') : t('allSaved', 'All changes saved');
			}
			if (discardButton) {
				discardButton.disabled = !dirty;
			}
		}

		var placeholderInput = document.getElementById('catazilo-placeholder');
		var placeholderPreview = document.getElementById('catazilo-placeholder-preview');
		var placeholderState = null;
		function restorePlaceholder() {
			if (placeholderInput && placeholderState) {
				placeholderInput.value = placeholderState.value;
				if (placeholderPreview) {
					placeholderPreview.innerHTML = placeholderState.html;
				}
			}
		}

		function rememberDefaults() {
			if (placeholderInput) {
				placeholderState = { value: placeholderInput.value, html: placeholderPreview ? placeholderPreview.innerHTML : '' };
			}
			Array.prototype.forEach.call(form.elements, function (el) {
				if (el.type === 'checkbox' || el.type === 'radio') {
					el.defaultChecked = el.checked;
				} else if (el.tagName === 'SELECT') {
					Array.prototype.forEach.call(el.options, function (option) {
						option.defaultSelected = option.selected;
					});
				} else if ('defaultValue' in el && el.type !== 'submit' && el.type !== 'button') {
					el.defaultValue = el.value;
				}
			});
			snapshot = serialize();
			updateDirty();
		}

		form.addEventListener('input', updateDirty);
		form.addEventListener('change', updateDirty);
		window.addEventListener('beforeunload', function (event) {
			if (dirty && !saving) {
				event.preventDefault();
				event.returnValue = t('leave', '');
				return event.returnValue;
			}
		});

		/* ---------- Conditional settings ---------- */
		function fieldValue(key) {
			var inputs = form.querySelectorAll('[name="catazilo_settings[' + key + ']"]');
			var value = '';
			Array.prototype.forEach.call(inputs, function (input) {
				if (input.type === 'checkbox' || input.type === 'radio') {
					if (input.checked) {
						value = input.value;
					}
				} else if (input.type !== 'hidden' || inputs.length === 1) {
					value = input.value;
				}
			});
			return value;
		}

		function applyDependencies() {
			app.querySelectorAll('[data-catazilo-admin-depends]').forEach(function (el) {
				var on = fieldValue(el.getAttribute('data-catazilo-admin-depends')) === '1';
				el.classList.toggle('is-hidden-by-dependency', !on);
			});
			app.querySelectorAll('[data-catazilo-admin-show-when]').forEach(function (el) {
				var rule = el.getAttribute('data-catazilo-admin-show-when').split('=');
				var value = fieldValue(rule[0]);
				var show = rule[0] === 'delete_data_on_uninstall' ? value === '1' : value === rule[1];
				el.classList.toggle('is-hidden-by-dependency', !show);
			});
		}
		form.addEventListener('change', applyDependencies);
		applyDependencies();

		/* ---------- Small live helpers ---------- */
		function slugify(value) {
			return String(value || '').toLowerCase().trim().replace(/[^a-z0-9\-_\s\/]/g, '').replace(/[\s_]+/g, '-').replace(/\/+/g, '/').replace(/^[\/-]+|[\/-]+$/g, '');
		}
		function updateSlugExamples() {
			app.querySelectorAll('[data-catazilo-admin-slug]').forEach(function (input) {
				var example = document.getElementById(input.getAttribute('data-catazilo-admin-example'));
				var target = example && example.querySelector('[data-catazilo-admin-example-slug]');
				if (target) {
					target.textContent = slugify(input.value) || '…';
				}
			});
		}
		app.querySelectorAll('[data-catazilo-admin-slug]').forEach(function (input) {
			input.addEventListener('input', updateSlugExamples);
		});

		function updateRatioPreview() {
			var box = app.querySelector('[data-catazilo-admin-ratio-preview]');
			if (box) {
				box.setAttribute('data-catazilo-admin-ratio-preview', fieldValue('image_ratio') || 'square');
			}
		}
		form.addEventListener('change', function (event) {
			if (event.target && event.target.name === 'catazilo_settings[image_ratio]') {
				updateRatioPreview();
			}
		});

		/* ---------- Site colors live preview ---------- */
		var preview = app.querySelector('[data-catazilo-admin-color-preview]');
		function contrast(hex) {
			var value = normalizeHex(hex);
			if (!value) {
				return '#ffffff';
			}
			var r = parseInt(value.substr(1, 2), 16);
			var g = parseInt(value.substr(3, 2), 16);
			var b = parseInt(value.substr(5, 2), 16);
			return (0.299 * r + 0.587 * g + 0.114 * b) > 170 ? '#171717' : '#ffffff';
		}
		function updatePreview() {
			if (!preview) {
				return;
			}
			var custom = fieldValue('brand_color_mode') === 'custom';
			var accent = custom ? (normalizeHex(fieldValue('brand_custom_accent')) || '#2563EB') : (normalizeHex(preview.getAttribute('data-detected')) || '#666666');
			var hover = custom ? (normalizeHex(fieldValue('brand_custom_hover')) || accent) : accent;
			var bg = normalizeHex(fieldValue('btn_bg')) || accent;
			var text = normalizeHex(fieldValue('btn_text')) || contrast(accent);
			var hoverBg = normalizeHex(fieldValue('btn_hover_bg')) || hover;
			var hoverText = normalizeHex(fieldValue('btn_hover_text')) || contrast(hover);
			var border = normalizeHex(fieldValue('btn_border_color')) || accent;
			function px(key, fallback) {
				var n = parseInt(fieldValue(key), 10);
				return (isNaN(n) ? fallback : Math.max(0, n)) + 'px';
			}
			var style = preview.style;
			style.setProperty('--pcp-accent', accent);
			style.setProperty('--pcp-hover', hover);
			style.setProperty('--pcp-btn-bg', bg);
			style.setProperty('--pcp-btn-text', text);
			style.setProperty('--pcp-btn-hover-bg', hoverBg);
			style.setProperty('--pcp-btn-hover-text', hoverText);
			style.setProperty('--pcp-btn-border', border);
			style.setProperty('--pcp-btn-border-width', px('btn_border_width', 0));
			style.setProperty('--pcp-btn-radius', px('btn_border_radius', 30));
			style.setProperty('--pcp-btn-pad', px('btn_padding_top', 12) + ' ' + px('btn_padding_right', 20) + ' ' + px('btn_padding_bottom', 12) + ' ' + px('btn_padding_left', 20));
			style.setProperty('--pcp-alt-bg', normalizeHex(fieldValue('availability_bg')) || '#FFFFFF');
			style.setProperty('--pcp-alt-text', normalizeHex(fieldValue('availability_text')) || '#1C1C1C');
			var quote = preview.querySelector('[data-pcp-quote]');
			var availability = preview.querySelector('[data-pcp-availability]');
			if (quote) {
				quote.textContent = fieldValue('quote_label') || quote.textContent;
			}
			if (availability) {
				availability.textContent = fieldValue('availability_label') || availability.textContent;
			}
		}
		form.addEventListener('input', updatePreview);
		form.addEventListener('change', updatePreview);

		app.querySelectorAll('[data-catazilo-use-detected]').forEach(function (button) {
			button.addEventListener('click', function () {
				var value = button.getAttribute('data-catazilo-use-detected');
				var hex = document.getElementById('catazilo-admin-brand-custom-accent');
				var custom = document.getElementById('catazilo-admin-brand-color-mode-custom');
				if (!hex || !value) {
					return;
				}
				hex.value = value;
				var pair = hex.closest('[data-catazilo-color-pair]');
				if (pair) {
					pair.dispatchEvent(new Event('pha:refresh'));
				}
				if (custom) {
					custom.checked = true;
					notifyChange(custom);
				}
				hex.dispatchEvent(new Event('input', { bubbles: true }));
				hex.focus();
			});
		});

		/* ---------- Validation ---------- */
		function showFieldError(input, message) {
			var holder = input.closest('.catazilo-admin-field-control, .catazilo-admin-mini-field, .catazilo-admin-color');
			var error = holder ? holder.querySelector('.catazilo-admin-error') : null;
			input.classList.toggle('is-invalid', !!message);
			input.setAttribute('aria-invalid', message ? 'true' : 'false');
			if (error) {
				error.textContent = message || '';
				error.hidden = !message;
				if (message) {
					if (!error.id) {
						error.id = (input.id || 'catazilo-admin-field') + '-error';
					}
					var described = (input.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
					if (described.indexOf(error.id) === -1) {
						described.push(error.id);
						input.setAttribute('aria-describedby', described.join(' '));
					}
				}
			}
		}

		Array.prototype.forEach.call(form.querySelectorAll('.catazilo-admin-input:not(.catazilo-color-hex)'), function (input) {
			input.addEventListener('input', function () {
				if (input.classList.contains('is-invalid') && input.checkValidity()) {
					showFieldError(input, '');
				}
			});
			input.addEventListener('blur', function () {
				if (input.value !== '' && !input.checkValidity()) {
					showFieldError(input, messageFor(input));
				}
			});
		});

		function messageFor(input) {
			if (input.validity.typeMismatch && input.type === 'url') {
				return t('urlInvalid', input.validationMessage);
			}
			if (input.validity.patternMismatch && input.getAttribute('data-catazilo-admin-pattern-msg')) {
				return input.getAttribute('data-catazilo-admin-pattern-msg');
			}
			return input.validationMessage;
		}

		function validate() {
			var firstInvalid = null;
			app.querySelectorAll('[data-catazilo-color-pair]').forEach(function (pair) {
				if (pair.phaValidate && !pair.phaValidate() && !firstInvalid) {
					firstInvalid = pair.querySelector('.catazilo-color-hex');
				}
			});
			Array.prototype.forEach.call(form.elements, function (el) {
				if (!el.willValidate || el.classList.contains('catazilo-color-hex')) {
					return;
				}
				// URLs without a scheme are a common typo: add https:// for the user.
				if (el.type === 'url' && el.value && !/^[a-z][a-z0-9+.\-]*:/i.test(el.value.trim())) {
					el.value = 'https://' + el.value.trim();
				}
				if (!el.checkValidity()) {
					showFieldError(el, messageFor(el));
					if (!firstInvalid) {
						firstInvalid = el;
					}
				} else if (el.classList.contains('is-invalid')) {
					showFieldError(el, '');
				}
			});
			if (firstInvalid) {
				var panel = firstInvalid.closest('[data-panel]');
				if (panel) {
					activate(panel.getAttribute('data-panel'), { push: true });
				}
				var hidden = firstInvalid.closest('.is-hidden-by-dependency');
				if (hidden) {
					hidden.classList.remove('is-hidden-by-dependency');
				}
				firstInvalid.focus();
				toast(t('invalid', 'Please correct the highlighted field before saving.'), 'error');
				return false;
			}
			return true;
		}

		/* ---------- Save ---------- */
		function setBusy(busy) {
			saving = busy;
			saveButtons.forEach(function (button) {
				button.disabled = busy;
				button.classList.toggle('is-busy', busy);
				button.setAttribute('aria-busy', busy ? 'true' : 'false');
			});
			if (busy && saveText) {
				saveText.textContent = t('saving', 'Saving…');
			}
		}

		function applyServerValues(values) {
			if (!values) {
				return;
			}
			Object.keys(values).forEach(function (key) {
				var value = values[key] === null ? '' : String(values[key]);
				var inputs = form.querySelectorAll('[name="catazilo_settings[' + key + ']"]');
				Array.prototype.forEach.call(inputs, function (input) {
					if (input.type === 'checkbox') {
						input.checked = value === '1';
					} else if (input.type === 'radio') {
						input.checked = input.value === value;
					} else if (input.type === 'hidden' && inputs.length > 1) {
						return; // The "0" companion of a checkbox.
					} else if (input.classList.contains('catazilo-color-hex')) {
						// Auto colors stay empty; explicit colors are normalized to upper case.
						if (input.hasAttribute('data-allow-empty') && input.value === '') {
							return;
						}
						if (normalizeHex(value)) {
							input.value = normalizeHex(value);
						}
						var pair = input.closest('[data-catazilo-color-pair]');
						if (pair) {
							pair.dispatchEvent(new Event('pha:refresh'));
						}
					} else if (input.value !== value) {
						input.value = value;
					}
				});
			});
			updateSlugExamples();
		}

		function save() {
			if (saving) {
				return;
			}
			if (!validate()) {
				return;
			}
			if (!dirty) {
				toast(t('noChanges', 'No changes to save.'), 'info');
				return;
			}
			if (!window.fetch || !config.ajaxUrl) {
				form.submit();
				return;
			}
			var body = new FormData(form);
			body.set('action', 'catazilo_save_settings');
			body.set('nonce', config.nonce || '');
			setBusy(true);
			window.fetch(config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			}).then(function (response) {
				return response.json().catch(function () {
					return { success: false, data: { message: t('failed', '') } };
				});
			}).then(function (payload) {
				setBusy(false);
				if (!payload || !payload.success) {
					var message = payload && payload.data && payload.data.message ? payload.data.message : t('failed', '');
					toast(message, 'error', true);
					updateDirty();
					return;
				}
				applyServerValues(payload.data.settings);
				applyDependencies();
				updatePreview();
				rememberDefaults();
				toast(payload.data.message || t('saved', 'Settings saved.'), 'success');
				(payload.data.warnings || []).forEach(function (warning) {
					toast(warning, 'warning', true);
				});
			}).catch(function () {
				setBusy(false);
				updateDirty();
				toast(t('network', ''), 'error', true);
			});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			save();
		});
		// The header Save button sits outside the form (form="…" attribute);
		// it submits the same form and goes through the handler above.
		document.addEventListener('keydown', function (event) {
			if ((event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S') && current !== 'dashboard') {
				event.preventDefault();
				save();
			}
		});

		if (discardButton) {
			discardButton.addEventListener('click', function () {
				form.reset();
				app.querySelectorAll('[data-catazilo-color-pair]').forEach(function (pair) {
					pair.dispatchEvent(new Event('pha:refresh'));
				});
				form.querySelectorAll('.is-invalid').forEach(function (input) {
					showFieldError(input, '');
				});
				// Hidden inputs are not restored by form.reset().
				restorePlaceholder();
				applyDependencies();
				updatePreview();
				updateSlugExamples();
				updateRatioPreview();
				checkCss();
				updateDirty();
			});
		}

		/* ---------- Reset to defaults ---------- */
		var resetButton = app.querySelector('[data-catazilo-admin-reset]');
		if (resetButton) {
			resetButton.addEventListener('click', function () {
				if (saving || !window.confirm(t('confirmReset', 'Restore default settings?'))) {
					return;
				}
				var body = new FormData();
				body.append('action', 'catazilo_reset_settings');
				body.append('nonce', config.nonce || '');
				resetButton.disabled = true;
				window.fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (response) { return response.json(); })
					.then(function (payload) {
						if (!payload || !payload.success) {
							resetButton.disabled = false;
							toast(payload && payload.data && payload.data.message ? payload.data.message : t('failed', ''), 'error', true);
							return;
						}
						dirty = false;
						toast(t('resetDone', 'Defaults restored.'), 'success', true);
						window.location.href = tabUrl(current);
					})
					.catch(function () {
						resetButton.disabled = false;
						toast(t('network', ''), 'error', true);
					});
			});
		}

		/* ---------- Copy to clipboard ---------- */
		function copyText(text) {
			if (navigator.clipboard && window.isSecureContext) {
				return navigator.clipboard.writeText(text);
			}
			return new Promise(function (resolve, reject) {
				var area = document.createElement('textarea');
				area.value = text;
				area.setAttribute('readonly', '');
				area.style.position = 'fixed';
				area.style.opacity = '0';
				document.body.appendChild(area);
				area.select();
				var ok = false;
				try {
					ok = document.execCommand('copy');
				} catch (e) {
					ok = false;
				}
				area.remove();
				if (ok) {
					resolve();
				} else {
					reject();
				}
			});
		}
		app.querySelectorAll('[data-catazilo-admin-copy]').forEach(function (button) {
			button.addEventListener('click', function () {
				copyText(button.getAttribute('data-catazilo-admin-copy')).then(function () {
					button.classList.add('is-copied');
					toast(t('copied', 'Copied.'), 'success');
					window.setTimeout(function () { button.classList.remove('is-copied'); }, 1500);
				}, function () {
					toast(t('copyFailed', 'Copy failed.'), 'error');
				});
			});
		});

		/* ---------- Search ---------- */
		var searchInput = app.querySelector('#catazilo-admin-search-input');
		var results = app.querySelector('#catazilo-admin-search-results');
		var index = [];
		function textOf(el) {
			return el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
		}
		function buildIndex() {
			index = [];
			app.querySelectorAll('.catazilo-admin-panel').forEach(function (panel) {
				var tab = panel.getAttribute('data-panel');
				var tabLabel = config.tabs && config.tabs[tab] ? config.tabs[tab] : tab;
				panel.querySelectorAll('.catazilo-admin-card').forEach(function (card) {
					var title = textOf(card.querySelector('.catazilo-admin-card-title'));
					if (title) {
						index.push({ el: card, label: title, tab: tab, tabLabel: tabLabel, haystack: (title + ' ' + textOf(card.querySelector('.catazilo-admin-card-desc'))).toLowerCase() });
					}
				});
				panel.querySelectorAll('[data-catazilo-admin-field], .catazilo-admin-color').forEach(function (field) {
					var label = textOf(field.querySelector('.catazilo-admin-field-label label, .catazilo-admin-label-text, .catazilo-admin-switch-label, .catazilo-admin-color-label, .catazilo-admin-mini-field > label, code'));
					if (!label) {
						var card = field.closest('.catazilo-admin-card');
						label = textOf(card && card.querySelector('.catazilo-admin-card-title'));
					}
					if (!label) {
						return;
					}
					var help = textOf(field.querySelector('.catazilo-admin-help, .catazilo-admin-switch-desc'));
					index.push({ el: field, label: label, tab: tab, tabLabel: tabLabel, haystack: (label + ' ' + help + ' ' + (field.getAttribute('data-catazilo-admin-keywords') || '')).toLowerCase() });
				});
			});
		}
		function closeResults() {
			if (results) {
				results.hidden = true;
				results.innerHTML = '';
			}
			if (searchInput) {
				searchInput.setAttribute('aria-expanded', 'false');
				searchInput.removeAttribute('aria-activedescendant');
			}
		}
		function goTo(item) {
			closeResults();
			activate(item.tab, { push: true });
			var hidden = item.el.closest('.is-hidden-by-dependency');
			var target = hidden || item.el;
			target.scrollIntoView({ behavior: 'smooth', block: 'center' });
			target.classList.remove('is-search-hit');
			void target.offsetWidth;
			target.classList.add('is-search-hit');
			var focusable = item.el.querySelector('input:not([type=hidden]), select, textarea, button');
			if (focusable) {
				window.setTimeout(function () { focusable.focus({ preventScroll: true }); }, 300);
			}
		}
		var matches = [];
		var activeResult = -1;
		function renderResults(query) {
			if (!results) {
				return;
			}
			var terms = query.toLowerCase().split(/\s+/).filter(Boolean);
			if (!terms.length) {
				closeResults();
				return;
			}
			var seen = {};
			matches = index.filter(function (item) {
				var key = item.tab + '|' + item.label;
				if (seen[key]) {
					return false;
				}
				var ok = terms.every(function (term) { return item.haystack.indexOf(term) !== -1; });
				if (ok) {
					seen[key] = true;
				}
				return ok;
			}).slice(0, 12);
			activeResult = -1;
			results.innerHTML = '';
			if (!matches.length) {
				var empty = document.createElement('li');
				empty.className = 'catazilo-admin-search-empty';
				empty.textContent = t('noResults', 'No settings match your search.');
				results.appendChild(empty);
			}
			matches.forEach(function (item, i) {
				var li = document.createElement('li');
				var button = document.createElement('button');
				button.type = 'button';
				button.className = 'catazilo-admin-search-result';
				button.id = 'catazilo-admin-search-result-' + i;
				button.setAttribute('role', 'option');
				button.setAttribute('aria-selected', 'false');
				button.tabIndex = -1;
				var strong = document.createElement('strong');
				strong.textContent = item.label;
				var span = document.createElement('span');
				span.textContent = item.tabLabel;
				button.appendChild(strong);
				button.appendChild(span);
				button.addEventListener('mousedown', function (event) { event.preventDefault(); });
				button.addEventListener('click', function () { goTo(item); });
				li.appendChild(button);
				results.appendChild(li);
			});
			results.hidden = false;
			searchInput.setAttribute('aria-expanded', 'true');
		}
		function highlight(i) {
			var buttons = results.querySelectorAll('.catazilo-admin-search-result');
			buttons.forEach(function (button, n) {
				button.setAttribute('aria-selected', n === i ? 'true' : 'false');
			});
			activeResult = i;
			if (buttons[i]) {
				searchInput.setAttribute('aria-activedescendant', buttons[i].id);
				buttons[i].scrollIntoView({ block: 'nearest' });
			}
		}
		if (searchInput && results) {
			searchInput.addEventListener('focus', function () {
				if (!index.length) {
					buildIndex();
				}
			});
			searchInput.addEventListener('input', function () {
				if (!index.length) {
					buildIndex();
				}
				renderResults(searchInput.value);
			});
			searchInput.addEventListener('keydown', function (event) {
				if (results.hidden) {
					return;
				}
				if (event.key === 'ArrowDown' && matches.length) {
					event.preventDefault();
					highlight((activeResult + 1) % matches.length);
				} else if (event.key === 'ArrowUp' && matches.length) {
					event.preventDefault();
					highlight((activeResult - 1 + matches.length) % matches.length);
				} else if (event.key === 'Enter') {
					event.preventDefault();
					if (matches[activeResult >= 0 ? activeResult : 0]) {
						goTo(matches[activeResult >= 0 ? activeResult : 0]);
					}
				} else if (event.key === 'Escape') {
					closeResults();
				}
			});
			searchInput.addEventListener('blur', function () {
				window.setTimeout(closeResults, 120);
			});
		}

		/* ---------- Start ---------- */
		updatePreview();
		updateSlugExamples();
		rememberDefaults();
	}

	ready(function () {
		var longSlot = document.getElementById('catazilo-long-editor-slot');
		var contentEditor = document.getElementById('postdivrich');
		if (longSlot && contentEditor) {
			longSlot.appendChild(contentEditor);
		}

		var messages = window.cataziloSettings && window.cataziloSettings.i18n ? window.cataziloSettings.i18n : {};
		document.querySelectorAll('[data-catazilo-color-pair]').forEach(function (pair) {
			initColorPair(pair, messages);
		});

		var app = document.querySelector('[data-catazilo-app]');
		if (app) {
			initSettingsApp(app);
		}

		// Confirmation for destructive links (dashboard "Trash").
		document.querySelectorAll('[data-catazilo-admin-confirm]').forEach(function (link) {
			link.addEventListener('click', function (event) {
				if (!window.confirm(link.getAttribute('data-catazilo-admin-confirm'))) {
					event.preventDefault();
				}
			});
		});

		document.querySelectorAll('.catazilo-select-image').forEach(function (button) {
			button.addEventListener('click', function (event) {
				event.preventDefault();
				if (!window.wp || !wp.media || !window.cataziloAdmin) {
					return;
				}
				openFrame(cataziloAdmin.chooseImage, cataziloAdmin.useImage, false, function (selection) {
					var attachment = selection.first().toJSON();
					var target = document.getElementById(button.getAttribute('data-target') || 'catazilo-category-image-id');
					var preview = document.getElementById(button.getAttribute('data-preview') || 'catazilo-term-image');
					if (target) {
						target.value = attachment.id;
						notifyChange(target);
					}
					if (preview) {
						var thumb = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
						preview.replaceChildren();
						var image = document.createElement('img');
						image.src = thumb;
						image.alt = '';
						preview.appendChild(image);
					}
				});
			});
		});

		document.querySelectorAll('.catazilo-clear-image').forEach(function (button) {
			button.addEventListener('click', function (event) {
				event.preventDefault();
				var target = document.getElementById(button.getAttribute('data-target') || 'catazilo-category-image-id');
				var preview = document.getElementById(button.getAttribute('data-preview') || 'catazilo-term-image');
				if (target) {
					target.value = '';
					notifyChange(target);
				}
				if (preview) {
					preview.replaceChildren();
					var fallback = button.getAttribute('data-default-src');
					if (fallback) {
						var image = document.createElement('img');
						image.src = fallback;
						image.alt = '';
						preview.appendChild(image);
					}
				}
			});
		});

		// Import processing: batches run automatically with a progress
		// bar; the no-JavaScript button stays as a fallback.
		var importRun = document.getElementById('catazilo-import-run');
		if (importRun && window.cataziloAdmin && window.fetch) {
			var bar = importRun.querySelector('[data-import-bar]');
			var barText = importRun.querySelector('[data-import-progress]');
			var counters = importRun.querySelectorAll('[data-import-count]');
			var fallback = importRun.querySelector('[data-import-fallback]');
			var paused = importRun.querySelector('[data-import-paused]');
			var total = parseInt(importRun.getAttribute('data-total'), 10) || 0;
			var retries = 0;
			if (fallback) fallback.hidden = true;
			var runBatch = function () {
				var body = new window.FormData();
				body.append('action', 'catazilo_import_batch');
				body.append('nonce', cataziloAdmin.importNonce);
				window.fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (response) { return response.json(); })
					.then(function (payload) {
						if (!payload || !payload.success) throw new Error('batch');
						var state = payload.data || {};
						retries = 0;
						if (state.busy) { window.setTimeout(runBatch, 1500); return; }
						var done = parseInt(state.processed, 10) || 0;
						var pct = total ? Math.min(100, Math.round(done / total * 100)) : (state.done ? 100 : 0);
						if (bar) { bar.value = pct; }
						if (barText) barText.textContent = done + ' / ' + total + ' (' + pct + '%)';
						counters.forEach(function (el) { el.textContent = String(state[el.getAttribute('data-import-count')] || 0); });
						if (state.done) { window.location.href = importRun.getAttribute('data-summary-url'); }
						else { runBatch(); }
					})
					.catch(function () {
						if (retries++ < 2) { window.setTimeout(runBatch, 2000); return; }
						if (paused) paused.hidden = false;
						if (fallback) fallback.hidden = false;
					});
			};
			runBatch();
		}
	});

	if (window.wp && wp.domReady && wp.plugins && wp.element && wp.data) {
		wp.domReady(function () {
			var editor = wp.data.select('core/editor');
			if (!editor || !editor.getCurrentPostType || editor.getCurrentPostType() !== ((window.cataziloAdmin && window.cataziloAdmin.postType) || 'catazilo_product')) {
				return;
			}
			if (wp.data.dispatch('core/edit-post') && wp.data.dispatch('core/edit-post').removeEditorPanel) {
				wp.data.dispatch('core/edit-post').removeEditorPanel('post-excerpt');
			}

			var Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
			if (!Panel) {
				return;
			}
			var el = wp.element.createElement;
			var Textarea = wp.components.TextareaControl;

			function ExcerptPanel() {
				var excerpt = wp.data.useSelect(function (select) {
					return select('core/editor').getEditedPostAttribute('excerpt') || '';
				}, []);
				return el(
					Panel,
					{
						name: 'catazilo-short-description',
						title: 'Product Short Description',
						className: 'catazilo-excerpt-panel'
					},
					el(Textarea, {
						label: 'Product Short Description',
						value: excerpt,
						onChange: function (value) {
							wp.data.dispatch('core/editor').editPost({ excerpt: value });
						},
						help: 'Shown separately on the product page. This uses the WordPress excerpt.'
					})
				);
			}

			wp.plugins.registerPlugin('catazilo-short-description', { render: ExcerptPanel });
		});
	}
})();
