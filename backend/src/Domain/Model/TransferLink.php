<?php

declare(strict_types=1);

/**
 * Purpose: Links transfer-out and transfer-in facts without creating a trade.
 * Responsibilities:
 * - Preserve original acquisition date, quantity, cost, and explicit status.
 * Boundaries:
 * - Does not infer missing cost or generate purchase/sale events.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Type\EventStatus;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Quantity;

final class TransferLink extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'transferLinkId',
            'outboundFingerprint',
            'inboundFingerprint',
            'quantity',
            'originalAcquisitionDate',
            'originalCost',
            'status',
        ]);
        $status = RecordFields::string($data, 'status');
        EventStatus::assert($status);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'transferLinkId' => RecordFields::identifier(
                RecordFields::string($data, 'transferLinkId'),
                'transferLinkId'
            ),
            'outboundFingerprint' => RecordFields::sha256(
                RecordFields::string($data, 'outboundFingerprint'),
                'outboundFingerprint'
            ),
            'inboundFingerprint' => RecordFields::sha256(
                RecordFields::string($data, 'inboundFingerprint'),
                'inboundFingerprint'
            ),
            'quantity' => (string) Quantity::fromString(
                RecordFields::string($data, 'quantity')
            ),
            'originalAcquisitionDate' => (string) RecordFields::date(
                RecordFields::string($data, 'originalAcquisitionDate'),
                'originalAcquisitionDate'
            ),
            'originalCost' => self::money($data),
            'status' => $status,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{amount:string,currency:string}
     */
    private static function money(array $data): array
    {
        if (!isset($data['originalCost']) || !is_array($data['originalCost'])) {
            throw new InvalidDomainValue('originalCost', 'money object');
        }
        /** @var array{amount:string,currency:string} $money */
        $money = $data['originalCost'];
        return Money::fromArray($money)->jsonSerialize();
    }
}
