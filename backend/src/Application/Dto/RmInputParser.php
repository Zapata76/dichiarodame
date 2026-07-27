<?php

declare(strict_types=1);

/**
 * Purpose: Parses bounded evidence records for the stateless Quadro RM request.
 * Boundaries:
 * - Validates canonical values only and performs no tax calculation, mapping, or I/O.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Value\Money;

final class RmInputParser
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
     * @return list<array<string,string>>
     */
    public static function classifications($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'category',
                'eventFingerprint',
                'rationale',
                'sourceDocumentHash',
                'sourceLocator',
                'stateCode',
            ]);
            $category = RecordFields::string($item, 'category');
            if (
                !in_array(
                    $category,
                    [
                        'foreign_dividend_non_qualified',
                        'foreign_account_interest',
                        'foreign_corporate_bond_coupon',
                        'payment_in_lieu',
                        'return_of_capital',
                        'unclassified',
                        'unsupported',
                    ],
                    true
                )
            ) {
                throw new InvalidDomainValue('category', 'documented RM classification');
            }
            $stateCode = RecordFields::string($item, 'stateCode');
            if (preg_match('/^\d{3}$/D', $stateCode) !== 1) {
                throw new InvalidDomainValue('stateCode', 'three-digit foreign state code');
            }
            return [
                'eventFingerprint' => RecordFields::sha256(
                    RecordFields::string($item, 'eventFingerprint'),
                    'eventFingerprint'
                ),
                'category' => $category,
                'stateCode' => $stateCode,
                'rationale' => RecordFields::string($item, 'rationale'),
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'incomeClassifications', 20000));
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    public static function withholdingLinks($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'incomeFingerprint',
                'rationale',
                'sourceDocumentHash',
                'sourceLocator',
                'withholdingFingerprints',
            ]);
            $withholdings = RecordFields::stringList(
                $item['withholdingFingerprints'],
                'withholdingFingerprints'
            );
            foreach ($withholdings as $fingerprint) {
                RecordFields::sha256($fingerprint, 'withholdingFingerprint');
            }
            if (count(array_unique($withholdings)) !== count($withholdings)) {
                throw new InvalidDomainValue(
                    'withholdingFingerprints',
                    'unique withholding references'
                );
            }
            sort($withholdings, SORT_STRING);
            return [
                'incomeFingerprint' => RecordFields::sha256(
                    RecordFields::string($item, 'incomeFingerprint'),
                    'incomeFingerprint'
                ),
                'withholdingFingerprints' => $withholdings,
                'rationale' => RecordFields::string($item, 'rationale'),
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'withholdingLinks', 20000));
    }

    /**
     * @param mixed $value
     * @return list<array<string,mixed>>
     */
    public static function controls($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'amount',
                'category',
                'controlId',
                'precision',
                'reportType',
                'sourceDocumentHash',
                'sourceLocator',
                'stateCode',
            ]);
            $reportType = RecordFields::string($item, 'reportType');
            if (!in_array($reportType, ['crs', 'dividend_report', '1042_s'], true)) {
                throw new InvalidDomainValue('reportType', 'supported RM control report');
            }
            $category = RecordFields::string($item, 'category');
            if (
                !in_array(
                    $category,
                    [
                        'foreign_dividend_non_qualified',
                        'foreign_account_interest',
                        'foreign_corporate_bond_coupon',
                    ],
                    true
                )
            ) {
                throw new InvalidDomainValue('category', 'supported RM control category');
            }
            $precision = RecordFields::string($item, 'precision');
            if (!in_array($precision, ['analytic', 'whole_euro'], true)) {
                throw new InvalidDomainValue('precision', 'analytic or whole_euro');
            }
            $stateCode = RecordFields::string($item, 'stateCode');
            if (preg_match('/^\d{3}$/D', $stateCode) !== 1) {
                throw new InvalidDomainValue('stateCode', 'three-digit foreign state code');
            }
            if (!is_array($item['amount'])) {
                throw new InvalidDomainValue('amount', 'EUR money object');
            }
            /** @var array{amount:string,currency:string} $money */
            $money = $item['amount'];
            $normalized = Money::fromArray($money)->jsonSerialize();
            if ($normalized['currency'] !== 'EUR') {
                throw new InvalidDomainValue('amount', 'EUR control amount');
            }
            return [
                'controlId' => RecordFields::identifier(
                    RecordFields::string($item, 'controlId'),
                    'controlId'
                ),
                'reportType' => $reportType,
                'category' => $category,
                'stateCode' => $stateCode,
                'amount' => $normalized,
                'precision' => $precision,
                'sourceDocumentHash' => RecordFields::sha256(
                    RecordFields::string($item, 'sourceDocumentHash'),
                    'sourceDocumentHash'
                ),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'controlReports', 10000));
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
