<?php

declare(strict_types=1);

/**
 * Builds a conservative, budget-bounded starter assortment.
 * Prices and stock must be supplied by trusted server-side services/queries.
 */
final class SmartCartPlanner
{

    /**
     * Allocate a product quota proportionally while respecting each group's capacity.
     * At least one place is reserved for every available group when the requested
     * quota is large enough to cover all groups.
     *
     * @param array<string|int,int|float> $weights
     * @param array<string|int,int> $caps
     * @return array<string|int,int>
     */
    public static function allocateProportional(array $weights, int $requested, array $caps = []): array
    {
        $result = [];
        $capacityTotal = 0;
        foreach ($weights as $key => $weight) {
            $result[$key] = 0;
            $caps[$key] = max(0, (int)($caps[$key] ?? max(0, $requested)));
            $capacityTotal += $caps[$key];
        }

        $remaining = min(max(0, $requested), $capacityTotal);
        $active = [];
        foreach ($weights as $key => $weight) {
            if ($caps[$key] > 0 && (float)$weight > 0) $active[] = $key;
        }
        if ($remaining < 1 || !$active) return $result;

        if ($remaining >= count($active)) {
            foreach ($active as $key) {
                $result[$key] = 1;
                $remaining--;
            }
        }

        while ($remaining > 0) {
            $eligible = array_values(array_filter(
                $active,
                static fn($key): bool => $result[$key] < $caps[$key]
            ));
            if (!$eligible) break;

            $weightTotal = 0.0;
            foreach ($eligible as $key) $weightTotal += max(0.000001, (float)$weights[$key]);

            $remainders = [];
            $assigned = 0;
            foreach ($eligible as $key) {
                $exact = $remaining * max(0.000001, (float)$weights[$key]) / $weightTotal;
                $whole = min($caps[$key] - $result[$key], (int)floor($exact));
                $remainders[$key] = $exact - floor($exact);
                if ($whole > 0) {
                    $result[$key] += $whole;
                    $assigned += $whole;
                }
            }
            $remaining -= $assigned;
            if ($remaining < 1) break;

            usort($eligible, static function ($a, $b) use ($remainders, $weights): int {
                $fraction = ($remainders[$b] ?? 0) <=> ($remainders[$a] ?? 0);
                return $fraction !== 0 ? $fraction : ((float)$weights[$b] <=> (float)$weights[$a]);
            });
            $progress = false;
            foreach ($eligible as $key) {
                if ($remaining < 1) break;
                if ($result[$key] >= $caps[$key]) continue;
                $result[$key]++;
                $remaining--;
                $progress = true;
            }
            if (!$progress) break;
        }

        return $result;
    }

    /**
     * Select products round-robin across their actual leaf subcategories.
     * The comparator determines the priority within each subcategory and
     * which subcategory receives the first place.
     *
     * @param array<int,array<string,mixed>> $products
     * @return array<int,array<string,mixed>>
     */
    public static function selectDiverse(array $products, int $limit, callable $compare): array
    {
        if ($limit < 1 || !$products) return [];

        $bySubcategory = [];
        foreach ($products as $product) {
            // Prefer the true assigned leaf category. A gender/group key is not a
            // subcategory: using it here would put all women's (or men's) items
            // into one bucket and silently disable subcategory diversity.
            $subcategoryId = (int)($product['subcategory_id']
                ?? $product['leaf_category_id']
                ?? $product['category_id']
                ?? 0);

            // If category metadata is unavailable, keep the item in its own bucket
            // rather than merging unrelated products into a single "0" bucket.
            if ($subcategoryId < 1) {
                $fallbackId = (int)($product['id'] ?? 0);
                $subcategoryId = $fallbackId > 0 ? 'product-' . $fallbackId : 'unknown-' . count($bySubcategory);
            }

            $bySubcategory[(string)$subcategoryId][] = $product;
        }
        foreach ($bySubcategory as &$items) usort($items, $compare);
        unset($items);

        $subcategoryIds = array_keys($bySubcategory);
        usort($subcategoryIds, static function ($a, $b) use ($bySubcategory, $compare): int {
            return $compare($bySubcategory[$a][0], $bySubcategory[$b][0]);
        });

        $selected = [];
        $positions = array_fill_keys($subcategoryIds, 0);
        $selectedIds = [];
        while (count($selected) < $limit) {
            $progress = false;
            foreach ($subcategoryIds as $subcategoryId) {
                if (count($selected) >= $limit) break;
                $position = $positions[$subcategoryId];
                if (!isset($bySubcategory[$subcategoryId][$position])) continue;
                $item = $bySubcategory[$subcategoryId][$position];
                $positions[$subcategoryId]++;
                $id = (int)($item['id'] ?? 0);
                if ($id < 1 || isset($selectedIds[$id])) continue;
                $selected[] = $item;
                $selectedIds[$id] = true;
                $progress = true;
            }
            if (!$progress) break;
        }

        return $selected;
    }

    /**
     * @param array<int,array<string,mixed>> $products
     * @return array{items:array<int,array<string,mixed>>,total:int,remaining:int,budget:int}
     */
    public static function plan(array $products, int $budget, int $maxProducts = 8, array $categoryBudgets = []): array
    {
        $budget = max(0, $budget);
        $maxProducts = max(1, min(60, $maxProducts));
        $groups = [];

        foreach ($products as $product) {
            $id = (int)($product['id'] ?? 0);
            $qty = max(1, (int)($product['moq'] ?? 1));
            $stock = max(0, (int)($product['stock'] ?? 0));
            $unitPrice = max(0, (int)($product['unit_price'] ?? 0));
            $categoryId = (int)($product['category_group_id'] ?? 0);
            $lineTotal = $qty * $unitPrice;

            if ($id < 1 || $stock < $qty || $unitPrice < 1 || $lineTotal < 1 || $categoryId < 1 || $lineTotal > $budget) {
                continue;
            }

            $product['moq'] = $qty;
            $product['stock'] = $stock;
            $product['unit_price'] = $unitPrice;
            $product['line_total'] = $lineTotal;
            $product['sales_score'] = max(0, (int)($product['sales_score'] ?? 0));
            $groups[$categoryId][] = $product;
        }

        $productPriority = static function (array $a, array $b): int {
            $personal = (int)($b['personal_sales_score'] ?? 0) <=> (int)($a['personal_sales_score'] ?? 0);
            if ($personal !== 0) {
                return $personal;
            }
            $sales = (int)($b['sales_score'] ?? 0) <=> (int)($a['sales_score'] ?? 0);
            if ($sales !== 0) {
                return $sales;
            }
            $featured = (int)($b['is_admin_featured'] ?? 0) <=> (int)($a['is_admin_featured'] ?? 0);
            return $featured !== 0 ? $featured : ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        };

        foreach ($groups as &$items) {
            // First create a ranked, round-robin list across the real subcategories.
            // The outer planner will then continue balancing the main categories.
            $items = self::selectDiverse($items, count($items), $productPriority);
        }
        unset($items);

        // Each main category is already internally diversified by leaf subcategory.
        // Visit main categories in popularity order, then take one candidate per round.
        $categoryIds = array_keys($groups);
        usort($categoryIds, static function ($a, $b) use ($groups): int {
            // Start with the most affordable category entry to maximize useful
            // category diversity under a fixed budget; sales breaks close ties.
            $aCost = (int)($groups[$a][0]['line_total'] ?? PHP_INT_MAX);
            $bCost = (int)($groups[$b][0]['line_total'] ?? PHP_INT_MAX);
            if ($aCost !== $bCost) {
                return $aCost <=> $bCost;
            }
            $aPersonal = (int)($groups[$a][0]['personal_sales_score'] ?? 0);
            $bPersonal = (int)($groups[$b][0]['personal_sales_score'] ?? 0);
            if ($aPersonal !== $bPersonal) {
                return $bPersonal <=> $aPersonal;
            }
            $aScore = (int)($groups[$a][0]['sales_score'] ?? 0);
            $bScore = (int)($groups[$b][0]['sales_score'] ?? 0);
            if ($aScore !== $bScore) {
                return $bScore <=> $aScore;
            }
            return $a <=> $b;
        });

        $categoryRemaining = [];
        foreach ($categoryIds as $categoryId) {
            $categoryRemaining[$categoryId] = array_key_exists($categoryId, $categoryBudgets)
                ? max(0, min($budget, (int)$categoryBudgets[$categoryId]))
                : $budget;
        }

        $positions = [];
        foreach ($categoryIds as $categoryId) {
            $positions[$categoryId] = 0;
        }

        $selected = [];
        $remaining = $budget;
        $progress = true;

        while ($progress && count($selected) < $maxProducts) {
            $progress = false;
            foreach ($categoryIds as $categoryId) {
                if (count($selected) >= $maxProducts) {
                    break;
                }

                $position = $positions[$categoryId];
                if (!isset($groups[$categoryId][$position])) {
                    continue;
                }
                $candidate = $groups[$categoryId][$position];
                $positions[$categoryId]++;
                $progress = true;

                $lineTotal = (int)$candidate['line_total'];
                if ($lineTotal > $remaining || $lineTotal > $categoryRemaining[$categoryId]) {
                    continue;
                }

                $selected[] = $candidate;
                $remaining -= $lineTotal;
                $categoryRemaining[$categoryId] -= $lineTotal;
            }
        }

        return [
            'items' => $selected,
            'total' => $budget - $remaining,
            'remaining' => $remaining,
            'budget' => $budget,
        ];
    }
}
