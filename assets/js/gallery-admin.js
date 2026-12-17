/**
 * Catazilo — product gallery manager in the product editor.
 *
 * The hidden #catazilo-gallery-ids field (comma-separated attachment IDs,
 * in display order) is the only thing saved; the list is a view of it.
 * Removing an image only removes its ID from this product's gallery: the
 * attachment itself is never touched.
 */
(function ($) {
	'use strict';

	var cfg = window.cataziloGallery || {};
	var GRIP = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
	var CROSS = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';

	function text(key, fallback) {
		return cfg[key] || fallback;
	}

	function format(template, values) {
		return String(template).replace(/%(\d)\$[sd]/g, function (match, n) {
			var v = values[Number(n) - 1];
			return v === undefined ? match : String(v);
		});
	}

	$(function () {
		var manager = $('[data-catazilo-gallery-manager]').first();
		var list = $('#catazilo-gallery-list');
		var field = $('#catazilo-gallery-ids');
		if (!manager.length || !list.length || !field.length || manager.data('cataziloReady')) {
			return;
		}
		manager.data('cataziloReady', 1);
		var count = manager.find('[data-catazilo-gallery-count]');
		var status = manager.find('[data-catazilo-gallery-status]');

		function items() {
			return list.children('.catazilo-gallery-admin-item');
		}

		function announce(message) {
			status.text('');
			window.setTimeout(function () { status.text(message); }, 30);
		}

		// Keeps the field, numbering, labels and roving tabindex in step.
		function sync() {
			var all = items();
			var total = all.length;
			var ids = [];
			var hasFocusStop = false;
			all.each(function (i) {
				var item = $(this);
				ids.push(String(item.data('id')));
				item.find('.catazilo-gallery-position').text(String(i + 1));
				var name = item.attr('data-name');
				item.attr('aria-label', name
					? format(text('itemLabel', 'Image %1$d of %2$d: %3$s'), [i + 1, total, name])
					: format(text('itemMissing', 'Image %1$d of %2$d: missing file (ID %3$d)'), [i + 1, total, item.data('id')]));
				if (item.attr('tabindex') === '0') {
					if (hasFocusStop) {
						item.attr('tabindex', '-1');
					}
					hasFocusStop = true;
				}
			});
			if (!hasFocusStop && total) {
				all.first().attr('tabindex', '0');
			}
			field.val(ids.join(','));
			manager.toggleClass('is-empty', total === 0);
			count.text(total === 0 ? '' : (total === 1 ? text('countOne', '1 image') : format(text('countMany', '%1$d images'), [total])));
		}

		function focusItem(item) {
			if (!item || !item.length) {
				return;
			}
			items().attr('tabindex', '-1').removeClass('is-selected');
			item.attr('tabindex', '0').addClass('is-selected');
			item[0].focus();
		}

		function buildItem(attachment) {
			var sizes = attachment.sizes || {};
			var thumb = (sizes.medium || sizes.thumbnail || {}).url || attachment.url;
			var name = attachment.title || attachment.filename || '';
			var item = $('<li>', {
				'class': 'catazilo-gallery-admin-item is-new',
				'data-id': attachment.id,
				'data-name': name,
				tabindex: '-1'
			});
			var frame = $('<span>', { 'class': 'catazilo-gallery-frame' });
			frame.append($('<img>', { alt: '', draggable: 'false', src: thumb, loading: 'lazy' }));
			item.append(frame);
			item.append($('<span>', { 'class': 'catazilo-gallery-handle', 'aria-hidden': 'true' }).html(GRIP));
			item.append($('<span>', { 'class': 'catazilo-gallery-position', 'aria-hidden': 'true' }));
			item.append($('<button>', {
				type: 'button',
				'class': 'catazilo-remove-gallery',
				tabindex: '-1',
				'aria-label': text('removeLabel', 'Remove from this gallery (the file stays in the Media Library)'),
				title: text('remove', 'Remove from gallery')
			}).html(CROSS));
			window.setTimeout(function () { item.removeClass('is-new'); }, 400);
			return item;
		}

		function removeItem(item) {
			var next = item.next('.catazilo-gallery-admin-item');
			if (!next.length) {
				next = item.prev('.catazilo-gallery-admin-item');
			}
			item.remove();
			sync();
			announce(text('removed', 'Image removed from the gallery. The file is still in the Media Library.'));
			if (next.length) {
				focusItem(next);
			} else {
				$('#catazilo-add-gallery').trigger('focus');
			}
		}

		function move(item, direction) {
			if (direction < 0) {
				var prev = item.prev('.catazilo-gallery-admin-item');
				if (!prev.length) {
					return;
				}
				item.insertBefore(prev);
			} else {
				var after = item.next('.catazilo-gallery-admin-item');
				if (!after.length) {
					return;
				}
				item.insertAfter(after);
			}
			sync();
			focusItem(item);
			announce(format(text('moved', 'Moved to position %1$d of %2$d.'), [item.index() + 1, items().length]));
		}

		if ($.fn.sortable) {
			list.sortable({
				items: '> .catazilo-gallery-admin-item',
				cancel: '.catazilo-remove-gallery',
				placeholder: 'catazilo-gallery-placeholder',
				forcePlaceholderSize: true,
				tolerance: 'pointer',
				cursor: 'grabbing',
				opacity: 0.92,
				start: function (event, ui) {
					manager.addClass('is-sorting');
					ui.item.addClass('is-dragging');
				},
				stop: function (event, ui) {
					manager.removeClass('is-sorting');
					ui.item.removeClass('is-dragging');
				},
				update: function (event, ui) {
					sync();
					announce(format(text('moved', 'Moved to position %1$d of %2$d.'), [ui.item.index() + 1, items().length]));
				}
			});
		}

		list.on('click', '.catazilo-remove-gallery', function (event) {
			event.preventDefault();
			event.stopPropagation();
			removeItem($(this).closest('.catazilo-gallery-admin-item'));
		});

		list.on('click', '.catazilo-gallery-admin-item', function () {
			focusItem($(this));
		});

		list.on('keydown', '.catazilo-gallery-admin-item', function (event) {
			var item = $(this);
			var key = event.key;
			if (event.target !== this) {
				return;
			}
			if (key === 'Delete' || key === 'Backspace') {
				event.preventDefault();
				removeItem(item);
			} else if ((key === 'ArrowLeft' || key === 'ArrowUp' || key === 'ArrowRight' || key === 'ArrowDown') && event.shiftKey) {
				event.preventDefault();
				move(item, key === 'ArrowLeft' || key === 'ArrowUp' ? -1 : 1);
			} else if (key === 'ArrowLeft' || key === 'ArrowUp') {
				event.preventDefault();
				focusItem(item.prev('.catazilo-gallery-admin-item'));
			} else if (key === 'ArrowRight' || key === 'ArrowDown') {
				event.preventDefault();
				focusItem(item.next('.catazilo-gallery-admin-item'));
			} else if (key === 'Home') {
				event.preventDefault();
				focusItem(items().first());
			} else if (key === 'End') {
				event.preventDefault();
				focusItem(items().last());
			}
		});

		list.on('focusout', '.catazilo-gallery-admin-item', function (event) {
			if (!list[0].contains(event.relatedTarget)) {
				items().removeClass('is-selected');
			}
		});

		var frame;
		$('#catazilo-add-gallery').on('click', function (event) {
			event.preventDefault();
			if (!window.wp || !wp.media) {
				return;
			}
			if (frame) {
				frame.open();
				return;
			}
			frame = wp.media({
				title: text('title', 'Add gallery images'),
				button: { text: text('button', 'Add to gallery') },
				multiple: 'add',
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var added = 0;
				var skipped = 0;
				frame.state().get('selection').each(function (attachment) {
					var data = attachment.toJSON();
					if (!data || !data.id) {
						return;
					}
					// Duplicates are ignored: an image is in a gallery at most once.
					if (list.children('[data-id="' + Number(data.id) + '"]').length) {
						skipped++;
						return;
					}
					list.append(buildItem(data));
					added++;
				});
				frame.state().get('selection').reset();
				sync();
				var message = format(text('added', '%1$d image(s) added.'), [added]);
				if (skipped) {
					message += ' ' + format(text('skipped', '%1$d already in the gallery.'), [skipped]);
				}
				announce(message);
			});
			frame.open();
		});

		sync();
	});
})(jQuery);
