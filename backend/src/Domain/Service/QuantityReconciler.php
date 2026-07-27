<?php

declare(strict_types=1);

/**
 * Purpose: Reconciles opening, event movements, and closing quantities by scope/instrument.
 * Boundaries:
 * - Uses request-supplied tolerance and does not choose a fiscal lot strategy.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class QuantityReconciler
{
    /** @var AdjustmentApplier */
    private $adjustments;

    public function __construct(AdjustmentApplier $adjustments)
    {
        $this->adjustments = $adjustments;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<array{scopeId:string,instrumentId:string,quantity:string}> $opening
     * @param list<array{scopeId:string,instrumentId:string,quantity:string}> $closing
     * @param list<Adjustment> $adjustments
     * @return array{rows:list<array<string,string|null>>,warnings:list<array<string,string>>}
     */
    public function reconcile(
        array $events,
        array $opening,
        array $closing,
        array $adjustments,
        string $tolerance
    ): array {
        $openingMap = $this->quantityMap($opening);
        $closingMap = $this->snapshotMap($events);
        foreach ($this->quantityMap($closing) as $key => $value) {
            $closingMap[$key] = $value;
        }
        $deltaMap = [];
        $warnings = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            $effect = $this->effect($event, $adjustments, $warnings);
            if ($effect === null) {
                continue;
            }
            $instrumentId = CanonicalEventFacts::instrumentId($event);
            if ($instrumentId === null) {
                continue;
            }
            $key = self::key(CanonicalEventFacts::scopeId($event), $instrumentId);
            $deltaMap[$key] = DecimalMath::add($deltaMap[$key] ?? '0', $effect);
        }
        $keys = array_unique(array_merge(
            array_keys($openingMap),
            array_keys($closingMap),
            array_keys($deltaMap)
        ));
        sort($keys, SORT_STRING);
        $rows = [];
        foreach ($keys as $key) {
            list($scopeId, $instrumentId) = explode("\x1F", $key, 2);
            $openingValue = $openingMap[$key] ?? '0';
            $delta = $deltaMap[$key] ?? '0';
            $expected = DecimalMath::add($openingValue, $delta);
            $actual = $closingMap[$key] ?? null;
            $difference = $actual === null
                ? null
                : DecimalMath::subtract($actual, $expected);
            $status = $difference !== null
                && DecimalMath::compare(DecimalMath::absolute($difference), $tolerance) <= 0
                ? 'complete'
                : 'needs_review';
            if ($actual === null) {
                $warnings[] = self::finding('POSITION_SNAPSHOT_MISSING', $key);
            } elseif ($status !== 'complete') {
                $warnings[] = self::finding('QUANTITY_MISMATCH', $key);
            }
            $rows[] = [
                'scopeId' => $scopeId,
                'instrumentId' => $instrumentId,
                'opening' => $openingValue,
                'eventDelta' => $delta,
                'expectedClosing' => $expected,
                'actualClosing' => $actual,
                'difference' => $difference,
                'tolerance' => $tolerance,
                'status' => $status,
            ];
        }
        return ['rows' => $rows, 'warnings' => self::uniqueFindings($warnings)];
    }

    /**
     * @param list<CanonicalEvent> $events
     * @return array<string,string>
     */
    private function snapshotMap(array $events): array
    {
        $map = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if ($event->eventType() !== 'position_snapshot') {
                continue;
            }
            $instrumentId = CanonicalEventFacts::instrumentId($event);
            $quantity = CanonicalEventFacts::quantity($event);
            if ($instrumentId !== null && $quantity !== null) {
                $map[self::key(CanonicalEventFacts::scopeId($event), $instrumentId)] = $quantity;
            }
        }
        return $map;
    }

    /**
     * @param list<Adjustment> $adjustments
     * @param list<array<string,string>> $warnings
     */
    private function effect(
        CanonicalEvent $event,
        array $adjustments,
        array &$warnings
    ): ?string {
        $type = $event->eventType();
        if (
            !in_array(
                $type,
                [
                    'trade',
                    'transfer_in',
                    'transfer_out',
                    'corporate_action',
                ],
                true
            )
        ) {
            return null;
        }
        $quantity = $this->adjustments->decimalValue(
            $event,
            'quantity',
            CanonicalEventFacts::quantity($event),
            $adjustments
        );
        if ($quantity === null) {
            $warnings[] = self::finding('EVENT_QUANTITY_MISSING', $event->fingerprint());
            return null;
        }
        $absolute = DecimalMath::absolute($quantity);
        if ($type === 'trade') {
            $side = strtolower((string) CanonicalEventFacts::attribute($event, 'side'));
            if ($side === 'buy') {
                return $absolute;
            }
            if ($side === 'sell') {
                return DecimalMath::subtract('0', $absolute);
            }
            $warnings[] = self::finding('TRADE_SIDE_UNKNOWN', $event->fingerprint());
            return null;
        }
        if ($type === 'transfer_in') {
            return $absolute;
        }
        if ($type === 'transfer_out') {
            return DecimalMath::subtract('0', $absolute);
        }
        $warnings[] = self::finding(
            'CORPORATE_ACTION_QUANTITY_SEMANTICS_REVIEW',
            $event->fingerprint()
        );
        return $quantity;
    }

    /**
     * @param list<array{scopeId:string,instrumentId:string,quantity:string}> $rows
     * @return array<string,string>
     */
    private function quantityMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $map[self::key($row['scopeId'], $row['instrumentId'])] = $row['quantity'];
        }
        return $map;
    }

    private static function key(string $scopeId, string $instrumentId): string
    {
        return $scopeId . "\x1F" . $instrumentId;
    }

    /**
     * @return array{code:string,reference:string}
     */
    private static function finding(string $code, string $reference): array
    {
        return ['code' => $code, 'reference' => $reference];
    }

    /**
     * @param list<array<string,string>> $findings
     * @return list<array<string,string>>
     */
    private static function uniqueFindings(array $findings): array
    {
        $unique = [];
        foreach ($findings as $finding) {
            $unique[$finding['code'] . "\x1F" . $finding['reference']] = $finding;
        }
        ksort($unique, SORT_STRING);
        return array_values($unique);
    }
}
