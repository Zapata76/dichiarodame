<?php

declare(strict_types=1);

/**
 * Purpose: Applies explicit reversible adjustment values during calculations without mutation.
 * Responsibilities:
 * - Resolve the last deterministic adjustment for an event field.
 * Boundaries:
 * - Never overwrites source events or invents an adjustment, reason, or timestamp.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Value\Decimal;

final class AdjustmentApplier
{
    /**
     * @param list<Adjustment> $adjustments
     */
    public function decimalValue(
        CanonicalEvent $event,
        string $field,
        ?string $original,
        array $adjustments
    ): ?string {
        $ordered = array_values($adjustments);
        usort($ordered, static function (Adjustment $left, Adjustment $right): int {
            $leftData = $left->toArray();
            $rightData = $right->toArray();
            return strcmp(
                $leftData['createdAtLocal'] . "\x1F" . $leftData['adjustmentId'],
                $rightData['createdAtLocal'] . "\x1F" . $rightData['adjustmentId']
            );
        });
        $value = $original;
        foreach ($ordered as $adjustment) {
            $data = $adjustment->toArray();
            $impact = $data['impact'];
            if (
                $data['targetFingerprint'] !== $event->fingerprint()
                || !is_array($impact)
                || $impact['field'] !== $field
            ) {
                continue;
            }
            $after = $impact['after'];
            $value = is_string($after) ? (string) Decimal::fromString($after) : null;
        }
        return $value;
    }
}
