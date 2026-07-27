<?php

declare(strict_types=1);

/**
 * Purpose: Creates canonical historical-cost lots from explicit acquisition events.
 * Boundaries:
 * - Recognizes mechanical buy facts only and applies no fiscal disposal strategy.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class AcquisitionLotFactory
{
    /** @var AdjustmentApplier */
    private $adjustments;

    public function __construct(AdjustmentApplier $adjustments)
    {
        $this->adjustments = $adjustments;
    }

    /**
     * @param list<Adjustment> $adjustments
     * @return array{lot:array<string,mixed>|null,blocker:array<string,string>|null}
     */
    public function fromBuy(CanonicalEvent $event, array $adjustments): array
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
        $date = CanonicalEventFacts::date($event);
        if (
            $instrumentId === null
            || $quantity === null
            || $amount === null
            || $currency === null
            || $date === '9999-12-31'
        ) {
            return [
                'lot' => null,
                'blocker' => [
                    'code' => 'ACQUISITION_COST_MISSING',
                    'reference' => $event->fingerprint(),
                ],
            ];
        }
        $quantity = DecimalMath::absolute($quantity);
        if ($quantity === '0') {
            return [
                'lot' => null,
                'blocker' => [
                    'code' => 'ACQUISITION_QUANTITY_INVALID',
                    'reference' => $event->fingerprint(),
                ],
            ];
        }
        $data = [
            'schemaVersion' => '1.0.0',
            'lotId' => 'lot.' . substr(hash('sha256', $event->fingerprint()), 0, 32),
            'instrumentId' => $instrumentId,
            'openedOn' => $date,
            'quantity' => $quantity,
            'remainingQuantity' => $quantity,
            'historicalCost' => [
                'amount' => DecimalMath::absolute($amount),
                'currency' => $currency,
            ],
            'sourceEventFingerprints' => [$event->fingerprint()],
        ];
        return ['lot' => TaxLot::fromArray($data)->toArray(), 'blocker' => null];
    }
}
