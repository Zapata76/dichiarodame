<?php

declare(strict_types=1);

/**
 * Purpose: Validates primitive fields used by immutable canonical records.
 * Responsibilities:
 * - Enforce exact keys, safe identifiers, hashes, dates, lists, and scalar maps.
 * Boundaries:
 * - Does not perform broker parsing, schema migration, or infrastructure access.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Serialization\DomainSchema;

final class RecordFields
{
    /**
     * @param array<string,mixed> $data
     * @param list<string> $keys
     */
    public static function exact(array $data, array $keys): void
    {
        $actual = array_keys($data);
        sort($actual, SORT_STRING);
        sort($keys, SORT_STRING);
        if ($actual !== $keys) {
            throw new InvalidDomainValue('record', 'exact schema keys');
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function schemaVersion(array $data): string
    {
        $version = self::string($data, 'schemaVersion');
        if ($version !== DomainSchema::VERSION) {
            throw new InvalidDomainValue('schemaVersion', 'supported domain schema');
        }
        return $version;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function string(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === '') {
            throw new InvalidDomainValue($key, 'non-empty string');
        }
        return $data[$key];
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function nullableString(array $data, string $key): ?string
    {
        if (!array_key_exists($key, $data)) {
            throw new InvalidDomainValue($key, 'present nullable string');
        }
        if ($data[$key] !== null && !is_string($data[$key])) {
            throw new InvalidDomainValue($key, 'nullable string');
        }
        return $data[$key];
    }

    public static function identifier(string $value, string $field): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $value) !== 1) {
            throw new InvalidDomainValue($field, 'safe local identifier');
        }
        return $value;
    }

    public static function sha256(string $value, string $field): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidDomainValue($field, 'lowercase SHA-256');
        }
        return $value;
    }

    public static function date(?string $value, string $field): ?string
    {
        if ($value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new InvalidDomainValue($field, 'ISO calendar date');
        }
        return $value;
    }

    public static function timestamp(string $value, string $field): string
    {
        $pattern = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D';
        if (preg_match($pattern, $value) !== 1) {
            throw new InvalidDomainValue($field, 'ISO-8601 timestamp with zone');
        }
        return $value;
    }

    /**
     * @param mixed $value
     * @return list<string>
     */
    public static function stringList($value, string $field): array
    {
        if (!is_array($value) || array_values($value) !== $value) {
            throw new InvalidDomainValue($field, 'list of strings');
        }
        foreach ($value as $item) {
            if (!is_string($item) || $item === '') {
                throw new InvalidDomainValue($field, 'list of non-empty strings');
            }
        }
        return $value;
    }

    /**
     * @param mixed $value
     * @return array<string,string|null>
     */
    public static function scalarMap($value, string $field): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue($field, 'string-keyed scalar map');
        }
        foreach ($value as $key => $item) {
            if (!is_string($key) || (!is_string($item) && $item !== null)) {
                throw new InvalidDomainValue($field, 'string or null map values');
            }
        }
        ksort($value, SORT_STRING);
        return $value;
    }

    private function __construct()
    {
    }
}
