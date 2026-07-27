<?php

declare(strict_types=1);

/**
 * Purpose: Builds deterministic synthetic requests for canonical API tests.
 * Boundaries:
 * - Contains no real person, account, broker document, or external fixture.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Domain\Serialization\EventFingerprint;

final class CanonicalRequestFixture
{
    /**
     * @param list<array<string,mixed>> $events
     * @return array<string,mixed>
     */
    public static function request(array $events = []): array
    {
        return [
            'schemaVersion' => '1.0.0',
            'events' => $events,
            'openingLots' => [],
            'adjustments' => [],
            'openingQuantities' => [],
            'closingQuantities' => [],
            'openingCash' => [],
            'closingCash' => [],
            'tolerances' => ['quantity' => '0', 'cash' => '0'],
            'lotStrategy' => [
                'strategyId' => 'synthetic.explicit-order',
                'version' => '1.0.0',
                'order' => 'oldest_first',
                'costScale' => '8',
                'rounding' => 'half_up',
            ],
        ];
    }

    /**
     * @param array<string,string|null> $attributes
     * @return array<string,mixed>
     */
    public static function event(
        string $id,
        string $type,
        string $date,
        ?string $quantity,
        ?string $amount,
        ?string $currency,
        ?string $instrumentId,
        array $attributes = []
    ): array {
        $base = [
            'schemaVersion' => '1.0.0',
            'eventType' => $type,
            'source' => [
                'documentHash' => str_repeat('a', 64),
                'locator' => 'synthetic:' . $id,
                'adapterId' => 'synthetic',
                'adapterVersion' => '1.0.0',
                'rawRecordId' => 'raw.synthetic.' . $id,
            ],
            'instrumentId' => $instrumentId,
            'tradeDate' => $type === 'trade' ? $date : null,
            'settlementDate' => null,
            'paymentDate' => in_array($type, [
                'dividend',
                'withholding_tax',
                'interest',
                'fee',
                'cash_movement',
            ], true) ? $date : null,
            'snapshotDate' => $type === 'position_snapshot' ? $date : null,
            'quantity' => $quantity,
            'amount' => $amount === null || $currency === null
                ? null
                : ['amount' => $amount, 'currency' => $currency],
            'attributes' => $attributes,
        ];
        return $base + [
            'eventId' => 'event.synthetic.' . $id,
            'fingerprint' => EventFingerprint::fromEventData($base),
            'status' => 'normalized',
            'warnings' => [],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public static function lot(
        string $id,
        string $instrumentId,
        string $quantity,
        string $remaining,
        string $cost
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'lotId' => 'lot.synthetic.' . $id,
            'instrumentId' => $instrumentId,
            'openedOn' => '2024-01-10',
            'quantity' => $quantity,
            'remainingQuantity' => $remaining,
            'historicalCost' => ['amount' => $cost, 'currency' => 'EUR'],
            'sourceEventFingerprints' => [str_repeat('b', 64)],
        ];
    }

    private function __construct()
    {
    }
}
