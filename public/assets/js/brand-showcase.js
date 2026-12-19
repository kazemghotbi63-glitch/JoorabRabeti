/* Rabeti — automatic + manual bidirectional brand carousel */
(function () {
  "use strict";

  function init() {
    var root = document.querySelector("[data-r6-brand-showcase]");
    if (!root || root.dataset.brandCarouselReady === "1") return;

    var viewport = root.querySelector("[data-brand-viewport]");
    var track = root.querySelector("[data-brand-track]");
    var prevButton = root.querySelector("[data-brand-prev]");
    var nextButton = root.querySelector("[data-brand-next]");

    if (!viewport || !track) return;

    root.dataset.brandCarouselReady = "1";

    var reducedMotion = !!(
      window.matchMedia &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches
    );

    var dwellMs = 3000;
    var animationMs = 700;
    var visibleCount = 3;
    var cardCount = 0;
    var gap = 16;
    var step = 0;
    var loopStart = 0;
    var loopLength = 0;
    var settledLeft = 0;
    var timer = 0;
    var raf = 0;
    var resizeRaf = 0;
    var hovered = false;
    var focusPaused = false;
    var visible = true;
    var animating = false;
    var originals = [];

    function clearTimer() {
      if (timer) window.clearTimeout(timer);
      timer = 0;
    }

    function shouldRun() {
      return (
        !reducedMotion &&
        !hovered &&
        !focusPaused &&
        visible &&
        !document.hidden &&
        cardCount > visibleCount
      );
    }

    function getOriginalCards() {
      return Array.prototype.filter.call(track.children, function (card) {
        return card.dataset.brandClone !== "1";
      });
    }

    function removeClones() {
      Array.prototype.forEach.call(
        track.querySelectorAll('[data-brand-clone="1"]'),
        function (clone) {
          clone.remove();
        },
      );
    }

    function makeClone(card) {
      var clone = card.cloneNode(true);

      clone.dataset.brandClone = "1";
      clone.setAttribute("aria-hidden", "true");
      clone.setAttribute("tabindex", "-1");
      clone.inert = true;

      clone
        .querySelectorAll("a, button, input, select, textarea, [tabindex]")
        .forEach(function (item) {
          item.setAttribute("tabindex", "-1");
        });

      clone.querySelectorAll("[id]").forEach(function (item) {
        item.removeAttribute("id");
      });

      return clone;
    }

    function setCardMetrics() {
      var styles = window.getComputedStyle(track);

      gap = parseFloat(styles.columnGap || styles.gap) || 16;

      var requestedVisibleCount = 5;

      if (window.matchMedia && window.matchMedia("(max-width: 600px)").matches) {
        requestedVisibleCount = 2;
      } else if (window.matchMedia && window.matchMedia("(max-width: 1024px)").matches) {
        requestedVisibleCount = 4;
      }

      // Never reserve empty slots when the manager has selected fewer brands.
      visibleCount = Math.min(requestedVisibleCount, cardCount);

      var horizontalPadding = 6;
      var availableWidth = Math.max(
        0,
        viewport.clientWidth - horizontalPadding,
      );

      var cardWidth =
        (availableWidth - gap * (visibleCount - 1)) / visibleCount;

      cardWidth = Math.max(120, cardWidth);

      track.style.setProperty("--r6-brand-card-width", cardWidth + "px");

      viewport.style.direction = "ltr";
      viewport.style.scrollBehavior = "auto";

      track.style.direction = "ltr";
      track.style.flexDirection = "row";

      originals.forEach(function (card) {
        card.style.direction = "rtl";
      });
    }

    function updateControls() {
      var canMove = cardCount > visibleCount;

      [prevButton, nextButton].forEach(function (button) {
        if (!button) return;

        button.disabled = !canMove;
        button.hidden = !canMove;
      });

      if (prevButton) {
        prevButton.setAttribute("aria-label", "حرکت به چپ");
      }

      if (nextButton) {
        nextButton.setAttribute("aria-label", "حرکت به راست");
      }
    }

    function prepareLoop() {
      removeClones();

      originals = getOriginalCards();
      cardCount = originals.length;

      setCardMetrics();
      updateControls();

      if (cardCount <= visibleCount) {
        loopStart = 0;
        loopLength = 0;
        step = 0;
        viewport.scrollLeft = 0;
        settledLeft = 0;

        return false;
      }

      var beforeFragment = document.createDocumentFragment();
      var afterFragment = document.createDocumentFragment();

      var beforeClones = originals.map(makeClone);
      var afterClones = originals.map(makeClone);

      beforeClones.forEach(function (clone) {
        beforeFragment.appendChild(clone);
      });

      afterClones.forEach(function (clone) {
        afterFragment.appendChild(clone);
      });

      track.insertBefore(beforeFragment, track.firstChild);
      track.appendChild(afterFragment);

      var firstClone = beforeClones[0];
      var firstOriginal = originals[0];

      loopStart =
        firstOriginal.getBoundingClientRect().left -
        firstClone.getBoundingClientRect().left;

      if (!Number.isFinite(loopStart) || loopStart <= 0) {
        var firstGap = parseFloat(window.getComputedStyle(track).gap) || gap;

        var firstWidth = originals[0].getBoundingClientRect().width;

        loopStart = cardCount * (firstWidth + firstGap);
      }

      if (originals.length > 1) {
        step = Math.abs(
          originals[1].getBoundingClientRect().left -
            originals[0].getBoundingClientRect().left,
        );
      } else {
        step = originals[0].getBoundingClientRect().width + gap;
      }

      if (!Number.isFinite(step) || step <= 0) {
        step = originals[0].getBoundingClientRect().width + gap;
      }

      loopLength = loopStart;

      viewport.scrollLeft = loopStart;
      settledLeft = loopStart;

      return true;
    }

    function normalizeLoopPosition() {
      var position = viewport.scrollLeft;

      var lowerBoundary = loopStart - loopLength;
      var upperBoundary = loopStart + loopLength;

      if (position <= lowerBoundary + 1 || position >= upperBoundary - 1) {
        viewport.scrollLeft = loopStart;
      }

      settledLeft = viewport.scrollLeft;
    }

    function schedule() {
      clearTimer();

      if (!shouldRun() || animating) return;

      timer = window.setTimeout(function () {
        move(-1, false);
      }, dwellMs);
    }

    function cancelAnimation(restoreSettled) {
      if (raf) {
        window.cancelAnimationFrame(raf);
      }

      raf = 0;

      if (animating && restoreSettled) {
        viewport.scrollLeft = settledLeft;
      }

      animating = false;
    }

    function animateTo(target, done) {
      var from = viewport.scrollLeft;

      if (reducedMotion || Math.abs(target - from) < 1) {
        viewport.scrollLeft = target;
        normalizeLoopPosition();
        done();

        return;
      }

      animating = true;

      var startTime = 0;

      function frame(now) {
        if (!startTime) startTime = now;

        var progress = Math.min(1, (now - startTime) / animationMs);

        var eased =
          progress < 0.5
            ? 4 * progress * progress * progress
            : 1 - Math.pow(-2 * progress + 2, 3) / 2;

        viewport.scrollLeft = from + (target - from) * eased;

        if (progress < 1) {
          raf = window.requestAnimationFrame(frame);
        } else {
          raf = 0;

          viewport.scrollLeft = target;
          animating = false;

          normalizeLoopPosition();
          done();
        }
      }

      raf = window.requestAnimationFrame(frame);
    }

    // direction:
    // -1 = حرکت کارت‌ها به سمت راست
    // +1 = حرکت کارت‌ها به سمت چپ

    function move(direction, manual) {
      clearTimer();

      if (cardCount <= visibleCount || !step) return;

      if (animating) {
        cancelAnimation(true);
      }

      if (manual) {
        focusPaused = false;
      }

      var target = viewport.scrollLeft + direction * step;

      animateTo(target, function () {
        schedule();
      });
    }

    function rebuild() {
      clearTimer();
      cancelAnimation(false);

      prepareLoop();
      schedule();
    }

    // دکمه سمت چپ
    if (prevButton) {
      prevButton.addEventListener("click", function (event) {
        event.preventDefault();

        move(1, true);
      });
    }

    // دکمه سمت راست
    if (nextButton) {
      nextButton.addEventListener("click", function (event) {
        event.preventDefault();

        move(-1, true);
      });
    }

    // توقف هنگام قرار گرفتن نشانگر روی بخش برندها
    root.addEventListener("pointerenter", function () {
      hovered = true;
      clearTimer();
    });

    root.addEventListener("pointerleave", function () {
      hovered = false;
      schedule();
    });

    // توقف هنگام استفاده از صفحه‌کلید
    root.addEventListener("focusin", function () {
      focusPaused = true;
      clearTimer();
    });

    root.addEventListener("focusout", function (event) {
      if (!root.contains(event.relatedTarget)) {
        focusPaused = false;
        schedule();
      }
    });

    // توقف هنگام مخفی بودن صفحه
    document.addEventListener("visibilitychange", function () {
      if (document.hidden) {
        clearTimer();
      } else {
        schedule();
      }
    });

    // بررسی قابل مشاهده بودن بخش
    if ("IntersectionObserver" in window) {
      var observer = new IntersectionObserver(
        function (entries) {
          visible = !!entries[0].isIntersecting;

          if (visible) {
            schedule();
          } else {
            clearTimer();
          }
        },
        {
          threshold: 0.05,
        },
      );

      observer.observe(root);
    }

    // تنظیم مجدد در تغییر اندازه صفحه
    window.addEventListener(
      "resize",
      function () {
        if (resizeRaf) {
          window.cancelAnimationFrame(resizeRaf);
        }

        resizeRaf = window.requestAnimationFrame(function () {
          resizeRaf = 0;
          rebuild();
        });
      },
      {
        passive: true,
      },
    );

    rebuild();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
