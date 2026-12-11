/* Rabeti brand carousel — non-blocking, native scrolling controls. */
(function () {
  'use strict';
  function init() {
    var root = document.querySelector('[data-r6-brand-showcase]');
    if (!root || root.dataset.brandCarouselReady === '1') return;
    var viewport = root.querySelector('[data-brand-viewport]');
    var track = root.querySelector('[data-brand-track]');
    var prev = root.querySelector('[data-brand-prev]');
    var next = root.querySelector('[data-brand-next]');
    if (!viewport || !track) return;
    root.dataset.brandCarouselReady = '1';
    viewport.style.direction = 'ltr';
    track.style.direction = 'ltr';
    track.style.flexDirection = 'row';
    Array.prototype.forEach.call(track.children, function (card) { card.style.direction = 'rtl'; });

    function cards() { return Array.prototype.filter.call(track.children, function (card) { return card.dataset.brandClone !== '1'; }); }
    function stepSize() {
      var first = cards()[0];
      if (!first) return viewport.clientWidth;
      var style = window.getComputedStyle(track);
      var gap = parseFloat(style.columnGap || style.gap) || 16;
      return Math.max(1, first.getBoundingClientRect().width + gap);
    }
    function update() {
      var max = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
      if (prev) prev.disabled = viewport.scrollLeft <= 2;
      if (next) next.disabled = viewport.scrollLeft >= max - 2;
      if (prev) prev.hidden = max <= 2;
      if (next) next.hidden = max <= 2;
    }
    function move(direction, event) {
      if (event) { event.preventDefault(); event.stopPropagation(); }
      viewport.scrollBy({ left: direction * stepSize(), behavior: window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
    if (prev) prev.addEventListener('click', function (event) { move(-1, event); });
    if (next) next.addEventListener('click', function (event) { move(1, event); });
    viewport.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update, { passive: true });
    if (window.ResizeObserver) {
      var observer = new ResizeObserver(update);
      observer.observe(viewport);
      observer.observe(track);
    }
    update();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
