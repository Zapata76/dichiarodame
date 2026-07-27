<?php

declare(strict_types=1);

/**
 * Purpose: Resolves attributed official, inverse, fallback, identity, or manual rates.
 * Boundaries:
 * - Receives repositories and a year-bound manifest; performs no HTTP, SQL, or filesystem I/O.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Domain\Port\ExchangeRateProvider;
use DichiaroDaMe\Domain\Port\ReferenceExchangeRateRepository;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;

final class OfficialExchangeRateProvider implements ExchangeRateProvider
{
    /** @var ReferenceExchangeRateRepository */
    private $repository;
    /** @var RuleSetManifest */
    private $manifest;

    public function __construct(
        ReferenceExchangeRateRepository $repository,
        RuleSetManifest $manifest
    ) {
        $this->repository = $repository;
        $this->manifest = $manifest;
    }

    public function rate(Currency $base, Currency $quote, string $date): ExchangeRateValue
    {
        $snapshot = $this->resolve((string) $base, (string) $quote, $date, null);
        $data = $snapshot->toArray();
        $value = $data['rate'];
        if (!is_string($value)) {
            throw new InvalidDomainValue('exchangeRate', 'canonical decimal string');
        }
        return ExchangeRateValue::fromString($value);
    }

    /**
     * @param array<string,mixed>|null $manualAdjustment
     */
    public function resolve(
        string $base,
        string $quote,
        string $date,
        ?array $manualAdjustment
    ): ExchangeRateSnapshot {
        $base = (string) Currency::fromString($base);
        $quote = (string) Currency::fromString($quote);
        self::assertDate($date);
        if ($manualAdjustment !== null) {
            return $this->manual($base, $quote, $date, $manualAdjustment);
        }
        if ($base === $quote) {
            return $this->snapshot($base, $quote, $date, '1', [
                'date' => $date,
                'sourceId' => 'currency-identity',
                'datasetSha256' => null,
            ], false, 'identity', null);
        }
        $exact = $this->lookup('exact', $base, $quote, $date, 0);
        if ($exact !== null) {
            return $this->fromLookup($base, $quote, $date, $exact, false);
        }
        $policy = $this->manifest->fallbackPolicy();
        $maximumDays = self::maximumDays($policy['maximumPreviousDays']);
        $previous = $this->lookup('previous', $base, $quote, $date, $maximumDays);
        if ($previous === null) {
            throw new InvalidDomainValue(
                'exchangeRate',
                'official or motivated manual rate available'
            );
        }
        return $this->fromLookup($base, $quote, $date, $previous, true);
    }

    /**
     * @return array{rate:ReferenceExchangeRate,inverse:bool}|null
     */
    private function lookup(
        string $kind,
        string $base,
        string $quote,
        string $date,
        int $maximumDays
    ): ?array {
        $direct = $kind === 'exact'
            ? $this->repository->exact($base, $quote, $date)
            : $this->repository->previous($base, $quote, $date, $maximumDays);
        if ($direct !== null) {
            return ['rate' => $direct, 'inverse' => false];
        }
        $inverse = $kind === 'exact'
            ? $this->repository->exact($quote, $base, $date)
            : $this->repository->previous($quote, $base, $date, $maximumDays);
        return $inverse === null ? null : ['rate' => $inverse, 'inverse' => true];
    }

    /**
     * @param array{rate:ReferenceExchangeRate,inverse:bool} $lookup
     */
    private function fromLookup(
        string $base,
        string $quote,
        string $requestedDate,
        array $lookup,
        bool $fallback
    ): ExchangeRateSnapshot {
        $rate = $lookup['rate'];
        $value = $lookup['inverse']
            ? DecimalMath::divide('1', $rate->rate(), 18, 'half_up')
            : $rate->rate();
        return $this->snapshot($base, $quote, $requestedDate, $value, [
            'date' => $rate->referenceDate(),
            'sourceId' => $rate->sourceId(),
            'datasetSha256' => $rate->datasetSha256(),
        ], $fallback, $fallback ? $this->manifest->fallbackPolicy()['name'] : 'exact', null);
    }

    /**
     * @param array<string,mixed> $adjustment
     */
    private function manual(
        string $base,
        string $quote,
        string $date,
        array $adjustment
    ): ExchangeRateSnapshot {
        $keys = array_keys($adjustment);
        sort($keys, SORT_STRING);
        if (
            $keys !== ['rate', 'reason']
            || !is_string($adjustment['rate'])
            || !is_string($adjustment['reason'])
            || trim($adjustment['reason']) === ''
        ) {
            throw new InvalidDomainValue(
                'manualAdjustment',
                'exact rate and non-empty reason'
            );
        }
        $rate = (string) ExchangeRateValue::fromString($adjustment['rate']);
        return $this->snapshot($base, $quote, $date, $rate, [
            'date' => $date,
            'sourceId' => 'manual-adjustment',
            'datasetSha256' => null,
        ], true, 'manual_adjustment', trim($adjustment['reason']));
    }

    /**
     * @param array{date:string,sourceId:string,datasetSha256:?string} $evidence
     */
    private function snapshot(
        string $base,
        string $quote,
        string $requestedDate,
        string $rate,
        array $evidence,
        bool $fallback,
        string $policy,
        ?string $manualReason
    ): ExchangeRateSnapshot {
        return ExchangeRateSnapshot::create([
            'baseCurrency' => $base,
            'datasetSha256' => $evidence['datasetSha256'],
            'effectiveDate' => $evidence['date'],
            'fallbackApplied' => $fallback,
            'fallbackPolicy' => $policy,
            'manualReason' => $manualReason,
            'quoteCurrency' => $quote,
            'rate' => $rate,
            'requestedDate' => $requestedDate,
            'ruleSetVersion' => $this->manifest->version(),
            'sourceId' => $evidence['sourceId'],
        ]);
    }

    private static function maximumDays(string $value): int
    {
        if (preg_match('/^\d{1,2}$/D', $value) !== 1) {
            throw new InvalidDomainValue('maximumPreviousDays', 'bounded integer string');
        }
        $days = (int) $value;
        if ($days < 1 || $days > 31) {
            throw new InvalidDomainValue('maximumPreviousDays', 'between one and 31');
        }
        return $days;
    }

    private static function assertDate(string $date): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
            throw new InvalidDomainValue('exchangeRateDate', 'ISO calendar date');
        }
    }
}
