<?php
/**
 * Shared cart controls for homepage and product listing cards.
 * Required variables: $p, $canOrder, $priceAvailable, $moq, $stock, $numFa.
 */
if (!isset($p, $moq, $stock, $numFa)) {
    return;
}
$productId = (int)($p['id'] ?? 0);
?>
<?php if (!empty($canOrder) && !empty($priceAvailable) && $productId > 0): ?>
    <div class="rabeti-cart"
        data-product-id="<?= $productId ?>"
        data-min="<?= (int)$moq ?>"
        data-max="<?= (int)$stock ?>">
        <button type="button" class="rct-add" aria-label="افزودن به سبد">
            افزودن به سبد
        </button>
        <div class="rct-counter" hidden>
            <button type="button" class="rct-btn rct-plus" aria-label="افزایش تعداد">+</button>
            <input type="text" inputmode="numeric" pattern="[0-9۰-۹]*"
                class="rct-num" value="<?= $numFa($moq) ?>" aria-label="تعداد سفارش">
            <button type="button" class="rct-btn rct-minus" aria-label="کاهش تعداد">−</button>
            <button type="button" class="rct-btn rct-trash" aria-label="حذف از سبد" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="3 6 5 6 21 6"></polyline>
                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                    <path d="M10 11v6M14 11v6"></path>
                    <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
                </svg>
            </button>
        </div>
    </div>
<?php elseif ((int)$stock > 0 && empty($priceAvailable)): ?>
    <div class="field-hint" style="margin-top:8px;color:#936b08;">برای این محصول با ما تماس بگیرید.</div>
<?php elseif ((int)$stock === 0): ?>
    <div class="field-hint" style="margin-top:8px;color:#c53d3d;">این محصول فعلاً موجود نیست.</div>
<?php else: ?>
    <div class="field-hint" style="margin-top:6px;">موجودی کمتر از حداقل سفارش است.</div>
<?php endif; ?>
