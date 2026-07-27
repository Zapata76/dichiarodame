<?php

declare(strict_types=1);

/**
 * Purpose: Defines broker-neutral lookup and import operations for public exchange rates.
 * Boundaries:
 * - Does not expose infrastructure, user data, or fallback decisions.
 */

namespace DichiaroDaMe\Domain\Port;

use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;

interface ReferenceExchangeRateRepository
{
    public function exact(string $base, string $quote, string $date): ?ReferenceExchangeRate;

    public function previous(
        string $base,
        string $quote,
        string $date,
        int $maximumDays
    ): ?ReferenceExchangeRate;

    /**
     * @param list<ReferenceExchangeRate> $rates
     */
    public function import(array $rates): int;
}
