<?php

declare(strict_types=1);

/**
 * Purpose: Verifies quantity, cash, income, mismatch, adjustment, and determinism outcomes.
 * Boundaries:
 * - Runs pure synthetic canonical requests without I/O or tax-form logic.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Application\Service\ReconciliationService;
use DichiaroDaMe\Application\Service\WorkspaceValidationService;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Domain\Service\CashReconciler;
use DichiaroDaMe\Domain\Service\IncomeWithholdingReconciler;
use DichiaroDaMe\Domain\Service\QuantityReconciler;
use DichiaroDaMe\Tests\Support\CanonicalRequestFixture;
use PHPUnit\Framework\TestCase;

final class ReconciliationServiceTest extends TestCase
{
    public function testValidQuantityCashAndIncomeEquationsClose(): void
    {
        $data = $this->balancedRequest();
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('complete', $result['status']);
        self::assertSame('12', $result['quantity'][0]['expectedClosing']);
        self::assertSame('0', $result['quantity'][0]['difference']);
        self::assertSame('993', $result['cash'][0]['expectedClosing']);
        self::assertSame('0', $result['cash'][0]['difference']);
        self::assertSame('complete', $result['incomeLinks'][0]['status']);
        self::assertCount(1, $result['incomeLinks'][0]['withholdingFingerprints']);
    }

    public function testMismatchIsVisibleAndClassifiedNeedsReview(): void
    {
        $data = $this->balancedRequest();
        $closingQuantities = $data['closingQuantities'];
        $closingCash = $data['closingCash'];
        self::assertIsArray($closingQuantities);
        self::assertIsArray($closingCash);
        self::assertIsArray($closingQuantities[0]);
        self::assertIsArray($closingCash[0]);
        $closingQuantities[0]['quantity'] = '11.5';
        $closingCash[0]['amount'] = '990';
        $data['closingQuantities'] = $closingQuantities;
        $data['closingCash'] = $closingCash;
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('needs_review', $result['status']);
        self::assertSame('-0.5', $result['quantity'][0]['difference']);
        self::assertSame('-3', $result['cash'][0]['difference']);
        self::assertContains('QUANTITY_MISMATCH', array_column($result['warnings'], 'code'));
        self::assertContains('CASH_MISMATCH', array_column($result['warnings'], 'code'));
    }

    public function testMotivatedAdjustmentChangesCalculationWithoutChangingEvent(): void
    {
        $buy = CanonicalRequestFixture::event(
            'adjust-buy',
            'trade',
            '2025-01-10',
            '5',
            '-50',
            'EUR',
            'instrument.synthetic.one',
            ['side' => 'buy']
        );
        $data = CanonicalRequestFixture::request([$buy]);
        $data['openingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => 'instrument.synthetic.one',
            'quantity' => '10',
        ]];
        $data['closingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => 'instrument.synthetic.one',
            'quantity' => '14',
        ]];
        $data['adjustments'] = [[
            'schemaVersion' => '1.0.0',
            'adjustmentId' => 'adjustment.synthetic.one',
            'targetFingerprint' => $buy['fingerprint'],
            'reason' => 'Synthetic duplicate unit correction',
            'createdAtLocal' => '2025-12-31T10:00:00Z',
            'impact' => ['field' => 'quantity', 'before' => '5', 'after' => '4'],
            'reversible' => true,
        ]];

        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('complete', $result['quantity'][0]['status']);
        self::assertSame('5', $buy['quantity']);
        self::assertSame('4', $result['quantity'][0]['eventDelta']);
    }

    public function testOutputIsDeterministicAcrossRepeatedRuns(): void
    {
        $request = CanonicalWorkspaceRequest::fromArray($this->balancedRequest());
        self::assertSame($this->service()->run($request), $this->service()->run($request));
    }

    public function testQuantityAndCashConservationProperty(): void
    {
        for ($index = 1; $index <= 25; $index++) {
            $quantity = (string) $index;
            $amount = (string) ($index * 10);
            $event = CanonicalRequestFixture::event(
                'property-' . $index,
                'trade',
                '2025-01-10',
                $quantity,
                '-' . $amount,
                'EUR',
                'instrument.synthetic.property',
                ['side' => 'buy']
            );
            $data = CanonicalRequestFixture::request([$event]);
            $data['openingQuantities'] = [[
                'scopeId' => 'scope.default',
                'instrumentId' => 'instrument.synthetic.property',
                'quantity' => '0',
            ]];
            $data['closingQuantities'] = [[
                'scopeId' => 'scope.default',
                'instrumentId' => 'instrument.synthetic.property',
                'quantity' => $quantity,
            ]];
            $data['openingCash'] = [[
                'scopeId' => 'scope.default',
                'currency' => 'EUR',
                'amount' => $amount,
            ]];
            $data['closingCash'] = [[
                'scopeId' => 'scope.default',
                'currency' => 'EUR',
                'amount' => '0',
            ]];
            $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));
            self::assertSame('complete', $result['status']);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function balancedRequest(): array
    {
        $instrument = 'instrument.synthetic.one';
        $data = CanonicalRequestFixture::request($this->balancedEvents($instrument));
        $data['openingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => $instrument,
            'quantity' => '10',
        ]];
        $data['closingQuantities'] = [[
            'scopeId' => 'scope.default',
            'instrumentId' => $instrument,
            'quantity' => '12',
        ]];
        $data['openingCash'] = [[
            'scopeId' => 'scope.default',
            'currency' => 'EUR',
            'amount' => '1000',
        ]];
        $data['closingCash'] = [[
            'scopeId' => 'scope.default',
            'currency' => 'EUR',
            'amount' => '993',
        ]];
        return $data;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function balancedEvents(string $instrument): array
    {
        return [
            CanonicalRequestFixture::event(
                'buy',
                'trade',
                '2025-01-10',
                '5',
                '-50',
                'EUR',
                $instrument,
                ['side' => 'buy']
            ),
            CanonicalRequestFixture::event(
                'sell',
                'trade',
                '2025-02-10',
                '-3',
                '36',
                'EUR',
                $instrument,
                ['side' => 'sell']
            ),
            CanonicalRequestFixture::event(
                'transfer-out',
                'transfer_out',
                '2025-03-10',
                '-2',
                null,
                null,
                $instrument
            ),
            CanonicalRequestFixture::event(
                'transfer-in',
                'transfer_in',
                '2025-03-11',
                '2',
                null,
                null,
                $instrument
            ),
            CanonicalRequestFixture::event(
                'dividend',
                'dividend',
                '2025-04-10',
                null,
                '10',
                'EUR',
                $instrument
            ),
            CanonicalRequestFixture::event(
                'withholding',
                'withholding_tax',
                '2025-04-10',
                null,
                '-2',
                'EUR',
                $instrument
            ),
            CanonicalRequestFixture::event(
                'fee',
                'fee',
                '2025-04-11',
                null,
                '-1',
                'EUR',
                null
            ),
        ];
    }

    private function service(): ReconciliationService
    {
        $adjustments = new AdjustmentApplier();
        return new ReconciliationService(
            new WorkspaceValidationService(),
            new QuantityReconciler($adjustments),
            new CashReconciler($adjustments),
            new IncomeWithholdingReconciler()
        );
    }
}
