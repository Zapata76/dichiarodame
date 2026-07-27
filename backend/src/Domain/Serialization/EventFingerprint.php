<?php

declare(strict_types=1);

/**
 * Purpose: Computes deterministic SHA-256 fingerprints from canonical event facts.
 * Boundaries:
 * - Excludes generated IDs and presentation warnings from event identity.
 */

namespace DichiaroDaMe\Domain\Serialization;

final class EventFingerprint
{
    /**
     * @param array<string,mixed> $event
     */
    public static function fromEventData(array $event): string
    {
        $keys = [
            'schemaVersion',
            'eventType',
            'source',
            'instrumentId',
            'tradeDate',
            'settlementDate',
            'paymentDate',
            'snapshotDate',
            'quantity',
            'amount',
            'attributes',
        ];
        $identity = [];
        foreach ($keys as $key) {
            $identity[$key] = array_key_exists($key, $event) ? $event[$key] : null;
        }
        return hash('sha256', CanonicalJson::encode($identity));
    }
}
