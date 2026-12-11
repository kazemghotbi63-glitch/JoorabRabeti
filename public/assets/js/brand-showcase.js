/* Rabeti brand carousel — smooth, accessible and looping auto-scroll. */
(function () {
  'use strict';

  function init() {
    var root = document.querySelector('[data-r6-brand-showcase]');
    if (!root || root.dataset.brandCarouselReady === '1' || root.classList.contains('is-grid')) return;

    var viewport = root.querySelector('[data-brand-viewport]');
    var track = root.querySelector('[data-brand-track]');
    var prev = root.querySelector('[data-brand-prev]');
    var next = root.querySelector('[data-brand-next]');
    if (!viewport || !track) return;

    var originals = Array.prototype.slice.call(track.children).filter(function (card) {
      return card.dataset.brandClone !== '1';
    });
    if (originals.length < 2) return;

    root.dataset.brandCarouselReady = '1';
    viewport.style.direction = 'ltr';
    track.style.direction = 'ltr';
    track.style.flexDirection = 'row';
    originals.forEach(function (card) { card.style.direction = 'rtl'; });

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var loopWidth = 0;
    var stepWidth = 0;
    var autoTimer = null;
    var normalizeTimer = null;
    var paused = false;
    var resizeObserver = null;
    var programmaticUntil = 0;
    var manualScrollTimer = null;

    function measure() {
      var first = originals[0];
      var firstClone = track.querySelector('[data-brand-clone="first"]');
      if (!first || !firstClone) return;
      var clones = track.querySelectorAll('[data-brand-clone]');
      clones.forEach(function (clone) { clone.style.display = ''; });
      loopWidth = firstClone.getBoundingClientRect().left - first.getBoundingClientRect().left;
      var style = window.getComputedStyle(track);
      var gap = parseFloat(style.columnGap || style.gap) || 16;
      stepWidth = Math.max(1, first.getBoundingClientRect().width + gap);
      var hasOverflow = loopWidth > viewport.clientWidth + 2;
      if (!hasOverflow) clones.forEach(function (clone) { clone.style.display = 'none'; });
      root.classList.toggle('has-overflow', hasOverflow);
      if (prev) { prev.hidden = !hasOverflow; prev.disabled = !hasOverflow; }
      if (next) { next.hidden = !hasOverflow; next.disabled = !hasOverflow; }
      if (!hasOverflow) stopAuto();
      else if (!paused && !reducedMotion) scheduleAuto();
    }

    function normalizeLoop() {
      if (!loopWidth) return;
      while (viewport.scrollLeft >= loopWidth) viewport.scrollLeft -= loopWidth;
      while (viewport.scrollLeft < 0) viewport.scrollLeft += loopWidth;
    }

    function settleAfterMove() {
      window.clearTimeout(normalizeTimer);
      normalizeTimer = window.setTimeout(function () {
        normalizeLoop();
      }, 720);
    }

    function move(direction, event) {
      if (event) {
        event.preventDefault();
        event.stopPropagation();
        pauseForInteraction();
      }
      if (!stepWidth || loopWidth <= viewport.clientWidth + 2) return;
      if (direction < 0 && viewport.scrollLeft < stepWidth - 2) {
        viewport.scrollLeft += loopWidth;
      }
      programmaticUntil = Date.now() + 900;
      viewport.scrollBy({
        left: direction * stepWidth,
        behavior: reducedMotion ? 'auto' : 'smooth'
      });
      settleAfterMove();
    }

    function stopAuto() {
      if (autoTimer) window.clearTimeout(autoTimer);
      autoTimer = null;
    }

    function scheduleAuto() {
      stopAuto();
      if (paused || reducedMotion || document.hidden || loopWidth <= viewport.clientWidth + 2) return;
      autoTimer = window.setTimeout(function () {
        move(1, null);
        scheduleAuto();
      }, 3000);
    }

    function pause() {
      paused = true;
      stopAuto();
    }

    function resume() {
      paused = false;
      scheduleAuto();
    }

    var interactionTimer = null;
    function pauseForInteraction() {
      pause();
      window.clearTimeout(interactionTimer);
      interactionTimer = window.setTimeout(function () {
        if (!root.matches(':hover') && !root.contains(document.activeElement)) resume();
      }, 4500);
    }

    // Duplicate the full track once. When the scroll crosses the original
    // sequence boundary, normalize by one sequence width with no visible jump.
    for (var copyIndex = 0; copyIndex < 2; copyIndex++) {
      originals.forEach(function (card, index) {
        var clone = card.cloneNode(true);
        clone.dataset.brandClone = copyIndex === 0 && index === 0 ? 'first' : 'copy';
        clone.setAttribute('aria-hidden', 'true');
        clone.setAttribute('tabindex', '-1');
        clone.setAttribute('inert', '');
        clone.querySelectorAll('a,button,input,select,textarea,[tabindex]').forEach(function (el) {
          el.setAttribute('tabindex', '-1');
        });
        track.appendChild(clone);
      });
    }

    if (prev) prev.addEventListener('click', function (event) { move(-1, event); });
    if (next) next.addEventListener('click', function (event) { move(1, event); });

    viewport.addEventListener('scroll', function () {
      if (Date.now() < programmaticUntil) return;
      window.clearTimeout(manualScrollTimer);
      manualScrollTimer = window.setTimeout(normalizeLoop, 180);
    }, { passive: true });
    viewport.addEventListener('scrollend', normalizeLoop, { passive: true });

    root.addEventListener('mouseenter', pause);
    root.addEventListener('mouseleave', function () {
      if (!root.contains(document.activeElement)) resume();
    });
    root.addEventListener('focusin', pause);
    root.addEventListener('focusout', function () {
      window.setTimeout(function () {
        if (!root.contains(document.activeElement) && !root.matches(':hover')) resume();
      }, 0);
    });
    viewport.addEventListener('pointerdown', pauseForInteraction, { passive: true });
    viewport.addEventListener('touchstart', pauseForInteraction, { passive: true });
    viewport.addEventListener('wheel', pauseForInteraction, { passive: true });
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) pause();
      else if (!root.matches(':hover') && !root.contains(document.activeElement)) resume();
    });

    if (window.ResizeObserver) {
      resizeObserver = new ResizeObserver(measure);
      resizeObserver.observe(viewport);
    }
    window.addEventListener('resize', measure, { passive: true });
    measure();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
