<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates deterministic broker-independent Quadro RW scenario calculation.
 * Boundaries:
 * - Pure request-local service with no HTTP, form, database, filesystem, or broker dependency.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Application\Dto\RwInputParser;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;

/**
 * @phpstan-import-type RwHolding from RwInputParser
 * @phpstan-import-type RwRelationship from RwInputParser
 * @phpstan-import-type RwSelection from RwInputParser
 * @phpstan-import-type RwScenario from RwScenarioService
 */
final class RwCalculationEngine
{
    /** @var RwHoldingCalculator */ private $holdings;
    /** @var RwScenarioService */ private $scenarios;

    public function __construct(
        RwHoldingCalculator $holdings,
        RwScenarioService $scenarios
    ) {
        $this->holdings = $holdings;
        $this->scenarios = $scenarios;
    }

    /**
     * @param list<RwHolding> $holdings
     * @param list<RwRelationship> $relationships
     * @param RwSelection|null $selection
     * @return array<string,mixed>
     */
    public function calculate(
        array $holdings,
        array $relationships,
        ?array $selection,
        string $manifestHash
    ): array {
        $scenarios = $this->scenarios->scenarios(
            $this->holdings->calculate($holdings),
            $relationships
        );
        $selected = self::selected($scenarios, $selection);
        $blockers = self::blockers($holdings, $selection, $selected);
        $status = $blockers === [] ? 'complete' : 'blocked';
        $response = [
            'schemaVersion' => '1.0.0',
            'status' => $status,
            'filingReadiness' => $status === 'complete'
                ? 'calculation_complete'
                : 'not_ready',
            'taxYear' => RwPolicy::TAX_YEAR,
            'formYear' => RwPolicy::FORM_YEAR,
            'ruleSetVersion' => RwPolicy::RULE_SET_VERSION,
            'ruleSetManifestSha256' => $manifestHash,
            'policy' => [
                'dayCountConvention' => RwDayCountConvention::ID,
                'financialRate' => RwPolicy::FINANCIAL_RATE,
                'preferentialRate' => RwPolicy::PREFERENTIAL_RATE,
                'currentAccountFixedTax' => RwPolicy::ACCOUNT_FIXED_TAX,
                'currentAccountAverageThreshold' => RwPolicy::ACCOUNT_THRESHOLD,
                'currency' => 'EUR',
                'rounding' => 'half_up',
            ],
            'scenarioSelection' => $selection,
            'selectedScenarioId' => $selected === null
                ? null
                : $selected['scenarioId'],
            'scenarios' => $scenarios,
            'comparisons' => self::comparisons($scenarios),
            'blockers' => $blockers,
            'decisions' => self::decisions($selection),
        ];
        $response['semanticHash'] = hash('sha256', CanonicalJson::encode($response));
        return $response;
    }

    /**
     * @param list<RwScenario> $scenarios
     * @param RwSelection|null $selection
     * @return RwScenario|null
     */
    private static function selected(array $scenarios, ?array $selection): ?array
    {
        if ($selection === null || $selection['confirmed'] !== true) {
            return null;
        }
        foreach ($scenarios as $scenario) {
            if ($scenario['scenarioId'] === $selection['scenarioId']) {
                return $scenario;
            }
        }
        return null;
    }

    /**
     * @param list<RwHolding> $holdings
     * @param RwSelection|null $selection
     * @param RwScenario|null $selected
     * @return list<array<string,string>>
     */
    private static function blockers(
        array $holdings,
        ?array $selection,
        ?array $selected
    ): array {
        if ($holdings === []) {
            return [[
                'code' => 'RW_HOLDING_PERIOD_REQUIRED',
                'reference' => 'holdingPeriods',
            ]];
        }
        if ($selection === null || $selection['confirmed'] !== true) {
            return [[
                'code' => 'RW_SCENARIO_CONFIRMATION_REQUIRED',
                'reference' => 'scenarioSelection',
            ]];
        }
        if ($selected === null) {
            return [[
                'code' => 'RW_SCENARIO_UNKNOWN',
                'reference' => (string) $selection['scenarioId'],
            ]];
        }
        if ($selected['available'] !== true) {
            return [[
                'code' => 'RW_SELECTED_SCENARIO_UNAVAILABLE',
                'reference' => (string) $selected['scenarioId'],
            ]];
        }
        return [];
    }

    /**
     * @param list<RwScenario> $scenarios
     * @return list<array<string,mixed>>
     */
    private static function comparisons(array $scenarios): array
    {
        $baseline = $scenarios[0]['summary'];
        $comparisons = [];
        foreach ($scenarios as $scenario) {
            $summary = $scenario['summary'];
            $comparisons[] = [
                'scenarioId' => $scenario['scenarioId'],
                'available' => $scenario['available'],
                'rowCount' => $summary['rowCount'],
                'rowCountDifference' => (string) (
                    (int) $summary['rowCount'] - (int) $baseline['rowCount']
                ),
                'initialValueDifference' => self::subtract(
                    $summary['initialValue'],
                    $baseline['initialValue']
                ),
                'finalValueDifference' => self::subtract(
                    $summary['finalValue'],
                    $baseline['finalValue']
                ),
                'ivafeDifference' => self::subtract(
                    $summary['ivafe']['analytic'],
                    $baseline['ivafe']['analytic']
                ),
                'explanation' => self::explanation((string) $scenario['scenarioId']),
            ];
        }
        return $comparisons;
    }

    private static function subtract(string $left, string $right): string
    {
        return \DichiaroDaMe\Domain\Value\DecimalMath::subtract($left, $right);
    }

    private static function explanation(string $scenarioId): string
    {
        if ($scenarioId === 'scenario.rw.homogeneous') {
            return 'Combines only equal activity code, state, criterion and IVAFE rate; '
                . 'days are value-weighted and tax is the sum of analytical rows.';
        }
        if ($scenarioId === 'scenario.rw.unitary') {
            return 'Uses an explicitly evidenced relationship value with activity code 20; '
                . 'underlying holding taxes remain authoritative.';
        }
        return 'Keeps one declaration row for each documented holding period.';
    }

    /**
     * @param RwSelection|null $selection
     * @return list<array<string,mixed>>
     */
    private static function decisions(?array $selection): array
    {
        return [[
            'decisionId' => 'decision.rw.day-count',
            'option' => RwDayCountConvention::ID,
            'rationale' => 'The first and last documented holding days are both included.',
            'ruleId' => 'RW-DAYS-001',
            'sourceIds' => ['redditi-pf-2026-rw'],
        ], [
            'decisionId' => 'decision.rw.scenario',
            'option' => $selection === null ? 'not_confirmed' : $selection['scenarioId'],
            'rationale' => 'A filing scenario is never selected implicitly.',
            'ruleId' => 'RW-SELECTION-001',
            'sourceIds' => ['redditi-pf-2026-rw'],
        ]];
    }
}
