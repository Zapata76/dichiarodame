<?php

declare(strict_types=1);

/**
 * Purpose: Allocates a disposal quantity over eligible lots using an explicit order contract.
 * Boundaries:
 * - Order, cost scale and rounding are request inputs; no annual tax method is implicit.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\LotAllocation;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class LotAllocationService
{
    /** @var AdjustmentApplier */
    private $adjustments;

    public function __construct(AdjustmentApplier $adjustments)
    {
        $this->adjustments = $adjustments;
    }

    /**
     * @param list<array<string,mixed>> $lots
     * @param list<Adjustment> $adjustments
     * @param array{order:string,costScale:int,rounding:string} $strategy
     * @return array{allocations:list<array<string,mixed>>,blocker:array<string,string>|null}
     */
    public function allocate(
        CanonicalEvent $disposal,
        array &$lots,
        array $adjustments,
        array $strategy
    ): array {
        $quantity = $this->adjustments->decimalValue(
            $disposal,
            'quantity',
            CanonicalEventFacts::quantity($disposal),
            $adjustments
        );
        $instrumentId = CanonicalEventFacts::instrumentId($disposal);
        if ($quantity === null || $instrumentId === null) {
            return $this->missing($disposal, 'DISPOSAL_QUANTITY_MISSING');
        }
        $remaining = DecimalMath::absolute($quantity);
        $indexes = $this->eligibleIndexes(
            $lots,
            $instrumentId,
            CanonicalEventFacts::date($disposal),
            $strategy['order']
        );
        $allocations = [];
        foreach ($indexes as $index) {
            if ($remaining === '0') {
                break;
            }
            $available = self::stringField($lots[$index], 'remainingQuantity');
            if (DecimalMath::compare($available, '0') <= 0) {
                continue;
            }
            $allocated = DecimalMath::minimum($remaining, $available);
            $cost = $this->allocatedCost($lots[$index], $allocated, $strategy);
            $allocation = [
                'schemaVersion' => '1.0.0',
                'allocationId' => 'allocation.' . substr(hash(
                    'sha256',
                    $disposal->fingerprint() . '|' . $lots[$index]['lotId'] . '|' . $allocated
                ), 0, 32),
                'disposalFingerprint' => $disposal->fingerprint(),
                'taxLotId' => $lots[$index]['lotId'],
                'quantity' => $allocated,
                'allocatedCost' => $cost,
            ];
            $allocations[] = LotAllocation::fromArray($allocation)->toArray();
            $lots[$index]['remainingQuantity'] = DecimalMath::subtract($available, $allocated);
            $remaining = DecimalMath::subtract($remaining, $allocated);
        }
        if ($remaining !== '0') {
            return [
                'allocations' => $allocations,
                'blocker' => [
                    'code' => 'HISTORICAL_COST_MISSING',
                    'reference' => $disposal->fingerprint(),
                ],
            ];
        }
        return ['allocations' => $allocations, 'blocker' => null];
    }

    /**
     * @param list<array<string,mixed>> $lots
     * @return list<int>
     */
    private function eligibleIndexes(
        array $lots,
        string $instrumentId,
        string $disposalDate,
        string $order
    ): array {
        $indexes = [];
        foreach ($lots as $index => $lot) {
            if (
                $lot['instrumentId'] === $instrumentId
                && strcmp(self::stringField($lot, 'openedOn'), $disposalDate) <= 0
            ) {
                $indexes[] = $index;
            }
        }
        usort($indexes, static function (int $left, int $right) use ($lots, $order): int {
            $comparison = strcmp(
                $lots[$left]['openedOn'] . "\x1F" . $lots[$left]['lotId'],
                $lots[$right]['openedOn'] . "\x1F" . $lots[$right]['lotId']
            );
            return $order === 'oldest_first' ? $comparison : -$comparison;
        });
        return $indexes;
    }

    /**
     * @param array<string,mixed> $lot
     * @param array{order:string,costScale:int,rounding:string} $strategy
     * @return array{amount:string,currency:string}
     */
    private function allocatedCost(array $lot, string $quantity, array $strategy): array
    {
        $money = $lot['historicalCost'];
        if (!is_array($money)) {
            throw new \LogicException('Validated lot cost must be money.');
        }
        $product = DecimalMath::multiply(self::stringField($money, 'amount'), $quantity);
        return [
            'amount' => DecimalMath::divide(
                $product,
                self::stringField($lot, 'quantity'),
                $strategy['costScale'],
                $strategy['rounding']
            ),
            'currency' => self::stringField($money, 'currency'),
        ];
    }

    /**
     * @param array<mixed> $data
     */
    private static function stringField(array $data, string $field): string
    {
        $value = isset($data[$field]) ? $data[$field] : null;
        if (!is_string($value)) {
            throw new \LogicException('Validated lot field must be a string.');
        }
        return $value;
    }

    /**
     * @return array{allocations:list<array<string,mixed>>,blocker:array<string,string>}
     */
    private function missing(CanonicalEvent $event, string $code): array
    {
        return [
            'allocations' => [],
            'blocker' => ['code' => $code, 'reference' => $event->fingerprint()],
        ];
    }
}
