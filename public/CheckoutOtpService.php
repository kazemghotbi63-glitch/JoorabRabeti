<?php
/**
 * CheckoutOtpService
 * ------------------------------------------------------------------
 * منطق ارسال کد تأیید پیامک (OTP) در صفحه cart.php / checkout
 *
 * قاعده اصلی (تصمیم نهایی):
 *   پیامک OTP فقط برای کسانی ارسال می‌شود که:
 *     - مهمان باشند (is_guest = 1)         و/یا
 *     - موبایلشان هنوز تأیید نشده (mobile_verified_at IS NULL)
 *
 *   کاربر لاگین‌شده با موبایل تأییدشده → OTP نزن
 *
 *   اگر موبایل واردشده در checkout با موبایل کاربر لاگین‌شده یکی نبود،
 *   یعنی کاربر دارد برای شخص دیگری سفارش می‌دهد؛ در این حالت:
 *     - اگر آن موبایل متعلق به کاربر ثبت‌نام‌شده‌ای است → هدایت به ورود
 *     - در غیر این صورت → ساخت کاربر مهمان و ارسال OTP
 *
 * نکته امنیتی: خود کد OTP به‌عنوان «رمز موقت ورود به سفارشات من» استفاده
 * می‌شود، بنابراین نیازی به ارسال مجدد رمز در پیامک جداگانه نیست.
 * ------------------------------------------------------------------
 */

declare(strict_types=1);

class CheckoutOtpService
{
    private PDO $db;
    private int $codeTtlSeconds = 300;       // ۵ دقیقه اعتبار کد
    private int $resendCooldownSeconds = 90; // حداقل فاصله بین دو ارسال
    private int $maxAttempts = 5;            // حداکثر تلاش ورود کد
    private string $smsPatternId = '3039';   // pattern کد یکبار مصرف (موجود در sms_logs)

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * تصمیم می‌گیرد آیا برای این کاربر OTP لازم است یا خیر.
     *
     * @param array|null $user   رکورد جدول users (یا null اگر مهمان بدون رکورد)
     * @return bool
     */
    public function needsOtp(?array $user): bool
    {
        if ($user === null) {
            // مهمان کامل، هیچ رکوردی ندارد → حتماً OTP
            return true;
        }
        // مهمان ثبت‌شده در سیستم → OTP
        if ((int)$user['is_guest'] === 1) {
            return true;
        }
        // کاربر ثبت‌نام‌شده ولی موبایلش تأیید نشده → حکم مهمان را دارد
        if ($user['mobile_verified_at'] === null) {
            return true;
        }
        // کاربر کامل و تأییدشده → نیازی نیست
        return false;
    }

    /**
     * بررسی می‌کند آیا موبایل واردشده متعلق به کاربر ثبت‌نام‌شده‌ای است
     * (برای جلوگیری از ساخت دو حساب برای یک نفر).
     *
     * @param string $mobile
     * @param int|null $excludeUserId
     * @return array|null
     */
    public function findRegisteredUserByMobile(string $mobile, ?int $excludeUserId = null): ?array
    {
        $sql = "SELECT * FROM users 
                WHERE mobile = :mobile 
                  AND is_guest = 0";
        if ($excludeUserId !== null) {
            $sql .= " AND id <> :excl";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':mobile', $mobile);
        if ($excludeUserId !== null) {
            $stmt->bindValue(':excl', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * یافتن یا ساختن رکورد کاربر مهمان بر اساس موبایل.
     *
     * @param string $mobile
     * @param string $fullName
     * @return array
     */
    public function getOrCreateGuestUser(string $mobile, string $fullName = ''): array
    {
        // اول ببین کاربر مهمانی با این موبایل هست یا نه
        $stmt = $this->db->prepare(
            "SELECT * FROM users WHERE mobile = :mobile AND is_guest = 1 LIMIT 1"
        );
        $stmt->bindValue(':mobile', $mobile);
        $stmt->execute();
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            return $existing;
        }

        // ساخت کاربر مهمان جدید
        // password_hash موقتاً خالی؛ بعد از تأیید OTP، همان هش کد جایگزین می‌شود
        $stmt = $this->db->prepare(
            "INSERT INTO users 
                (full_name, mobile, customer_type, is_guest, password_hash, role, customer_group, is_active, created_at)
             VALUES
                (:name, :mobile, 'real', 1, '', 'customer', 'regular', 1, NOW())"
        );
        $stmt->bindValue(':name', $fullName ?: 'مهمان');
        $stmt->bindValue(':mobile', $mobile);
        $stmt->execute();

        $id = (int)$this->db->lastInsertId();
        return [
            'id'                  => $id,
            'mobile'              => $mobile,
            'is_guest'            => 1,
            'mobile_verified_at'  => null,
            'full_name'           => $fullName ?: 'مهمان',
        ];
    }

    /**
     * ارسال کد OTP (فقط اگر لازم باشد).
     *
     * @param array|null $currentUser   کاربر فعلی (اگر لاگین‌شده)
     * @param string $mobile            موبایلی که در checkout وارد شده
     * @param string $fullName
     * @param string $ip
     * @return array                    ['status' => 'sent'|'skipped'|'login_required'|'rate_limited', ...]
     */
    public function sendOtpIfNeeded(?array $currentUser, string $mobile, string $fullName = '', string $ip = ''): array
    {
        // ۱) نرمال‌سازی موبایل
        $mobile = $this->normalizeMobile($mobile);
        if ($mobile === null) {
            return ['status' => 'error', 'message' => 'شماره موبایل نامعتبر است.'];
        }

        // ۲) rate-limit ساده (یک پیامک در ۹۰ ثانیه برای همان موبایل)
        if (!$this->checkRateLimit('checkout_otp_mobile', $mobile, $this->resendCooldownSeconds)) {
            return ['status' => 'rate_limited', 'message' => 'لطفاً کمی صبر کنید و دوباره تلاش کنید.'];
        }
        if (!$this->checkRateLimit('checkout_otp_ip', $ip, $this->resendCooldownSeconds)) {
            return ['status' => 'rate_limited', 'message' => 'تعداد درخواست‌ها از این آی‌پی زیاد است.'];
        }

        // ۳) اگر کاربر لاگین‌شده و موبایلش همان است و تأییدشده → OTP لازم نیست
        if ($currentUser !== null
            && $currentUser['mobile'] === $mobile
            && !$this->needsOtp($currentUser)) {
            return [
                'status'  => 'skipped',
                'message' => 'موبایل شما قبلاً تأیید شده است.',
                'user'    => $currentUser,
            ];
        }

        // ۴) اگر موبایل متعلق به کاربر ثبت‌نام‌شده دیگری است → هدایت به ورود
        $excludeId = $currentUser['id'] ?? null;
        $registered = $this->findRegisteredUserByMobile($mobile, $excludeId);
        if ($registered !== null) {
            return [
                'status'        => 'login_required',
                'message'       => 'این شماره قبلاً ثبت‌شده است. برای ادامه، وارد شوید.',
                'existing_user' => $registered,
            ];
        }

        // ۵) یافتن/ساخت کاربر مهمان
        $guestUser = $this->getOrCreateGuestUser($mobile, $fullName);

        // ۶) تولید کد و ذخیره هش
        $code = $this->generateCode();
        $codeHash = password_hash($code, PASSWORD_DEFAULT);

        $stmt = $this->db->prepare(
            "INSERT INTO sms_verification_codes 
                (mobile, code_hash, purpose, attempts, expires_at, created_at)
             VALUES
                (:mobile, :hash, 'checkout', 0, DATE_ADD(NOW(), INTERVAL :ttl SECOND), NOW())"
        );
        $stmt->bindValue(':mobile', $mobile);
        $stmt->bindValue(':hash', $codeHash);
        $stmt->bindValue(':ttl', $this->codeTtlSeconds, PDO::PARAM_INT);
        $stmt->execute();

        // ۷) ثبت در rate_limits
        $this->recordRateLimit('checkout_otp_mobile', $mobile);
        $this->recordRateLimit('checkout_otp_ip', $ip);

        // ۸) ارسال پیامک (با فرض وجود تابع sendSms در پروژه)
        $sent = $this->sendSms($mobile, $this->smsPatternId, [
            'login' => $code,
        ], (int)($guestUser['id'] ?? 0));

        return [
            'status'    => 'sent',
            'message'   => 'کد تأیید ارسال شد.',
            'mobile'    => $mobile,
            'user_id'   => $guestUser['id'] ?? null,
            'expires_in'=> $this->codeTtlSeconds,
        ];
    }

    /**
     * تأیید کد واردشده توسط کاربر.
     * در صورت موفقیت، mobile_verified_at ست می‌شود و
     * کد به‌عنوان password_hash موقت ذخیره می‌شود تا برای
     * ورود به «سفارشات من» قابل استفاده باشد.
     *
     * @param string $mobile
     * @param string $code
     * @return array
     */
    public function verifyOtp(string $mobile, string $code): array
    {
        $mobile = $this->normalizeMobile($mobile);
        if ($mobile === null) {
            return ['status' => 'error', 'message' => 'موبایل نامعتبر.'];
        }

        // آخرین کد فعال برای این موبایل
        $stmt = $this->db->prepare(
            "SELECT * FROM sms_verification_codes 
             WHERE mobile = :mobile AND purpose = 'checkout'
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->bindValue(':mobile', $mobile);
        $stmt->execute();
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            return ['status' => 'error', 'message' => 'کدی برای این موبایل یافت نشد.'];
        }

        // بررسی انقضا
        if (strtotime($record['expires_at']) < time()) {
            return ['status' => 'expired', 'message' => 'کد منقضی شده است. دوباره درخواست دهید.'];
        }

        // بررسی تلاش‌های ناموفق
        if ((int)$record['attempts'] >= $this->maxAttempts) {
            return ['status' => 'locked', 'message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز.'];
        }

        // بررسی صحت کد
        if (!password_verify($code, $record['code_hash'])) {
            $this->db->prepare(
                "UPDATE sms_verification_codes SET attempts = attempts + 1 WHERE id = :id"
            )->execute([':id' => $record['id']]);
            return ['status' => 'invalid', 'message' => 'کد اشتباه است.'];
        }

        // کد درست → بررسی موبایل و آپدیت کاربر
        $this->db->beginTransaction();
        try {
            // فعال‌سازی کاربر مهمان: موبایل تأیید شد + کد به‌عنوان رمز موقت
            $tempPasswordHash = password_hash($code, PASSWORD_DEFAULT);
            $this->db->prepare(
                "UPDATE users 
                 SET mobile_verified_at = NOW(),
                     password_hash = :ph
                 WHERE mobile = :mobile AND is_guest = 1"
            )->execute([
                ':ph'     => $tempPasswordHash,
                ':mobile' => $mobile,
            ]);

            // باطل کردن کد (جلوگیری از استفاده مجدد)
            $this->db->prepare(
                "UPDATE sms_verification_codes SET attempts = :max WHERE id = :id"
            )->execute([
                ':max' => $this->maxAttempts,
                ':id'  => $record['id'],
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        // بارگذاری مجدد کاربر
        $stmt = $this->db->prepare("SELECT * FROM users WHERE mobile = :mobile LIMIT 1");
        $stmt->bindValue(':mobile', $mobile);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'status'  => 'verified',
            'message' => 'موبایل شما تأیید شد.',
            'user'    => $user,
            // یادآوری برای کاربر: همین کد را برای ورود به سفارشاتم نگه دار
            'notice'  => 'کد ' . $code . ' رمز موقت ورود به بخش «سفارشات من» است.',
        ];
    }

    // ----------------------------------------------------------------
    // Helper methods
    // ----------------------------------------------------------------

    /**
     * نرمال‌سازی موبایل به فرمت 09xxxxxxxxx
     */
    private function normalizeMobile(string $mobile): ?string
    {
        $mobile = trim($mobile);
        $mobile = preg_replace('/\D/', '', $mobile);
        // تبدیل 989... به 09...
        if (preg_match('/^989\d{9}$/', $mobile)) {
            $mobile = '0' . substr($mobile, 2);
        }
        // تبدیل +989... / 00989...
        if (preg_match('/^00989\d{9}$/', $mobile)) {
            $mobile = '0' . substr($mobile, 5);
        }
        if (!preg_match('/^09\d{9}$/', $mobile)) {
            return null;
        }
        return $mobile;
    }

    /**
     * تولید کد ۶ رقمی
     */
    private function generateCode(): string
    {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * بررسی rate-limit ساده بر اساس جدول rate_limits.
     */
    private function checkRateLimit(string $bucket, string $key, int $windowSeconds): bool
    {
        $hash = hash('sha256', $key);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM rate_limits 
             WHERE bucket = :bucket AND rl_key = :key 
               AND created_at > DATE_SUB(NOW(), INTERVAL :w SECOND)"
        );
        $stmt->bindValue(':bucket', $bucket);
        $stmt->bindValue(':key', $hash);
        $stmt->bindValue(':w', $windowSeconds, PDO::PARAM_INT);
        $stmt->execute();
        return ((int)$stmt->fetchColumn()) === 0;
    }

    private function recordRateLimit(string $bucket, string $key): void
    {
        $hash = hash('sha256', $key);
        $this->db->prepare(
            "INSERT INTO rate_limits (bucket, rl_key, created_at) VALUES (:b, :k, NOW())"
        )->execute([':b' => $bucket, ':k' => $hash]);
    }

    /**
     * ارسال پیامک و ثبت در sms_logs.
     * این متد باید با سرویس پیامک واقعی شما (kavenegar / فراز / ...) جایگزین شود.
     */
    private function sendSms(string $mobile, string $patternId, array $vars, int $userId = 0): bool
    {
        try {
            // === اینجا سرویس پیامک واقعی فراخوانی شود ===
            // مثال:
            // $client = new Kavenegar\Api($_ENV['SMS_API_KEY']);
            // $client->VerifyLookup($mobile, $code, '', '', $patternId);

            // ثبت لاگ در sms_logs
            $stmt = $this->db->prepare(
                "INSERT INTO sms_logs 
                    (user_id, mobile, pattern_id, event, variables, status, created_at, sent_at)
                 VALUES
                    (:uid, :mobile, :pid, 'checkout_mobile_verification', :vars, 'sent', NOW(), NOW())"
            );
            $stmt->bindValue(':uid', $userId ?: null, $userId ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':mobile', $mobile);
            $stmt->bindValue(':pid', $patternId);
            $stmt->bindValue(':vars', json_encode($vars, JSON_UNESCAPED_UNICODE));
            $stmt->execute();
            return true;
        } catch (Throwable $e) {
            // ثبت خطا
            $stmt = $this->db->prepare(
                "INSERT INTO sms_logs 
                    (user_id, mobile, pattern_id, event, variables, status, error_message, created_at)
                 VALUES
                    (:uid, :mobile, :pid, 'checkout_mobile_verification', :vars, 'failed', :err, NOW())"
            );
            $stmt->bindValue(':uid', $userId ?: null, $userId ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':mobile', $mobile);
            $stmt->bindValue(':pid', $patternId);
            $stmt->bindValue(':vars', json_encode($vars, JSON_UNESCAPED_UNICODE));
            $stmt->bindValue(':err', $e->getMessage());
            $stmt->execute();
            return false;
        }
    }
}
