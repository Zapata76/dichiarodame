<?php

declare(strict_types=1);

/**
 * Purpose: Reads a repository-owned public rate snapshot for zero-configuration local lookup.
 * Boundaries:
 * - Contains no fiscal/user data and never writes to disk.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Domain\Port\ReferenceExchangeRateRepository;
use RuntimeException;

final class BundledExchangeRateRepository implements ReferenceExchangeRateRepository
{
    /** @var list<ReferenceExchangeRate> */
    private $rates;

    /** @param list<ReferenceExchangeRate> $rates */
    public function __construct(array $rates)
    {
        $this->rates = $rates;
    }

    public static function fromFile(string $path): self
    {
        $json = file_get_contents($path);
        if (!is_string($json)) {
            throw new RuntimeException('Bundled public exchange-rate snapshot is unavailable.');
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !isset($decoded['rates']) || !is_array($decoded['rates'])) {
            throw new RuntimeException('Bundled public exchange-rate snapshot is invalid.');
        }
        $rates = [];
        foreach ($decoded['rates'] as $rate) {
            if (!is_array($rate)) {
                throw new RuntimeException('Bundled public exchange-rate entry is invalid.');
            }
            /** @var array<string,mixed> $rate */
            $rates[] = ReferenceExchangeRate::fromArray($rate);
        }
        return new self($rates);
    }

    public function exact(string $base, string $quote, string $date): ?ReferenceExchangeRate
    {
        foreach ($this->rates as $rate) {
            if (
                $rate->baseCurrency() === $base
                && $rate->quoteCurrency() === $quote
                && $rate->referenceDate() === $date
            ) {
                return $rate;
            }
        }
        return null;
    }

    public function previous(
        string $base,
        string $quote,
        string $date,
        int $maximumDays
    ): ?ReferenceExchangeRate {
        $matches = array_values(array_filter(
            $this->rates,
            static function (ReferenceExchangeRate $rate) use ($base, $quote, $date, $maximumDays): bool {
                if (
                    $rate->baseCurrency() !== $base
                    || $rate->quoteCurrency() !== $quote
                    || $rate->referenceDate() >= $date
                ) {
                    return false;
                }
                $gap = (int) ((strtotime($date) - strtotime($rate->referenceDate())) / 86400);
                return $gap <= $maximumDays;
            }
        ));
        usort($matches, static function (
            ReferenceExchangeRate $left,
            ReferenceExchangeRate $right
        ): int {
            return strcmp($right->referenceDate(), $left->referenceDate());
        });
        return isset($matches[0]) ? $matches[0] : null;
    }

    public function import(array $rates): int
    {
        throw new RuntimeException('Bundled reference data is read-only.');
    }
}
