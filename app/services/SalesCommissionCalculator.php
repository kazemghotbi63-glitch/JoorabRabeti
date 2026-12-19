<?php
declare(strict_types=1);

/**
 * Deterministic commission calculator.
 * Rates are basis points; 500 = 5%. The direct seller receives a fixed 5%.
 * Upline rates are configured per level and may never exceed 5% in total.
 * The caller must supply the nearest upline first and must persist the plan
 * version and attribution snapshot in the same transaction as the order.
 */
final class SalesCommissionCalculator
{
    private const DIRECT_RATE_BPS = 500;
    private const UPLINE_CAP_BPS = 500;
    private const TOTAL_CAP_BPS = 1000;

    /**
     * @param int[] $uplineMarketerIds nearest ancestor first
     * @param array<int,int> $levelRatesBps one-based level => basis points
     * @return array{base_amount:int,total_rate_bps:int,total_amount:int,allocations:array<int,array{marketer_id:int,level_no:int,rate_bps:int,amount:int}>}
     */
    public static function calculate(
        int $eligibleBaseAmount,
        int $directMarketerId,
        array $uplineMarketerIds,
        array $levelRatesBps
    ): array {
        if ($eligibleBaseAmount < 0 || $directMarketerId < 1) {
            throw new InvalidArgumentException('مبلغ مبنا یا شناسه بازاریاب معتبر نیست.');
        }
        $presentUplines = array_values(array_filter(
            array_map('intval', $uplineMarketerIds),
            static fn(int $id): bool => $id > 0
        ));
        if (in_array($directMarketerId, $presentUplines, true)) {
            throw new InvalidArgumentException('بازاریاب مستقیم نمی‌تواند در زنجیره بالادستی خودش تکرار شود.');
        }
        if (count($presentUplines) !== count(array_unique($presentUplines))) {
            throw new InvalidArgumentException('شناسه تکراری در زنجیره بازاریابان مجاز نیست.');
        }

        $normalizedRates = [];
        $uplineRateTotal = 0;
        foreach ($levelRatesBps as $level => $rate) {
            if (!is_int($level) || $level < 1 || !is_int($rate) || $rate < 0 || $rate > self::UPLINE_CAP_BPS) {
                throw new InvalidArgumentException('تنظیم نرخ پورسانت سطح نامعتبر است.');
            }
            if ($rate > 0) {
                $normalizedRates[$level] = $rate;
                $uplineRateTotal += $rate;
            }
        }
        if ($uplineRateTotal > self::UPLINE_CAP_BPS) {
            throw new InvalidArgumentException('مجموع پورسانت بالادستی‌ها نمی‌تواند از ۵ درصد بیشتر شود.');
        }

        $allocations = [];
        $directAmount = self::percentageAmount($eligibleBaseAmount, self::DIRECT_RATE_BPS);
        if ($directAmount > 0) {
            $allocations[] = [
                'marketer_id' => $directMarketerId,
                'level_no' => 0,
                'rate_bps' => self::DIRECT_RATE_BPS,
                'amount' => $directAmount,
            ];
        }

        foreach ($normalizedRates as $level => $rate) {
            $ancestorId = (int)($uplineMarketerIds[$level - 1] ?? 0);
            if ($ancestorId < 1) {
                continue; // Do not redistribute an absent level's share.
            }
            $amount = self::percentageAmount($eligibleBaseAmount, $rate);
            if ($amount > 0) {
                $allocations[] = [
                    'marketer_id' => $ancestorId,
                    'level_no' => $level,
                    'rate_bps' => $rate,
                    'amount' => $amount,
                ];
            }
        }

        $totalRate = self::DIRECT_RATE_BPS + $uplineRateTotal;
        if ($totalRate > self::TOTAL_CAP_BPS) {
            throw new LogicException('سقف کل پورسانت زنجیره نقض شده است.');
        }
        $totalAmount = array_sum(array_column($allocations, 'amount'));

        return [
            'base_amount' => $eligibleBaseAmount,
            'total_rate_bps' => $totalRate,
            'total_amount' => $totalAmount,
            'allocations' => $allocations,
        ];
    }

    private static function percentageAmount(int $amount, int $rateBps): int
    {
        // Avoid integer overflow from amount * rateBps.
        return intdiv($amount, 10000) * $rateBps
            + intdiv(($amount % 10000) * $rateBps, 10000);
    }
}
