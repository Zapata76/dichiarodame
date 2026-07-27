<?php

declare(strict_types=1);

/**
 * Purpose: Represents a motivated, timestamped, and reversible manual correction.
 * Boundaries:
 * - Does not overwrite source evidence or apply the correction implicitly.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class Adjustment extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'adjustmentId',
            'targetFingerprint',
            'reason',
            'createdAtLocal',
            'impact',
            'reversible',
        ]);
        if (!isset($data['reversible']) || $data['reversible'] !== true) {
            throw new InvalidDomainValue('reversible', 'literal true');
        }
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'adjustmentId' => RecordFields::identifier(
                RecordFields::string($data, 'adjustmentId'),
                'adjustmentId'
            ),
            'targetFingerprint' => RecordFields::sha256(
                RecordFields::string($data, 'targetFingerprint'),
                'targetFingerprint'
            ),
            'reason' => RecordFields::string($data, 'reason'),
            'createdAtLocal' => RecordFields::timestamp(
                RecordFields::string($data, 'createdAtLocal'),
                'createdAtLocal'
            ),
            'impact' => self::impact(isset($data['impact']) ? $data['impact'] : null),
            'reversible' => true,
        ]);
    }

    /**
     * @param mixed $value
     * @return array{field:string,before:string|null,after:string|null}
     */
    private static function impact($value): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue('impact', 'adjustment impact object');
        }
        RecordFields::exact($value, ['field', 'before', 'after']);
        return [
            'field' => RecordFields::string($value, 'field'),
            'before' => RecordFields::nullableString($value, 'before'),
            'after' => RecordFields::nullableString($value, 'after'),
        ];
    }
}
