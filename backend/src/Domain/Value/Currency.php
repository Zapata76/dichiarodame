<?php

declare(strict_types=1);

/**
 * Purpose: Represents an uppercase ISO-style three-letter currency code.
 * Boundaries:
 * - Does not perform exchange-rate lookup or assume a broker base currency.
 */

namespace DichiaroDaMe\Domain\Value;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use JsonSerializable;

final class Currency implements JsonSerializable
{
    public const EUR = 'EUR';
    public const USD = 'USD';
    public const GBP = 'GBP';
    public const CHF = 'CHF';
    public const JPY = 'JPY';
    public const CAD = 'CAD';
    public const AUD = 'AUD';

    /** @var string */
    private $code;

    private function __construct(string $code)
    {
        $this->code = $code;
    }

    public static function fromString(string $code): self
    {
        if (preg_match('/^[A-Z]{3}$/D', $code) !== 1) {
            throw new InvalidDomainValue('currency', 'three uppercase letters');
        }
        return new self($code);
    }

    public function equals(self $other): bool
    {
        return $this->code === (string) $other;
    }

    public function jsonSerialize(): string
    {
        return $this->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
