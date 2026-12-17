/** Catazilo: auto-detect the active site's actual accent color. */
(function () {
  'use strict';
  // Generic theme tokens used by a range of block and classic themes.
  var TOKENS = [
    '--theme-accent',
    '--theme-primary-color', '--color-accent', '--color-primary', '--accent-color',
    '--primary-color', '--brand-primary', '--brand-color', '--wp--preset--color--accent',
    '--wp--preset--color--accent-1', '--wp--preset--color--primary',
  ];

  function rgb(value) {
    var probe = document.createElement('span');
    probe.style.color = value;
    if (!probe.style.color) return null;
    probe.style.position = 'absolute';
    probe.style.visibility = 'hidden';
    document.body.appendChild(probe);
    var computed = getComputedStyle(probe).color;
    probe.remove();
    var parts = computed.match(/rgba?\(\s*([\d.]+)[, ]+([\d.]+)[, ]+([\d.]+)/i);
    return parts ? [Number(parts[1]), Number(parts[2]), Number(parts[3])] : null;
  }
  function isAccent(c) {
    if (!c) return false;
    var max = Math.max.apply(null, c), min = Math.min.apply(null, c);
    return max - min >= 28 && max > 55 && min < 245;
  }
  function pick() {
    var elements = [document.documentElement, document.body];
    for (var i = 0; i < TOKENS.length; i++) {
      for (var j = 0; j < elements.length; j++) {
        var val = getComputedStyle(elements[j]).getPropertyValue(TOKENS[i]).trim();
        if (val && isAccent(rgb(val))) return val;
      }
    }
    // Some classic themes use a button background instead of CSS custom properties.
    var selectors = [
      '.site-header .button', '.site-header .wp-block-button__link',
      'header .button-primary', 'header .button', '.header .button',
      'header a[class*="cta"]',
      'header a[class*="button"]', '.wp-block-button__link',
      'a.button-primary'
    ];
    for (var k = 0; k < selectors.length; k++) {
      var node = document.querySelector(selectors[k]);
      if (!node) continue;
      var val2 = getComputedStyle(node).backgroundColor;
      if (isAccent(rgb(val2))) return val2;
    }
    return null;
  }
  function apply() {
    if (!document.body) return;
    var color = pick();
    if (!color) return; // Preserve PHP/theme fallback rather than guessing a brand.
    var components = rgb(color);
    if (!components) return;
    var contrast = (components[0] * 0.299 + components[1] * 0.587 + components[2] * 0.114) > 170 ? '#171717' : '#ffffff';
    var hover = 'color-mix(in srgb, ' + color + ' 85%, black)';
    var root = document.documentElement.style;
    var flags = window.cataziloColorFlags || {};
    function isExplicit(name) { return flags[name] === 1 || flags[name] === '1'; }
    var values = {
      '--catazilo-accent': color,
      '--catazilo-accent-hover': hover,
      '--catazilo-accent-contrast': contrast,
      // Light accents are darkened for small text and the white checkbox tick.
      '--catazilo-accent-strong': contrast === '#171717' ? 'color-mix(in srgb, ' + color + ' 45%, black)' : color,
      '--catazilo-quote-bg': color,
      '--catazilo-quote-text': contrast,
      '--catazilo-btn-bg': color,
      '--catazilo-btn-color': contrast,
      '--catazilo-btn-hover-bg': hover,
      '--catazilo-btn-hover-color': contrast,
      '--catazilo-btn-border-color': color
    };
    var protectedKeys = {
      '--catazilo-quote-bg': 'btn-bg',
      '--catazilo-quote-text': 'btn-text',
      '--catazilo-btn-bg': 'btn-bg',
      '--catazilo-btn-color': 'btn-text',
      '--catazilo-btn-hover-bg': 'btn-hover-bg',
      '--catazilo-btn-hover-color': 'btn-hover-text',
      '--catazilo-btn-border-color': 'btn-border-color'
    };
    Object.keys(values).forEach(function (key) {
      if (protectedKeys[key] && isExplicit(protectedKeys[key])) return;
      root.setProperty(key, values[key]);
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', apply, {once: true});
  } else { apply(); }
})();
