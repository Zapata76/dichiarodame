<?php

declare(strict_types=1);

/**
 * Purpose: Reconciles signed canonical cash movements by local scope and currency.
 * Boundaries:
 * - Uses original currencies and explicit tolerance without exchange-rate or tax logic.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class CashReconciler
{
    /** @var AdjustmentApplier */
    private $adjustments;

    public function __construct(AdjustmentApplier $adjustments)
    {
        $this->adjustments = $adjustments;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<array{scopeId:string,currency:string,amount:string}> $opening
     * @param list<array{scopeId:string,currency:string,amount:string}> $closing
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
        $openingMap = self::cashMap($opening);
        $closingMap = self::cashMap($closing);
        $deltaMap = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if (
                in_array(
                    $event->eventType(),
                    [
                        'position_snapshot',
                        'corporate_action',
                        'transfer_in',
                        'transfer_out',
                    ],
                    true
                )
            ) {
                continue;
            }
            $amount = $this->adjustments->decimalValue(
                $event,
                'amount',
                CanonicalEventFacts::amount($event),
                $adjustments
            );
            $currency = CanonicalEventFacts::currency($event);
            if ($amount === null || $currency === null) {
                continue;
            }
            $key = self::key(CanonicalEventFacts::scopeId($event), $currency);
            $deltaMap[$key] = DecimalMath::add($deltaMap[$key] ?? '0', $amount);
        }
        $keys = array_unique(array_merge(
            array_keys($openingMap),
            array_keys($closingMap),
            array_keys($deltaMap)
        ));
        sort($keys, SORT_STRING);
        $rows = [];
        $warnings = [];
        foreach ($keys as $key) {
            list($scopeId, $currency) = explode("\x1F", $key, 2);
            $openingValue = $openingMap[$key] ?? '0';
            $delta = $deltaMap[$key] ?? '0';
            $expected = DecimalMath::add($openingValue, $delta);
            $actual = $closingMap[$key] ?? null;
            $difference = $actual === null
                ? null
                : DecimalMath::subtract($actual, $expected);
            $complete = $difference !== null
                && DecimalMath::compare(DecimalMath::absolute($difference), $tolerance) <= 0;
            if ($actual === null) {
                $warnings[] = ['code' => 'CASH_CLOSING_BALANCE_MISSING', 'reference' => $key];
            } elseif (!$complete) {
                $warnings[] = ['code' => 'CASH_MISMATCH', 'reference' => $key];
            }
            $rows[] = [
                'scopeId' => $scopeId,
                'currency' => $currency,
                'opening' => $openingValue,
                'eventDelta' => $delta,
                'expectedClosing' => $expected,
                'actualClosing' => $actual,
                'difference' => $difference,
                'tolerance' => $tolerance,
                'status' => $complete ? 'complete' : 'needs_review',
            ];
        }
        return ['rows' => $rows, 'warnings' => $warnings];
    }

    /**
     * @param list<array{scopeId:string,currency:string,amount:string}> $rows
     * @return array<string,string>
     */
    private static function cashMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $map[self::key($row['scopeId'], $row['currency'])] = $row['amount'];
        }
        return $map;
    }

    private static function key(string $scopeId, string $currency): string
    {
        return $scopeId . "\x1F" . $currency;
    }
}
