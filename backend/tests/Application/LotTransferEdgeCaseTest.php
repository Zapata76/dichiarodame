<?php

declare(strict_types=1);

/**
 * Purpose: Exercises lot acquisition/allocation order and transfer warning/blocker branches.
 * Boundaries:
 * - Tests explicit mechanics only; no annual fiscal lot rule is asserted.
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

final class LotTransferEdgeCaseTest extends TestCase
{
    public function testAcquisitionAndDisposalMissingFactsAreTypedBlockers(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $events = [
            $this->trade('zero', '0', '-1', $instrument, 'buy'),
            $this->trade('costless', '1', null, $instrument, 'buy'),
            $this->trade('quantityless', null, '1', $instrument, 'sell'),
            $this->trade('unknown', '1', '-1', $instrument, 'unknown'),
        ];
        $result = $this->execute(CanonicalRequestFixture::request($events));
        $blockers = array_column($result['blockers'], 'code');

        self::assertSame('blocked', $result['status']);
        self::assertContains('ACQUISITION_QUANTITY_INVALID', $blockers);
        self::assertContains('ACQUISITION_COST_MISSING', $blockers);
        self::assertContains('DISPOSAL_QUANTITY_MISSING', $blockers);
        self::assertContains('TRADE_SIDE_UNKNOWN', array_column($result['warnings'], 'code'));
    }

    public function testNewestFirstAllocatesTheLatestEligibleLot(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $data = CanonicalRequestFixture::request([
            $this->trade('sell', '-1', '20', $instrument, 'sell'),
        ]);
        $old = CanonicalRequestFixture::lot('old', $instrument, '2', '2', '10');
        $new = CanonicalRequestFixture::lot('new', $instrument, '2', '2', '20');
        $new['openedOn'] = '2025-01-01';
        $data['openingLots'] = [$old, $new];
        $strategy = $data['lotStrategy'];
        self::assertIsArray($strategy);
        $strategy['order'] = 'newest_first';
        $data['lotStrategy'] = $strategy;
        $result = $this->execute($data);

        self::assertSame('complete', $result['status']);
        $allocation = $result['allocations'][0];
        self::assertIsArray($allocation);
        self::assertIsArray($allocation['allocatedCost']);
        self::assertSame('lot.synthetic.new', $allocation['taxLotId']);
        self::assertSame('10', $allocation['allocatedCost']['amount']);
    }

    public function testUnmatchedOutboundIsWarningWithoutInventedTrade(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $data = CanonicalRequestFixture::request([
            $this->trade('buy', '2', '-20', $instrument, 'buy'),
            $this->transfer('out', 'transfer_out', '-1', $instrument),
        ]);
        $result = $this->execute($data);

        self::assertSame('needs_review', $result['status']);
        self::assertSame([], $result['allocations']);
        self::assertSame([], $result['transferLinks']);
        self::assertContains(
            'TRANSFER_INBOUND_NOT_FOUND',
            array_column($result['warnings'], 'code')
        );
    }

    public function testUnmatchedInboundDistinguishesKnownAndMissingOrigin(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $known = CanonicalRequestFixture::request([
            $this->transfer('known', 'transfer_in', '1', $instrument),
        ]);
        $known['openingLots'] = [
            CanonicalRequestFixture::lot('origin', $instrument, '2', '2', '20'),
        ];
        $knownResult = $this->execute($known);

        self::assertSame('needs_review', $knownResult['status']);
        self::assertContains(
            'TRANSFER_OUTBOUND_NOT_FOUND',
            array_column($knownResult['warnings'], 'code')
        );

        $missing = CanonicalRequestFixture::request([
            $this->transfer('missing', 'transfer_in', '1', $instrument),
        ]);
        $missingResult = $this->execute($missing);
        self::assertSame('blocked', $missingResult['status']);
        self::assertContains(
            'HISTORICAL_COST_MISSING',
            array_column($missingResult['blockers'], 'code')
        );
    }

    public function testTransferAcrossMultipleLotsPreservesDateAndCombinedCost(): void
    {
        $instrument = 'instrument.synthetic.edge';
        $data = CanonicalRequestFixture::request([
            $this->transfer('out', 'transfer_out', '-3', $instrument),
            $this->transfer('in', 'transfer_in', '3', $instrument),
        ]);
        $first = CanonicalRequestFixture::lot('first', $instrument, '2', '2', '20');
        $second = CanonicalRequestFixture::lot('second', $instrument, '2', '2', '30');
        $second['openedOn'] = '2024-02-10';
        $data['openingLots'] = [$second, $first];
        $result = $this->execute($data);

        self::assertSame('complete', $result['status']);
        $link = $result['transferLinks'][0];
        self::assertIsArray($link);
        self::assertIsArray($link['originalCost']);
        self::assertSame('2024-01-10', $link['originalAcquisitionDate']);
        self::assertSame('35', $link['originalCost']['amount']);
        self::assertSame([], $result['allocations']);
    }

    public function testLotBuildStopsBeforeMechanicsOnSemanticBlocker(): void
    {
        $lot = CanonicalRequestFixture::lot(
            'invalid-stop',
            'instrument.synthetic.edge',
            '1',
            '2',
            '10'
        );
        $data = CanonicalRequestFixture::request();
        $data['openingLots'] = [$lot];
        $result = $this->execute($data);

        self::assertSame('blocked', $result['status']);
        self::assertSame([], $result['lots']);
        self::assertSame([], $result['allocations']);
        self::assertNotEmpty($result['blockers']);
    }

    /**
     * @return array<string,mixed>
     */
    private function trade(
        string $id,
        ?string $quantity,
        ?string $amount,
        string $instrument,
        string $side
    ): array {
        return CanonicalRequestFixture::event(
            $id,
            'trade',
            '2025-04-10',
            $quantity,
            $amount,
            $amount === null ? null : 'EUR',
            $instrument,
            ['side' => $side]
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function transfer(
        string $id,
        string $type,
        string $quantity,
        string $instrument
    ): array {
        return CanonicalRequestFixture::event(
            $id,
            $type,
            '2025-04-10',
            $quantity,
            null,
            null,
            $instrument
        );
    }

    /**
     * @param array<string,mixed> $data
     * @return array{
     *   status:string,
     *   semanticHash:string,
     *   strategy:array<string,string>,
     *   lots:list<array<string,mixed>>,
     *   allocations:list<array<string,mixed>>,
     *   transferLinks:list<array<string,mixed>>,
     *   blockers:list<array<string,string>>,
     *   warnings:list<array<string,string>>
     * }
     */
    private function execute(array $data): array
    {
        $adjustments = new AdjustmentApplier();
        $service = new LotsBuildService(
            new WorkspaceValidationService(),
            new LotBuilder(
                new AcquisitionLotFactory($adjustments),
                new LotAllocationService($adjustments),
                new TransferMatcher()
            )
        );
        return $service->run(CanonicalWorkspaceRequest::fromArray($data));
    }
}
