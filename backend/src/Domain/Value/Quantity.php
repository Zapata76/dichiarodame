<?php

declare(strict_types=1);

/**
 * Purpose: Represents a signed canonical instrument quantity without binary floats.
 * Boundaries:
 * - Does not apply lot, reconciliation, or instrument-specific precision rules.
 */

namespace DichiaroDaMe\Domain\Value;

use JsonSerializable;

final class Quantity implements JsonSerializable
{
    /** @var Decimal */
    private $value;

    private function __construct(Decimal $value)
    {
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        return new self(Decimal::fromString($value));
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
