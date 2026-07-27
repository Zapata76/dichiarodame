<?php

declare(strict_types=1);

/**
 * Purpose: Builds deterministic open lots, disposal allocations, and transfer links.
 * Boundaries:
 * - Receives strategy mechanics explicitly and contains no annual tax/form rule or I/O.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Type\OutcomeStatus;

final class LotBuilder
{
    /** @var AcquisitionLotFactory */
    private $acquisitions;
    /** @var LotAllocationService */
    private $allocations;
    /** @var TransferMatcher */
    private $transfers;

    public function __construct(
        AcquisitionLotFactory $acquisitions,
        LotAllocationService $allocations,
        TransferMatcher $transfers
    ) {
        $this->acquisitions = $acquisitions;
        $this->allocations = $allocations;
        $this->transfers = $transfers;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<TaxLot> $openingLots
     * @param list<Adjustment> $adjustments
     * @param array{order:string,costScale:int,rounding:string} $strategy
     * @return array{
     *   status:string,
     *   lots:list<array<string,mixed>>,
     *   allocations:list<array<string,mixed>>,
     *   transferLinks:list<array<string,mixed>>,
     *   blockers:list<array<string,string>>,
     *   warnings:list<array<string,string>>
     * }
     */
    public function build(
        array $events,
        array $openingLots,
        array $adjustments,
        array $strategy
    ): array {
        $lots = array_map(static function (TaxLot $lot): array {
            return $lot->toArray();
        }, $openingLots);
        $allocations = [];
        $blockers = [];
        $warnings = [];
        $sorted = (new StableEventSorter())->sort($events);
        foreach ($sorted as $event) {
            if ($event->eventType() !== 'trade') {
                continue;
            }
            $side = strtolower((string) CanonicalEventFacts::attribute($event, 'side'));
            if ($side === 'buy') {
                $created = $this->acquisitions->fromBuy($event, $adjustments);
                if ($created['lot'] !== null) {
                    $lots[] = $created['lot'];
                }
                if ($created['blocker'] !== null) {
                    $blockers[] = $created['blocker'];
                }
            } elseif ($side === 'sell') {
                $allocated = $this->allocations->allocate(
                    $event,
                    $lots,
                    $adjustments,
                    $strategy
                );
                $allocations = array_merge($allocations, $allocated['allocations']);
                if ($allocated['blocker'] !== null) {
                    $blockers[] = $allocated['blocker'];
                }
            } else {
                $warnings[] = [
                    'code' => 'TRADE_SIDE_UNKNOWN',
                    'reference' => $event->fingerprint(),
                ];
            }
        }
        $transferResult = $this->transfers->match($sorted, $lots, $strategy);
        $blockers = array_merge($blockers, $transferResult['blockers']);
        $warnings = array_merge($warnings, $transferResult['warnings']);
        usort($lots, static function (array $left, array $right): int {
            return strcmp(
                $left['openedOn'] . "\x1F" . $left['lotId'],
                $right['openedOn'] . "\x1F" . $right['lotId']
            );
        });
        $lots = array_map(static function (array $lot): array {
            return TaxLot::fromArray($lot)->toArray();
        }, $lots);
        return [
            'status' => OutcomeStatus::fromFindings($blockers, $warnings),
            'lots' => $lots,
            'allocations' => $allocations,
            'transferLinks' => $transferResult['links'],
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }
}
