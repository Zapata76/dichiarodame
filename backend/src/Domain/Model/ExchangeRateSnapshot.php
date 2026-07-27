<?php

declare(strict_types=1);

/**
 * Purpose: Captures a reproducible exchange-rate decision for a volatile workspace.
 * Boundaries:
 * - Carries lineage and explicit fallback/manual evidence but no user identity or I/O.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;

final class ExchangeRateSnapshot extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'baseCurrency',
            'datasetSha256',
            'effectiveDate',
            'fallbackApplied',
            'fallbackPolicy',
            'manualReason',
            'quoteCurrency',
            'rate',
            'requestedDate',
            'ruleSetVersion',
            'schemaVersion',
            'snapshotId',
            'sourceId',
        ]);
        RecordFields::schemaVersion($data);
        $snapshot = self::create(self::creationData($data));
        if ($snapshot->snapshotId() !== RecordFields::string($data, 'snapshotId')) {
            throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue(
                'snapshotId',
                'matches canonical exchange-rate snapshot'
            );
        }
        return $snapshot;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function create(array $data): self
    {
        RecordFields::exact($data, [
            'baseCurrency',
            'datasetSha256',
            'effectiveDate',
            'fallbackApplied',
            'fallbackPolicy',
            'manualReason',
            'quoteCurrency',
            'rate',
            'requestedDate',
            'ruleSetVersion',
            'sourceId',
        ]);
        $normalized = [
            'schemaVersion' => '1.0.0',
            'baseCurrency' => (string) Currency::fromString(
                RecordFields::string($data, 'baseCurrency')
            ),
            'datasetSha256' => self::nullableHash($data, 'datasetSha256'),
            'effectiveDate' => (string) RecordFields::date(
                RecordFields::string($data, 'effectiveDate'),
                'effectiveDate'
            ),
            'fallbackApplied' => self::boolean($data, 'fallbackApplied'),
            'fallbackPolicy' => RecordFields::identifier(
                RecordFields::string($data, 'fallbackPolicy'),
                'fallbackPolicy'
            ),
            'manualReason' => self::nullableReason($data),
            'quoteCurrency' => (string) Currency::fromString(
                RecordFields::string($data, 'quoteCurrency')
            ),
            'rate' => (string) ExchangeRateValue::fromString(
                RecordFields::string($data, 'rate')
            ),
            'requestedDate' => (string) RecordFields::date(
                RecordFields::string($data, 'requestedDate'),
                'requestedDate'
            ),
            'ruleSetVersion' => RecordFields::string($data, 'ruleSetVersion'),
            'sourceId' => RecordFields::identifier(
                RecordFields::string($data, 'sourceId'),
                'sourceId'
            ),
        ];
        $normalized['snapshotId'] = 'rate.' . hash(
            'sha256',
            CanonicalJson::encode($normalized)
        );
        return new self($normalized);
    }

    public function snapshotId(): string
    {
        return $this->stringValue('snapshotId');
    }

    public function requestedDate(): string
    {
        return $this->stringValue('requestedDate');
    }

    public function baseCurrency(): string
    {
        return $this->stringValue('baseCurrency');
    }

    public function quoteCurrency(): string
    {
        return $this->stringValue('quoteCurrency');
    }

    public function rate(): string
    {
        return $this->stringValue('rate');
    }

    public function ruleSetVersion(): string
    {
        return $this->stringValue('ruleSetVersion');
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private static function creationData(array $data): array
    {
        unset($data['schemaVersion'], $data['snapshotId']);
        return $data;
    }

    private function stringValue(string $field): string
    {
        $value = $this->value($field);
        if (!is_string($value)) {
            throw new \LogicException('Validated snapshot field must be a string.');
        }
        return $value;
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function nullableHash(array $data, string $field): ?string
    {
        $value = RecordFields::nullableString($data, $field);
        return $value === null ? null : RecordFields::sha256($value, $field);
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function boolean(array $data, string $field): bool
    {
        if (!isset($data[$field]) || !is_bool($data[$field])) {
            throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue($field, 'boolean');
        }
        return $data[$field];
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function nullableReason(array $data): ?string
    {
        $reason = RecordFields::nullableString($data, 'manualReason');
        if ($reason !== null && trim($reason) === '') {
            throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue(
                'manualReason',
                'non-empty when present'
            );
        }
        return $reason;
    }
}
