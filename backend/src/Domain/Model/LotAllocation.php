<?php

declare(strict_types=1);

/**
 * Purpose: Links a disposal event to an explicit quantity and historical lot cost.
 * Boundaries:
 * - Records a result but does not select or compute a lot-allocation policy.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Quantity;

final class LotAllocation extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'allocationId',
            'disposalFingerprint',
            'taxLotId',
            'quantity',
            'allocatedCost',
        ]);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'allocationId' => RecordFields::identifier(
                RecordFields::string($data, 'allocationId'),
                'allocationId'
            ),
            'disposalFingerprint' => RecordFields::sha256(
                RecordFields::string($data, 'disposalFingerprint'),
                'disposalFingerprint'
            ),
            'taxLotId' => RecordFields::identifier(
                RecordFields::string($data, 'taxLotId'),
                'taxLotId'
            ),
            'quantity' => (string) Quantity::fromString(
                RecordFields::string($data, 'quantity')
            ),
            'allocatedCost' => self::money($data),
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{amount:string,currency:string}
     */
    private static function money(array $data): array
    {
        if (!isset($data['allocatedCost']) || !is_array($data['allocatedCost'])) {
            throw new InvalidDomainValue('allocatedCost', 'money object');
        }
        /** @var array{amount:string,currency:string} $money */
        $money = $data['allocatedCost'];
        return Money::fromArray($money)->jsonSerialize();
    }
}
