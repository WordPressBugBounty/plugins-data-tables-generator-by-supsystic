/*
 * Supsystic pricing component: licence switch (no jQuery). The Personal / Multi-site / Agency tabs show the plugin's
 * "1 Year" and "Lifetime" cards for that tier and switch the Bundle block under them to the same tier.
 * Tiers: 1 = 1 site, 5 = up to 5 sites, 100 = up to 100 sites.
 * Sync API (every component on the page, and any other block that listens):
 *   window.supPrSetTier(5);                                              // set the tier from code
 *   document.dispatchEvent(new CustomEvent('sup:tier', { detail: 5 }));  // the same, as an event
 * A tab click fires 'sup:tier' too, so a separate Bundle block (bundle-matrix) on the page follows.
 * Safe to load more than once; call window.supPrInit() after inserting a component with AJAX.
 */
(function () {
  'use strict';
  if (window.supPrSetTier) return;
  var emitting = false;

  function norm(t) {
    t = parseInt(t, 10);
    return t === 5 || t === 100 ? t : 1;
  }

  function apply(root, tier) {
    tier = norm(tier);
    root.setAttribute('data-tier', String(tier));
    var tabs = root.querySelectorAll('[data-sup-pr-tier]');
    for (var i = 0; i < tabs.length; i++) {
      var on = norm(tabs[i].getAttribute('data-sup-pr-tier')) === tier;
      tabs[i].classList.toggle('is-active', on);
      tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
    }
    var panels = root.querySelectorAll('[data-sup-pr-panel]');
    for (var j = 0; j < panels.length; j++) {
      panels[j].hidden = norm(panels[j].getAttribute('data-sup-pr-panel')) !== tier;
    }
  }

  function setAll(tier) {
    var roots = document.querySelectorAll('.sup-pr');
    for (var i = 0; i < roots.length; i++) apply(roots[i], tier);
  }

  window.supPrSetTier = function (tier) {
    setAll(tier);
  };

  window.supPrInit = function () {
    var roots = document.querySelectorAll('.sup-pr');
    for (var i = 0; i < roots.length; i++) apply(roots[i], roots[i].getAttribute('data-tier') || 1);
  };

  document.addEventListener('click', function (e) {
    var tab = e.target && e.target.closest ? e.target.closest('.sup-pr [data-sup-pr-tier]') : null;
    if (!tab) return;
    var tier = norm(tab.getAttribute('data-sup-pr-tier'));
    setAll(tier);
    emitting = true;
    try {
      document.dispatchEvent(new CustomEvent('sup:tier', { detail: tier }));
    } finally {
      emitting = false;
    }
  });

  /* keyboard: arrow keys move between the licence tabs */
  document.addEventListener('keydown', function (e) {
    var tab = e.target && e.target.closest ? e.target.closest('.sup-pr [data-sup-pr-tier]') : null;
    if (!tab || (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft')) return;
    var all = Array.prototype.slice.call(tab.parentNode.querySelectorAll('[data-sup-pr-tier]'));
    var next = all[(all.indexOf(tab) + (e.key === 'ArrowRight' ? 1 : all.length - 1)) % all.length];
    e.preventDefault();
    next.focus();
    next.click();
  });

  document.addEventListener('sup:tier', function (e) {
    if (emitting) return;
    setAll(e && e.detail);
  });

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.supPrInit);
  else window.supPrInit();
})();
