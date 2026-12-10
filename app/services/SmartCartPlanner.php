<?php

declare(strict_types=1);

/**
 * Builds a conservative, budget-bounded starter assortment.
 * Prices and stock must be supplied by trusted server-side services/queries.
 */
final class SmartCartPlanner
{
    /**
     * @param array<int,array<string,mixed>> $products
     * @return array{items:array<int,array<string,mixed>>,total:int,remaining:int,budget:int}
     */
    public static function plan(array $products, int $budget, int $maxProducts = 8, array $categoryBudgets = []): array
    {
        $budget = max(0, $budget);
        $maxProducts = max(1, min(12, $maxProducts));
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

        foreach ($groups as &$items) {
            usort($items, static function (array $a, array $b): int {
                $personal = (int)($b['personal_sales_score'] ?? 0) <=> (int)($a['personal_sales_score'] ?? 0);
                if ($personal !== 0) {
                    return $personal;
                }
                $sales = (int)$b['sales_score'] <=> (int)$a['sales_score'];
                return $sales !== 0 ? $sales : ((int)$b['id'] <=> (int)$a['id']);
            });
        }
        unset($items);

        // Visit categories in popularity order; then take the next candidate
        // from each category in subsequent rounds to avoid one-category carts.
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
