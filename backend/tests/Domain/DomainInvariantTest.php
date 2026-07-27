<?php

declare(strict_types=1);

/**
 * Purpose: Exercises typed errors, enum sets, primitive record guards, and value accessors.
 * Boundaries:
 * - Uses only fictional labels and canonical synthetic values.
 */

namespace DichiaroDaMe\Tests\Domain;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Error\UnsupportedRecordError;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Type\Capability;
use DichiaroDaMe\Domain\Type\DocumentRole;
use DichiaroDaMe\Domain\Type\EventStatus;
use DichiaroDaMe\Domain\Type\EventType;
use DichiaroDaMe\Domain\Type\InstrumentIdentifierType;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\Decimal;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;
use DichiaroDaMe\Domain\Value\Money;
use DichiaroDaMe\Domain\Value\Percentage;
use DichiaroDaMe\Domain\Value\Quantity;
use PHPUnit\Framework\TestCase;

final class DomainInvariantTest extends TestCase
{
    public function testEnumSetsAcceptEveryDeclaredValue(): void
    {
        foreach (Capability::values() as $value) {
            Capability::assert($value);
        }
        foreach (EventType::values() as $value) {
            EventType::assert($value);
        }
        foreach (EventStatus::values() as $value) {
            EventStatus::assert($value);
        }
        foreach (DocumentRole::values() as $value) {
            DocumentRole::assert($value);
        }

        self::assertContains(Capability::TRADES, Capability::values());
        self::assertContains(EventType::UNSUPPORTED, EventType::values());
    }

    /**
     * @dataProvider invalidEnumProvider
     */
    public function testEnumGuardsRejectUnknownValues(string $kind): void
    {
        $this->expectException(InvalidDomainValue::class);
        if ($kind === 'capability') {
            Capability::assert('unknown');
        } elseif ($kind === 'eventType') {
            EventType::assert('unknown');
        } elseif ($kind === 'eventStatus') {
            EventStatus::assert('unknown');
        } elseif ($kind === 'documentRole') {
            DocumentRole::assert('unknown');
        } else {
            InstrumentIdentifierType::assert('unknown');
        }
    }

    /**
     * @return iterable<string,array{string}>
     */
    public function invalidEnumProvider(): iterable
    {
        yield 'capability' => ['capability'];
        yield 'event type' => ['eventType'];
        yield 'event status' => ['eventStatus'];
        yield 'document role' => ['documentRole'];
        yield 'identifier type' => ['identifierType'];
    }

    public function testTypedErrorsExposeOnlySafeStructuralContext(): void
    {
        $unsupported = new UnsupportedRecordError('synthetic_unknown');
        $invalid = new InvalidDomainValue('quantity', 'canonical decimal');

        self::assertSame('UNSUPPORTED_RECORD', $unsupported->errorCode());
        self::assertSame(
            ['recordType' => 'synthetic_unknown'],
            $unsupported->safeContext()
        );
        self::assertSame('INVALID_DOMAIN_VALUE', $invalid->errorCode());
        self::assertSame(
            ['field' => 'quantity', 'invariant' => 'canonical decimal'],
            $invalid->safeContext()
        );
    }

    public function testValueAccessorsRetainCanonicalObjects(): void
    {
        $amount = Decimal::fromString('-1.25');
        $currency = Currency::fromString('EUR');
        $money = new Money($amount, $currency);
        $quantity = Quantity::fromString('-2');
        $rate = ExchangeRateValue::fromString('1.1');
        $percentage = Percentage::fromString('26');

        self::assertTrue($amount->isNegative());
        self::assertFalse($amount->isPositive());
        self::assertFalse($amount->isZero());
        self::assertTrue($amount->equals(Decimal::fromString('-1.250')));
        self::assertSame('-1.25', $amount->jsonSerialize());
        self::assertSame($amount, $money->amount());
        self::assertSame($currency, $money->currency());
        self::assertSame('EUR', $currency->jsonSerialize());
        self::assertTrue($currency->equals(Currency::fromString('EUR')));
        self::assertSame('-2', $quantity->jsonSerialize());
        self::assertSame('-2', (string) $quantity->decimal());
        self::assertSame('1.1', $rate->jsonSerialize());
        self::assertSame('1.1', (string) $rate->decimal());
        self::assertSame('26', $percentage->jsonSerialize());
        self::assertSame('26', (string) $percentage->decimal());
    }

    /**
     * @dataProvider invalidPrimitiveProvider
     * @param callable():void $operation
     */
    public function testPrimitiveRecordGuardsRejectInvalidShapes(callable $operation): void
    {
        $this->expectException(InvalidDomainValue::class);
        $operation();
    }

    /**
     * @return iterable<string,array{callable():void}>
     */
    public function invalidPrimitiveProvider(): iterable
    {
        yield 'extra key' => [static function (): void {
            RecordFields::exact(['a' => '1', 'b' => '2'], ['a']);
        }];
        yield 'schema version' => [static function (): void {
            RecordFields::schemaVersion(['schemaVersion' => '2.0.0']);
        }];
        yield 'empty string' => [static function (): void {
            RecordFields::string(['field' => ''], 'field');
        }];
        yield 'missing nullable' => [static function (): void {
            RecordFields::nullableString([], 'field');
        }];
        yield 'unsafe identifier' => [static function (): void {
            RecordFields::identifier('../unsafe', 'id');
        }];
        yield 'bad hash' => [static function (): void {
            RecordFields::sha256('abc', 'hash');
        }];
        yield 'bad date' => [static function (): void {
            RecordFields::date('10/03/2025', 'date');
        }];
        yield 'bad timestamp' => [static function (): void {
            RecordFields::timestamp('2025-03-10 10:00', 'time');
        }];
        yield 'associative list' => [static function (): void {
            RecordFields::stringList(['key' => 'value'], 'items');
        }];
        yield 'non-string list item' => [static function (): void {
            RecordFields::stringList(['value', 1], 'items');
        }];
        yield 'non-array map' => [static function (): void {
            RecordFields::scalarMap('value', 'map');
        }];
        yield 'non-scalar map value' => [static function (): void {
            RecordFields::scalarMap(['key' => []], 'map');
        }];
    }
}
