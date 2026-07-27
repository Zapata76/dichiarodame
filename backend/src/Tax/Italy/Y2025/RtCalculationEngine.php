<?php

declare(strict_types=1);

/**
 * Purpose: Calculates deterministic 2025 ordinary-equity Quadro RT determinations.
 * Responsibilities:
 * - Enforce scope, scenario, LIFO lots, immutable FX evidence, and selective blockers.
 * Boundaries:
 * - Has no broker, HTTP, database, filesystem, global-year, or declaration-form dependency.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CalculationScenario;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\Instrument;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RtCurrencyConverter;
use DichiaroDaMe\Tax\Italy\Common\RtLotLedger;
use DichiaroDaMe\Tax\Italy\Common\RtOperationService;
use DichiaroDaMe\Tax\Italy\Common\RtTotalsService;
use DichiaroDaMe\Tax\Italy\Common\RtTradeFacts;

final class RtCalculationEngine
{
    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<TaxLot> $openingLots
     * @param list<Adjustment> $adjustments
     * @param list<Instrument> $instruments
     * @param list<ExchangeRateSnapshot> $rates
     * @param list<array<string,mixed>> $classifications
     * @param list<array<string,mixed>> $priorLosses
     * @param list<array<string,mixed>> $comparisons
     * @return array<string,mixed>
     */
    public function calculate(
        CalculationScenario $scenario,
        array $events,
        array $openingLots,
        array $adjustments,
        array $instruments,
        array $rates,
        array $classifications,
        array $priorLosses,
        array $comparisons,
        string $manifestSha256
    ): array {
        $scenarioId = $this->assertScenario($scenario);
        $ledger = new RtLotLedger($openingLots);
        $facts = new RtTradeFacts(new AdjustmentApplier());
        $operations = new RtOperationService(
            $ledger,
            new RtCurrencyConverter($rates, RtPolicy::RULE_SET_VERSION),
            $this->rounding
        );
        $processed = (new RtEventProcessor($ledger, $facts, $operations))->process(
            $events,
            $adjustments,
            $instruments,
            $classifications,
            $comparisons,
            $scenarioId
        );
        $results = $processed['operations'];
        $blockers = $processed['blockers'];
        $totals = (new RtTotalsService($this->rounding))->aggregate(
            $results,
            $priorLosses
        );
        $status = self::status($results, $blockers);
        $response = [
            'schemaVersion' => '1.0.0',
            'status' => $status,
            'filingReadiness' => $status === 'complete'
                ? 'calculation_complete'
                : 'not_ready',
            'taxYear' => RtPolicy::TAX_YEAR,
            'formYear' => RtPolicy::FORM_YEAR,
            'ruleSetVersion' => RtPolicy::RULE_SET_VERSION,
            'ruleSetManifestSha256' => $manifestSha256,
            'scenario' => $scenario->toArray(),
            'policy' => [
                'classification' => RtPolicy::CLASSIFICATION,
                'lotOrder' => RtPolicy::LOT_ORDER,
                'costScale' => (string) RtPolicy::COST_SCALE,
                'rounding' => RtPolicy::ROUNDING,
                'proceedsDate' => RtPolicy::PROCEEDS_DATE,
                'costDate' => RtPolicy::COST_DATE,
                'taxRate' => RtPolicy::TAX_RATE,
            ],
            'operations' => $results,
            'totals' => $totals,
            'residualLots' => $ledger->residualLots(),
            'blockers' => $blockers,
            'decisions' => self::decisions($scenarioId),
        ];
        $response['semanticHash'] = hash('sha256', CanonicalJson::encode($response));
        return $response;
    }

    private function assertScenario(CalculationScenario $scenario): string
    {
        $data = $scenario->toArray();
        $options = $data['options'] ?? null;
        if (
            ($data['kind'] ?? null) !== 'rt_ordinary_equity'
            || ($data['selected'] ?? null) !== true
            || !is_array($options)
            || ($options['costMethod'] ?? null) !== RtPolicy::LOT_ORDER
            || ($options['proceedsDate'] ?? null) !== RtPolicy::PROCEEDS_DATE
            || ($options['costDate'] ?? null) !== RtPolicy::COST_DATE
        ) {
            throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue(
                'scenario',
                'selected 2025 ordinary-equity RT mechanics'
            );
        }
        $scenarioId = $data['scenarioId'] ?? null;
        if (!is_string($scenarioId)) {
            throw new \LogicException('Validated scenario ID must be a string.');
        }
        return $scenarioId;
    }

    /**
     * @param list<array<string,mixed>> $operations
     * @param list<array<string,mixed>> $blockers
     */
    private static function status(array $operations, array $blockers): string
    {
        if ($blockers === []) {
            return 'complete';
        }
        foreach ($operations as $operation) {
            if (($operation['status'] ?? null) === 'complete') {
                return 'partial';
            }
        }
        return 'blocked';
    }

    /** @return list<array<string,mixed>> */
    private static function decisions(string $scenarioId): array
    {
        return [[
            'decisionId' => 'decision.rt.scope',
            'option' => RtPolicy::CLASSIFICATION,
            'rationale' => 'Baseline release supports explicitly documented ordinary equity only.',
            'ruleId' => 'RT-SCOPE-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art67', 'redditi-pf-2026-rt'],
        ], [
            'decisionId' => 'decision.rt.lots',
            'option' => RtPolicy::LOT_ORDER,
            'rationale' => 'The annual rule set selects newest-acquired-first allocation.',
            'ruleId' => 'RT-LOTS-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art67', 'redditi-pf-2026-rt'],
        ], [
            'decisionId' => 'decision.rt.fx-dates',
            'option' => 'acquisition_and_disposal_trade_dates',
            'rationale' => 'Costs and proceeds retain their respective economic dates.',
            'ruleId' => 'RT-BASIS-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art68', 'tuir-art9-comma2'],
        ]];
    }
}
