<?php

declare(strict_types=1);

/**
 * Purpose: Parses bounded supporting records for the stateless Quadro RT request.
 * Boundaries:
 * - Validates canonical values only and performs no calculation, mapping, or I/O.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\Instrument;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Value\Money;

final class RtInputParser
{
    /**
     * @param mixed $value
     * @return list<CanonicalEvent>
     */
    public static function events($value): array
    {
        return array_map(static function (array $item): CanonicalEvent {
            return CanonicalEvent::fromArray($item);
        }, self::records($value, 'events', 20000));
    }

    /**
     * @param mixed $value
     * @return list<TaxLot>
     */
    public static function openingLots($value): array
    {
        return array_map(static function (array $item): TaxLot {
            return TaxLot::fromArray($item);
        }, self::records($value, 'openingLots', 10000));
    }

    /**
     * @param mixed $value
     * @return list<Adjustment>
     */
    public static function adjustments($value): array
    {
        return array_map(static function (array $item): Adjustment {
            return Adjustment::fromArray($item);
        }, self::records($value, 'adjustments', 1000));
    }

    /**
     * @param mixed $value
     * @return list<Instrument>
     */
    public static function instruments($value): array
    {
        return array_map(static function (array $item): Instrument {
            return Instrument::fromArray($item);
        }, self::records($value, 'instruments', 10000));
    }

    /**
     * @param mixed $value
     * @return list<ExchangeRateSnapshot>
     */
    public static function exchangeRates($value): array
    {
        return array_map(static function (array $item): ExchangeRateSnapshot {
            return ExchangeRateSnapshot::fromArray($item);
        }, self::records($value, 'exchangeRates', 40000));
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    public static function classifications($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'category',
                'instrumentId',
                'rationale',
                'sourceDocumentHash',
                'sourceLocator',
            ]);
            $category = RecordFields::string($item, 'category');
            if (
                !in_array(
                    $category,
                    [
                        'ordinary_equity_non_qualified',
                        'unreviewed',
                        'unsupported',
                    ],
                    true
                )
            ) {
                throw new InvalidDomainValue('category', 'supported RT classification');
            }
            return [
                'instrumentId' => RecordFields::identifier(
                    RecordFields::string($item, 'instrumentId'),
                    'instrumentId'
                ),
                'category' => $category,
                'rationale' => RecordFields::string($item, 'rationale'),
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'instrumentClassifications', 10000));
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    public static function priorLosses($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'amount',
                'lossId',
                'sourceDocumentHash',
                'sourceLocator',
                'sourceType',
                'taxYear',
            ]);
            $sourceType = RecordFields::string($item, 'sourceType');
            if (!in_array($sourceType, ['prior_return', 'intermediary_certificate'], true)) {
                throw new InvalidDomainValue('sourceType', 'documented RT loss source');
            }
            if (!is_array($item['amount'])) {
                throw new InvalidDomainValue('amount', 'money object');
            }
            /** @var array{amount:string,currency:string} $money */
            $money = $item['amount'];
            $normalizedMoney = Money::fromArray($money)->jsonSerialize();
            $year = self::year($item, 'taxYear');
            if (
                $normalizedMoney['currency'] !== 'EUR'
                || (int) $year < 2021
                || (int) $year > 2024
            ) {
                throw new InvalidDomainValue(
                    'priorLosses',
                    'EUR losses from tax years 2021 through 2024'
                );
            }
            return [
                'lossId' => RecordFields::identifier(
                    RecordFields::string($item, 'lossId'),
                    'lossId'
                ),
                'taxYear' => $year,
                'sourceType' => $sourceType,
                'amount' => $normalizedMoney,
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'priorLosses', 1000));
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    public static function comparisons($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'disposalFingerprint',
                'realizedResult',
                'sourceDocumentHash',
                'sourceLocator',
            ]);
            if (!is_array($item['realizedResult'])) {
                throw new InvalidDomainValue('realizedResult', 'money object');
            }
            /** @var array{amount:string,currency:string} $money */
            $money = $item['realizedResult'];
            $normalizedMoney = Money::fromArray($money)->jsonSerialize();
            if ($normalizedMoney['currency'] !== 'EUR') {
                throw new InvalidDomainValue(
                    'realizedResult',
                    'EUR control amount'
                );
            }
            return [
                'disposalFingerprint' => RecordFields::sha256(
                    RecordFields::string($item, 'disposalFingerprint'),
                    'disposalFingerprint'
                ),
                'realizedResult' => $normalizedMoney,
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'realizedComparisons', 20000));
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function year(array $data, string $field): string
    {
        $year = RecordFields::string($data, $field);
        if (preg_match('/^\d{4}$/D', $year) !== 1) {
            throw new InvalidDomainValue($field, 'four-digit year');
        }
        return $year;
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    private static function records($value, string $field, int $limit): array
    {
        if (!is_array($value) || array_values($value) !== $value || count($value) > $limit) {
            throw new InvalidDomainValue($field, 'bounded object list');
        }
        foreach ($value as $record) {
            if (!is_array($record)) {
                throw new InvalidDomainValue($field, 'object list');
            }
        }
        /** @var list<array<string,mixed>> $value */
        return $value;
    }

    private function __construct()
    {
    }
}
