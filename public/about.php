<?php
/* Auto-detect bootstrap (local + host) */
$__bp = [
    __DIR__ . '/../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) {
        require_once $__b;
        break;
    }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';

/* Live figures from the store database; safe fallback keeps the page available. */
$rbtCount = static function (string $sql, int $fallback = 0): int {
    try {
        $stmt = db()->query($sql);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return $fallback;
    }
};

$rbtPageViews = $rbtCount("SELECT COALESCE(SUM(page_views), 0) FROM site_analytics_daily");
$rbtProductCount = $rbtCount("SELECT COUNT(*) FROM products WHERE is_active = 1 AND status = 'active'");
$rbtCustomerCount = $rbtCount("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = 1 AND is_guest = 0");

$pageTitle = 'تولیدی جوراب رابطی | معرفی تولیدکننده و فروش عمده';
$pageDescription = 'با رابطی، تولیدکننده جوراب، آشنا شوید؛ معرفی فعالیت تولیدی، عرضه مستقیم محصولات و شرایط همکاری و خرید عمده برای فروشگاه‌ها و کسب‌وکارها.';
$pageCanonical = site_url('/about');

ob_start();
?>

<div class="rbt-page-wrapper rbt-about-page" dir="rtl">

    <!-- عنوان صفحه؛ بدون بنر و بدون کادر بزرگ -->
    <header class="rbt-page-heading" data-scroll-reveal>
        <div class="rbt-page-heading-copy">
            <span class="rbt-page-heading-label">RABETI / ABOUT</span>
            <h1>درباره تولیدی جوراب رابطی</h1>
            <p>رابطی تولیدکننده جوراب است و محصولات تولیدی خود را به‌صورت مستقیم و عمده در اختیار فروشگاه‌ها و همکاران قرار می‌دهد.</p>
        </div>
        <span class="rbt-page-heading-mark" aria-hidden="true">R</span>
    </header>


    <!-- ================= STORY ================= -->
    <section class="rbt-story">
        <div class="rbt-story-text">
            <span class="rbt-kicker">OUR STORY</span>
            <h2>خرید عمده، مثل خرید از یک دوست مطمئن.</h2>
            <p>
                رابطی در حوزه تولید جوراب فعالیت می‌کند و محصولات خود را برای عرضه عمده به فروشگاه‌ها و همکاران ارائه می‌دهد.
                هدف ما ایجاد مسیر مستقیم میان تولید و بازار، ارائه اطلاعات روشن درباره محصولات و ساده‌کردن فرایند سفارش عمده است.
            </p>
        </div>

        <div class="rbt-story-card">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M12 2 3 7v10l9 5 9-5V7l-9-5Z" />
                <path d="M12 22V12M3 7l9 5 9-5" />
            </svg>
            <div>
                <strong>بدون واسطه</strong>
                <p>ارتباط مستقیم با کارخانه یعنی قیمت واقعی تولید و موجودی قطعی.</p>
            </div>
        </div>
    </section>


    <!-- ================= LIVE STATS ================= -->
    <section class="rbt-stats" aria-label="آمار واقعی فروشگاه">
        <article class="rbt-stat" data-scroll-reveal>
            <div class="rbt-stat-num" data-rbt-counter="<?= (int) $rbtPageViews ?>" data-rbt-suffix="+">۰</div>
            <div class="rbt-stat-label">بازدید ثبت‌شده سایت</div>
        </article>
        <article class="rbt-stat" data-scroll-reveal>
            <div class="rbt-stat-num" data-rbt-counter="<?= (int) $rbtProductCount ?>" data-rbt-suffix="+">۰</div>
            <div class="rbt-stat-label">محصول فعال فروشگاه</div>
        </article>
        <article class="rbt-stat" data-scroll-reveal>
            <div class="rbt-stat-num" data-rbt-counter="<?= (int) $rbtCustomerCount ?>" data-rbt-suffix="+">۰</div>
            <div class="rbt-stat-label">مشتریان و همراهان رابطی</div>
        </article>
    </section>


    <!-- ================= STEPS ================= -->
    <section class="rbt-steps-section">
        <div class="rbt-section-heading">
            <div>
                <span class="rbt-kicker">HOW IT WORKS</span>
                <h2>چطور کار می‌کنیم؟</h2>
            </div>
            <span class="rbt-steps-count">03 / STEPS</span>
        </div>

        <div class="rbt-steps">
            <article class="rbt-step">
                <div class="rbt-step-top">
                    <span class="rbt-step-num">۱</span>
                    <span class="rbt-step-line" aria-hidden="true"></span>
                </div>
                <h3>کشف و انتخاب</h3>
                <p>از کاتالوگ آنلاین، مدل و رنگ و سایز مورد نظرتان را با قیمت شفاف ببینید.</p>
            </article>

            <article class="rbt-step">
                <div class="rbt-step-top">
                    <span class="rbt-step-num">۲</span>
                    <span class="rbt-step-line" aria-hidden="true"></span>
                </div>
                <h3>سفارش و تأیید</h3>
                <p>سفارش را ثبت کنید — ما موجودی را قطعی و آماده ارسال می‌کنیم.</p>
            </article>

            <article class="rbt-step">
                <div class="rbt-step-top">
                    <span class="rbt-step-num">۳</span>
                    <span class="rbt-step-line" aria-hidden="true"></span>
                </div>
                <h3>ارسال و خرید مجدد</h3>
                <p>بسته‌بندی حرفه‌ای و ارسال سراسری. سابقه خرید شما ذخیره می‌شود تا دفعه بعد با یک کلیک سفارش بدهید.</p>
            </article>
        </div>
    </section>


    <!-- ================= CTA ================= -->
    <section class="rbt-cta">
        <div class="rbt-cta-glow" aria-hidden="true"></div>

        <div class="rbt-cta-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M16 3h5v5M21 3l-7.5 7.5M8 21H3v-5M3 21l7.5-7.5" />
                <circle cx="12" cy="12" r="3.2" />
            </svg>
        </div>

        <span class="rbt-kicker">RABETI / YOUR PARTNER</span>
        <h2>بیایید شروع کنیم.</h2>
        <p>ثبت‌نام کنید و از قیمت‌های ویژه اعضا بهره‌مند شوید — یا اگر سوال دارید، تماس بگیرید.</p>

        <div class="rbt-cta-actions">
            <button type="button" class="rbt-btn-gold" data-auth-open="register">ثبت‌نام عمده‌فروش</button>
            <a href="/contact" class="rbt-btn-ghost">تماس با ما</a>
        </div>
    </section>

</div>

<script>
(() => {
    const root = document.querySelector('.rbt-about-page');
    if (!root) return;

    const revealItems = root.querySelectorAll(
        '.rbt-page-heading, .rbt-story-text, .rbt-story-card, .rbt-stat, .rbt-section-heading, .rbt-step, .rbt-cta, img'
    );

    if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        revealItems.forEach((item, index) => {
            item.classList.add('rbt-scroll-reveal');
            item.style.setProperty('--rbt-reveal-delay', `${(index % 3) * 85}ms`);
        });

        const revealObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.14, rootMargin: '0px 0px -35px 0px' });

        revealItems.forEach((item) => revealObserver.observe(item));
    }

    const counters = root.querySelectorAll('[data-rbt-counter]');
    const numberFormat = new Intl.NumberFormat('fa-IR');

    const runCounter = (element) => {
        if (element.dataset.counted === '1') return;
        element.dataset.counted = '1';

        const target = Math.max(0, parseInt(element.dataset.rbtCounter || '0', 10));
        const suffix = element.dataset.rbtSuffix || '';
        const duration = 1150;
        const start = performance.now();

        const tick = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = Math.round(target * eased);
            element.textContent = numberFormat.format(current) + suffix;
            if (progress < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };

    if ('IntersectionObserver' in window) {
        const counterObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    runCounter(entry.target);
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.35 });
        counters.forEach((counter) => counterObserver.observe(counter));
    } else {
        counters.forEach(runCounter);
    }
})();
</script>

<?php
$content = ob_get_clean();
require ROOT_PATH . '/views/layouts/main.php';
?>