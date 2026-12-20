<?php
/* Smart announcement management */
$__bp = [
    __DIR__ . '/../../sock-b2b/config/bootstrap.php',
    __DIR__ . '/../../config/bootstrap.php',
];
foreach ($__bp as $__b) {
    if (is_file($__b)) { require_once $__b; break; }
}
unset($__bp, $__b);

require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/settings.php';

require_admin();

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$icons = [
    'sparkles' => '✨ درخشش',
    'truck'    => '🚚 ارسال',
    'tag'      => '🏷️ تخفیف',
    'gift'     => '🎁 هدیه',
    'info'     => 'ℹ️ اطلاع‌رسانی',
];
$errors = [];
$success = isset($_GET['saved']) ? 'تغییرات با موفقیت ذخیره شد.' : '';

$parseDate = static function ($value, string $label): ?string {
    $value = trim((string)$value);
    if ($value === '') return null;
    $date = jalali_input_to_gregorian($value, true);
    if (!$date) {
        throw new InvalidArgumentException($label . ' باید به شکل شمسی ۱۴۰۵/۰۹/۲۰ ۱۲:۰۰ وارد شود.');
    }
    return $date;
};

$validateLink = static function ($value): ?string {
    $value = trim((string)$value);
    if ($value === '') return null;
    if (preg_match('/[\x00-\x20\\\\]/', $value)) {
        throw new InvalidArgumentException('لینک نباید فاصله یا نویسه غیرمجاز داشته باشد.');
    }
    if (str_starts_with($value, '/') && !str_starts_with($value, '//')) return $value;
    $parts = parse_url($value);
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
        throw new InvalidArgumentException('لینک باید مسیر داخلی سایت یا نشانی کامل HTTPS باشد.');
    }
    return $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['do'] ?? '');

    try {
        if ($action === 'save_settings') {
            $enabled = isset($_POST['enabled']) && (string)$_POST['enabled'] === '1' ? '1' : '0';
            $interval = (int)($_POST['interval_ms'] ?? 5000);
            if (!in_array($interval, [3000, 5000, 7000, 10000], true)) {
                throw new InvalidArgumentException('مدت نمایش انتخاب‌شده معتبر نیست.');
            }
            Setting::set('site_announce_enabled', $enabled);
            Setting::set('site_announce_interval_ms', (string)$interval);
            Setting::set('site_announce_style', 'premium');
            Setting::set('site_announce_position', 'top');
            header('Location: /admin/announcements?saved=1');
            exit;
        }

        if ($action === 'save_message') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $message = trim((string)($_POST['message'] ?? ''));
            $icon = (string)($_POST['icon'] ?? 'sparkles');
            $link = $validateLink($_POST['link_url'] ?? '');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $isActive = isset($_POST['is_active']) && (string)$_POST['is_active'] === '1' ? 1 : 0;
            $startsAt = $parseDate($_POST['starts_at'] ?? '', 'زمان شروع');
            $endsAt = $parseDate($_POST['ends_at'] ?? '', 'زمان پایان');

            if ($message === '' || mb_strlen($message, 'UTF-8') > 300) {
                throw new InvalidArgumentException('متن اعلان الزامی است و باید حداکثر ۳۰۰ نویسه باشد.');
            }
            if (!isset($icons[$icon])) throw new InvalidArgumentException('آیکون انتخاب‌شده معتبر نیست.');
            if ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt) {
                throw new InvalidArgumentException('زمان پایان باید بعد از زمان شروع باشد.');
            }

            if ($id > 0) {
                $stmt = db()->prepare("UPDATE announcement_messages
                    SET message=?, icon=?, link_url=?, sort_order=?, is_active=?, starts_at=?, ends_at=?
                    WHERE id=?");
                $stmt->execute([$message, $icon, $link, $sortOrder, $isActive, $startsAt, $endsAt, $id]);
                if ($stmt->rowCount() === 0) {
                    $exists = db()->prepare("SELECT id FROM announcement_messages WHERE id=?");
                    $exists->execute([$id]);
                    if (!$exists->fetchColumn()) throw new RuntimeException('اعلان موردنظر پیدا نشد.');
                }
            } else {
                db()->prepare("INSERT INTO announcement_messages
                    (message, icon, link_url, sort_order, is_active, starts_at, ends_at)
                    VALUES (?,?,?,?,?,?,?)")
                    ->execute([$message, $icon, $link, $sortOrder, $isActive, $startsAt, $endsAt]);
            }

            header('Location: /admin/announcements?saved=1');
            exit;
        }

        if ($action === 'delete_message') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                db()->prepare("DELETE FROM announcement_messages WHERE id=?")->execute([$id]);
            }
            header('Location: /admin/announcements?saved=1');
            exit;
        }

        throw new InvalidArgumentException('درخواست نامعتبر است.');
    } catch (Throwable $e) {
        $errors[] = $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'ذخیره‌سازی انجام نشد. نصب Migration شماره ۰۷۲ و گزارش خطای سرور را بررسی کنید.';
        error_log('Rabeti announcements admin: ' . $e->getMessage());
    }
}

$messages = [];
$tableReady = true;
try {
    $messages = db()->query("SELECT * FROM announcement_messages ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $tableReady = false;
    $errors[] = 'جدول اعلان‌ها هنوز ساخته نشده است؛ ابتدا database/072_smart_announcement_bar.sql را در دیتابیس آزمایشی اجرا کنید.';
}

$enabled = Setting::getBool('site_announce_enabled', true);
$interval = Setting::getInt('site_announce_interval_ms', 5000);
if (!in_array($interval, [3000, 5000, 7000, 10000], true)) $interval = 5000;

$activeMenu = 'announcements';
$pageTitle = 'مدیریت نوار اعلان';
ob_start();
?>


<div class="ann-page">
    <div class="ann-head">
        <div>
            <h2>نوار اعلان هوشمند</h2>
            <p>پیام‌های کوتاه فروشگاه را مدیریت کنید؛ زمان‌بندی، ترتیب و لینک هر پیام مستقل است.</p>
        </div>
        <span class="ann-status">Premium · بالای هدر · چرخش ۵ ثانیه‌ای</span>
    </div>

    <?php if ($success !== ''): ?><div class="ann-alert ann-success"><?= $h($success) ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="ann-alert ann-error"><?= $h($error) ?></div><?php endforeach; ?>

    <?php if ($tableReady): ?>
        <section class="ann-card">
            <div class="ann-card-head">
                <strong>تنظیمات عمومی نوار</strong>
                <span class="ann-muted">ذخیره در جدول settings</span>
            </div>
            <div class="ann-preview ann-preview--spaced">
                <span>✨</span><b>پیش‌نمایش استایل Premium رابطی</b>
            </div>
            <form method="post" class="ann-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="save_settings">
                <label class="ann-switch"><input type="checkbox" name="enabled" value="1" <?= $enabled ? 'checked' : '' ?>> نمایش نوار در سایت</label>
                <label class="ann-switch">مدت هر پیام
                    <select name="interval_ms">
                        <?php foreach ([3000=>'۳ ثانیه',5000=>'۵ ثانیه',7000=>'۷ ثانیه',10000=>'۱۰ ثانیه'] as $ms=>$label): ?>
                            <option value="<?= $ms ?>" <?= $interval===$ms?'selected':'' ?>><?= $h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="ann-btn" type="submit">ذخیره تنظیمات</button>
            </form>
        </section>

        <div class="ann-card-head"><strong>پیام‌های تعریف‌شده (<?= count($messages) ?>)</strong><span class="ann-muted">ترتیب کمتر، زودتر نمایش داده می‌شود</span></div>

        <?php foreach ($messages as $message): ?>
            <section class="ann-card">
                <div class="ann-card-head">
                    <strong>اعلان #<?= (int)$message['id'] ?></strong>
                    <span class="ann-status <?= (int)$message['is_active']===1?'':'off' ?>"><?= (int)$message['is_active']===1?'فعال':'غیرفعال' ?></span>
                </div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="save_message">
                    <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
                    <div class="ann-grid">
                        <div class="ann-field full">
                            <label>متن اعلان</label>
                            <textarea name="message" maxlength="300" required><?= $h($message['message']) ?></textarea>
                        </div>
                        <div class="ann-field">
                            <label>آیکون</label>
                            <select name="icon">
                                <?php foreach ($icons as $key=>$label): ?><option value="<?= $h($key) ?>" <?= $message['icon']===$key?'selected':'' ?>><?= $h($label) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ann-field">
                            <label>لینک اختیاری (مسیر داخلی یا HTTPS)</label>
                            <input type="text" name="link_url" maxlength="500" value="<?= $h($message['link_url'] ?? '') ?>" placeholder="/products">
                        </div>
                        <div class="ann-field">
                            <label>اولویت نمایش</label>
                            <input type="number" name="sort_order" min="0" max="99999" value="<?= (int)$message['sort_order'] ?>">
                        </div>
                        <div class="ann-field">
                            <label>وضعیت</label>
                            <select name="is_active"><option value="1" <?= (int)$message['is_active']===1?'selected':'' ?>>فعال</option><option value="0" <?= (int)$message['is_active']!==1?'selected':'' ?>>غیرفعال</option></select>
                        </div>
                        <div class="ann-field">
                            <label>شروع نمایش (اختیاری)</label>
                            <input type="text" inputmode="numeric" name="starts_at" placeholder="۱۴۰۵/۰۹/۲۰ ۱۲:۰۰" value="<?= $h(jalali_input_value((string)($message['starts_at'] ?? ''), true)) ?>">
                        </div>
                        <div class="ann-field">
                            <label>پایان نمایش (اختیاری)</label>
                            <input type="text" inputmode="numeric" name="ends_at" placeholder="۱۴۰۵/۰۹/۲۰ ۱۲:۰۰" value="<?= $h(jalali_input_value((string)($message['ends_at'] ?? ''), true)) ?>">
                        </div>
                    </div>
                    <div class="ann-inline ann-inline--spaced">
                        <button class="ann-btn" type="submit">ذخیره اعلان</button>
                    </div>
                </form>
                <form method="post" onsubmit="return confirm('این اعلان حذف شود؟')" class="ann-delete-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete_message">
                    <input type="hidden" name="id" value="<?= (int)$message['id'] ?>">
                    <button class="ann-btn ann-btn-danger" type="submit">حذف اعلان</button>
                </form>
            </section>
        <?php endforeach; ?>

        <?php if (!$messages): ?><div class="ann-empty">هنوز پیامی ثبت نشده است. اولین پیام را از فرم زیر اضافه کنید.</div><?php endif; ?>

        <section class="ann-card ann-card--spaced">
            <div class="ann-card-head"><strong>افزودن پیام جدید</strong><span class="ann-muted">حداکثر ۳۰۰ نویسه</span></div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="save_message">
                <div class="ann-grid">
                    <div class="ann-field full">
                        <label>متن اعلان</label>
                        <textarea name="message" maxlength="300" required placeholder="مثلاً: خرید مستقیم از تولیدکننده، بدون واسطه"></textarea>
                    </div>
                    <div class="ann-field">
                        <label>آیکون</label>
                        <select name="icon"><?php foreach ($icons as $key=>$label): ?><option value="<?= $h($key) ?>" <?= $key==='sparkles'?'selected':'' ?>><?= $h($label) ?></option><?php endforeach; ?></select>
                    </div>
                    <div class="ann-field">
                        <label>لینک اختیاری</label>
                        <input type="text" name="link_url" maxlength="500" placeholder="/products">
                    </div>
                    <div class="ann-field">
                        <label>اولویت نمایش</label>
                        <input type="number" name="sort_order" min="0" max="99999" value="<?= count($messages)+1 ?>">
                    </div>
                    <div class="ann-field">
                        <label>وضعیت</label>
                        <select name="is_active"><option value="1" selected>فعال</option><option value="0">غیرفعال</option></select>
                    </div>
                    <div class="ann-field">
                        <label>شروع نمایش (اختیاری)</label>
                        <input type="text" inputmode="numeric" name="starts_at" placeholder="۱۴۰۵/۰۹/۲۰ ۱۲:۰۰">
                    </div>
                    <div class="ann-field">
                        <label>پایان نمایش (اختیاری)</label>
                        <input type="text" inputmode="numeric" name="ends_at" placeholder="۱۴۰۵/۰۹/۲۰ ۱۲:۰۰">
                    </div>
                </div>
                <div class="ann-inline ann-inline--spaced"><button class="ann-btn" type="submit">افزودن پیام</button></div>
            </form>
        </section>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
$announcementsCssPath = __DIR__ . '/../assets/css/admin-announcements.css';
$announcementsCssVersion = is_file($announcementsCssPath) ? (string)filemtime($announcementsCssPath) : '1';
$pageStyles = '<link rel="stylesheet" href="/assets/css/admin-announcements.css?v=' . htmlspecialchars($announcementsCssVersion, ENT_QUOTES, 'UTF-8') . '">';
require ROOT_PATH . '/views/layouts/admin.php';
?>