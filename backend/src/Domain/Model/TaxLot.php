<?php

declare(strict_types=1);

/**
 * Purpose: Represents an explicit quantity and historical cost opened by source events.
 * Boundaries:
 * - Does not calculate lot allocation or choose a fiscal disposal method.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Quantity;

final class TaxLot extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'lotId',
            'instrumentId',
            'openedOn',
            'quantity',
            'remainingQuantity',
            'historicalCost',
            'sourceEventFingerprints',
        ]);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'lotId' => RecordFields::identifier(
                RecordFields::string($data, 'lotId'),
                'lotId'
            ),
            'instrumentId' => RecordFields::identifier(
                RecordFields::string($data, 'instrumentId'),
                'instrumentId'
            ),
            'openedOn' => (string) RecordFields::date(
                RecordFields::string($data, 'openedOn'),
                'openedOn'
            ),
            'quantity' => (string) Quantity::fromString(
                RecordFields::string($data, 'quantity')
            ),
            'remainingQuantity' => (string) Quantity::fromString(
                RecordFields::string($data, 'remainingQuantity')
            ),
            'historicalCost' => self::money($data, 'historicalCost'),
            'sourceEventFingerprints' => self::fingerprints(
                isset($data['sourceEventFingerprints'])
                    ? $data['sourceEventFingerprints']
                    : null
            ),
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{amount:string,currency:string}
     */
    private static function money(array $data, string $field): array
    {
        if (!isset($data[$field]) || !is_array($data[$field])) {
            throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue($field, 'money object');
        }
        /** @var array{amount:string,currency:string} $money */
        $money = $data[$field];
        return Money::fromArray($money)->jsonSerialize();
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function fingerprints($value): array
    {
        $items = RecordFields::stringList($value, 'sourceEventFingerprints');
        foreach ($items as $item) {
            RecordFields::sha256($item, 'sourceEventFingerprints');
        }
        return $items;
    }
}
