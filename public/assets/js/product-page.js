/* Rabeti product-only interactions: gallery zoom, price quotes, cart and compact auth */
(function () {
  'use strict';

  var $ = function (selector, root) { return (root || document).querySelector(selector); };
  var $$ = function (selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); };

  function faToEn(value) {
    return String(value == null ? '' : value)
      .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
      .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });
  }

  function enToFa(value) {
    return String(value).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; });
  }

  function moneyFa(value) {
    var amount = Math.round(Number(value) || 0);
    return amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '٬').replace(/\d/g, function (d) {
      return '۰۱۲۳۴۵۶۷۸۹'[d];
    }) + ' تومان';
  }

  function readDigits(value) {
    var clean = faToEn(value).replace(/[^0-9]/g, '');
    return clean ? parseInt(clean, 10) : 0;
  }

  var toast = $('#toast');
  var toastTimer = null;

  function showToast(message) {
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('is-visible');
    if (toastTimer) window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(function () {
      toast.classList.remove('is-visible');
    }, 2600);
  }

  /* ---------- Compact login / registration ---------- */
  var authOverlay = $('#pdAuthModal');
  var loginForm = $('#pdLoginForm');
  var registerForm = $('#pdRegisterForm');
  var authTabs = $$('[data-pd-auth-tab]');
  var authOpeners = $$('[data-pd-auth-open]');
  var authClosers = $$('[data-pd-auth-close]');

  function setAuthTab(tab) {
    var showRegister = tab === 'register';
    if (loginForm) loginForm.hidden = showRegister;
    if (registerForm) registerForm.hidden = !showRegister;
    authTabs.forEach(function (button) {
      button.classList.toggle('is-active', button.dataset.pdAuthTab === tab);
    });
    var title = $('#pdAuthTitle');
    if (title) title.textContent = showRegister ? 'ایجاد حساب کاربری' : 'ورود به رابطی';
    var firstInput = showRegister ? $('input[name="full_name"]', registerForm) : $('input[name="mobile"]', loginForm);
    if (firstInput) window.setTimeout(function () { firstInput.focus(); }, 30);
  }

  function openAuth(tab) {
    if (!authOverlay) {
      showToast('برای ورود، صفحه را تازه‌سازی کنید.');
      return;
    }
    authOverlay.hidden = false;
    document.body.classList.add('rbt-scroll-locked');
    setAuthTab(tab || 'login');
  }

  function closeAuth() {
    if (!authOverlay) return;
    authOverlay.hidden = true;
    document.body.classList.remove('rbt-scroll-locked');
  }

  authOpeners.forEach(function (button) {
    button.addEventListener('click', function () { openAuth(button.dataset.pdAuthOpen || 'login'); });
  });
  authClosers.forEach(function (button) { button.addEventListener('click', closeAuth); });
  authTabs.forEach(function (button) {
    button.addEventListener('click', function () { setAuthTab(button.dataset.pdAuthTab); });
  });
  if (authOverlay) {
    authOverlay.addEventListener('click', function (event) {
      if (event.target === authOverlay) closeAuth();
    });
  }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeAuth();
      closeLightbox();
    }
  });

  function submitAuth(form, endpoint) {
    var submit = $('button[type="submit"]', form);
    var errorBox = $('[data-pd-auth-error]', form);
    if (errorBox) errorBox.textContent = '';
    if (submit) submit.disabled = true;

    var data = new FormData(form);
    fetch(endpoint, {
      method: 'POST',
      body: data,
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': ($('meta[name="csrf-token"]') || {}).content || ''
      }
    })
      .then(function (response) {
        return response.json().then(function (body) {
          return { ok: response.ok, status: response.status, body: body };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.body || !result.body.ok) {
          throw new Error((result.body && result.body.error) || 'ورود انجام نشد. دوباره تلاش کنید.');
        }
        closeAuth();
        if (result.body.role === 'admin' && result.body.redirect) {
          window.location.href = result.body.redirect;
        } else {
          window.location.reload();
        }
      })
      .catch(function (error) {
        if (errorBox) errorBox.textContent = error.message || 'خطا در ارتباط با سرور';
        else showToast(error.message || 'خطا در ارتباط با سرور');
      })
      .finally(function () {
        if (submit) submit.disabled = false;
      });
  }

  if (loginForm) {
    loginForm.addEventListener('submit', function (event) {
      event.preventDefault();
      submitAuth(loginForm, '/api/login');
    });
  }
  if (registerForm) {
    registerForm.addEventListener('submit', function (event) {
      event.preventDefault();
      var password = $('input[name="password"]', registerForm);
      var password2 = $('input[name="password2"]', registerForm);
      if (password && password2 && password.value !== password2.value) {
        var errorBox = $('[data-pd-auth-error]', registerForm);
        if (errorBox) errorBox.textContent = 'رمز عبور و تکرار آن یکسان نیستند.';
        return;
      }
      submitAuth(registerForm, '/api/register');
    });
  }

  /* ---------- Product image gallery and hover zoom ---------- */
  var gallery = $('[data-pd-gallery]');
  var galleryMain = $('#pdGalleryMain');
  var mainImage = $('#pdMainImage');
  var imageData = $$('[data-pd-image]', gallery).map(function (node) {
    return { src: node.dataset.src || '', alt: node.dataset.alt || '' };
  });
  var thumbs = $$('[data-pd-thumb]', gallery);
  var currentImage = 0;
  var lightbox = $('#pdLightbox');
  var lightboxImage = $('#pdLightboxImage');

  function setImage(index) {
    if (!imageData.length || !mainImage) return;
    currentImage = (index + imageData.length) % imageData.length;
    var selected = imageData[currentImage];
    mainImage.src = selected.src;
    mainImage.alt = selected.alt;
    if (lightboxImage) {
      lightboxImage.src = selected.src;
      lightboxImage.alt = selected.alt;
    }
    thumbs.forEach(function (button, i) {
      var active = i === currentImage;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    if (galleryMain) {
      galleryMain.style.setProperty('--pd-zoom-x', '50%');
      galleryMain.style.setProperty('--pd-zoom-y', '50%');
    }
  }

  thumbs.forEach(function (button) {
    button.addEventListener('click', function () {
      setImage(parseInt(button.dataset.index, 10) || 0);
    });
  });

  if (galleryMain && mainImage && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    galleryMain.addEventListener('pointermove', function (event) {
      var rect = galleryMain.getBoundingClientRect();
      var x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
      var y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
      galleryMain.style.setProperty('--pd-zoom-x', x + '%');
      galleryMain.style.setProperty('--pd-zoom-y', y + '%');
    });
    galleryMain.addEventListener('pointerleave', function () {
      galleryMain.style.setProperty('--pd-zoom-x', '50%');
      galleryMain.style.setProperty('--pd-zoom-y', '50%');
    });
  }

  function openLightbox() {
    if (!lightbox || !imageData.length) return;
    setImage(currentImage);
    lightbox.hidden = false;
    document.body.classList.add('rbt-scroll-locked');
  }

  function closeLightbox() {
    if (!lightbox || lightbox.hidden) return;
    lightbox.hidden = true;
    if (!authOverlay || authOverlay.hidden) document.body.classList.remove('rbt-scroll-locked');
  }

  var expandButton = $('[data-pd-expand]');
  if (expandButton) expandButton.addEventListener('click', openLightbox);
  if (galleryMain) {
    galleryMain.addEventListener('click', function (event) {
      if (event.target.closest('[data-pd-expand]')) return;
      openLightbox();
    });
  }
  var lightboxClose = $('[data-pd-lightbox-close]');
  var lightboxPrev = $('[data-pd-lightbox-prev]');
  var lightboxNext = $('[data-pd-lightbox-next]');
  if (lightboxClose) lightboxClose.addEventListener('click', closeLightbox);
  if (lightbox) {
    lightbox.addEventListener('click', function (event) {
      if (event.target === lightbox) closeLightbox();
    });
  }
  if (lightboxPrev) lightboxPrev.addEventListener('click', function () { setImage(currentImage - 1); });
  if (lightboxNext) lightboxNext.addEventListener('click', function () { setImage(currentImage + 1); });

  /* ---------- Quantity and live package pricing ---------- */
  var priceBlock = $('#pdPriceBlock');
  var orderBlock = $('#pdOrderBlock');
  var qtyInput = $('#pdQtyInput');
  var unitPriceEl = $('#pdUnitPrice');
  var priceOptions = $$('[data-pd-price-option]');
  var priceCache = Object.create(null);
  var priceTimer = null;

  var moq = orderBlock ? (parseInt(orderBlock.dataset.moq, 10) || 1) :
    (priceBlock ? (parseInt(priceBlock.dataset.moq, 10) || 1) : 1);
  var stockMax = orderBlock ? (parseInt(orderBlock.dataset.stock, 10) || 0) :
    (priceBlock ? (parseInt(priceBlock.dataset.stock, 10) || 0) : 0);
  var productId = orderBlock ? orderBlock.dataset.productId :
    (priceBlock ? priceBlock.dataset.productId : '');

  function clampQty(value) {
    var qty = Math.max(moq, parseInt(value, 10) || moq);
    if (stockMax > 0) qty = Math.min(stockMax, qty);
    return qty;
  }

  function setQuantity(value, refreshPrice) {
    var qty = clampQty(value);
    if (qtyInput) qtyInput.value = enToFa(qty);
    if (refreshPrice !== false) updatePrice(qty);
    return qty;
  }

  function renderPrice(data) {
    if (!data || !data.ok) return;
    var qty = parseInt(data.qty, 10) || moq;
    var unit = Number(data.unit_price) || 0;
    if (unitPriceEl) unitPriceEl.textContent = moneyFa(unit);
    if (priceBlock) priceBlock.dataset.unitPrice = String(unit);
  }

  function updatePrice(qty) {
    if (!priceBlock || !productId) return;
    qty = clampQty(qty);
    var key = productId + ':' + qty;
    if (priceCache[key]) {
      renderPrice(priceCache[key]);
      return;
    }
    if (priceTimer) window.clearTimeout(priceTimer);
    priceTimer = window.setTimeout(function () {
      fetch('/api/product-price?id=' + encodeURIComponent(productId) + '&qty=' + encodeURIComponent(qty), {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      })
        .then(function (response) {
          if (!response.ok) throw new Error('قیمت محصول دریافت نشد.');
          return response.json();
        })
        .then(function (data) {
          if (!data || !data.ok) throw new Error(data && data.error ? data.error : 'قیمت محصول دریافت نشد.');
          priceCache[key] = data;
          renderPrice(data);
        })
        .catch(function () {
          showToast('به‌روزرسانی قیمت انجام نشد؛ دوباره تلاش کنید.');
        });
    }, 140);
  }

  var plus = $('[data-pd-plus]');
  var minus = $('[data-pd-minus]');
  if (plus) plus.addEventListener('click', function () {
    setQuantity((readDigits(qtyInput && qtyInput.value) || moq) + 1);
  });
  if (minus) minus.addEventListener('click', function () {
    setQuantity((readDigits(qtyInput && qtyInput.value) || moq) - 1);
  });
  if (qtyInput) {
    qtyInput.addEventListener('input', function () {
      var digits = readDigits(qtyInput.value);
      if (digits > 0) qtyInput.value = enToFa(digits);
    });
    qtyInput.addEventListener('blur', function () {
      setQuantity(readDigits(qtyInput.value) || moq);
    });
    qtyInput.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        setQuantity(readDigits(qtyInput.value) || moq);
      }
    });
  }

  /* ---------- Cart API ---------- */
  var addState = $('#pdAddState');
  var cartState = $('#pdCartState');
  var cartQty = $('#pdCartQty');
  var addButton = $('#pdAddCartBtn');
  var cartPlus = $('[data-pd-cart-plus]');
  var cartMinus = $('[data-pd-cart-minus]');
  var removeButton = $('[data-pd-remove]');
  var cartBadge = $('#cartBadge');

  function updateCartCount(count) {
    if (!cartBadge || count === undefined || count === null) return;
    var value = Math.max(0, parseInt(count, 10) || 0);
    cartBadge.textContent = enToFa(value);
    cartBadge.hidden = value <= 0;
  }

  function cartRequest(action, qty, button, onSuccess) {
    if (!productId) return;
    var oldText = button ? button.textContent : '';
    if (button) button.disabled = true;

    var form = new FormData();
    form.append('action', action);
    form.append('product_id', productId);
    if (qty !== null && qty !== undefined) form.append('qty', qty);

    fetch('/api/cart', {
      method: 'POST',
      body: form,
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': ($('meta[name="csrf-token"]') || {}).content || ''
      }
    })
      .then(function (response) {
        return response.text().then(function (body) {
          var parsed;
          try { parsed = JSON.parse(body); } catch (e) { parsed = null; }
          return { status: response.status, data: parsed };
        });
      })
      .then(function (result) {
        if (result.status === 401) {
          openAuth('login');
          throw new Error('برای ادامه خرید وارد حساب شوید.');
        }
        if (!result.data || !result.data.ok) {
          throw new Error((result.data && result.data.error) || 'به‌روزرسانی سبد خرید انجام نشد.');
        }
        updateCartCount(result.data.count);
        if (typeof onSuccess === 'function') onSuccess(result.data);
      })
      .catch(function (error) {
        showToast(error.message || 'خطا در ارتباط با سرور');
      })
      .finally(function () {
        if (button) button.disabled = false;
        if (button && oldText && button.textContent === '') button.textContent = oldText;
      });
  }

  function showCartState(qty) {
    if (addState) addState.hidden = true;
    if (cartState) cartState.hidden = false;
    if (cartQty) cartQty.value = enToFa(qty);
    syncCartButtons(qty);
    setQuantity(qty);
  }

  function showAddState() {
    if (cartState) cartState.hidden = true;
    if (addState) addState.hidden = false;
    if (qtyInput) qtyInput.value = enToFa(moq);
    setQuantity(moq);
  }

  function syncCartButtons(qty) {
    if (cartMinus) cartMinus.disabled = qty <= 1;
    if (cartPlus) cartPlus.disabled = stockMax > 0 && qty >= stockMax;
  }

  if (addButton) {
    addButton.addEventListener('click', function () {
      var qty = clampQty(readDigits(qtyInput && qtyInput.value) || moq);
      cartRequest('add', qty, addButton, function () {
        showCartState(qty);
        showToast('محصول به سبد خرید اضافه شد.');
      });
    });
  }

  if (cartPlus) {
    cartPlus.addEventListener('click', function () {
      var current = readDigits(cartQty && cartQty.value) || 1;
      var next = current + 1;
      if (stockMax > 0 && next > stockMax) {
        showToast('بیشتر از موجودی انبار قابل سفارش نیست.');
        return;
      }
      cartRequest('update', next, cartPlus, function () {
        if (cartQty) cartQty.value = enToFa(next);
        syncCartButtons(next);
        setQuantity(next);
        setQuantity(next);
      });
    });
  }

  if (cartMinus) {
    cartMinus.addEventListener('click', function () {
      var current = readDigits(cartQty && cartQty.value) || 1;
      if (current <= 1) return;
      var next = current - 1;
      cartRequest('update', next, cartMinus, function () {
        if (cartQty) cartQty.value = enToFa(next);
        syncCartButtons(next);
        setQuantity(next);
        setQuantity(next);
      });
    });
  }

  if (removeButton) {
    removeButton.addEventListener('click', function () {
      cartRequest('remove', null, removeButton, function () {
        showAddState();
        showToast('محصول از سبد خرید حذف شد.');
      });
    });
  }

  if (cartQty) syncCartButtons(readDigits(cartQty.value) || 1);

  /* Seed the first quote from the server-rendered amount, then refresh it through PricingService API. */
  if (priceBlock) {
    var initialQty = orderBlock && cartState && !cartState.hidden && cartQty
      ? (readDigits(cartQty.value) || moq)
      : moq;
    setQuantity(initialQty);
  }
})();
