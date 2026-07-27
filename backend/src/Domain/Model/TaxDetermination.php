<?php

declare(strict_types=1);

/**
 * Purpose: Represents an analytic rule-set result before any declaration-form mapping.
 * Responsibilities:
 * - Preserve scenario, rule-set version, input fingerprints, amounts, status, and warnings.
 * Boundaries:
 * - Does not contain RT/RM/RW row identifiers or persist calculation results.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Type\EventStatus;
use DichiaroDaMe\Domain\Value\Money;

final class TaxDetermination extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'determinationId',
            'determinationType',
            'inputFingerprints',
            'scenarioId',
            'ruleSetVersion',
            'amounts',
            'status',
            'warnings',
        ]);
        $status = RecordFields::string($data, 'status');
        EventStatus::assert($status);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'determinationId' => RecordFields::identifier(
                RecordFields::string($data, 'determinationId'),
                'determinationId'
            ),
            'determinationType' => RecordFields::string($data, 'determinationType'),
            'inputFingerprints' => self::fingerprints(
                isset($data['inputFingerprints']) ? $data['inputFingerprints'] : null
            ),
            'scenarioId' => RecordFields::identifier(
                RecordFields::string($data, 'scenarioId'),
                'scenarioId'
            ),
            'ruleSetVersion' => RecordFields::string($data, 'ruleSetVersion'),
            'amounts' => self::amounts(isset($data['amounts']) ? $data['amounts'] : null),
            'status' => $status,
            'warnings' => RecordFields::stringList(
                isset($data['warnings']) ? $data['warnings'] : null,
                'warnings'
            ),
        ]);
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    private static function fingerprints($value): array
    {
        $items = RecordFields::stringList($value, 'inputFingerprints');
        foreach ($items as $item) {
            RecordFields::sha256($item, 'inputFingerprints');
        }
        return $items;
    }

    /**
     * @param mixed $value
     * @return array<string,array{amount:string,currency:string}>
     */
    private static function amounts($value): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue('amounts', 'named money map');
        }
        $normalized = [];
        foreach ($value as $name => $money) {
            if (!is_string($name) || !is_array($money)) {
                throw new InvalidDomainValue('amounts', 'named money map');
            }
            /** @var array{amount:string,currency:string} $money */
            $normalized[$name] = Money::fromArray($money)->jsonSerialize();
        }
        ksort($normalized, SORT_STRING);
        return $normalized;
    }
}
