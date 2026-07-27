<?php

declare(strict_types=1);

/**
 * Purpose: Validates bounded documentary evidence for stateless Quadro RW runs.
 * Boundaries:
 * - Performs no valuation inference, aggregation, tax calculation, mapping, or I/O.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Tax\Italy\Y2025\RwPolicy;

/**
 * @phpstan-type RwMoney array{amount:string,currency:string}
 * @phpstan-type RwHolding array{
 *   holdingId:string,relationshipId:string,intermediaryGroupId:string,assetId:string,
 *   category:string,stateCode:string,ownershipPercent:string,valueCriterion:string,
 *   periodStart:string,periodEnd:string,initialValue:RwMoney,finalValue:RwMoney,
 *   averageValue:RwMoney|null,maximumValue:RwMoney|null,preferentialJurisdiction:bool,
 *   sourceDocumentHash:string,sourceLocator:string
 * }
 * @phpstan-type RwRelationship array{
 *   relationshipId:string,stateCode:string,ownershipPercent:string,valueCriterion:string,
 *   periodStart:string,periodEnd:string,initialValue:RwMoney,finalValue:RwMoney,
 *   preferentialJurisdiction:bool,sourceDocumentHash:string,sourceLocator:string
 * }
 * @phpstan-type RwSelection array{
 *   scenarioId:string,confirmed:bool,rationale:string,
 *   sourceDocumentHash:string,sourceLocator:string
 * }
 */
final class RwInputParser
{
    /**
     * @param mixed $value
     * @return list<RwHolding>
     */
    public static function holdings($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'assetId', 'averageValue', 'category', 'finalValue', 'holdingId',
                'initialValue', 'intermediaryGroupId', 'maximumValue',
                'ownershipPercent', 'periodEnd', 'periodStart',
                'preferentialJurisdiction', 'relationshipId', 'sourceDocumentHash',
                'sourceLocator', 'stateCode', 'valueCriterion',
            ]);
            $category = RecordFields::string($item, 'category');
            if (RwPolicy::category($category) === null) {
                throw new InvalidDomainValue('category', 'supported RW financial asset');
            }
            $criterion = RecordFields::string($item, 'valueCriterion');
            if (RwPolicy::valueCriterionCode($criterion) === null) {
                throw new InvalidDomainValue('valueCriterion', 'supported RW criterion');
            }
            $average = self::nullableMoney($item['averageValue'], 'averageValue');
            if ($category === 'current_account' && $average === null) {
                throw new InvalidDomainValue('averageValue', 'EUR amount for current account');
            }
            return [
                'holdingId' => self::id($item, 'holdingId'),
                'relationshipId' => self::id($item, 'relationshipId'),
                'intermediaryGroupId' => self::id($item, 'intermediaryGroupId'),
                'assetId' => self::id($item, 'assetId'),
                'category' => $category,
                'stateCode' => self::state($item),
                'ownershipPercent' => self::percentage($item, 'ownershipPercent'),
                'valueCriterion' => $criterion,
                'periodStart' => self::date($item, 'periodStart'),
                'periodEnd' => self::date($item, 'periodEnd'),
                'initialValue' => self::money($item['initialValue'], 'initialValue'),
                'finalValue' => self::money($item['finalValue'], 'finalValue'),
                'averageValue' => $average,
                'maximumValue' => self::nullableMoney($item['maximumValue'], 'maximumValue'),
                'preferentialJurisdiction' => self::boolean($item, 'preferentialJurisdiction'),
                'sourceDocumentHash' => self::hash($item),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'holdingPeriods', 20000));
    }

    /**
     * @param mixed $value
     * @return list<RwRelationship>
     */
    public static function relationships($value): array
    {
        return array_map(static function (array $item): array {
            RecordFields::exact($item, [
                'finalValue', 'initialValue', 'ownershipPercent', 'periodEnd',
                'periodStart', 'preferentialJurisdiction', 'relationshipId',
                'sourceDocumentHash', 'sourceLocator', 'stateCode', 'valueCriterion',
            ]);
            $criterion = RecordFields::string($item, 'valueCriterion');
            if (RwPolicy::valueCriterionCode($criterion) === null) {
                throw new InvalidDomainValue('valueCriterion', 'supported RW criterion');
            }
            return [
                'relationshipId' => self::id($item, 'relationshipId'),
                'stateCode' => self::state($item),
                'ownershipPercent' => self::percentage($item, 'ownershipPercent'),
                'valueCriterion' => $criterion,
                'periodStart' => self::date($item, 'periodStart'),
                'periodEnd' => self::date($item, 'periodEnd'),
                'initialValue' => self::money($item['initialValue'], 'initialValue'),
                'finalValue' => self::money($item['finalValue'], 'finalValue'),
                'preferentialJurisdiction' => self::boolean($item, 'preferentialJurisdiction'),
                'sourceDocumentHash' => self::hash($item),
                'sourceLocator' => RecordFields::string($item, 'sourceLocator'),
            ];
        }, self::records($value, 'relationshipValuations', 10000));
    }

    /**
     * @param mixed $value
     * @return RwSelection|null
     */
    public static function selection($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw new InvalidDomainValue('scenarioSelection', 'object or null');
        }
        RecordFields::exact($value, [
            'confirmed', 'rationale', 'scenarioId', 'sourceDocumentHash', 'sourceLocator',
        ]);
        return [
            'scenarioId' => self::id($value, 'scenarioId'),
            'confirmed' => self::boolean($value, 'confirmed'),
            'rationale' => RecordFields::string($value, 'rationale'),
            'sourceDocumentHash' => self::hash($value),
            'sourceLocator' => RecordFields::string($value, 'sourceLocator'),
        ];
    }

    /** @param array<string,mixed> $data */
    public static function year(array $data, string $field): string
    {
        $value = RecordFields::string($data, $field);
        if (preg_match('/^\d{4}$/D', $value) !== 1) {
            throw new InvalidDomainValue($field, 'four-digit year');
        }
        return $value;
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
        return $value;
    }

    /**
     * @param mixed $value
     * @return RwMoney
     */
    private static function money($value, string $field): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue($field, 'EUR money object');
        }
        /** @var array{amount:string,currency:string} $value */
        $money = Money::fromArray($value)->jsonSerialize();
        if ($money['currency'] !== 'EUR' || Decimal::fromString($money['amount'])->isNegative()) {
            throw new InvalidDomainValue($field, 'non-negative EUR money');
        }
        return $money;
    }

    /**
     * @param mixed $value
     * @return RwMoney|null
     */
    private static function nullableMoney($value, string $field): ?array
    {
        return $value === null ? null : self::money($value, $field);
    }

    /** @param array<string,mixed> $item */
    private static function percentage(array $item, string $field): string
    {
        $value = (string) Decimal::fromString(RecordFields::string($item, $field));
        if (
            Decimal::fromString($value)->isNegative()
            || Decimal::fromString($value)->compareTo(Decimal::fromString('100')) > 0
        ) {
            throw new InvalidDomainValue($field, 'percentage from zero through 100');
        }
        return $value;
    }

    /** @param array<string,mixed> $item */
    private static function id(array $item, string $field): string
    {
        return RecordFields::identifier(RecordFields::string($item, $field), $field);
    }

    /** @param array<string,mixed> $item */
    private static function state(array $item): string
    {
        $state = RecordFields::string($item, 'stateCode');
        if (preg_match('/^\d{3}$/D', $state) !== 1) {
            throw new InvalidDomainValue('stateCode', 'three-digit foreign state code');
        }
        return $state;
    }

    /** @param array<string,mixed> $item */
    private static function date(array $item, string $field): string
    {
        $date = RecordFields::date(RecordFields::string($item, $field), $field);
        if ($date === null) {
            throw new InvalidDomainValue($field, 'ISO date');
        }
        return $date;
    }

    /** @param array<string,mixed> $item */
    private static function boolean(array $item, string $field): bool
    {
        if (!array_key_exists($field, $item) || !is_bool($item[$field])) {
            throw new InvalidDomainValue($field, 'boolean');
        }
        return $item[$field];
    }

    /** @param array<string,mixed> $item */
    private static function hash(array $item): string
    {
        return RecordFields::sha256(
            RecordFields::string($item, 'sourceDocumentHash'),
            'sourceDocumentHash'
        );
    }

    private function __construct()
    {
    }
}
