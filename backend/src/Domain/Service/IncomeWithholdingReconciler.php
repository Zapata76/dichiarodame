<?php

declare(strict_types=1);

/**
 * Purpose: Links withholding events to canonical dividends with matching source facts.
 * Boundaries:
 * - Does not determine creditability, tax rates, income category, or form placement.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\CanonicalEvent;

final class IncomeWithholdingReconciler
{
    /**
     * @param list<CanonicalEvent> $events
     * @return array{
     *   links:list<array{
     *     dividendFingerprint:string,
     *     withholdingFingerprints:list<string>,
     *     status:string
     *   }>,
     *   warnings:list<array<string,string>>
     * }
     */
    public function reconcile(array $events): array
    {
        $dividends = [];
        $withholding = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if ($event->eventType() === 'dividend') {
                $dividends[$this->key($event)][] = $event;
            } elseif ($event->eventType() === 'withholding_tax') {
                $withholding[$this->key($event)][] = $event;
            }
        }
        $links = [];
        $warnings = [];
        foreach ($dividends as $key => $items) {
            $taxes = $withholding[$key] ?? [];
            foreach ($items as $dividend) {
                $links[] = [
                    'dividendFingerprint' => $dividend->fingerprint(),
                    'withholdingFingerprints' => array_map(
                        static function (CanonicalEvent $event): string {
                            return $event->fingerprint();
                        },
                        $taxes
                    ),
                    'status' => $taxes === [] ? 'needs_review' : 'complete',
                ];
                if ($taxes === []) {
                    $warnings[] = [
                        'code' => 'DIVIDEND_WITHHOLDING_NOT_LINKED',
                        'reference' => $dividend->fingerprint(),
                    ];
                }
            }
            unset($withholding[$key]);
        }
        foreach ($withholding as $taxes) {
            foreach ($taxes as $tax) {
                $warnings[] = [
                    'code' => 'WITHHOLDING_DIVIDEND_NOT_FOUND',
                    'reference' => $tax->fingerprint(),
                ];
            }
        }
        return ['links' => $links, 'warnings' => $warnings];
    }

    private function key(CanonicalEvent $event): string
    {
        return implode("\x1F", [
            CanonicalEventFacts::scopeId($event),
            CanonicalEventFacts::instrumentId($event) ?? 'instrument.none',
            CanonicalEventFacts::currency($event) ?? 'currency.none',
            CanonicalEventFacts::date($event),
        ]);
    }
}
