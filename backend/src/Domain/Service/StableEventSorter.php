<?php

declare(strict_types=1);

/**
 * Purpose: Sorts canonical events deterministically with explicit tie-breakers.
 * Boundaries:
 * - Does not mutate events, deduplicate them, or apply fiscal ordering rules.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\CanonicalEvent;

final class StableEventSorter
{
    /**
     * @param list<CanonicalEvent> $events
     * @return list<CanonicalEvent>
     */
    public function sort(array $events): array
    {
        $copy = array_values($events);
        usort($copy, static function (CanonicalEvent $left, CanonicalEvent $right): int {
            return strcmp(self::key($left), self::key($right));
        });
        return $copy;
    }

    private static function key(CanonicalEvent $event): string
    {
        return implode("\x1F", [
            $event->sortDate(),
            $event->eventType(),
            $event->sourceDocumentHash(),
            $event->sourceLocator(),
            $event->fingerprint(),
            $event->eventId(),
        ]);
    }
}
