<?php

declare(strict_types=1);

/**
 * Purpose: Declares versioned PF-2026 mappings separately from tax determinations.
 * Boundaries:
 * - Contains form paths only; tax mechanics remain in annual rule sets.
 */

namespace DichiaroDaMe\Forms\RedditiPf2026;

final class FormCatalog
{
    /**
     * @return array<string,mixed>
     */
    public static function definition(): array
    {
        return [
            'schemaVersion' => '1.0.0',
            'model' => 'RedditiPf2026',
            'formYear' => '2026',
            'taxYear' => '2025',
            'mappings' => [
                [
                    'framework' => 'RT',
                    'status' => 'validated',
                    'mappingVersion' => RtFormMapper::VERSION,
                    'scope' => 'ordinary_equity_non_qualified',
                ],
                [
                    'framework' => 'RM',
                    'status' => 'validated',
                    'mappingVersion' => RmFormMapper::VERSION,
                    'scope' => 'foreign_dividend_interest_and_corporate_bond_coupon',
                ],
                [
                    'framework' => 'RW',
                    'status' => 'validated',
                    'mappingVersion' => RwFormMapper::VERSION,
                    'scope' => 'selected_foreign_financial_assets_and_relationships',
                ],
            ],
        ];
    }

    private function __construct()
    {
    }
}
