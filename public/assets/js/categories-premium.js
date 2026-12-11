/* ═══════════════════════════════════════════════════════  
   Categories Premium — Tab Switch + View Toggle  
   ═══════════════════════════════════════════════════════ */

(function () {
  "use strict";

  function initCategoriesPremium() {
    const root = document.querySelector(".r-cats-premium");
    if (!root) return;

    const parents = root.querySelectorAll(".rp-parent");
    const panels = root.querySelectorAll(".rp-panel");
    const panelWrap = root.querySelector(".rp-panel-wrap");

    if (!parents.length || !panels.length) return;

    function activate(parentId, animate) {
      parents.forEach(function (p) {
        p.classList.toggle("is-active", p.dataset.parentId === parentId);
        p.setAttribute(
          "aria-selected",
          p.dataset.parentId === parentId ? "true" : "false",
        );
      });

      panels.forEach(function (pan) {
        pan.classList.toggle("is-active", pan.dataset.parentId === parentId);
      });

      /* جابه‌جایی فلش اشاره‌گر — بر اساس موقعیت واقعی کارت فعال (RTL-safe) */
      if (panelWrap) {
        const activeCard = root.querySelector(
          '.rp-parent[data-parent-id="' + parentId + '"]',
        );

        if (activeCard) {
          const cardRect = activeCard.getBoundingClientRect();
          const panelRect = panelWrap.getBoundingClientRect();
          const cardCenterFromRight =
            panelRect.right - (cardRect.left + cardRect.width / 2);

          const old = document.getElementById("rp-pointer-style");
          if (old) old.remove();

          const style = document.createElement("style");
          style.id = "rp-pointer-style";
          style.textContent =
            ".rp-panel-wrap::before{right:" +
            (cardCenterFromRight - 10) +
            "px !important;left:auto !important;}";
          document.head.appendChild(style);
        }
      }

      if (animate && panelWrap) {
        panelWrap.classList.add("rp-noanim");
        void panelWrap.offsetWidth;
        panelWrap.classList.remove("rp-noanim");
      }
    }

    parents.forEach(function (p) {
      p.addEventListener("click", function (e) {
        e.preventDefault();
        activate(p.dataset.parentId, true);
      });

      p.setAttribute("tabindex", "0");
      p.addEventListener("keydown", function (e) {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          activate(p.dataset.parentId, true);
        }
      });
    });

    /* ─── سوییچ نمایش خطی / شبکه‌ای ─── */
    root.querySelectorAll(".rp-view-btn").forEach(function (btn) {
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        const view = btn.dataset.view; // "linear" | "grid"

        /* همه دکمه‌ها در همه پنل‌ها همگام می‌شوند */
        root.querySelectorAll(".rp-view-btn").forEach(function (b) {
          b.classList.toggle("is-active", b.dataset.view === view);
        });

        root.querySelectorAll(".rp-subs").forEach(function (subs) {
          subs.classList.toggle("is-grid", view === "grid");
        });
      });
    });

    /* اولین کارت به صورت پیش‌فرض فعال */
    const firstActive =
      root.querySelector(".rp-parent.is-active") || parents[0];

    if (firstActive) {
      activate(firstActive.dataset.parentId, false);
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initCategoriesPremium);
  } else {
    initCategoriesPremium();
  }
})();
