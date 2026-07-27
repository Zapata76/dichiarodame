<?php

declare(strict_types=1);

/**
 * Purpose: Produces separate analytic and explicitly rounded decimal values.
 * Boundaries:
 * - Scale and method are mandatory caller inputs; no form or annual rule is hidden here.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class ExplicitRoundingService
{
    /**
     * @return array{analytic:string,rounded:string,scale:string,method:string}
     */
    public function round(string $value, int $scale, string $method): array
    {
        if (!in_array($method, ['half_up', 'truncate'], true)) {
            throw new InvalidDomainValue('roundingMethod', 'half_up or truncate');
        }
        $analytic = (string) Decimal::fromString($value);
        return [
            'analytic' => $analytic,
            'rounded' => DecimalMath::divide($analytic, '1', $scale, $method),
            'scale' => (string) $scale,
            'method' => $method,
        ];
    }
}
