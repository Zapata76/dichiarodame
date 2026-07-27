<?php

declare(strict_types=1);

/**
 * Purpose: Represents a canonical percentage between zero and one hundred inclusive.
 * Boundaries:
 * - Does not infer whether a caller uses a percentage or fractional rate convention.
 */

namespace DichiaroDaMe\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use JsonSerializable;

final class Percentage implements JsonSerializable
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
        $zero = Decimal::fromString('0');
        $hundred = Decimal::fromString('100');
        if ($decimal->compareTo($zero) < 0 || $decimal->compareTo($hundred) > 0) {
            throw new InvalidDomainValue('percentage', 'between zero and one hundred');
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
