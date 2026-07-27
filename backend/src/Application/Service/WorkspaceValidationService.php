<?php

declare(strict_types=1);

/**
 * Purpose: Validates canonical workspace semantics before reconciliation or lot building.
 * Boundaries:
 * - Returns structural evidence only and performs no I/O, persistence, or tax calculation.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Type\OutcomeStatus;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class WorkspaceValidationService
{
    /**
     * @return array{
     *   status:string,
     *   semanticHash:string,
     *   counts:array{eventCount:int,openingLotCount:int,adjustmentCount:int},
     *   blockers:list<array<string,string>>,
     *   warnings:list<array<string,string>>
     * }
     */
    public function validate(CanonicalWorkspaceRequest $request): array
    {
        $blockers = [];
        $warnings = [];
        $eventIds = [];
        $fingerprints = [];
        foreach ($request->events() as $event) {
            $this->validateEvent($event, $eventIds, $fingerprints, $blockers);
        }
        $lotIds = [];
        foreach ($request->openingLots() as $lot) {
            $this->validateLot($lot, $lotIds, $blockers);
        }
        $adjustmentIds = [];
        foreach ($request->adjustments() as $adjustment) {
            $this->validateAdjustment(
                $adjustment,
                $adjustmentIds,
                $fingerprints,
                $blockers,
                $warnings
            );
        }
        self::sortFindings($blockers);
        self::sortFindings($warnings);
        $evidence = [
            'eventCount' => count($request->events()),
            'openingLotCount' => count($request->openingLots()),
            'adjustmentCount' => count($request->adjustments()),
        ];
        $semanticInput = [
            'events' => array_map(static function (CanonicalEvent $event): array {
                return $event->toArray();
            }, $request->events()),
            'openingLots' => array_map(static function (TaxLot $lot): array {
                return $lot->toArray();
            }, $request->openingLots()),
            'adjustments' => array_map(static function (Adjustment $adjustment): array {
                return $adjustment->toArray();
            }, $request->adjustments()),
            'openingQuantities' => $request->openingQuantities(),
            'closingQuantities' => $request->closingQuantities(),
            'openingCash' => $request->openingCash(),
            'closingCash' => $request->closingCash(),
            'tolerances' => [
                'quantity' => $request->quantityTolerance(),
                'cash' => $request->cashTolerance(),
            ],
            'strategy' => $request->lotStrategy()->toArray(),
        ];
        return [
            'status' => OutcomeStatus::fromFindings($blockers, $warnings),
            'semanticHash' => hash('sha256', CanonicalJson::encode($semanticInput)),
            'counts' => $evidence,
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<string,bool> $eventIds
     * @param array<string,bool> $fingerprints
     * @param list<array<string,string>> $blockers
     */
    private function validateEvent(
        CanonicalEvent $event,
        array &$eventIds,
        array &$fingerprints,
        array &$blockers
    ): void {
        if (isset($eventIds[$event->eventId()])) {
            $blockers[] = self::finding('DUPLICATE_EVENT_ID', $event->eventId());
        }
        if (isset($fingerprints[$event->fingerprint()])) {
            $blockers[] = self::finding('DUPLICATE_EVENT_FINGERPRINT', $event->fingerprint());
        }
        $eventIds[$event->eventId()] = true;
        $fingerprints[$event->fingerprint()] = true;
        $status = $event->toArray()['status'];
        if ($status === 'unsupported' || $status === 'blocked') {
            $blockers[] = self::finding('EVENT_NOT_PROCESSABLE', $event->fingerprint());
        }
    }

    /**
     * @param array<string,bool> $lotIds
     * @param list<array<string,string>> $blockers
     */
    private function validateLot(TaxLot $lot, array &$lotIds, array &$blockers): void
    {
        $data = $lot->toArray();
        $lotId = self::stringField($data, 'lotId');
        if (isset($lotIds[$lotId])) {
            $blockers[] = self::finding('DUPLICATE_LOT_ID', $lotId);
        }
        $lotIds[$lotId] = true;
        $quantity = self::stringField($data, 'quantity');
        $remaining = self::stringField($data, 'remainingQuantity');
        $money = $data['historicalCost'];
        $cost = is_array($money) ? self::stringField($money, 'amount') : '-1';
        if (
            DecimalMath::compare($quantity, '0') <= 0
            || DecimalMath::compare($remaining, '0') < 0
            || DecimalMath::compare($remaining, $quantity) > 0
            || DecimalMath::compare($cost, '0') < 0
        ) {
            $blockers[] = self::finding('PRIOR_LOT_SEMANTICS_INVALID', $lotId);
        }
    }

    /**
     * @param array<string,bool> $adjustmentIds
     * @param array<string,bool> $fingerprints
     * @param list<array<string,string>> $blockers
     * @param list<array<string,string>> $warnings
     */
    private function validateAdjustment(
        Adjustment $adjustment,
        array &$adjustmentIds,
        array $fingerprints,
        array &$blockers,
        array &$warnings
    ): void {
        $data = $adjustment->toArray();
        $id = self::stringField($data, 'adjustmentId');
        if (isset($adjustmentIds[$id])) {
            $blockers[] = self::finding('DUPLICATE_ADJUSTMENT_ID', $id);
        }
        $adjustmentIds[$id] = true;
        $target = self::stringField($data, 'targetFingerprint');
        if (!isset($fingerprints[$target])) {
            $warnings[] = self::finding('ADJUSTMENT_TARGET_NOT_IN_REQUEST', $target);
        }
        $impact = $data['impact'];
        if (!is_array($impact) || !in_array($impact['field'], ['quantity', 'amount'], true)) {
            $warnings[] = self::finding('ADJUSTMENT_FIELD_NOT_APPLIED', $id);
            return;
        }
        foreach (['before', 'after'] as $field) {
            $value = $impact[$field];
            if (is_string($value)) {
                try {
                    Decimal::fromString($value);
                } catch (\Throwable $error) {
                    $blockers[] = self::finding('ADJUSTMENT_DECIMAL_INVALID', $id);
                }
            }
        }
    }

    /**
     * @return array{code:string,reference:string}
     */
    private static function finding(string $code, string $reference): array
    {
        return ['code' => $code, 'reference' => $reference];
    }

    /**
     * @param array<mixed> $data
     */
    private static function stringField(array $data, string $field): string
    {
        $value = isset($data[$field]) ? $data[$field] : null;
        if (!is_string($value)) {
            throw new \LogicException('Validated canonical field must be a string.');
        }
        return $value;
    }

    /**
     * @param list<array<string,string>> $findings
     */
    private static function sortFindings(array &$findings): void
    {
        usort($findings, static function (array $left, array $right): int {
            return strcmp(
                $left['code'] . "\x1F" . $left['reference'],
                $right['code'] . "\x1F" . $right['reference']
            );
        });
    }
}
