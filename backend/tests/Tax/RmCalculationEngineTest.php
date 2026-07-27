<?php

declare(strict_types=1);

/**
 * Purpose: Verifies golden, payment-date, ambiguity, control, and determinism RM cases.
 * Boundaries:
 * - Uses synthetic canonical records and pure in-memory services only.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Application\Dto\RmCalculationRequest;
use DichiaroDaMe\Application\Service\RmCalculationService;
use DichiaroDaMe\Forms\RedditiPf2026\RmFormMapper;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RmCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RmRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;
use DichiaroDaMe\Tests\Support\RmRequestFixture;
use PHPUnit\Framework\TestCase;

final class RmCalculationEngineTest extends TestCase
{
    public function testGoldenIncomeUsesPaymentDateAndGrossBase(): void
    {
        $dividend = RmRequestFixture::income(
            'dividend',
            'dividend',
            '2025-03-10',
            '100',
            'USD',
            'instrument.synthetic.dividend'
        );
        $withholding = RmRequestFixture::income(
            'withholding',
            'withholding_tax',
            '2025-03-10',
            '-15',
            'USD',
            'instrument.synthetic.dividend'
        );
        $interest = RmRequestFixture::income(
            'interest',
            'interest',
            '2025-06-10',
            '10',
            'EUR',
            null
        );
        $request = RmRequestFixture::request(
            [$interest, $withholding, $dividend],
            [
                RmRequestFixture::classification(
                    $dividend['fingerprint'],
                    'foreign_dividend_non_qualified'
                ),
                RmRequestFixture::classification(
                    $interest['fingerprint'],
                    'foreign_account_interest'
                ),
            ],
            [
                RmRequestFixture::link(
                    $dividend['fingerprint'],
                    [$withholding['fingerprint']]
                ),
                RmRequestFixture::link($interest['fingerprint'], []),
            ],
            [RmRequestFixture::rate('2025-03-10', 'USD', '1.25')]
        );

        $result = $this->calculate($request);

        self::assertSame('complete', $result['status']);
        self::assertSame('90', $this->total($result, 'grossIncome'));
        self::assertSame('12', $this->total($result, 'foreignWithholding'));
        self::assertSame('23.4', $this->total($result, 'substituteTax'));
        self::assertIsArray($result['operations']);
        self::assertCount(2, $result['operations']);
        self::assertIsArray($result['formMapping']);
        self::assertIsArray($result['formMapping']['rows']);
        self::assertCount(2, $result['formMapping']['rows']);
        $json = json_encode($result['operations'][0]);
        self::assertIsString($json);
        self::assertStringContainsString($withholding['fingerprint'], $json);
        $responseJson = json_encode($result);
        self::assertIsString($responseJson);
        self::assertStringContainsString('canonical_analytic_events', $responseJson);
    }

    public function testAmbiguousCategoryBlocksSelectively(): void
    {
        $supported = RmRequestFixture::income(
            'supported',
            'interest',
            '2025-04-01',
            '5',
            'EUR',
            null
        );
        $ambiguous = RmRequestFixture::income(
            'ambiguous',
            'dividend',
            '2025-04-02',
            '7',
            'EUR',
            'instrument.synthetic.ambiguous'
        );
        $request = RmRequestFixture::request(
            [$ambiguous, $supported],
            [
                RmRequestFixture::classification(
                    $supported['fingerprint'],
                    'foreign_account_interest'
                ),
                RmRequestFixture::classification(
                    $ambiguous['fingerprint'],
                    'payment_in_lieu'
                ),
            ],
            [
                RmRequestFixture::link($supported['fingerprint'], []),
                RmRequestFixture::link($ambiguous['fingerprint'], []),
            ]
        );

        $result = $this->calculate($request);

        self::assertSame('partial', $result['status']);
        self::assertSame('5', $this->total($result, 'grossIncome'));
        self::assertIsArray($result['blockers']);
        self::assertSame(
            'RM_INCOME_CLASSIFICATION_UNSUPPORTED',
            $result['blockers'][0]['code']
        );
    }

    public function testPaymentDateBoundaryIsExplicit(): void
    {
        $outside = RmRequestFixture::income(
            'outside',
            'interest',
            '2024-12-31',
            '9',
            'EUR',
            null
        );
        $request = RmRequestFixture::request(
            [$outside],
            [RmRequestFixture::classification(
                $outside['fingerprint'],
                'foreign_account_interest'
            )],
            [RmRequestFixture::link($outside['fingerprint'], [])]
        );

        $result = $this->calculate($request);

        self::assertSame('blocked', $result['status']);
        self::assertSame('0', $this->total($result, 'grossIncome'));
        self::assertIsArray($result['blockers']);
        self::assertIsArray($result['blockers'][0]);
        self::assertSame('RM_PAYMENT_OUTSIDE_TAX_YEAR', $result['blockers'][0]['code']);
    }

    public function testControlRoundingNeverOverridesAnalyticTotals(): void
    {
        $dividend = RmRequestFixture::income(
            'control',
            'dividend',
            '2025-05-01',
            '100.49',
            'EUR',
            'instrument.synthetic.control'
        );
        $request = RmRequestFixture::request(
            [$dividend],
            [RmRequestFixture::classification(
                $dividend['fingerprint'],
                'foreign_dividend_non_qualified'
            )],
            [RmRequestFixture::link($dividend['fingerprint'], [])]
        );
        $request['controlReports'] = [
            RmRequestFixture::control(
                'rounded',
                '1042_s',
                'foreign_dividend_non_qualified',
                '069',
                '100',
                'whole_euro'
            ),
        ];

        $first = $this->calculate($request);
        self::assertIsArray($request['events']);
        $request['events'] = array_reverse($request['events']);
        $second = $this->calculate($request);

        self::assertSame('complete', $first['status']);
        self::assertSame('100.49', $this->total($first, 'grossIncome'));
        self::assertIsArray($first['totals']);
        self::assertIsArray($first['totals']['controls']);
        self::assertSame('100', $first['totals']['controls'][0]['comparableAmount']);
        self::assertSame('match', $first['totals']['controls'][0]['status']);
        self::assertSame($first['semanticHash'], $second['semanticHash']);
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    private function calculate(array $request): array
    {
        return $this->service()->run(RmCalculationRequest::fromArray($request));
    }

    private function service(): RmCalculationService
    {
        $rounding = new ExplicitRoundingService();
        return new RmCalculationService(
            new RuleSetRegistry([
                Y2025RuleSet::manifest(),
                Y2025RtRuleSet::manifest(),
                Y2025RmRuleSet::manifest(),
            ]),
            new RmCalculationEngine($rounding),
            new RmFormMapper($rounding)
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
}
