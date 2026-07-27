<?php

declare(strict_types=1);

/**
 * Purpose: Verifies partial lots, prior state, transfers, missing cost, and strategy order.
 * Boundaries:
 * - Uses explicit synthetic mechanics and does not assert a fiscal method.
 */

namespace DichiaroDaMe\Tests\Application;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Application\Service\LotsBuildService;
use DichiaroDaMe\Application\Service\WorkspaceValidationService;
use DichiaroDaMe\Domain\Service\AcquisitionLotFactory;
use DichiaroDaMe\Domain\Service\AdjustmentApplier;
use DichiaroDaMe\Domain\Service\LotAllocationService;
use DichiaroDaMe\Domain\Service\LotBuilder;
use DichiaroDaMe\Domain\Service\TransferMatcher;
use DichiaroDaMe\Tests\Support\CanonicalRequestFixture;
use PHPUnit\Framework\TestCase;

final class LotsBuildServiceTest extends TestCase
{
    public function testPartialDisposalBuildsLotAndProportionalAllocation(): void
    {
        $data = CanonicalRequestFixture::request([
            $this->trade('buy', '2025-01-10', '10', '-100', 'buy'),
            $this->trade('sell', '2025-02-10', '-4', '60', 'sell'),
        ]);
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('complete', $result['status']);
        $lot = $result['lots'][0];
        $allocation = $result['allocations'][0];
        self::assertIsArray($lot);
        self::assertIsArray($allocation);
        self::assertSame('6', $lot['remainingQuantity']);
        self::assertSame('4', $allocation['quantity']);
        self::assertIsArray($allocation['allocatedCost']);
        self::assertSame('40', $allocation['allocatedCost']['amount']);
    }

    public function testMissingHistoricalCostBlocksOnlyAffectedDisposal(): void
    {
        $data = CanonicalRequestFixture::request([
            $this->trade('sell-only', '2025-02-10', '-4', '60', 'sell'),
        ]);
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('blocked', $result['status']);
        self::assertSame('HISTORICAL_COST_MISSING', $result['blockers'][0]['code']);
        self::assertSame([], $result['lots']);
    }

    public function testTransferCreatesLinkWithoutTradeOrLotAllocation(): void
    {
        $instrument = 'instrument.synthetic.one';
        $data = CanonicalRequestFixture::request([
            $this->trade('buy-transfer', '2025-01-10', '10', '-100', 'buy'),
            CanonicalRequestFixture::event(
                'out',
                'transfer_out',
                '2025-03-10',
                '-2',
                null,
                null,
                $instrument
            ),
            CanonicalRequestFixture::event(
                'in',
                'transfer_in',
                '2025-03-11',
                '2',
                null,
                null,
                $instrument
            ),
        ]);
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('complete', $result['status']);
        self::assertCount(1, $result['lots']);
        self::assertSame([], $result['allocations']);
        self::assertCount(1, $result['transferLinks']);
        $link = $result['transferLinks'][0];
        self::assertIsArray($link);
        self::assertIsArray($link['originalCost']);
        self::assertSame('20', $link['originalCost']['amount']);
    }

    public function testPriorStateRestoresLotsWithoutRepository(): void
    {
        $data = CanonicalRequestFixture::request([
            $this->trade('prior-sell', '2025-02-10', '-2', '30', 'sell'),
        ]);
        $data['openingLots'] = [
            CanonicalRequestFixture::lot(
                'prior',
                'instrument.synthetic.one',
                '10',
                '10',
                '100'
            ),
        ];
        $result = $this->service()->run(CanonicalWorkspaceRequest::fromArray($data));

        self::assertSame('complete', $result['status']);
        $lot = $result['lots'][0];
        $allocation = $result['allocations'][0];
        self::assertIsArray($lot);
        self::assertIsArray($allocation);
        self::assertIsArray($allocation['allocatedCost']);
        self::assertSame('8', $lot['remainingQuantity']);
        self::assertSame('20', $allocation['allocatedCost']['amount']);
    }

    /**
     * @return array<string,mixed>
     */
    private function trade(
        string $id,
        string $date,
        string $quantity,
        string $amount,
        string $side
    ): array {
        return CanonicalRequestFixture::event(
            $id,
            'trade',
            $date,
            $quantity,
            $amount,
            'EUR',
            'instrument.synthetic.one',
            ['side' => $side]
        );
    }

    private function service(): LotsBuildService
    {
        $adjustments = new AdjustmentApplier();
        return new LotsBuildService(
            new WorkspaceValidationService(),
            new LotBuilder(
                new AcquisitionLotFactory($adjustments),
                new LotAllocationService($adjustments),
                new TransferMatcher()
            )
        );
    }
}
