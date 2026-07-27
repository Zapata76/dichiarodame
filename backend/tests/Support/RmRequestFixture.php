<?php

declare(strict_types=1);

/**
 * Purpose: Builds deterministic synthetic Quadro RM request fixtures.
 * Boundaries:
 * - Contains no real person, account, document, broker payload, or external source.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Tax\Italy\Y2025\RmPolicy;

final class RmRequestFixture
{
    /**
     * @param list<array<string,mixed>> $events
     * @param list<array<string,mixed>> $classifications
     * @param list<array<string,mixed>> $links
     * @param list<array<string,mixed>> $rates
     * @return array<string,mixed>
     */
    public static function request(
        array $events,
        array $classifications,
        array $links,
        array $rates = []
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'taxYear' => '2025',
            'formYear' => '2026',
            'ruleSetVersion' => RmPolicy::RULE_SET_VERSION,
            'scenario' => self::scenario(),
            'events' => $events,
            'exchangeRates' => $rates,
            'incomeClassifications' => $classifications,
            'withholdingLinks' => $links,
            'controlReports' => [],
        ];
    }

    /** @return array<string,mixed> */
    public static function scenario(): array
    {
        return [
            'schemaVersion' => '1.0.0',
            'scenarioId' => 'scenario.rm.standard',
            'kind' => 'rm_foreign_capital_income',
            'label' => 'Synthetic standard RM scenario',
            'options' => [
                'temporalCriterion' => 'payment_date',
                'taxableBase' => 'gross_foreign_withholding',
                'aggregation' => 'type_and_state',
                'foreignTaxCredit' => 'out_of_scope',
            ],
            'selected' => true,
        ];
    }

    /** @return array{fingerprint:string}&array<string,mixed> */
    public static function income(
        string $id,
        string $type,
        string $date,
        string $amount,
        string $currency,
        ?string $instrumentId
    ): array {
        /** @var array{fingerprint:string}&array<string,mixed> $event */
        $event = CanonicalRequestFixture::event(
            $id,
            $type,
            $date,
            null,
            $amount,
            $currency,
            $instrumentId,
            ['sourceType' => $type]
        );
        return $event;
    }

    /** @return array<string,string> */
    public static function classification(
        string $fingerprint,
        string $category,
        string $stateCode = '069'
    ): array {
        return [
            'eventFingerprint' => $fingerprint,
            'category' => $category,
            'stateCode' => $stateCode,
            'rationale' => 'Synthetic documented RM classification.',
            'sourceDocumentHash' => str_repeat('c', 64),
            'sourceLocator' => 'synthetic:classification',
        ];
    }

    /**
     * @param list<string> $withholdings
     * @return array<string,mixed>
     */
    public static function link(string $incomeFingerprint, array $withholdings): array
    {
        return [
            'incomeFingerprint' => $incomeFingerprint,
            'withholdingFingerprints' => $withholdings,
            'rationale' => $withholdings === []
                ? 'Synthetic review confirms no foreign withholding record.'
                : 'Synthetic source facts reconcile income and foreign withholding.',
            'sourceDocumentHash' => str_repeat('d', 64),
            'sourceLocator' => 'synthetic:withholding-review',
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
            'datasetSha256' => str_repeat('e', 64),
            'fallbackApplied' => false,
            'fallbackPolicy' => 'exact_official_rate',
            'manualReason' => null,
            'ruleSetVersion' => RmPolicy::RULE_SET_VERSION,
        ])->toArray();
    }

    /** @return array<string,mixed> */
    public static function control(
        string $id,
        string $reportType,
        string $category,
        string $stateCode,
        string $amount,
        string $precision = 'analytic'
    ): array {
        return [
            'controlId' => 'control.synthetic.' . $id,
            'reportType' => $reportType,
            'category' => $category,
            'stateCode' => $stateCode,
            'amount' => ['amount' => $amount, 'currency' => 'EUR'],
            'precision' => $precision,
            'sourceDocumentHash' => str_repeat('f', 64),
            'sourceLocator' => 'synthetic:control-report',
        ];
    }

    private function __construct()
    {
    }
}
