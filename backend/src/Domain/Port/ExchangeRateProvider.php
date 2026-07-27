<?php

declare(strict_types=1);

/**
 * Purpose: Defines the replaceable domain port for dated currency exchange rates.
 * Boundaries:
 * - Does not prescribe an endpoint, database, cache, or fallback policy.
 */

namespace DichiaroDaMe\Domain\Port;

use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;

interface ExchangeRateProvider
{
    public function rate(Currency $base, Currency $quote, string $date): ExchangeRateValue;
}
