<?php

declare(strict_types=1);

/**
 * Purpose: Represents an explicit named set of calculation options.
 * Boundaries:
 * - Does not select itself, invoke a tax engine, or persist browser state.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class CalculationScenario extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'scenarioId',
            'kind',
            'label',
            'options',
            'selected',
        ]);
        if (!isset($data['selected']) || !is_bool($data['selected'])) {
            throw new InvalidDomainValue('selected', 'boolean');
        }
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'scenarioId' => RecordFields::identifier(
                RecordFields::string($data, 'scenarioId'),
                'scenarioId'
            ),
            'kind' => RecordFields::string($data, 'kind'),
            'label' => RecordFields::string($data, 'label'),
            'options' => self::options(isset($data['options']) ? $data['options'] : null),
            'selected' => $data['selected'],
        ]);
    }

    /**
     * @param mixed $value
     * @return array<string,string|bool|null>
     */
    private static function options($value): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue('options', 'explicit scalar option map');
        }
        foreach ($value as $key => $item) {
            if (
                !is_string($key)
                || (!is_string($item) && !is_bool($item) && $item !== null)
            ) {
                throw new InvalidDomainValue('options', 'string, boolean, or null values');
            }
        }
        ksort($value, SORT_STRING);
        return $value;
    }
}
