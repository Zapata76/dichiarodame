<?php

declare(strict_types=1);

/**
 * Purpose: Processes 2025 trade events into supported or selectively blocked RT operations.
 * Boundaries:
 * - Uses request-local pure services and performs no I/O, persistence, or form mapping.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\Instrument;
use DichiaroDaMe\Domain\Service\StableEventSorter;
use DichiaroDaMe\Tax\Italy\Common\RtLotLedger;
use DichiaroDaMe\Tax\Italy\Common\RtOperationService;
use DichiaroDaMe\Tax\Italy\Common\RtTradeFacts;

final class RtEventProcessor
{
    /** @var RtLotLedger */
    private $ledger;
    /** @var RtTradeFacts */
    private $facts;
    /** @var RtOperationService */
    private $operations;

    public function __construct(
        RtLotLedger $ledger,
        RtTradeFacts $facts,
        RtOperationService $operations
    ) {
        $this->ledger = $ledger;
        $this->facts = $facts;
        $this->operations = $operations;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<Adjustment> $adjustments
     * @param list<Instrument> $instruments
     * @param list<array<string,mixed>> $classifications
     * @param list<array<string,mixed>> $comparisons
     * @return array{
     *   operations:list<array<string,mixed>>,
     *   blockers:list<array<string,mixed>>
     * }
     */
    public function process(
        array $events,
        array $adjustments,
        array $instruments,
        array $classifications,
        array $comparisons,
        string $scenarioId
    ): array {
        $instrumentTypes = self::instrumentTypes($instruments);
        $classificationMap = self::byField($classifications, 'instrumentId');
        $comparisonMap = self::byField($comparisons, 'disposalFingerprint');
        $blockedInstruments = [];
        $results = [];
        $blockers = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if ($event->eventType() !== 'trade') {
                continue;
            }
            $trade = $this->facts->fromEvent($event, $adjustments);
            if ($trade === null) {
                $blockers[] = self::finding('RT_TRADE_FACTS_MISSING', $event);
                continue;
            }
            if (substr($trade['date'], 0, 4) !== RtPolicy::TAX_YEAR) {
                $blockers[] = self::finding('RT_EVENT_OUTSIDE_TAX_YEAR', $event);
                continue;
            }
            $instrumentId = $trade['instrumentId'];
            $classification = $classificationMap[$instrumentId] ?? null;
            $supported = self::supported(
                $classification,
                $instrumentTypes[$instrumentId] ?? null
            );
            if ($trade['side'] === 'buy') {
                if ($supported) {
                    $finding = $this->ledger->acquire($event, $adjustments);
                    if ($finding !== null) {
                        $blockedInstruments[$instrumentId] = $finding['code'];
                        $blockers[] = $finding;
                    }
                }
                continue;
            }
            $result = $this->disposal(
                $event,
                $trade,
                $adjustments,
                $classification,
                $supported,
                $blockedInstruments,
                $comparisonMap,
                $scenarioId
            );
            $finding = $result['finding'] ?? null;
            if (
                is_array($finding)
                && ($finding['code'] ?? null) === 'HISTORICAL_COST_MISSING'
            ) {
                $blockedInstruments[$instrumentId] = 'HISTORICAL_COST_MISSING';
            }
            $results[] = $result;
            if (is_array($finding)) {
                $blockers[] = $finding;
            }
        }
        return ['operations' => $results, 'blockers' => $blockers];
    }

    /**
     * @param array<string,string> $trade
     * @param list<Adjustment> $adjustments
     * @param array<string,mixed>|null $classification
     * @param array<string,string> $blockedInstruments
     * @param array<string,array<string,mixed>> $comparisons
     * @return array<string,mixed>
     */
    private function disposal(
        CanonicalEvent $event,
        array $trade,
        array $adjustments,
        ?array $classification,
        bool $supported,
        array $blockedInstruments,
        array $comparisons,
        string $scenarioId
    ): array {
        $instrumentId = $trade['instrumentId'];
        if (!$supported) {
            $result = $this->operations->blocked(
                $event,
                'RT_INSTRUMENT_UNSUPPORTED',
                $scenarioId
            );
        } elseif (isset($blockedInstruments[$instrumentId])) {
            $result = $this->operations->blocked(
                $event,
                'PRIOR_ACQUISITION_UNRESOLVED',
                $scenarioId
            );
        } else {
            $result = $this->operations->calculate(
                $event,
                $trade,
                $adjustments,
                $comparisons[$event->fingerprint()] ?? null,
                $scenarioId
            );
        }
        $result['classification'] = $classification;
        return $result;
    }

    /**
     * @param list<Instrument> $instruments
     * @return array<string,string>
     */
    private static function instrumentTypes(array $instruments): array
    {
        $types = [];
        foreach ($instruments as $instrument) {
            $data = $instrument->toArray();
            if (is_string($data['instrumentId']) && is_string($data['instrumentType'])) {
                $types[$data['instrumentId']] = strtoupper($data['instrumentType']);
            }
        }
        return $types;
    }

    /**
     * @param list<array<string,mixed>> $records
     * @return array<string,array<string,mixed>>
     */
    private static function byField(array $records, string $field): array
    {
        $mapped = [];
        foreach ($records as $record) {
            $key = $record[$field] ?? null;
            if (!is_string($key) || isset($mapped[$key])) {
                throw new InvalidDomainValue($field, 'unique RT input reference');
            }
            $mapped[$key] = $record;
        }
        return $mapped;
    }

    /** @param array<string,mixed>|null $classification */
    private static function supported(?array $classification, ?string $type): bool
    {
        return $classification !== null
            && ($classification['category'] ?? null) === RtPolicy::CLASSIFICATION
            && in_array($type, ['EQUITY', 'STK'], true);
    }

    /** @return array{code:string,reference:string} */
    private static function finding(string $code, CanonicalEvent $event): array
    {
        return ['code' => $code, 'reference' => $event->fingerprint()];
    }
}
