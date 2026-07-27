<?php

declare(strict_types=1);

/**
 * Purpose: Couples a canonical decimal amount with its original currency.
 * Boundaries:
 * - Does not round, convert, aggregate, or use floating-point arithmetic.
 */

namespace DichiaroDaMe\Domain\Value;

use JsonSerializable;

final class Money implements JsonSerializable
{
    /** @var Decimal */
    private $amount;
    /** @var Currency */
    private $currency;

    public function __construct(Decimal $amount, Currency $currency)
    {
        $this->amount = $amount;
        $this->currency = $currency;
    }

    /**
     * @param array{amount:string,currency:string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Decimal::fromString($data['amount']),
            Currency::fromString($data['currency'])
        );
    }

    public function amount(): Decimal
    {
        return $this->amount;
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    public function equals(self $other): bool
    {
        return $this->amount->equals($other->amount)
            && $this->currency->equals($other->currency);
    }

    /**
     * @return array{amount:string,currency:string}
     */
    public function jsonSerialize(): array
    {
        return [
            'amount' => (string) $this->amount,
            'currency' => (string) $this->currency,
        ];
    }
}
