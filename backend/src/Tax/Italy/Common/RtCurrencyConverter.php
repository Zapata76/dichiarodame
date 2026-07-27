<?php

declare(strict_types=1);

/**
 * Purpose: Converts analytic RT amounts to EUR from immutable request snapshots.
 * Boundaries:
 * - Performs no lookup or I/O; missing and conflicting snapshots fail closed.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class RtCurrencyConverter
{
    /** @var array<string,ExchangeRateSnapshot> */
    private $snapshots = [];
    /**
     * @param list<ExchangeRateSnapshot> $snapshots
     */
    public function __construct(array $snapshots, string $ruleSetVersion)
    {
        foreach ($snapshots as $snapshot) {
            if ($snapshot->ruleSetVersion() !== $ruleSetVersion) {
                throw new InvalidDomainValue(
                    'exchangeRates',
                    'snapshots bound to requested rule set'
                );
            }
            $key = self::key(
                $snapshot->requestedDate(),
                $snapshot->baseCurrency(),
                $snapshot->quoteCurrency()
            );
            if (
                isset($this->snapshots[$key])
                && $this->snapshots[$key]->snapshotId() !== $snapshot->snapshotId()
            ) {
                throw new InvalidDomainValue(
                    'exchangeRates',
                    'one immutable snapshot per date and currency pair'
                );
            }
            $this->snapshots[$key] = $snapshot;
        }
    }

    /**
     * @return array{amount:string,snapshotIds:list<string>}
     */
    public function toEuro(string $amount, string $currency, string $date): array
    {
        $amount = (string) Decimal::fromString($amount);
        if ($currency === 'EUR') {
            return ['amount' => $amount, 'snapshotIds' => []];
        }
        $key = self::key($date, 'EUR', $currency);
        if (!isset($this->snapshots[$key])) {
            throw new InvalidDomainValue(
                'exchangeRates',
                'EUR/' . $currency . ' snapshot requested for ' . $date
            );
        }
        $snapshot = $this->snapshots[$key];
        return [
            'amount' => DecimalMath::divide(
                $amount,
                $snapshot->rate(),
                12,
                'half_up'
            ),
            'snapshotIds' => [$snapshot->snapshotId()],
        ];
    }

    private static function key(string $date, string $base, string $quote): string
    {
        return $date . '|' . $base . '|' . $quote;
    }
}
