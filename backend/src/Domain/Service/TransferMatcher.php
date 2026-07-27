<?php

declare(strict_types=1);

/**
 * Purpose: Matches transfer-out/in facts and preserves original lot date and cost.
 * Boundaries:
 * - Never creates purchase/sale events or substitutes market value for missing cost.
 */

namespace DichiaroDaMe\Domain\Service;

use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\TransferLink;
use DichiaroDaMe\Domain\Value\DecimalMath;

final class TransferMatcher
{
    /**
     * @param list<CanonicalEvent> $events
     * @param list<array<string,mixed>> $lots
     * @param array{order:string,costScale:int,rounding:string} $strategy
     * @return array{links:list<array<string,mixed>>,blockers:list<array<string,string>>,warnings:list<array<string,string>>}
     */
    public function match(array $events, array $lots, array $strategy): array
    {
        $outbound = [];
        $inbound = [];
        foreach ((new StableEventSorter())->sort($events) as $event) {
            if ($event->eventType() === 'transfer_out') {
                $outbound[] = $event;
            } elseif ($event->eventType() === 'transfer_in') {
                $inbound[] = $event;
            }
        }
        $usedInbound = [];
        $links = [];
        $blockers = [];
        $warnings = [];
        foreach ($outbound as $out) {
            $match = $this->matchingInboundIndex($out, $inbound, $usedInbound);
            if ($match === null) {
                $warnings[] = self::finding('TRANSFER_INBOUND_NOT_FOUND', $out->fingerprint());
                continue;
            }
            $usedInbound[$match] = true;
            $quantity = DecimalMath::absolute((string) CanonicalEventFacts::quantity($out));
            $origin = $this->origin($out, $quantity, $lots, $strategy);
            if ($origin === null) {
                $blockers[] = self::finding('HISTORICAL_COST_MISSING', $out->fingerprint());
                continue;
            }
            $in = $inbound[$match];
            $data = [
                'schemaVersion' => '1.0.0',
                'transferLinkId' => 'transfer.' . substr(hash(
                    'sha256',
                    $out->fingerprint() . '|' . $in->fingerprint()
                ), 0, 32),
                'outboundFingerprint' => $out->fingerprint(),
                'inboundFingerprint' => $in->fingerprint(),
                'quantity' => $quantity,
                'originalAcquisitionDate' => $origin['date'],
                'originalCost' => $origin['cost'],
                'status' => 'normalized',
            ];
            $links[] = TransferLink::fromArray($data)->toArray();
        }
        foreach ($inbound as $index => $in) {
            if (!isset($usedInbound[$index])) {
                $inQuantity = CanonicalEventFacts::quantity($in);
                $origin = $this->origin(
                    $in,
                    $inQuantity === null ? '0' : DecimalMath::absolute($inQuantity),
                    $lots,
                    $strategy
                );
                $target = $in->fingerprint();
                if ($origin === null) {
                    $blockers[] = self::finding('HISTORICAL_COST_MISSING', $target);
                } else {
                    $warnings[] = self::finding('TRANSFER_OUTBOUND_NOT_FOUND', $target);
                }
            }
        }
        return [
            'links' => $links,
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<CanonicalEvent> $inbound
     * @param array<int,bool> $used
     */
    private function matchingInboundIndex(
        CanonicalEvent $out,
        array $inbound,
        array $used
    ): ?int {
        $instrumentId = CanonicalEventFacts::instrumentId($out);
        $quantity = CanonicalEventFacts::quantity($out);
        if ($instrumentId === null || $quantity === null) {
            return null;
        }
        foreach ($inbound as $index => $candidate) {
            $candidateQuantity = CanonicalEventFacts::quantity($candidate);
            if (
                !isset($used[$index])
                && CanonicalEventFacts::instrumentId($candidate) === $instrumentId
                && $candidateQuantity !== null
                && DecimalMath::compare(
                    DecimalMath::absolute($candidateQuantity),
                    DecimalMath::absolute($quantity)
                ) === 0
            ) {
                return $index;
            }
        }
        return null;
    }

    /**
     * @param list<array<string,mixed>> $lots
     * @param array{order:string,costScale:int,rounding:string} $strategy
     * @return array{date:string,cost:array{amount:string,currency:string}}|null
     */
    private function origin(
        CanonicalEvent $event,
        string $quantity,
        array $lots,
        array $strategy
    ): ?array {
        $instrumentId = CanonicalEventFacts::instrumentId($event);
        if ($instrumentId === null || $quantity === '0') {
            return null;
        }
        usort($lots, static function (array $left, array $right): int {
            return strcmp(
                $left['openedOn'] . "\x1F" . $left['lotId'],
                $right['openedOn'] . "\x1F" . $right['lotId']
            );
        });
        $remaining = $quantity;
        $date = null;
        $currency = null;
        $cost = '0';
        foreach ($lots as $lot) {
            if (
                $lot['instrumentId'] !== $instrumentId
                || strcmp(
                    self::stringField($lot, 'openedOn'),
                    CanonicalEventFacts::date($event)
                ) > 0
                || DecimalMath::compare(
                    self::stringField($lot, 'remainingQuantity'),
                    '0'
                ) <= 0
            ) {
                continue;
            }
            $take = DecimalMath::minimum(
                $remaining,
                self::stringField($lot, 'remainingQuantity')
            );
            $money = $lot['historicalCost'];
            if (!is_array($money) || ($currency !== null && $currency !== $money['currency'])) {
                return null;
            }
            $currency = self::stringField($money, 'currency');
            $date = $date ?? self::stringField($lot, 'openedOn');
            $portion = DecimalMath::divide(
                DecimalMath::multiply(self::stringField($money, 'amount'), $take),
                self::stringField($lot, 'quantity'),
                $strategy['costScale'],
                $strategy['rounding']
            );
            $cost = DecimalMath::add($cost, $portion);
            $remaining = DecimalMath::subtract($remaining, $take);
            if ($remaining === '0') {
                break;
            }
        }
        return $remaining === '0' && $date !== null && $currency !== null
            ? ['date' => $date, 'cost' => ['amount' => $cost, 'currency' => $currency]]
            : null;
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
            throw new \LogicException('Validated lot field must be a string.');
        }
        return $value;
    }
}
