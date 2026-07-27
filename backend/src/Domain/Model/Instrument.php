<?php

declare(strict_types=1);

/**
 * Purpose: Represents a broker-neutral instrument with stable-identifier preference.
 * Boundaries:
 * - Does not resolve symbols over the network or infer fiscal classifications.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Type\EventStatus;
use DichiaroDaMe\Domain\Type\InstrumentIdentifierType;
use DichiaroDaMe\Domain\Value\Currency;

final class Instrument extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'instrumentId',
            'identifierType',
            'identifierValue',
            'isin',
            'conid',
            'ticker',
            'displayName',
            'currency',
            'instrumentType',
            'status',
        ]);
        $identifierType = RecordFields::string($data, 'identifierType');
        $status = RecordFields::string($data, 'status');
        InstrumentIdentifierType::assert($identifierType);
        EventStatus::assert($status);
        $currency = RecordFields::nullableString($data, 'currency');
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'instrumentId' => RecordFields::identifier(
                RecordFields::string($data, 'instrumentId'),
                'instrumentId'
            ),
            'identifierType' => $identifierType,
            'identifierValue' => RecordFields::string($data, 'identifierValue'),
            'isin' => RecordFields::nullableString($data, 'isin'),
            'conid' => RecordFields::nullableString($data, 'conid'),
            'ticker' => RecordFields::nullableString($data, 'ticker'),
            'displayName' => RecordFields::nullableString($data, 'displayName'),
            'currency' => $currency === null
                ? null
                : (string) Currency::fromString($currency),
            'instrumentType' => RecordFields::string($data, 'instrumentType'),
            'status' => $status,
        ]);
    }
}
