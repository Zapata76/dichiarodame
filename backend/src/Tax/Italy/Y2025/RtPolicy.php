<?php

declare(strict_types=1);

/**
 * Purpose: Declares the explicit 2025 ordinary-equity Quadro RT mechanics.
 * Boundaries:
 * - Contains constants only; unsupported classifications have no inferred treatment.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

final class RtPolicy
{
    public const RULE_SET_VERSION = 'it-2025-pf2026.0.2.0';
    public const TAX_YEAR = '2025';
    public const FORM_YEAR = '2026';
    public const CLASSIFICATION = 'ordinary_equity_non_qualified';
    public const LOT_ORDER = 'newest_first';
    public const COST_SCALE = 12;
    public const ROUNDING = 'half_up';
    public const TAX_RATE = '0.26';
    public const PROCEEDS_DATE = 'trade_date';
    public const COST_DATE = 'acquisition_date';

    private function __construct()
    {
    }
}
