<?php

declare(strict_types=1);

/**
 * Purpose: Declares the explicit 2025 supported Quadro RM mechanics.
 * Boundaries:
 * - Contains constants only; ambiguous income categories have no inferred treatment.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

final class RmPolicy
{
    public const RULE_SET_VERSION = 'it-2025-pf2026.0.3.0';
    public const TAX_YEAR = '2025';
    public const FORM_YEAR = '2026';
    public const TAX_RATE = '0.26';
    public const PAYMENT_DATE = 'payment_date';
    public const TAXABLE_BASE = 'gross_foreign_withholding';
    public const AGGREGATION = 'type_and_state';

    /** @return array{formLine:string,rmTypeCode:string|null,rate:string}|null */
    public static function treatment(string $category): ?array
    {
        if ($category === 'foreign_dividend_non_qualified') {
            return ['formLine' => 'RM31', 'rmTypeCode' => 'H', 'rate' => self::TAX_RATE];
        }
        if ($category === 'foreign_account_interest') {
            return ['formLine' => 'RM31', 'rmTypeCode' => 'G', 'rate' => self::TAX_RATE];
        }
        if ($category === 'foreign_corporate_bond_coupon') {
            return ['formLine' => 'RM32', 'rmTypeCode' => null, 'rate' => self::TAX_RATE];
        }
        return null;
    }

    private function __construct()
    {
    }
}
