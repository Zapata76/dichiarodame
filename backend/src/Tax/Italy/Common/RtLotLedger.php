<?php

declare(strict_types=1);

/**
 * Purpose: Builds and allocates in-memory RT lots with explicit annual mechanics.
 * Boundaries:
 * - Has no broker, HTTP, database, filesystem, exchange-rate, or form dependency.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Domain\Service\CanonicalEventFacts;
use DichiaroDaMe\Domain\Service\LotAllocationService;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Y2025\RtPolicy;

final class RtLotLedger
{
    /** @var list<array<string,mixed>> */
    private $lots;
    /** @var AdjustmentApplier */
    private $adjustments;
    /** @var LotAllocationService */
    private $allocator;

    /** @param list<TaxLot> $openingLots */
    public function __construct(array $openingLots)
    {
        $this->lots = array_map(static function (TaxLot $lot): array {
            return $lot->toArray();
        }, $openingLots);
        $this->adjustments = new AdjustmentApplier();
        $this->allocator = new LotAllocationService($this->adjustments);
    }

    /**
     * @param list<Adjustment> $adjustments
     * @return array<string,string>|null
     */
    public function acquire(CanonicalEvent $event, array $adjustments): ?array
    {
        $instrumentId = CanonicalEventFacts::instrumentId($event);
        $quantity = $this->adjustments->decimalValue(
            $event,
            'quantity',
            CanonicalEventFacts::quantity($event),
            $adjustments
        );
        $amount = $this->adjustments->decimalValue(
            $event,
            'amount',
            CanonicalEventFacts::amount($event),
            $adjustments
        );
        $currency = CanonicalEventFacts::currency($event);
        if ($instrumentId === null || $quantity === null || $amount === null || $currency === null) {
            return self::finding('ACQUISITION_COST_MISSING', $event);
        }
        $commission = RtTradeFacts::commission($event, $currency);
        if ($commission === null) {
            return self::finding('ACQUISITION_COMMISSION_INVALID', $event);
        }
        $quantity = DecimalMath::absolute($quantity);
        if ($quantity === '0') {
            return self::finding('ACQUISITION_QUANTITY_INVALID', $event);
        }
        $cost = DecimalMath::add(DecimalMath::absolute($amount), $commission);
        $lot = TaxLot::fromArray([
            'schemaVersion' => '1.0.0',
            'lotId' => 'lot.rt.' . substr(hash('sha256', $event->fingerprint()), 0, 32),
            'instrumentId' => $instrumentId,
            'openedOn' => CanonicalEventFacts::date($event),
            'quantity' => $quantity,
            'remainingQuantity' => $quantity,
            'historicalCost' => ['amount' => $cost, 'currency' => $currency],
            'sourceEventFingerprints' => [$event->fingerprint()],
        ]);
        $this->lots[] = $lot->toArray();
        return null;
    }

    /**
     * @param list<Adjustment> $adjustments
     * @return array{allocations:list<array<string,mixed>>,blocker:array<string,string>|null}
     */
    public function allocate(CanonicalEvent $event, array $adjustments): array
    {
        return $this->allocator->allocate($event, $this->lots, $adjustments, [
            'order' => RtPolicy::LOT_ORDER,
            'costScale' => RtPolicy::COST_SCALE,
            'rounding' => RtPolicy::ROUNDING,
        ]);
    }

    /** @return array<string,mixed> */
    public function lot(string $lotId): array
    {
        foreach ($this->lots as $lot) {
            if (isset($lot['lotId']) && $lot['lotId'] === $lotId) {
                return $lot;
            }
        }
        throw new \LogicException('Allocated RT lot must remain in the ledger.');
    }

    /** @return list<array<string,mixed>> */
    public function residualLots(): array
    {
        return $this->lots;
    }

    /** @return array{code:string,reference:string} */
    private static function finding(string $code, CanonicalEvent $event): array
    {
        return ['code' => $code, 'reference' => $event->fingerprint()];
    }
}
