<?php

declare(strict_types=1);

/**
 * Purpose: Validates, converts, and uniquely consumes RM withholding links.
 * Boundaries:
 * - Pure request-local collaborator with no form, transport, or persistence.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Value\DecimalMath;
use DichiaroDaMe\Tax\Italy\Common\RmCurrencyConverter;

final class RmWithholdingCalculator
{
    /** @var RmCurrencyConverter */
    private $converter;

    /** @var array<string,CanonicalEvent> */
    private $events;

    /** @var array<string,bool> */
    private $used = [];

    /** @param list<CanonicalEvent> $events */
    public function __construct(RmCurrencyConverter $converter, array $events)
    {
        $this->converter = $converter;
        $this->events = self::eventsByFingerprint($events);
    }

    /**
     * @param array<string,mixed> $link
     * @return array{amount:string,snapshotIds:list<string>,fingerprints:list<string>}
     */
    public function calculate(CanonicalEvent $income, array $link): array
    {
        $fingerprints = $link['withholdingFingerprints'] ?? null;
        if (!is_array($fingerprints)) {
            throw new InvalidDomainValue('withholdingLinks', 'validated reference list');
        }
        $incomeData = $income->toArray();
        $incomeMoney = $incomeData['amount'] ?? null;
        $incomeDate = $incomeData['paymentDate'] ?? null;
        if (!is_array($incomeMoney) || !is_string($incomeDate)) {
            throw new InvalidDomainValue('income', 'payment facts');
        }
        $amount = '0';
        $snapshots = [];
        $normalized = [];
        foreach ($fingerprints as $fingerprint) {
            $withholding = $this->linkedEvent(
                $fingerprint,
                $incomeData,
                $incomeMoney,
                $incomeDate
            );
            $money = self::money($withholding);
            $converted = $this->converter->toEuro(
                DecimalMath::absolute(self::string($money, 'amount')),
                self::string($money, 'currency'),
                $incomeDate
            );
            $amount = DecimalMath::add($amount, $converted['amount']);
            $snapshots = array_merge($snapshots, $converted['snapshotIds']);
            $normalized[] = $fingerprint;
            $this->used[$fingerprint] = true;
        }
        sort($normalized, SORT_STRING);
        sort($snapshots, SORT_STRING);
        return [
            'amount' => $amount,
            'snapshotIds' => array_values(array_unique($snapshots)),
            'fingerprints' => $normalized,
        ];
    }

    public function isUsed(string $fingerprint): bool
    {
        return isset($this->used[$fingerprint]);
    }

    /**
     * @param mixed $fingerprint
     * @param array<string,mixed> $incomeData
     * @param array<mixed> $incomeMoney
     */
    private function linkedEvent(
        $fingerprint,
        array $incomeData,
        array $incomeMoney,
        string $incomeDate
    ): CanonicalEvent {
        if (
            !is_string($fingerprint)
            || !isset($this->events[$fingerprint])
            || isset($this->used[$fingerprint])
        ) {
            throw new InvalidDomainValue(
                'withholdingLinks',
                'existing withholding used by one income'
            );
        }
        $withholding = $this->events[$fingerprint];
        $data = $withholding->toArray();
        $money = $data['amount'] ?? null;
        if (
            $withholding->eventType() !== 'withholding_tax'
            || !is_array($money)
            || ($data['paymentDate'] ?? null) !== $incomeDate
            || ($data['instrumentId'] ?? null) !== ($incomeData['instrumentId'] ?? null)
            || self::string($money, 'currency') !== self::string($incomeMoney, 'currency')
            || DecimalMath::compare(self::string($money, 'amount'), '0') >= 0
        ) {
            throw new InvalidDomainValue(
                'withholdingLinks',
                'same-date, same-instrument negative withholding'
            );
        }
        return $withholding;
    }

    /**
     * @param list<CanonicalEvent> $events
     * @return array<string,CanonicalEvent>
     */
    private static function eventsByFingerprint(array $events): array
    {
        $mapped = [];
        foreach ($events as $event) {
            if (isset($mapped[$event->fingerprint()])) {
                throw new InvalidDomainValue('events', 'unique event fingerprints');
            }
            $mapped[$event->fingerprint()] = $event;
        }
        return $mapped;
    }

    /** @return array<mixed> */
    private static function money(CanonicalEvent $event): array
    {
        $money = $event->toArray()['amount'] ?? null;
        if (!is_array($money)) {
            throw new \LogicException('Validated RM money must exist.');
        }
        return $money;
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RM withholding field must be a string.');
        }
        return $value;
    }
}
