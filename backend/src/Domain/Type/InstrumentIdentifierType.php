<?php

declare(strict_types=1);

/**
 * Purpose: Defines stable instrument identifier preference categories.
 * Boundaries:
 * - Ticker is available only as the least-stable fallback.
 */

namespace DichiaroDaMe\Domain\Type;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class InstrumentIdentifierType
{
    public const ISIN = 'isin';
    public const CONID = 'conid';
    public const STABLE = 'stable';
    public const TICKER = 'ticker';

    public static function assert(string $value): void
    {
        if (!in_array($value, [self::ISIN, self::CONID, self::STABLE, self::TICKER], true)) {
            throw new InvalidDomainValue('identifierType', 'known identifier preference');
        }
    }
}
