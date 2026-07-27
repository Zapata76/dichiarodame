<?php

declare(strict_types=1);

/**
 * Purpose: Verifies deterministic canonical event ordering and final tie-breakers.
 * Boundaries:
 * - Uses cloned synthetic events and applies no fiscal ordering rule.
 */

namespace DichiaroDaMe\Tests\Domain\Service;

use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Serialization\EventFingerprint;
use DichiaroDaMe\Domain\Service\StableEventSorter;
use PHPUnit\Framework\TestCase;

final class StableEventSorterTest extends TestCase
{
    public function testEveryPermutationProducesTheSameOrder(): void
    {
        $events = [
            $this->event('event.c', '2025-03-11', 'row:3'),
            $this->event('event.a', '2025-03-10', 'row:2'),
            $this->event('event.b', '2025-03-10', 'row:1'),
        ];
        $sorter = new StableEventSorter();
        $expected = ['event.b', 'event.a', 'event.c'];

        foreach ($this->permutations($events) as $permutation) {
            self::assertSame($expected, array_map(
                static function (CanonicalEvent $event): string {
                    return $event->eventId();
                },
                $sorter->sort($permutation)
            ));
        }
    }

    private function event(string $eventId, string $date, string $locator): CanonicalEvent
    {
        $event = [
            'schemaVersion' => '1.0.0',
            'eventId' => $eventId,
            'fingerprint' => str_repeat('0', 64),
            'eventType' => 'trade',
            'status' => 'normalized',
            'source' => [
                'documentHash' => str_repeat('a', 64),
                'locator' => $locator,
                'adapterId' => 'synthetic',
                'adapterVersion' => '1.0.0',
                'rawRecordId' => 'raw.' . $eventId,
            ],
            'instrumentId' => 'instrument.synthetic',
            'tradeDate' => $date,
            'settlementDate' => null,
            'paymentDate' => null,
            'snapshotDate' => null,
            'quantity' => '1',
            'amount' => ['amount' => '1', 'currency' => 'EUR'],
            'attributes' => [],
            'warnings' => [],
        ];
        $event['fingerprint'] = EventFingerprint::fromEventData($event);
        return CanonicalEvent::fromArray($event);
    }

    /**
     * @param list<CanonicalEvent> $events
     * @return list<list<CanonicalEvent>>
     */
    private function permutations(array $events): array
    {
        return [
            [$events[0], $events[1], $events[2]],
            [$events[0], $events[2], $events[1]],
            [$events[1], $events[0], $events[2]],
            [$events[1], $events[2], $events[0]],
            [$events[2], $events[0], $events[1]],
            [$events[2], $events[1], $events[0]],
        ];
    }
}
