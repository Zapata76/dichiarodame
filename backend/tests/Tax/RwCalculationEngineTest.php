<?php

declare(strict_types=1);

/**
 * Purpose: Verifies RW goldens, disposal, account threshold, scenarios, and confirmation.
 * Boundaries:
 * - Uses synthetic evidence and pure in-memory services only.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Application\Dto\RwCalculationRequest;
use DichiaroDaMe\Application\Service\RwCalculationService;
use DichiaroDaMe\Forms\RedditiPf2026\RwFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RwCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RwDayCountConvention;
use DichiaroDaMe\Tax\Italy\Y2025\RwHoldingCalculator;
use DichiaroDaMe\Tax\Italy\Y2025\RwScenarioService;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RmRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RwRuleSet;
use DichiaroDaMe\Tests\Support\RwRequestFixture;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type RwScenario from RwScenarioService
 * @phpstan-type RwResult array{
 *   status:string,scenarios:list<RwScenario>,
 *   formMapping:array{scenarioId:string|null,rows:list<array<string,mixed>>},
 *   blockers:list<array{code:string,reference:string}>,semanticHash:string
 * }
 */
final class RwCalculationEngineTest extends TestCase
{
    public function testGoldenScenariosRemainSeparate(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'equity-full',
                'listed_equity',
                '2025-01-01',
                '2025-12-31',
                '10000',
                '12000'
            ),
            RwRequestFixture::holding(
                'equity-half',
                'listed_equity',
                '2025-07-01',
                '2025-12-31',
                '5000',
                '6000'
            ),
        ], [RwRequestFixture::relationship()], RwRequestFixture::selection(
            'scenario.rw.homogeneous'
        ));

        $result = $this->calculate($request);

        self::assertSame('complete', $result['status']);
        self::assertCount(3, $result['scenarios']);
        self::assertSame('2', $result['scenarios'][0]['summary']['rowCount']);
        self::assertSame('1', $result['scenarios'][1]['summary']['rowCount']);
        self::assertSame('305', $result['scenarios'][1]['rows'][0]['days']);
        self::assertSame(
            $result['scenarios'][0]['summary']['ivafe']['analytic'],
            $result['scenarios'][1]['summary']['ivafe']['analytic']
        );
        self::assertSame('20', $result['scenarios'][2]['rows'][0]['activityCode']);
        self::assertSame('scenario.rw.homogeneous', $result['formMapping']['scenarioId']);
    }

    public function testMidYearDisposalRemainsReportable(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'disposed',
                'foreign_bond',
                '2025-01-01',
                '2025-06-30',
                '7500',
                '8000'
            ),
        ], [], RwRequestFixture::selection('scenario.rw.analytical'));

        $result = $this->calculate($request);

        self::assertSame('complete', $result['status']);
        self::assertSame('181', $result['scenarios'][0]['rows'][0]['days']);
        self::assertSame('7.93', $result['scenarios'][0]['rows'][0]['ivafe']['rounded']);
        self::assertCount(1, $result['formMapping']['rows']);
    }

    public function testCurrentAccountThresholdIsCombined(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'account-a',
                'current_account',
                '2025-01-01',
                '2025-12-31',
                '2000',
                '2500',
                '3000'
            ),
            RwRequestFixture::holding(
                'account-b',
                'current_account',
                '2025-01-01',
                '2025-12-31',
                '2000',
                '2500',
                '3000'
            ),
        ], [], RwRequestFixture::selection('scenario.rw.analytical'));

        $result = $this->calculate($request);

        self::assertSame('34.2', $result['scenarios'][0]['rows'][0]['ivafe']['analytic']);
        self::assertSame('6000', $result['scenarios'][0]['rows'][0]['finalValue']);
        self::assertSame('68.4', $result['scenarios'][0]['summary']['ivafe']['analytic']);
        self::assertSame('6000', $result['scenarios'][1]['rows'][0]['finalValue']);
    }

    public function testUnitaryRequiresRelationshipEvidence(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'no-relationship',
                'foreign_fund',
                '2025-01-01',
                '2025-12-31',
                '1000',
                '1100'
            ),
        ], [], RwRequestFixture::selection('scenario.rw.unitary'));

        $result = $this->calculate($request);

        self::assertSame('blocked', $result['status']);
        self::assertSame('RW_SELECTED_SCENARIO_UNAVAILABLE', $result['blockers'][0]['code']);
        self::assertSame([], $result['formMapping']['rows']);
    }

    public function testSelectionConfirmationControlsMapping(): void
    {
        $request = RwRequestFixture::request([
            RwRequestFixture::holding(
                'unconfirmed',
                'listed_equity',
                '2025-01-01',
                '2025-12-31',
                '1000',
                '1000'
            ),
        ]);

        $first = $this->calculate($request);
        $second = $this->calculate($request);

        self::assertSame('RW_SCENARIO_CONFIRMATION_REQUIRED', $first['blockers'][0]['code']);
        self::assertSame([], $first['formMapping']['rows']);
        self::assertSame($first['semanticHash'], $second['semanticHash']);
    }

    /**
     * @param array<string,mixed> $request
     * @return RwResult
     */
    private function calculate(array $request): array
    {
        $result = $this->service()->run(RwCalculationRequest::fromArray($request));
        /** @var RwResult $result */
        return $result;
    }

    private function service(): RwCalculationService
    {
        $rounding = new ExplicitRoundingService();
        $days = new RwDayCountConvention();
        return new RwCalculationService(
            new RuleSetRegistry([
                Y2025RuleSet::manifest(), Y2025RtRuleSet::manifest(),
                Y2025RmRuleSet::manifest(), Y2025RwRuleSet::manifest(),
            ]),
            new RwCalculationEngine(
                new RwHoldingCalculator($days, $rounding),
                new RwScenarioService($days, $rounding)
            ),
            new RwFormMapper($rounding)
        );
    }
}
