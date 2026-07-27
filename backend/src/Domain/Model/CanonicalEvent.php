<?php

declare(strict_types=1);

/**
 * Purpose: Represents a broker-neutral economic event with deterministic provenance.
 * Responsibilities:
 * - Keep distinct economic dates, original amount/currency, quantity, source, and status.
 * - Verify the serialized fingerprint against canonical event identity fields.
 * Boundaries:
 * - Contains no tax-form mapping, database ID, HTTP behavior, or broker-specific class.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Serialization\EventFingerprint;
use DichiaroDaMe\Domain\Type\EventStatus;
use DichiaroDaMe\Domain\Type\EventType;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Quantity;

final class CanonicalEvent extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, self::keys());
        $eventType = RecordFields::string($data, 'eventType');
        $status = RecordFields::string($data, 'status');
        EventType::assert($eventType);
        EventStatus::assert($status);
        $normalized = [
            'schemaVersion' => RecordFields::schemaVersion($data),
            'eventId' => RecordFields::identifier(
                RecordFields::string($data, 'eventId'),
                'eventId'
            ),
            'fingerprint' => RecordFields::sha256(
                RecordFields::string($data, 'fingerprint'),
                'fingerprint'
            ),
            'eventType' => $eventType,
            'status' => $status,
            'source' => self::source(isset($data['source']) ? $data['source'] : null),
            'instrumentId' => RecordFields::nullableString($data, 'instrumentId'),
            'tradeDate' => self::date($data, 'tradeDate'),
            'settlementDate' => self::date($data, 'settlementDate'),
            'paymentDate' => self::date($data, 'paymentDate'),
            'snapshotDate' => self::date($data, 'snapshotDate'),
            'quantity' => self::quantity($data),
            'amount' => self::money($data),
            'attributes' => RecordFields::scalarMap(
                isset($data['attributes']) ? $data['attributes'] : null,
                'attributes'
            ),
            'warnings' => RecordFields::stringList(
                isset($data['warnings']) ? $data['warnings'] : null,
                'warnings'
            ),
        ];
        if ($normalized['fingerprint'] !== EventFingerprint::fromEventData($normalized)) {
            throw new InvalidDomainValue('fingerprint', 'matches canonical event identity');
        }
        return new self($normalized);
    }

    public function fingerprint(): string
    {
        $fingerprint = $this->value('fingerprint');
        if (!is_string($fingerprint)) {
            throw new \LogicException('Validated fingerprint must be a string.');
        }
        return $fingerprint;
    }

    public function eventId(): string
    {
        $eventId = $this->value('eventId');
        if (!is_string($eventId)) {
            throw new \LogicException('Validated event ID must be a string.');
        }
        return $eventId;
    }

    public function eventType(): string
    {
        $eventType = $this->value('eventType');
        if (!is_string($eventType)) {
            throw new \LogicException('Validated event type must be a string.');
        }
        return $eventType;
    }

    public function sourceDocumentHash(): string
    {
        return $this->sourceString('documentHash');
    }

    public function sourceLocator(): string
    {
        return $this->sourceString('locator');
    }

    public function sortDate(): string
    {
        foreach (['tradeDate', 'paymentDate', 'settlementDate', 'snapshotDate'] as $field) {
            $date = $this->value($field);
            if (is_string($date)) {
                return $date;
            }
        }
        return '9999-12-31';
    }

    private function sourceString(string $field): string
    {
        $source = $this->value('source');
        if (!is_array($source) || !isset($source[$field]) || !is_string($source[$field])) {
            throw new \LogicException('Validated event source field must be a string.');
        }
        return $source[$field];
    }

    /**
     * @return list<string>
     */
    private static function keys(): array
    {
        return [
            'schemaVersion',
            'eventId',
            'fingerprint',
            'eventType',
            'status',
            'source',
            'instrumentId',
            'tradeDate',
            'settlementDate',
            'paymentDate',
            'snapshotDate',
            'quantity',
            'amount',
            'attributes',
            'warnings',
        ];
    }

    /**
     * @param mixed $value
     * @return array<string,string>
     */
    private static function source($value): array
    {
        if (!is_array($value)) {
            throw new InvalidDomainValue('source', 'canonical source object');
        }
        RecordFields::exact($value, [
            'documentHash',
            'locator',
            'adapterId',
            'adapterVersion',
            'rawRecordId',
        ]);
        return [
            'documentHash' => RecordFields::sha256(
                RecordFields::string($value, 'documentHash'),
                'documentHash'
            ),
            'locator' => RecordFields::string($value, 'locator'),
            'adapterId' => RecordFields::identifier(
                RecordFields::string($value, 'adapterId'),
                'adapterId'
            ),
            'adapterVersion' => RecordFields::string($value, 'adapterVersion'),
            'rawRecordId' => RecordFields::identifier(
                RecordFields::string($value, 'rawRecordId'),
                'rawRecordId'
            ),
        ];
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function date(array $data, string $field): ?string
    {
        return RecordFields::date(RecordFields::nullableString($data, $field), $field);
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function quantity(array $data): ?string
    {
        $value = RecordFields::nullableString($data, 'quantity');
        return $value === null ? null : (string) Quantity::fromString($value);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{amount:string,currency:string}|null
     */
    private static function money(array $data): ?array
    {
        if (!array_key_exists('amount', $data) || $data['amount'] === null) {
            return null;
        }
        if (!is_array($data['amount'])) {
            throw new InvalidDomainValue('amount', 'money object or null');
        }
        /** @var array{amount:string,currency:string} $money */
        $money = $data['amount'];
        return Money::fromArray($money)->jsonSerialize();
    }
}
