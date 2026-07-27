<?php

declare(strict_types=1);

/**
 * Purpose: Builds deterministic synthetic Quadro RT request fixtures.
 * Boundaries:
 * - Contains no real person, account, document, broker payload, or external source.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Serialization\EventFingerprint;
use DichiaroDaMe\Tax\Italy\Y2025\RtPolicy;

final class RtRequestFixture
{
    /**
     * @param list<array<string,mixed>> $events
     * @param list<array<string,mixed>> $lots
     * @param list<array<string,mixed>> $instruments
     * @param list<array<string,mixed>> $rates
     * @return array<string,mixed>
     */
    public static function request(
        array $events,
        array $lots,
        array $instruments,
        array $rates
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'taxYear' => '2025',
            'formYear' => '2026',
            'ruleSetVersion' => RtPolicy::RULE_SET_VERSION,
            'scenario' => self::scenario(),
            'events' => $events,
            'openingLots' => $lots,
            'adjustments' => [],
            'instruments' => $instruments,
            'exchangeRates' => $rates,
            'instrumentClassifications' => array_map(
                static function (array $instrument): array {
                    $instrumentId = $instrument['instrumentId'] ?? null;
                    if (!is_string($instrumentId)) {
                        throw new \LogicException('Synthetic instrument ID is required.');
                    }
                    return self::classification($instrumentId);
                },
                $instruments
            ),
            'priorLosses' => [],
            'realizedComparisons' => [],
        ];
    }

    /** @return array<string,mixed> */
    public static function scenario(): array
    {
        return [
            'schemaVersion' => '1.0.0',
            'scenarioId' => 'scenario.rt.standard',
            'kind' => 'rt_ordinary_equity',
            'label' => 'Synthetic standard RT scenario',
            'options' => [
                'costMethod' => 'newest_first',
                'proceedsDate' => 'trade_date',
                'costDate' => 'acquisition_date',
            ],
            'selected' => true,
        ];
    }

    /**
     * @return array{
     *   schemaVersion:string,instrumentId:string,identifierType:string,
     *   identifierValue:string,isin:null,conid:null,ticker:null,
     *   displayName:string,currency:string,instrumentType:string,status:string
     * }
     */
    public static function instrument(
        string $id,
        string $type = 'equity',
        string $currency = 'USD'
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'instrumentId' => $id,
            'identifierType' => 'stable',
            'identifierValue' => 'synthetic-' . $id,
            'isin' => null,
            'conid' => null,
            'ticker' => null,
            'displayName' => 'Synthetic instrument',
            'currency' => $currency,
            'instrumentType' => $type,
            'status' => 'normalized',
        ];
    }

    /** @return array<string,mixed> */
    public static function classification(
        string $instrumentId,
        string $category = 'ordinary_equity_non_qualified'
    ): array {
        return [
            'instrumentId' => $instrumentId,
            'category' => $category,
            'rationale' => 'Synthetic classification backed by the source record.',
            'sourceDocumentHash' => str_repeat('c', 64),
            'sourceLocator' => 'synthetic:classification',
        ];
    }

    /** @return array{fingerprint:string}&array<string,mixed> */
    public static function trade(
        string $id,
        string $date,
        string $side,
        string $quantity,
        string $amount,
        string $currency,
        string $instrumentId,
        string $commission = '0'
    ): array {
        $event = CanonicalRequestFixture::event(
            $id,
            'trade',
            $date,
            $quantity,
            $amount,
            $currency,
            $instrumentId,
            [
                'side' => $side,
                'commissionAmount' => $commission,
                'commissionCurrency' => $currency,
            ]
        );
        $base = $event;
        unset($base['eventId'], $base['fingerprint'], $base['status'], $base['warnings']);
        $event['fingerprint'] = EventFingerprint::fromEventData($base);
        return $event;
    }

    /** @return array<string,mixed> */
    public static function lot(
        string $id,
        string $instrumentId,
        string $openedOn,
        string $quantity,
        string $cost,
        string $currency
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'lotId' => 'lot.synthetic.' . $id,
            'instrumentId' => $instrumentId,
            'openedOn' => $openedOn,
            'quantity' => $quantity,
            'remainingQuantity' => $quantity,
            'historicalCost' => ['amount' => $cost, 'currency' => $currency],
            'sourceEventFingerprints' => [hash('sha256', 'synthetic-lot-' . $id)],
        ];
    }

    /** @return array<string,mixed> */
    public static function rate(
        string $date,
        string $currency,
        string $rate
    ): array {
        return ExchangeRateSnapshot::create([
            'baseCurrency' => 'EUR',
            'quoteCurrency' => $currency,
            'requestedDate' => $date,
            'effectiveDate' => $date,
            'rate' => $rate,
            'sourceId' => 'synthetic-official-rate',
            'datasetSha256' => str_repeat('d', 64),
            'fallbackApplied' => false,
            'fallbackPolicy' => 'exact_official_rate',
            'manualReason' => null,
            'ruleSetVersion' => RtPolicy::RULE_SET_VERSION,
        ])->toArray();
    }

    /** @return array<string,mixed> */
    public static function priorLoss(string $id, string $year, string $amount): array
    {
        return [
            'lossId' => 'loss.synthetic.' . $id,
            'taxYear' => $year,
            'sourceType' => 'prior_return',
            'amount' => ['amount' => $amount, 'currency' => 'EUR'],
            'sourceDocumentHash' => str_repeat('e', 64),
            'sourceLocator' => 'synthetic:prior-return',
        ];
    }

    private function __construct()
    {
    }
}
