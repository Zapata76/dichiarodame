<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates request-local 2025 Quadro RM calculation.
 * Boundaries:
 * - Pure service with no broker, HTTP, DB, filesystem, or form dependency.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\CalculationScenario;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Service\StableEventSorter;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RmCurrencyConverter;
use DichiaroDaMe\Tax\Italy\Common\RmTotalsService;

final class RmCalculationEngine
{
    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(ExplicitRoundingService $rounding)
    {
        $this->rounding = $rounding;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<ExchangeRateSnapshot> $exchangeRates
     * @param list<array<string,string>> $classifications
     * @param list<array<string,mixed>> $withholdingLinks
     * @param list<array<string,mixed>> $controls
     * @return array<string,mixed>
     */
    public function calculate(
        CalculationScenario $scenario,
        array $events,
        array $exchangeRates,
        array $classifications,
        array $withholdingLinks,
        array $controls,
        string $manifestHash
    ): array {
        $scenarioId = $this->assertScenario($scenario);
        $calculator = new RmOperationCalculator(
            $this->rounding,
            new RmCurrencyConverter($exchangeRates, RmPolicy::RULE_SET_VERSION),
            $events
        );
        $calculation = $this->calculateOperations(
            $calculator,
            $events,
            self::recordsByField($classifications, 'eventFingerprint'),
            self::recordsByField($withholdingLinks, 'incomeFingerprint'),
            $scenarioId
        );
        $totals = (new RmTotalsService($this->rounding))->aggregate(
            $calculation['operations'],
            $controls
        );
        $blockers = array_merge(
            $calculation['blockers'],
            self::controlBlockers($totals)
        );
        $blockers = self::uniqueFindings($blockers);
        return self::response(
            $scenario,
            $scenarioId,
            $manifestHash,
            $calculation['operations'],
            $totals,
            $blockers
        );
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param array<string,array<string,mixed>> $classifications
     * @param array<string,array<string,mixed>> $links
     * @return array{operations:list<array<string,mixed>>,blockers:list<array<string,string>>}
     */
    private function calculateOperations(
        RmOperationCalculator $calculator,
        array $events,
        array $classifications,
        array $links,
        string $scenarioId
    ): array {
        $operations = [];
        $blockers = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if (!in_array($event->eventType(), ['dividend', 'interest'], true)) {
                continue;
            }
            $operation = $calculator->calculate(
                $event,
                $classifications[$event->fingerprint()] ?? null,
                $links[$event->fingerprint()] ?? null,
                $scenarioId
            );
            $operations[] = $operation;
            $finding = self::operationFinding($operation);
            if ($finding !== null) {
                $blockers[] = $finding;
            }
        }
        foreach ($events as $event) {
            if (
                $event->eventType() === 'withholding_tax'
                && !$calculator->isWithholdingUsed($event->fingerprint())
            ) {
                $blockers[] = self::finding(
                    'RM_WITHHOLDING_INCOME_NOT_LINKED',
                    $event->fingerprint()
                );
            }
        }
        return ['operations' => $operations, 'blockers' => $blockers];
    }

    private function assertScenario(CalculationScenario $scenario): string
    {
        $data = $scenario->toArray();
        $options = $data['options'] ?? null;
        if (
            ($data['kind'] ?? null) !== 'rm_foreign_capital_income'
            || ($data['selected'] ?? null) !== true
            || !is_array($options)
            || ($options['temporalCriterion'] ?? null) !== RmPolicy::PAYMENT_DATE
            || ($options['taxableBase'] ?? null) !== RmPolicy::TAXABLE_BASE
            || ($options['aggregation'] ?? null) !== RmPolicy::AGGREGATION
            || ($options['foreignTaxCredit'] ?? null) !== 'out_of_scope'
        ) {
            throw new InvalidDomainValue(
                'scenario',
                'selected 2025 foreign-capital-income RM mechanics'
            );
        }
        $scenarioId = $data['scenarioId'] ?? null;
        if (!is_string($scenarioId)) {
            throw new \LogicException('Validated RM scenario ID must be a string.');
        }
        return $scenarioId;
    }

    /**
     * @param list<array<string,mixed>> $records
     * @return array<string,array<string,mixed>>
     */
    private static function recordsByField(array $records, string $field): array
    {
        $mapped = [];
        foreach ($records as $record) {
            $key = $record[$field] ?? null;
            if (!is_string($key) || isset($mapped[$key])) {
                throw new InvalidDomainValue($field, 'unique RM input reference');
            }
            $mapped[$key] = $record;
        }
        return $mapped;
    }

    /**
     * @param array<string,mixed> $operation
     * @return array{code:string,reference:string}|null
     */
    private static function operationFinding(array $operation): ?array
    {
        $finding = $operation['finding'] ?? null;
        if (!is_array($finding)) {
            return null;
        }
        $code = $finding['code'] ?? null;
        $reference = $finding['reference'] ?? null;
        if (!is_string($code) || !is_string($reference)) {
            throw new \LogicException('RM operation finding must be normalized.');
        }
        return self::finding($code, $reference);
    }

    /**
     * @param array<string,mixed> $totals
     * @return list<array<string,string>>
     */
    private static function controlBlockers(array $totals): array
    {
        $comparisons = $totals['controls'] ?? null;
        if (!is_array($comparisons)) {
            throw new \LogicException('RM totals must expose control comparisons.');
        }
        $blockers = [];
        foreach ($comparisons as $comparison) {
            if (
                is_array($comparison)
                && ($comparison['status'] ?? null) === 'needs_review'
                && isset($comparison['controlId'])
                && is_string($comparison['controlId'])
            ) {
                $blockers[] = self::finding(
                    'RM_CONTROL_DIFFERENCE',
                    $comparison['controlId']
                );
            }
        }
        return $blockers;
    }

    /**
     * @param list<array<string,mixed>> $operations
     * @param array<string,mixed> $totals
     * @param list<array<string,string>> $blockers
     * @return array<string,mixed>
     */
    private static function response(
        CalculationScenario $scenario,
        string $scenarioId,
        string $manifestHash,
        array $operations,
        array $totals,
        array $blockers
    ): array {
        $status = self::status($operations, $blockers);
        $response = [
            'schemaVersion' => '1.0.0',
            'status' => $status,
            'filingReadiness' => $status === 'complete'
                ? 'calculation_complete'
                : 'not_ready',
            'taxYear' => RmPolicy::TAX_YEAR,
            'formYear' => RmPolicy::FORM_YEAR,
            'ruleSetVersion' => RmPolicy::RULE_SET_VERSION,
            'ruleSetManifestSha256' => $manifestHash,
            'scenario' => $scenario->toArray(),
            'policy' => [
                'paymentDate' => RmPolicy::PAYMENT_DATE,
                'taxableBase' => RmPolicy::TAXABLE_BASE,
                'aggregation' => RmPolicy::AGGREGATION,
                'rounding' => 'half_up',
            ],
            'operations' => $operations,
            'totals' => $totals,
            'blockers' => $blockers,
            'decisions' => self::decisions($scenarioId),
        ];
        $response['semanticHash'] = hash('sha256', CanonicalJson::encode($response));
        return $response;
    }

    /**
     * @param list<array<string,mixed>> $operations
     * @param list<array<string,string>> $blockers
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

    /**
     * @param list<array<string,string>> $findings
     * @return list<array<string,string>>
     */
    private static function uniqueFindings(array $findings): array
    {
        $unique = [];
        foreach ($findings as $finding) {
            $unique[$finding['code'] . '|' . $finding['reference']] = $finding;
        }
        ksort($unique, SORT_STRING);
        return array_values($unique);
    }

    /** @return array{code:string,reference:string} */
    private static function finding(string $code, string $reference): array
    {
        return ['code' => $code, 'reference' => $reference];
    }

    /** @return list<array<string,mixed>> */
    private static function decisions(string $scenarioId): array
    {
        return [[
            'decisionId' => 'decision.rm.scope',
            'option' => 'documented_supported_categories_only',
            'rationale' => 'Ambiguous income is never assigned an inferred fiscal treatment.',
            'ruleId' => 'RM-SCOPE-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art44', 'redditi-pf-2026-rm'],
        ], [
            'decisionId' => 'decision.rm.payment-date',
            'option' => RmPolicy::PAYMENT_DATE,
            'rationale' => 'Capital income is included in the year in which it is received.',
            'ruleId' => 'RM-PAYMENT-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art45', 'redditi-pf-2026-rm'],
        ], [
            'decisionId' => 'decision.rm.foreign-withholding',
            'option' => RmPolicy::TAXABLE_BASE,
            'rationale' => 'RM31 gross income remains separate from linked foreign withholding.',
            'ruleId' => 'RM-WITHHOLDING-001',
            'scenarioId' => $scenarioId,
            'sourceIds' => ['tuir-art18', 'redditi-pf-2026-rm'],
        ]];
    }
}
