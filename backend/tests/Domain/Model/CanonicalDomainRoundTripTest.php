<?php

declare(strict_types=1);

/**
 * Purpose: Verifies the shared synthetic canonical bundle round-trips through PHP entities.
 * Boundaries:
 * - Reads only the repository-owned synthetic fixture and performs no persistence or I/O beyond it.
 */

namespace DichiaroDaMe\Tests\Domain\Model;

use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CalculationScenario;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\Instrument;
use DichiaroDaMe\Domain\Model\LotAllocation;
use DichiaroDaMe\Domain\Model\RawRecord;
use DichiaroDaMe\Domain\Model\SourceDocumentRef;
use DichiaroDaMe\Domain\Model\TaxDetermination;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Domain\Model\TransferLink;
use DichiaroDaMe\Domain\Serialization\EventFingerprint;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use PHPUnit\Framework\TestCase;

final class CanonicalDomainRoundTripTest extends TestCase
{
    public function testEveryCanonicalEntityRoundTripsWithoutNumericCoercion(): void
    {
        $fixture = $this->fixture();
        $roundTrip = [
            'schemaVersion' => $fixture['schemaVersion'],
            'sourceDocumentRefs' => $this->map(SourceDocumentRef::class, $fixture['sourceDocumentRefs']),
            'rawRecords' => $this->map(RawRecord::class, $fixture['rawRecords']),
            'canonicalEvents' => $this->map(CanonicalEvent::class, $fixture['canonicalEvents']),
            'instruments' => $this->map(Instrument::class, $fixture['instruments']),
            'taxLots' => $this->map(TaxLot::class, $fixture['taxLots']),
            'lotAllocations' => $this->map(LotAllocation::class, $fixture['lotAllocations']),
            'transferLinks' => $this->map(TransferLink::class, $fixture['transferLinks']),
            'adjustments' => $this->map(Adjustment::class, $fixture['adjustments']),
            'calculationScenarios' => $this->map(
                CalculationScenario::class,
                $fixture['calculationScenarios']
            ),
            'taxDeterminations' => $this->map(
                TaxDetermination::class,
                $fixture['taxDeterminations']
            ),
        ];

        self::assertSame($fixture, $roundTrip);
        $rawRecords = $roundTrip['rawRecords'];
        $canonicalEvents = $roundTrip['canonicalEvents'];
        self::assertIsArray($rawRecords);
        self::assertIsArray($canonicalEvents);
        self::assertSame('unsupported', $rawRecords[1]['status']);
        self::assertIsArray($canonicalEvents[0]['amount']);
        self::assertIsString($canonicalEvents[0]['amount']['amount']);
        self::assertSame(
            $roundTrip['sourceDocumentRefs'][0],
            SourceDocumentRef::fromArray(
                $roundTrip['sourceDocumentRefs'][0]
            )->jsonSerialize()
        );
    }

    public function testFixtureFingerprintMatchesCanonicalIdentity(): void
    {
        $events = $this->fixture()['canonicalEvents'];
        self::assertIsArray($events);
        $event = $events[0];
        self::assertIsArray($event);
        /** @var array<string,mixed> $event */
        $fingerprint = $event['fingerprint'];
        self::assertIsString($fingerprint);
        /** @var array<string,mixed> $reversed */
        $reversed = array_reverse($event, true);

        self::assertSame(
            $fingerprint,
            EventFingerprint::fromEventData($event)
        );
        self::assertSame(
            EventFingerprint::fromEventData($event),
            EventFingerprint::fromEventData($reversed)
        );
    }

    public function testEventRejectsFingerprintThatDoesNotMatchIdentity(): void
    {
        $events = $this->fixture()['canonicalEvents'];
        self::assertIsArray($events);
        $event = $events[0];
        self::assertIsArray($event);
        $event['fingerprint'] = str_repeat('0', 64);

        $this->expectException(InvalidDomainValue::class);
        CanonicalEvent::fromArray($event);
    }

    public function testCanonicalJsonUsesUtf8ByteOrderAndLineTerminators(): void
    {
        self::assertSame(
            "{\"text\":\"line\u{2028}break\",\"z\":\"2\",\"é\":\"1\"}",
            CanonicalJson::encode([
                'é' => '1',
                'z' => '2',
                'text' => "line\u{2028}break",
            ])
        );
    }

    /**
     * @param class-string $class
     * @param mixed $items
     * @return list<array<string,mixed>>
     */
    private function map(string $class, $items): array
    {
        self::assertIsArray($items);
        $result = [];
        foreach ($items as $item) {
            self::assertIsArray($item);
            /** @var \DichiaroDaMe\Domain\Model\ArrayDomainRecord $record */
            $record = $class::fromArray($item);
            $result[] = $record->toArray();
        }
        return $result;
    }

    /**
     * @return array<string,mixed>
     */
    private function fixture(): array
    {
        $path = dirname(__DIR__, 4)
            . '/shared/fixtures/synthetic/canonical-domain-roundtrip.json';
        $decoded = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($decoded);
        return $decoded;
    }
}
