<?php

declare(strict_types=1);

/**
 * Purpose: Declares the bounded 2025 Quadro RW policy used by the pure engine.
 * Boundaries:
 * - Supports selected foreign financial assets only; real estate and crypto are excluded.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

final class RwPolicy
{
    public const RULE_SET_VERSION = 'it-2025-pf2026.0.4.0';
    public const TAX_YEAR = '2025';
    public const FORM_YEAR = '2026';
    public const FINANCIAL_RATE = '0.002';
    public const PREFERENTIAL_RATE = '0.004';
    public const ACCOUNT_FIXED_TAX = '34.2';
    public const ACCOUNT_THRESHOLD = '5000';

    /** @return array{activityCode:string,valueSource:string}|null */
    public static function category(string $category): ?array
    {
        $categories = [
            'current_account' => ['activityCode' => '1', 'valueSource' => 'averageValue'],
            'listed_equity' => ['activityCode' => '2', 'valueSource' => 'finalValue'],
            'foreign_bond' => ['activityCode' => '3', 'valueSource' => 'finalValue'],
            'foreign_fund' => ['activityCode' => '4', 'valueSource' => 'finalValue'],
        ];
        return $categories[$category] ?? null;
    }

    public static function valueCriterionCode(string $criterion): ?string
    {
        $criteria = [
            'market_value' => '1',
            'nominal_value' => '2',
            'redemption_value' => '3',
            'acquisition_cost' => '4',
        ];
        return $criteria[$criterion] ?? null;
    }

    private function __construct()
    {
    }
}
