<?php

declare(strict_types=1);

/**
 * Purpose: Represents a strictly positive canonical exchange-rate value.
 * Boundaries:
 * - Carries no source, date, direction, rounding, or network behavior.
 */

namespace DichiaroDaMe\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use JsonSerializable;

final class ExchangeRateValue implements JsonSerializable
{
    /** @var Decimal */
    private $value;

    private function __construct(Decimal $value)
    {
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        $decimal = Decimal::fromString($value);
        if (!$decimal->isPositive()) {
            throw new InvalidDomainValue('exchangeRate', 'strictly positive');
        }
        return new self($decimal);
    }

    public function decimal(): Decimal
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return (string) $this->value;
    }

    public function __toString(): string
    {
        return (string) $this->value;
    }
}
