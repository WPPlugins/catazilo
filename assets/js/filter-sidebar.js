/**
 * Catazilo — catalog filters.
 *
 * Every catalog on the page (.catazilo-archive: the product archive or a
 * [catazilo] shortcode) is initialized once and keeps its own state, so
 * several shortcodes on one page never share filters, pagination or sorting.
 *
 * - Archive pages refresh by fetching the archive address (history aware).
 * - Shortcode instances refresh through admin-ajax with their signed scope.
 * - Filter groups show a fixed number of complete rows with View More /
 *   View Less; only one group is expanded at a time.
 * - The filter panel has one scroll area with a native, color-configurable
 *   scrollbar (styled in frontend.css).
 */
(function () {
  'use strict';

  var supportsPopover = typeof HTMLElement !== 'undefined' && HTMLElement.prototype.hasOwnProperty('showPopover');
  var lockCount = 0;
  var PARAMS = ['cz_q', 'cz_sku', 'cz_cat', 'cz_tag', 'cz_brand', 'cz_category', 'cz_attr', 'orderby', 'cz_category_form', 'cz_instance', 'cz_page'];

  function isPluginParam(name) {
    return PARAMS.some(function (n) { return name === n || name.indexOf(n + '[') === 0; });
  }

  function setScrollLock(on) {
    var root = document.documentElement;
    if (on) {
      if (lockCount++ === 0) {
        var gap = window.innerWidth - root.clientWidth;
        root.style.setProperty('--catazilo-scrollbar-gap', gap > 0 ? gap + 'px' : '0px');
        root.classList.add('catazilo-scroll-locked');
      }
    } else if (lockCount > 0 && --lockCount === 0) {
      root.classList.remove('catazilo-scroll-locked');
      root.style.removeProperty('--catazilo-scrollbar-gap');
    }
  }

  /**
   * Height of a fixed or sticky site header, below the WordPress admin bar.
   * @return {number}
   */
  function stickyHeaderHeight() {
    var bar = document.getElementById('wpadminbar');
    var barHeight = bar && getComputedStyle(bar).position === 'fixed' ? bar.getBoundingClientRect().height : 0;
    var bottom = barHeight;
    document.querySelectorAll('header, header > *, [role="banner"], #masthead, .site-header, .elementor-sticky--active, .wp-block-template-part').forEach(function (el) {
      if (el.closest('.catazilo-archive, #wpadminbar')) return;
      var cs = getComputedStyle(el);
      if ((cs.position !== 'fixed' && cs.position !== 'sticky') || cs.display === 'none' || cs.visibility === 'hidden') return;
      var r = el.getBoundingClientRect();
      if (r.height <= 0 || r.height > window.innerHeight * 0.5 || r.width < window.innerWidth * 0.5) return;
      var edge;
      if (cs.position === 'fixed') {
        if (r.top > barHeight + 2) return;
        edge = r.bottom;
      } else {
        var top = parseFloat(cs.top);
        if (isNaN(top)) return;
        // Above its sticky position means its parent ended and it is leaving.
        edge = r.top < top - 1 ? r.bottom : top + r.height;
      }
      if (edge > bottom) bottom = edge;
    });
    return Math.max(0, Math.ceil(bottom - barHeight));
  }

  /* ---------------------------------------------------------------------
   * One catalog instance.
   * ------------------------------------------------------------------- */
  function initCatalog(archive) {
    if (archive.dataset.cataziloReady) return;
    archive.dataset.cataziloReady = '1';

    var isHub = archive.hasAttribute('data-catazilo-hub');
    var controller = null;
    var searchTimer = null;
    var currentRequest = '';
    var locked = false;
    var expanded = null; // data-group key of the expanded filter group
    var mobileToggle = archive.querySelector(':scope > .catazilo-mobile-filter-toggle');

    // Archive template ships a large icon; use the compact three-line icon everywhere.
    if (mobileToggle && mobileToggle.querySelector('.catazilo-filter-icon')) {
      var icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      icon.setAttribute('viewBox', '0 0 20 20');
      icon.setAttribute('width', '18');
      icon.setAttribute('height', '18');
      icon.setAttribute('aria-hidden', 'true');
      icon.setAttribute('fill', 'none');
      icon.setAttribute('stroke', 'currentColor');
      icon.setAttribute('stroke-width', '1.8');
      var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', 'M3 5h14M5.5 10h9M8 15h4');
      path.setAttribute('stroke-linecap', 'round');
      icon.appendChild(path);
      var label = document.createTextNode(' ' + (mobileToggle.textContent || '').trim());
      mobileToggle.replaceChildren(icon, label);
    }
    if (supportsPopover) archive.classList.add('has-popover');

    function sidebar() { return archive.querySelector('.catazilo-shop-body > .catazilo-sidebar'); }
    function form() { return archive.querySelector('.catazilo-shop-body .catazilo-toolbar'); }
    function isDrawerMode() { return !!(mobileToggle && getComputedStyle(mobileToggle).display !== 'none'); }
    function prepareSidebar(el) {
      if (!el || !supportsPopover || el.dataset.cataziloPopover) return;
      el.dataset.cataziloPopover = '1';
      el.setAttribute('popover', 'manual');
    }
    function setLock(on) {
      if (on === locked) return;
      locked = on;
      setScrollLock(on);
    }
    function setMobileFilters(open, keepFocus) {
      var panel = sidebar();
      open = !!open && isDrawerMode();
      archive.classList.toggle('catazilo-mobile-filters-open', open);
      if (mobileToggle) mobileToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (panel && supportsPopover) {
        prepareSidebar(panel);
        try {
          if (open && !panel.matches(':popover-open')) panel.showPopover();
          if (!open && panel.matches(':popover-open')) panel.hidePopover();
        } catch (e) { /* not connected */ }
      }
      setLock(open);
      if (keepFocus) return;
      if (open) {
        var close = panel && panel.querySelector('.catazilo-mobile-filter-close');
        if (close) close.focus({ preventScroll: true });
      } else if (mobileToggle && panel && panel.contains(document.activeElement) && isDrawerMode()) {
        mobileToggle.focus({ preventScroll: true });
      }
    }

    /* View More / View Less -------------------------------------------- */
    function groupButton(group) { return group.querySelector(':scope > .catazilo-view-more'); }
    function updateHiddenNote(group) {
      var note = group.querySelector(':scope > .catazilo-hidden-selected');
      if (!note) return;
      var hiddenChecked = group.classList.contains('is-expanded') ? 0 : group.querySelectorAll('.catazilo-check.is-extra input:checked').length;
      if (hiddenChecked > 0) {
        var tpl = hiddenChecked === 1 ? note.getAttribute('data-template-one') : note.getAttribute('data-template-many');
        note.textContent = (tpl || '%d').replace('%d', String(hiddenChecked));
        note.hidden = false;
      } else {
        note.hidden = true;
      }
    }
    function setGroupExpanded(group, open) {
      var btn = groupButton(group);
      if (!btn) return;
      var active = document.activeElement;
      group.classList.toggle('is-expanded', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      var text = btn.querySelector('.catazilo-view-more-text');
      if (text) text.textContent = open ? btn.getAttribute('data-less') : btn.getAttribute('data-more');
      // Never leave keyboard focus on a row that just became hidden.
      if (!open && active && group.contains(active) && active.closest('.catazilo-check.is-extra')) btn.focus({ preventScroll: true });
      updateHiddenNote(group);
    }
    function groups() { return Array.prototype.slice.call(archive.querySelectorAll('.catazilo-shop-body .catazilo-filter-group')); }
    function applyExpanded() {
      groups().forEach(function (g) { setGroupExpanded(g, expanded !== null && g.getAttribute('data-group') === expanded); });
    }
    function readInitialExpanded() {
      var open = archive.querySelector('.catazilo-shop-body .catazilo-filter-group.is-expanded');
      expanded = open ? open.getAttribute('data-group') : null;
      applyExpanded();
    }

    /* Requests ----------------------------------------------------------- */
    function serializeForm(f) {
      var params = new URLSearchParams();
      new FormData(f).forEach(function (value, key) {
        if (typeof value === 'string' && (value !== '' || key === 'cz_category_form')) params.append(key, value);
      });
      return params;
    }
    function activeParams() {
      var f = form();
      var params = new URLSearchParams();
      if (f) serializeForm(f).forEach(function (v, k) { if (isPluginParam(k)) params.append(k, v); });
      var sort = archive.querySelector('.catazilo-sort select[name="orderby"]');
      if (sort && sort.value) params.set('orderby', sort.value);
      return params;
    }
    function archiveUrl() {
      var f = form();
      return f && f.action ? f.action : window.location.href;
    }
    function pageRequestUrl(baseUrl, params) {
      var u = new URL(baseUrl, window.location.href);
      Array.from(u.searchParams.keys()).forEach(function (k) { if (isPluginParam(k)) u.searchParams.delete(k); });
      params.forEach(function (v, k) { u.searchParams.append(k, v); });
      return u.toString();
    }
    function hubRequestUrl(params, page) {
      var u = new URL(archive.getAttribute('data-hub-endpoint'), window.location.href);
      u.searchParams.set('action', 'catazilo_hub');
      u.searchParams.set('instance', archive.getAttribute('data-catazilo-hub'));
      u.searchParams.set('config', archive.getAttribute('data-hub-config'));
      u.searchParams.set('sig', archive.getAttribute('data-hub-sig'));
      u.searchParams.set('page_url', archive.getAttribute('data-page-url') || window.location.href);
      params.forEach(function (v, k) { if (k !== 'cz_instance' && k !== 'cz_category_form') u.searchParams.append(k, v); });
      if (page && page > 1) u.searchParams.set('cz_page', String(page));
      return u.toString();
    }
    function hubFallbackUrl(params, page) {
      var u = new URL(archive.getAttribute('data-page-url') || window.location.href, window.location.href);
      u.searchParams.set('cz_instance', archive.getAttribute('data-catazilo-hub'));
      params.forEach(function (v, k) { if (k !== 'cz_instance') u.searchParams.append(k, v); });
      if (page && page > 1) u.searchParams.set('cz_page', String(page));
      u.hash = archive.id;
      return u.toString();
    }
    function cleanUrl(raw) {
      var u = new URL(raw, window.location.href);
      Array.from(u.searchParams.keys()).forEach(function (k) { if (isPluginParam(k)) u.searchParams.delete(k); });
      return u.pathname + u.search + u.hash;
    }
    function paramsFromUrl(url) {
      var active = new URLSearchParams();
      new URL(url, window.location.href).searchParams.forEach(function (v, k) { if (isPluginParam(k)) active.append(k, v); });
      return active;
    }
    function setBusy(state) {
      archive.classList.toggle('catazilo-is-loading', state);
      archive.setAttribute('aria-busy', state ? 'true' : 'false');
    }

    function swapBody(html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var nextArchive = isHub ? doc.querySelector('[data-catazilo-hub]') : doc.querySelector('.catazilo-archive');
      var nextBody = nextArchive && nextArchive.querySelector('.catazilo-shop-body');
      var oldBody = archive.querySelector(':scope > .catazilo-shop-body');
      if (!nextBody || !oldBody) throw new Error('Expected catalog markup was not found');
      if (isHub && nextArchive.getAttribute('data-hub-config')) {
        archive.setAttribute('data-hub-config', nextArchive.getAttribute('data-hub-config'));
        archive.setAttribute('data-hub-sig', nextArchive.getAttribute('data-hub-sig'));
      }
      // DOMParser parses with scripting disabled, so <noscript> content would
      // become live markup (its no-JS style shows every option). Drop it.
      nextBody.querySelectorAll('noscript').forEach(function (n) { n.remove(); });
      oldBody.replaceWith(document.importNode(nextBody, true));
    }

    /**
     * Refresh the catalog body.
     * @param {Object} req {url, fallback, history, reset}
     */
    function display(req) {
      if (searchTimer) { clearTimeout(searchTimer); searchTimer = null; }
      if (controller) controller.abort();
      controller = new AbortController();
      var requestUrl = req.url;
      currentRequest = requestUrl;
      setBusy(true);
      return fetch(requestUrl, { method: 'GET', cache: 'no-store', credentials: 'same-origin', signal: controller.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { if (!r.ok) throw new Error('Request failed: ' + r.status); return isHub ? r.json() : r.text(); })
        .then(function (payload) {
          if (currentRequest !== requestUrl) return;
          var html = payload;
          if (isHub) {
            if (!payload || !payload.success || !payload.data) throw new Error('Catalog refresh failed');
            html = payload.data.html;
          }
          var activeSearch = document.activeElement;
          var restoreSearch = activeSearch && activeSearch.matches && archive.contains(activeSearch) && activeSearch.matches('.catazilo-toolbar input[name="cz_q"]');
          var cursor = restoreSearch ? activeSearch.selectionStart : null;
          var oldSidebar = sidebar();
          var oldRow = oldSidebar ? oldSidebar.querySelector('.catazilo-toolbar-row') : null;
          var oldForm = oldSidebar ? oldSidebar.querySelector('.catazilo-sidebar-form') : null;
          var rowPosition = !req.reset && oldRow ? oldRow.scrollTop : 0;
          var formPosition = !req.reset && oldForm ? oldForm.scrollTop : 0;
          var drawerWasOpen = archive.classList.contains('catazilo-mobile-filters-open');

          swapBody(html);
          prepareSidebar(sidebar());
          if (req.reset) expanded = null;
          applyExpanded();
          if (drawerWasOpen && !req.reset) setMobileFilters(true, true);
          if (restoreSearch) {
            var nextInput = archive.querySelector('.catazilo-toolbar input[name="cz_q"]');
            if (nextInput) {
              nextInput.focus({ preventScroll: true });
              if (typeof cursor === 'number') nextInput.setSelectionRange(cursor, cursor);
            }
          }
          var panel = sidebar();
          if (panel && !req.reset) {
            var row = panel.querySelector('.catazilo-toolbar-row');
            var f = panel.querySelector('.catazilo-sidebar-form');
            if (row) row.scrollTop = rowPosition;
            if (f) f.scrollTop = formPosition;
          }
          if (req.history && !isHub) {
            var state = Object.assign({}, history.state || {});
            if (req.reset) delete state.cataziloAjax;
            else state.cataziloAjax = requestUrl;
            history.pushState(state, '', cleanUrl(req.reset ? requestUrl : window.location.href));
          }
          if (req.reset) setMobileFilters(false);
          if (req.scrollToTop) {
            var top = archive.getBoundingClientRect().top;
            if (top < 0) archive.scrollIntoView({ block: 'start', behavior: 'smooth' });
          }
          archive.dispatchEvent(new CustomEvent('catazilo:updated', { bubbles: true }));
        })
        .catch(function (error) {
          if (error.name === 'AbortError' || currentRequest !== requestUrl) return;
          console.error('Catazilo: catalog update failed', error);
          // Native, server-rendered filtering remains available.
          window.location.assign(req.fallback || requestUrl);
        })
        .finally(function () { if (currentRequest === requestUrl) setBusy(false); });
    }

    function refresh(params, opts) {
      opts = opts || {};
      if (isHub) {
        display({ url: hubRequestUrl(params, opts.page), fallback: hubFallbackUrl(params, opts.page), reset: opts.reset, scrollToTop: opts.scrollToTop });
      } else {
        var url = pageRequestUrl(opts.base || archiveUrl(), params);
        display({ url: url, fallback: url, history: true, reset: opts.reset, scrollToTop: opts.scrollToTop });
      }
    }

    /* History (archive pages only) --------------------------------------- */
    if (!isHub) {
      var initialAddress = window.location.href;
      var initial = paramsFromUrl(initialAddress);
      if (initial.toString() || !history.state || !history.state.cataziloAjax) {
        history.replaceState(Object.assign({}, history.state || {}, { cataziloAjax: initialAddress }), '', cleanUrl(initialAddress));
      } else if (performance.getEntriesByType) {
        var nav = performance.getEntriesByType('navigation')[0];
        if (nav && (nav.type === 'reload' || nav.type === 'back_forward') && history.state.cataziloAjax !== initialAddress) {
          display({ url: history.state.cataziloAjax, fallback: history.state.cataziloAjax });
        }
      }
      window.addEventListener('popstate', function (event) {
        var target = event.state && event.state.cataziloAjax ? event.state.cataziloAjax : archiveUrl();
        display({ url: target, fallback: target });
      });
    }

    /* Events ------------------------------------------------------------- */
    archive.addEventListener('input', function (event) {
      var field = event.target;
      if (!field || !field.matches || !field.matches('.catazilo-toolbar input[name="cz_q"]')) return;
      if (searchTimer) clearTimeout(searchTimer);
      var query = field.value;
      var run = function () {
        var params = activeParams();
        if (query.trim()) params.set('cz_q', query.trim());
        else params.delete('cz_q');
        refresh(params);
      };
      if (!query.trim()) run();
      else searchTimer = setTimeout(run, 400);
    });

    archive.addEventListener('change', function (event) {
      var input = event.target;
      if (!input || !input.matches) return;
      var f = input.closest('form');
      if (f && f.matches('.catazilo-toolbar')) {
        if (input.matches('input[type="checkbox"]')) {
          var row = input.closest('.catazilo-check');
          if (row) row.classList.toggle('is-selected', input.checked);
          if (input.checked && input.matches('[name="cz_category[]"]')) {
            f.querySelectorAll('input[type="checkbox"][name="cz_category[]"]').forEach(function (other) { if (other !== input) other.checked = false; });
          }
          var group = input.closest('.catazilo-filter-group');
          if (group) updateHiddenNote(group);
          refresh(activeParams());
        } else if (input.matches('select')) {
          refresh(activeParams());
        }
      } else if (f && f.matches('.catazilo-sort') && input.matches('select[name="orderby"]')) {
        var params = activeParams();
        params.set('orderby', input.value);
        refresh(params);
      }
    });

    archive.addEventListener('submit', function (event) {
      var f = event.target;
      if (!f.matches('.catazilo-toolbar, .catazilo-sort')) return;
      event.preventDefault();
      refresh(activeParams());
    });

    archive.addEventListener('click', function (event) {
      var target = event.target;
      if (!target || !target.closest) return;

      var more = target.closest('.catazilo-view-more');
      if (more && archive.contains(more)) {
        event.preventDefault();
        var group = more.closest('.catazilo-filter-group');
        var open = more.getAttribute('aria-expanded') !== 'true';
        expanded = open ? group.getAttribute('data-group') : null;
        // Accordion: opening one group closes every other group.
        applyExpanded();
        return;
      }

      var reset = target.closest('.catazilo-reset');
      if (reset && archive.contains(reset)) {
        event.preventDefault();
        event.stopPropagation();
        var f = form();
        if (f) {
          f.querySelectorAll('input[type="checkbox"]').forEach(function (i) { i.checked = false; });
          f.querySelectorAll('input[type="search"], input[type="text"]').forEach(function (i) { i.value = ''; });
        }
        setMobileFilters(false);
        if (isHub) {
          refresh(new URLSearchParams(), { reset: true });
        } else {
          var base = new URL(reset.getAttribute('data-reset-url') || archiveUrl(), window.location.origin);
          base.search = '';
          base.hash = '';
          display({ url: base.toString(), fallback: base.toString(), history: true, reset: true });
        }
        return;
      }

      if (target.closest('.catazilo-mobile-filter-toggle') && archive.contains(target)) { event.preventDefault(); setMobileFilters(true); return; }
      if (target.closest('.catazilo-mobile-filter-close, .catazilo-mobile-filter-backdrop')) { event.preventDefault(); setMobileFilters(false); return; }

      var pageLink = target.closest('.catazilo-pagination a');
      if (pageLink && archive.contains(pageLink)) {
        event.preventDefault();
        if (isHub) {
          var page = parseInt(new URL(pageLink.href, window.location.href).searchParams.get('cz_page') || '1', 10);
          refresh(activeParams(), { page: page, scrollToTop: true });
        } else {
          refresh(activeParams(), { base: pageLink.href, scrollToTop: true });
        }
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && archive.classList.contains('catazilo-mobile-filters-open')) setMobileFilters(false);
    });
    // A manual popover has no light dismiss: close on a click outside the drawer.
    document.addEventListener('pointerdown', function (event) {
      if (!archive.classList.contains('catazilo-mobile-filters-open')) return;
      var panel = sidebar();
      if (!panel || (mobileToggle && mobileToggle.contains(event.target))) return;
      var outside = !panel.contains(event.target);
      if (!outside && event.target === panel) {
        var r = panel.getBoundingClientRect();
        outside = event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
      }
      if (outside) setMobileFilters(false);
    });
    window.addEventListener('resize', function () {
      if (archive.classList.contains('catazilo-mobile-filters-open') && !isDrawerMode()) setMobileFilters(false);
      scheduleHeaderSync();
    });

    /* Keep the desktop panel, and its sticky search, below a sticky theme
     * header. A value saved in Settings always wins over detection. */
    var headerFrame = 0;
    function syncHeaderOffset() {
      headerFrame = 0;
      var saved = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--catazilo-sticky-offset')) || 0;
      if (saved > 0 || isDrawerMode()) {
        archive.style.removeProperty('--catazilo-sticky-offset');
      } else {
        var next = stickyHeaderHeight() + 'px';
        if (archive.style.getPropertyValue('--catazilo-sticky-offset') !== next) {
          archive.style.setProperty('--catazilo-sticky-offset', next);
        }
      }
    }
    function scheduleHeaderSync() {
      // A timer, not an animation frame: it also runs in background tabs, so
      // the offset is already right when the visitor returns.
      if (!headerFrame) headerFrame = setTimeout(syncHeaderOffset, 60);
    }
    window.addEventListener('scroll', scheduleHeaderSync, { passive: true });
    window.addEventListener('load', scheduleHeaderSync);

    prepareSidebar(sidebar());
    readInitialExpanded();
    syncHeaderOffset();
  }

  function boot() {
    document.documentElement.classList.add('catazilo-js');
    document.querySelectorAll('.catazilo-archive').forEach(initCatalog);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
