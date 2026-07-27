<?php

declare(strict_types=1);

/**
 * Purpose: Verifies golden, FX-date, loss, blocker, and determinism cases for RT.
 * Boundaries:
 * - Uses synthetic canonical records and pure in-memory services only.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Application\Dto\RtCalculationRequest;
use DichiaroDaMe\Application\Service\RtCalculationService;
use DichiaroDaMe\Forms\RedditiPf2026\RtFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RtCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;
use DichiaroDaMe\Tests\Support\RtRequestFixture;
use PHPUnit\Framework\TestCase;

final class RtCalculationEngineTest extends TestCase
{
    public function testGoldenMultiLotPartialSaleAndCommissions(): void
    {
        $instrument = RtRequestFixture::instrument('instrument.synthetic.eq');
        $buyOld = RtRequestFixture::trade(
            'buy-old',
            '2025-01-10',
            'buy',
            '10',
            '-100',
            'USD',
            $instrument['instrumentId'],
            '-2'
        );
        $buyNew = RtRequestFixture::trade(
            'buy-new',
            '2025-02-10',
            'buy',
            '10',
            '-120',
            'USD',
            $instrument['instrumentId'],
            '-2'
        );
        $sell = RtRequestFixture::trade(
            'sell',
            '2025-03-10',
            'sell',
            '-15',
            '225',
            'USD',
            $instrument['instrumentId'],
            '-3'
        );
        $request = RtRequestFixture::request(
            [$sell, $buyOld, $buyNew],
            [],
            [$instrument],
            [
                RtRequestFixture::rate('2025-01-10', 'USD', '1'),
                RtRequestFixture::rate('2025-02-10', 'USD', '1'),
                RtRequestFixture::rate('2025-03-10', 'USD', '1'),
            ]
        );
        $request['priorLosses'] = [RtRequestFixture::priorLoss('one', '2023', '20')];
        $request['realizedComparisons'] = [[
            'disposalFingerprint' => $sell['fingerprint'],
            'realizedResult' => ['amount' => '48', 'currency' => 'EUR'],
            'sourceDocumentHash' => str_repeat('f', 64),
            'sourceLocator' => 'synthetic:realized-summary',
        ]];

        $result = $this->service()->run(RtCalculationRequest::fromArray($request));

        self::assertSame('complete', $result['status']);
        self::assertSame('225', $this->total($result, 'grossProceeds'));
        self::assertSame('3', $this->total($result, 'accessoryCosts'));
        self::assertSame('173', $this->total($result, 'historicalCost'));
        self::assertSame('49', $this->total($result, 'resultBeforeLosses'));
        self::assertSame('20', $this->total($result, 'priorLossesApplied'));
        self::assertSame('29', $this->total($result, 'taxableResult'));
        self::assertSame('7.54', $this->total($result, 'substituteTax'));
        $operation = $this->operation($result, 0);
        self::assertIsArray($operation['allocations']);
        self::assertCount(2, $operation['allocations']);
        $determination = json_encode($operation['determination']);
        self::assertIsString($determination);
        self::assertStringContainsString(
            $buyNew['fingerprint'],
            $determination
        );
        self::assertIsArray($operation['realizedComparison']);
        self::assertSame(
            '1',
            $operation['realizedComparison']['difference']
        );
        self::assertSame('225', $this->field($result, 'RT11.1')['rounded']);
        self::assertSame('176', $this->field($result, 'RT11.2')['rounded']);
        self::assertSame('8', $this->field($result, 'RT73')['rounded']);
        self::assertIsArray($result['residualLots']);
        self::assertIsArray($result['residualLots'][0]);
        self::assertSame('5', $result['residualLots'][0]['remainingQuantity']);
    }

    public function testForeignAmountsUseAcquisitionAndDisposalDates(): void
    {
        $instrument = RtRequestFixture::instrument('instrument.synthetic.fx');
        $lot = RtRequestFixture::lot(
            'fx',
            $instrument['instrumentId'],
            '2025-01-02',
            '10',
            '120',
            'USD'
        );
        $sell = RtRequestFixture::trade(
            'fx-sell',
            '2025-07-01',
            'sell',
            '-10',
            '200',
            'USD',
            $instrument['instrumentId']
        );
        $request = RtRequestFixture::request(
            [$sell],
            [$lot],
            [$instrument],
            [
                RtRequestFixture::rate('2025-01-02', 'USD', '1.2'),
                RtRequestFixture::rate('2025-07-01', 'USD', '1'),
            ]
        );

        $result = $this->service()->run(RtCalculationRequest::fromArray($request));

        self::assertSame('100', $this->total($result, 'historicalCost'));
        self::assertSame('100', $this->total($result, 'resultBeforeLosses'));
        $operation = $this->operation($result, 0);
        self::assertIsArray($operation['lineage']);
        self::assertIsArray($operation['lineage']['rateSnapshotIds']);
        self::assertCount(2, $operation['lineage']['rateSnapshotIds']);
    }

    public function testUnsupportedInstrumentBlocksOnlyItsDisposal(): void
    {
        $equity = RtRequestFixture::instrument('instrument.synthetic.ok');
        $option = RtRequestFixture::instrument('instrument.synthetic.option', 'OPT');
        $supportedSell = RtRequestFixture::trade(
            'supported',
            '2025-06-01',
            'sell',
            '-1',
            '20',
            'EUR',
            $equity['instrumentId']
        );
        $unsupportedSell = RtRequestFixture::trade(
            'unsupported',
            '2025-06-02',
            'sell',
            '-1',
            '50',
            'EUR',
            $option['instrumentId']
        );
        $request = RtRequestFixture::request(
            [$unsupportedSell, $supportedSell],
            [RtRequestFixture::lot(
                'ok',
                $equity['instrumentId'],
                '2024-01-01',
                '1',
                '10',
                'EUR'
            )],
            [$equity, $option],
            []
        );

        $result = $this->service()->run(RtCalculationRequest::fromArray($request));

        self::assertSame('partial', $result['status']);
        self::assertSame('10', $this->total($result, 'resultBeforeLosses'));
        self::assertSame('complete', $this->operation($result, 0)['status']);
        self::assertSame('blocked', $this->operation($result, 1)['status']);
        self::assertSame('not_ready', $result['filingReadiness']);
    }

    public function testMissingCostBlocksAndInputOrderIsDeterministic(): void
    {
        $instrument = RtRequestFixture::instrument('instrument.synthetic.missing');
        $buy = RtRequestFixture::trade(
            'buy',
            '2025-01-01',
            'buy',
            '2',
            '-20',
            'EUR',
            $instrument['instrumentId']
        );
        $sell = RtRequestFixture::trade(
            'sell',
            '2025-02-01',
            'sell',
            '-2',
            '30',
            'EUR',
            $instrument['instrumentId']
        );
        $request = RtRequestFixture::request([$sell, $buy], [], [$instrument], []);
        $first = $this->service()->run(RtCalculationRequest::fromArray($request));
        $request['events'] = [$buy, $sell];
        $second = $this->service()->run(RtCalculationRequest::fromArray($request));
        self::assertSame($first['semanticHash'], $second['semanticHash']);

        $missing = RtRequestFixture::request([$sell], [], [$instrument], []);
        $blocked = $this->service()->run(RtCalculationRequest::fromArray($missing));
        self::assertSame('blocked', $blocked['status']);
        $operation = $this->operation($blocked, 0);
        self::assertIsArray($operation['finding']);
        self::assertSame(
            'HISTORICAL_COST_MISSING',
            $operation['finding']['code']
        );
    }

    private function service(): RtCalculationService
    {
        $rounding = new ExplicitRoundingService();
        return new RtCalculationService(
            new RuleSetRegistry([
                Y2025RuleSet::manifest(),
                Y2025RtRuleSet::manifest(),
            ]),
            new RtCalculationEngine($rounding),
            new RtFormMapper($rounding)
        );
    }

    /** @param array<string,mixed> $result */
    private function total(array $result, string $name): string
    {
        self::assertIsArray($result['totals']);
        self::assertIsArray($result['totals']['amounts']);
        self::assertIsArray($result['totals']['amounts'][$name]);
        $value = $result['totals']['amounts'][$name]['analytic'];
        self::assertIsString($value);
        return $value;
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,string>
     */
    private function field(array $result, string $path): array
    {
        self::assertIsArray($result['formMapping']);
        self::assertIsArray($result['formMapping']['fields']);
        foreach ($result['formMapping']['fields'] as $field) {
            self::assertIsArray($field);
            if ($field['path'] === $path) {
                /** @var array<string,string> $field */
                return $field;
            }
        }
        self::fail('Missing form field ' . $path);
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function operation(array $result, int $index): array
    {
        self::assertIsArray($result['operations']);
        self::assertIsArray($result['operations'][$index]);
        /** @var array<string,mixed> $operation */
        $operation = $result['operations'][$index];
        return $operation;
    }
}
