<?php

declare(strict_types=1);

/**
 * Purpose: Extracts adjusted scalar facts required by the pure RT trade engine.
 * Boundaries:
 * - Reads canonical events only and embeds no annual rate, lot, tax, or form decision.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Domain\Service\CanonicalEventFacts;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class RtTradeFacts
{
    /** @var AdjustmentApplier */
    private $adjustments;

    public function __construct(AdjustmentApplier $adjustments)
    {
        $this->adjustments = $adjustments;
    }

    /**
     * @param list<Adjustment> $adjustments
     * @return array<string,string>|null
     */
    public function fromEvent(CanonicalEvent $event, array $adjustments): ?array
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
        $side = strtolower((string) CanonicalEventFacts::attribute($event, 'side'));
        $date = CanonicalEventFacts::date($event);
        if (
            $instrumentId === null
            || $quantity === null
            || $amount === null
            || $currency === null
            || !in_array($side, ['buy', 'sell'], true)
            || $date === '9999-12-31'
        ) {
            return null;
        }
        $commission = self::commission($event, $currency);
        if ($commission === null) {
            return null;
        }
        return [
            'instrumentId' => $instrumentId,
            'quantity' => DecimalMath::absolute($quantity),
            'grossAmount' => DecimalMath::absolute($amount),
            'currency' => $currency,
            'side' => $side,
            'date' => $date,
            'commission' => $commission,
        ];
    }

    public static function commission(CanonicalEvent $event, string $currency): ?string
    {
        $raw = CanonicalEventFacts::attribute($event, 'commissionAmount');
        if ($raw === null || $raw === '') {
            return '0';
        }
        $commissionCurrency = CanonicalEventFacts::attribute(
            $event,
            'commissionCurrency'
        );
        if ($commissionCurrency !== null && $commissionCurrency !== $currency) {
            return null;
        }
        try {
            return DecimalMath::absolute((string) Decimal::fromString($raw));
        } catch (\Throwable $error) {
            return null;
        }
    }
}
