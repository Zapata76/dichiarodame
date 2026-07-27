<?php

declare(strict_types=1);

/**
 * Purpose: Produces one traceable analytic RT determination from a supported disposal.
 * Boundaries:
 * - Receives pure in-memory collaborators and performs no broker, HTTP, DB, filesystem, or form work.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxDetermination;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Y2025\RtPolicy;

final class RtOperationService
{
    /** @var RtLotLedger */
    private $ledger;
    /** @var RtCurrencyConverter */
    private $converter;
    /** @var ExplicitRoundingService */
    private $rounding;

    public function __construct(
        RtLotLedger $ledger,
        RtCurrencyConverter $converter,
        ExplicitRoundingService $rounding
    ) {
        $this->ledger = $ledger;
        $this->converter = $converter;
        $this->rounding = $rounding;
    }

    /**
     * @param array<string,string> $facts
     * @param list<Adjustment> $adjustments
     * @param array<string,mixed>|null $comparison
     * @return array<string,mixed>
     */
    public function calculate(
        CanonicalEvent $event,
        array $facts,
        array $adjustments,
        ?array $comparison,
        string $scenarioId
    ): array {
        $allocation = $this->ledger->allocate($event, $adjustments);
        if ($allocation['blocker'] !== null) {
            return $this->blocked($event, $allocation['blocker']['code'], $scenarioId);
        }
        try {
            $gross = $this->converter->toEuro(
                $facts['grossAmount'],
                $facts['currency'],
                $facts['date']
            );
            $fee = $this->converter->toEuro(
                $facts['commission'],
                $facts['currency'],
                $facts['date']
            );
            $cost = $this->costInEuro($allocation['allocations']);
        } catch (InvalidDomainValue $error) {
            return $this->blocked(
                $event,
                'EXCHANGE_RATE_SNAPSHOT_MISSING',
                $scenarioId
            );
        }
        $net = DecimalMath::subtract($gross['amount'], $fee['amount']);
        if (DecimalMath::compare($net, '0') < 0) {
            return $this->blocked($event, 'DISPOSAL_PROCEEDS_INVALID', $scenarioId);
        }
        $result = DecimalMath::subtract($net, $cost['amount']);
        $inputFingerprints = array_values(array_unique(array_merge(
            $cost['fingerprints'],
            [$event->fingerprint()]
        )));
        sort($inputFingerprints, SORT_STRING);
        $amounts = [
            'grossProceeds' => $gross['amount'],
            'accessoryCosts' => $fee['amount'],
            'netProceeds' => $net,
            'historicalCost' => $cost['amount'],
            'resultBeforeLosses' => $result,
        ];
        $determination = TaxDetermination::fromArray([
            'schemaVersion' => '1.0.0',
            'determinationId' => 'determination.rt.'
                . substr(hash('sha256', $event->fingerprint()), 0, 32),
            'determinationType' => 'rt_ordinary_equity_disposal',
            'inputFingerprints' => $inputFingerprints,
            'scenarioId' => $scenarioId,
            'ruleSetVersion' => RtPolicy::RULE_SET_VERSION,
            'amounts' => $this->moneyMap($amounts),
            'status' => 'normalized',
            'warnings' => [],
        ]);
        return [
            'status' => 'complete',
            'instrumentId' => $facts['instrumentId'],
            'disposalFingerprint' => $event->fingerprint(),
            'tradeDate' => $facts['date'],
            'quantity' => $facts['quantity'],
            'originalCurrency' => $facts['currency'],
            'analyticAmounts' => $amounts,
            'roundedAmounts' => $this->rounded($amounts),
            'allocations' => $allocation['allocations'],
            'determination' => $determination->toArray(),
            'lineage' => [
                'rateSnapshotIds' => array_values(array_unique(array_merge(
                    $gross['snapshotIds'],
                    $fee['snapshotIds'],
                    $cost['snapshotIds']
                ))),
                'lotIds' => $cost['lotIds'],
                'ruleIds' => ['RT-BASIS-001', 'RT-LOTS-001', 'FX-OFFICIAL-001'],
                'inputFingerprints' => $inputFingerprints,
            ],
            'realizedComparison' => $this->comparison($comparison, $result),
            'finding' => null,
        ];
    }

    /**
     * @param list<array<string,mixed>> $allocations
     * @return array{
     *   amount:string,
     *   snapshotIds:list<string>,
     *   lotIds:list<string>,
     *   fingerprints:list<string>
     * }
     */
    private function costInEuro(array $allocations): array
    {
        $amount = '0';
        $snapshotIds = [];
        $lotIds = [];
        $fingerprints = [];
        foreach ($allocations as $allocation) {
            $lotId = self::string($allocation, 'taxLotId');
            $lot = $this->ledger->lot($lotId);
            $money = $allocation['allocatedCost'] ?? null;
            if (!is_array($money)) {
                throw new \LogicException('Validated allocation cost must be money.');
            }
            $converted = $this->converter->toEuro(
                self::string($money, 'amount'),
                self::string($money, 'currency'),
                self::string($lot, 'openedOn')
            );
            $amount = DecimalMath::add($amount, $converted['amount']);
            $snapshotIds = array_merge($snapshotIds, $converted['snapshotIds']);
            $lotIds[] = $lotId;
            $sources = $lot['sourceEventFingerprints'] ?? null;
            if (is_array($sources)) {
                foreach ($sources as $source) {
                    if (is_string($source)) {
                        $fingerprints[] = $source;
                    }
                }
            }
        }
        sort($fingerprints, SORT_STRING);
        return [
            'amount' => $amount,
            'snapshotIds' => array_values(array_unique($snapshotIds)),
            'lotIds' => $lotIds,
            'fingerprints' => array_values(array_unique($fingerprints)),
        ];
    }

    /**
     * @param array<string,string> $amounts
     * @return array<string,array<string,string>>
     */
    private function rounded(array $amounts): array
    {
        $rounded = [];
        foreach ($amounts as $field => $amount) {
            $rounded[$field] = $this->rounding->round($amount, 2, 'half_up');
        }
        return $rounded;
    }

    /**
     * @param array<string,string> $amounts
     * @return array<string,array{amount:string,currency:string}>
     */
    private function moneyMap(array $amounts): array
    {
        $money = [];
        foreach ($amounts as $field => $amount) {
            $money[$field] = ['amount' => $amount, 'currency' => 'EUR'];
        }
        return $money;
    }

    /**
     * @param array<string,mixed>|null $comparison
     * @return array<string,mixed>|null
     */
    private function comparison(?array $comparison, string $result): ?array
    {
        if ($comparison === null) {
            return null;
        }
        $money = $comparison['realizedResult'] ?? null;
        if (!is_array($money) || self::string($money, 'currency') !== 'EUR') {
            throw new InvalidDomainValue(
                'realizedComparisons',
                'EUR control amount'
            );
        }
        $broker = self::string($money, 'amount');
        return [
            'authority' => 'control_only',
            'analyticResult' => $result,
            'brokerResult' => $broker,
            'difference' => DecimalMath::subtract($result, $broker),
            'sourceDocumentHash' => self::string($comparison, 'sourceDocumentHash'),
            'sourceLocator' => self::string($comparison, 'sourceLocator'),
        ];
    }

    /** @return array<string,mixed> */
    public function blocked(
        CanonicalEvent $event,
        string $code,
        string $scenarioId
    ): array {
        $determination = TaxDetermination::fromArray([
            'schemaVersion' => '1.0.0',
            'determinationId' => 'determination.rt.'
                . substr(hash('sha256', $event->fingerprint()), 0, 32),
            'determinationType' => 'rt_ordinary_equity_disposal',
            'inputFingerprints' => [$event->fingerprint()],
            'scenarioId' => $scenarioId,
            'ruleSetVersion' => RtPolicy::RULE_SET_VERSION,
            'amounts' => [],
            'status' => 'blocked',
            'warnings' => [$code],
        ]);
        return [
            'status' => 'blocked',
            'instrumentId' => '',
            'disposalFingerprint' => $event->fingerprint(),
            'tradeDate' => $event->sortDate(),
            'quantity' => '',
            'originalCurrency' => '',
            'analyticAmounts' => [],
            'roundedAmounts' => [],
            'allocations' => [],
            'determination' => $determination->toArray(),
            'lineage' => [
                'rateSnapshotIds' => [],
                'lotIds' => [],
                'ruleIds' => ['RT-SCOPE-001'],
                'inputFingerprints' => [$event->fingerprint()],
            ],
            'realizedComparison' => null,
            'finding' => ['code' => $code, 'reference' => $event->fingerprint()],
        ];
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RT operation field must be a string.');
        }
        return $value;
    }
}
