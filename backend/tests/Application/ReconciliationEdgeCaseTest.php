<?php

declare(strict_types=1);

/**
 * Purpose: Exercises reconciliation warnings, snapshots, scopes, adjustments, and semantic blockers.
 * Boundaries:
 * - Uses synthetic canonical facts only and performs no I/O or fiscal-form calculation.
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

final class ReconciliationEdgeCaseTest extends TestCase
{
    public function testQuantityBranchesUseSnapshotAndExposeUnsupportedMechanics(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $events = [
            $this->event('unknown', 'trade', '1', null, $instrument, ['side' => 'other']),
            $this->event('missing', 'trade', null, null, $instrument, ['side' => 'buy']),
            $this->event('corporate', 'corporate_action', '2', null, $instrument),
            $this->event('in', 'transfer_in', '3', null, $instrument),
            $this->event('out', 'transfer_out', '-1', null, $instrument),
            $this->event('snapshot', 'position_snapshot', '4', null, $instrument),
        ];
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray(
            CanonicalRequestFixture::request($events)
        ));

        self::assertSame('needs_review', $result['status']);
        self::assertSame('4', $result['quantity'][0]['expectedClosing']);
        self::assertSame('4', $result['quantity'][0]['actualClosing']);
        self::assertSame('complete', $result['quantity'][0]['status']);
        self::assertSame([
            'CORPORATE_ACTION_QUANTITY_SEMANTICS_REVIEW',
            'EVENT_QUANTITY_MISSING',
            'TRADE_SIDE_UNKNOWN',
        ], array_values(array_unique(array_column($result['warnings'], 'code'))));
    }

    public function testMissingClosingsAndUnlinkedIncomeRemainVisible(): void
    {
        $events = [
            $this->event('fee', 'fee', null, '-1', null, ['accountScope' => 'scope.edge']),
            $this->event('dividend', 'dividend', null, '10', 'instrument.synthetic.edge'),
            $this->event(
                'tax',
                'withholding_tax',
                null,
                '-2',
                'instrument.synthetic.other'
            ),
        ];
        $data = CanonicalRequestFixture::request($events);
        $data['openingCash'] = [[
            'scopeId' => 'scope.edge',
            'currency' => 'EUR',
            'amount' => '10',
        ]];
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));
        $codes = array_column($result['warnings'], 'code');

        self::assertSame('needs_review', $result['status']);
        self::assertContains('CASH_CLOSING_BALANCE_MISSING', $codes);
        self::assertContains('DIVIDEND_WITHHOLDING_NOT_LINKED', $codes);
        self::assertContains('WITHHOLDING_DIVIDEND_NOT_FOUND', $codes);
        $scopes = array_column($result['cash'], 'scopeId');
        $edgeIndex = array_search('scope.edge', $scopes, true);
        self::assertIsInt($edgeIndex);
        self::assertNull($result['cash'][$edgeIndex]['actualClosing']);
    }

    public function testLatestDeterministicAdjustmentCanRemoveAQuantity(): void
    {
        $event = $this->event(
            'adjusted',
            'trade',
            '5',
            '-50',
            'instrument.synthetic.edge',
            ['side' => 'buy']
        );
        $data = CanonicalRequestFixture::request([$event]);
        $fingerprint = $event['fingerprint'];
        self::assertIsString($fingerprint);
        $data['adjustments'] = [
            $this->adjustment('first', $fingerprint, '2025-01-01T10:00:00Z', '4'),
            $this->adjustment('last', $fingerprint, '2025-01-02T10:00:00Z', null),
        ];
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertContains('EVENT_QUANTITY_MISSING', array_column($result['warnings'], 'code'));
        self::assertSame([], $result['quantity']);
    }

    public function testSemanticValidationClassifiesDuplicateAndInvalidPriorState(): void
    {
        $event = $this->event('duplicate', 'fee', null, '-1', null);
        $data = CanonicalRequestFixture::request([$event, $event]);
        $badLot = CanonicalRequestFixture::lot(
            'bad',
            'instrument.synthetic.edge',
            '2',
            '3',
            '-1'
        );
        $data['openingLots'] = [$badLot, $badLot];
        $data['adjustments'] = [
            $this->adjustment('same', str_repeat('c', 64), '2025-01-01T10:00:00Z', 'x'),
            $this->adjustment('same', str_repeat('c', 64), '2025-01-02T10:00:00Z', 'x', 'other'),
        ];
        $result = (new WorkspaceValidationService())->validate(
            CanonicalWorkspaceRequest::fromArray($data)
        );
        $blockers = array_column($result['blockers'], 'code');
        $warnings = array_column($result['warnings'], 'code');

        self::assertSame('blocked', $result['status']);
        self::assertContains('DUPLICATE_EVENT_ID', $blockers);
        self::assertContains('DUPLICATE_EVENT_FINGERPRINT', $blockers);
        self::assertContains('DUPLICATE_LOT_ID', $blockers);
        self::assertContains('PRIOR_LOT_SEMANTICS_INVALID', $blockers);
        self::assertContains('DUPLICATE_ADJUSTMENT_ID', $blockers);
        self::assertContains('ADJUSTMENT_DECIMAL_INVALID', $blockers);
        self::assertContains('ADJUSTMENT_TARGET_NOT_IN_REQUEST', $warnings);
        self::assertContains('ADJUSTMENT_FIELD_NOT_APPLIED', $warnings);
    }

    public function testReconciliationStopsBeforeEquationsOnSemanticBlocker(): void
    {
        $event = $this->event('duplicate-stop', 'fee', null, '-1', null);
        $data = CanonicalRequestFixture::request([$event, $event]);
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('blocked', $result['status']);
        self::assertSame([], $result['quantity']);
        self::assertSame([], $result['cash']);
        self::assertNotEmpty($result['blockers']);
    }

    /**
     * @param array<string,string|null> $attributes
     * @return array<string,mixed>
     */
    private function event(
        string $id,
        string $type,
        ?string $quantity,
        ?string $amount,
        ?string $instrumentId,
        array $attributes = []
    ): array {
        return CanonicalRequestFixture::event(
            $id,
            $type,
            '2025-04-10',
            $quantity,
            $amount,
            $amount === null ? null : 'EUR',
            $instrumentId,
            $attributes
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function adjustment(
        string $id,
        string $target,
        string $timestamp,
        ?string $after,
        string $field = 'quantity'
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'adjustmentId' => 'adjustment.synthetic.' . $id,
            'targetFingerprint' => $target,
            'reason' => 'Synthetic edge correction',
            'createdAtLocal' => $timestamp,
            'impact' => ['field' => $field, 'before' => '5', 'after' => $after],
            'reversible' => true,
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
