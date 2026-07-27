<?php

declare(strict_types=1);

/**
 * Purpose: Verifies official annual URL construction, response validation, and raw hash lineage.
 * Boundaries:
 * - Uses an injected synthetic response and performs no external network request.
 */

namespace DichiaroDaMe\Tests\Infrastructure\ReferenceData;

use DichiaroDaMe\Infrastructure\ReferenceData\BancaDItaliaApiClient;
use DichiaroDaMe\Tests\Support\FakePublicJsonClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BancaDItaliaApiClientTest extends TestCase
{
    public function testExplicitAnnualSeriesIsValidatedAndAttributed(): void
    {
        $body = $this->body([[
            'referenceDate' => '2025-01-02',
            'avgRate' => '1.0321',
            'exchangeConvention' => "Quantita' di valuta estera per 1 Euro.",
        ]]);
        $transport = new FakePublicJsonClient($body);
        $rates = (new BancaDItaliaApiClient($transport))->fetchYear('usd', '2025');

        self::assertCount(1, $rates);
        self::assertStringContainsString('startDate=2025-01-01', $transport->url);
        self::assertStringContainsString('endDate=2025-12-31', $transport->url);
        self::assertStringContainsString('baseCurrencyIsoCode=USD', $transport->url);
        self::assertSame([
            'baseCurrency' => 'EUR',
            'datasetSha256' => hash('sha256', $body),
            'rate' => '1.0321',
            'quoteCurrency' => 'USD',
            'referenceDate' => '2025-01-02',
            'sourceId' => 'bank-italy-rates-api-v1',
        ], $rates[0]->toArray());
    }

    /**
     * @dataProvider invalidResponseProvider
     * @param array<string,mixed> $decoded
     */
    public function testMalformedOrMismatchedOfficialResponsesFailClosed(array $decoded): void
    {
        $this->expectException(RuntimeException::class);
        (new BancaDItaliaApiClient(
            new FakePublicJsonClient((string) json_encode($decoded))
        ))->fetchYear('USD', '2025');
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public function invalidResponseProvider(): iterable
    {
        yield 'currency mismatch' => [[
            'resultsInfo' => ['isoCode' => 'GBP', 'totalRecords' => 0],
            'rates' => [],
        ]];
        yield 'count mismatch' => [[
            'resultsInfo' => ['isoCode' => 'USD', 'totalRecords' => 2],
            'rates' => [],
        ]];
        yield 'wrong year' => [[
            'resultsInfo' => ['isoCode' => 'USD', 'totalRecords' => 1],
            'rates' => [[
                'referenceDate' => '2024-12-31',
                'avgRate' => '1',
                'exchangeConvention' => 'Foreign currency per 1 Euro',
            ]],
        ]];
        yield 'wrong convention' => [[
            'resultsInfo' => ['isoCode' => 'USD', 'totalRecords' => 1],
            'rates' => [[
                'referenceDate' => '2025-01-02',
                'avgRate' => '1',
                'exchangeConvention' => 'Euro per 1 foreign currency',
            ]],
        ]];
    }

    public function testYearAndCurrencyAreNeverDefaulted(): void
    {
        $client = new BancaDItaliaApiClient(new FakePublicJsonClient('{}'));
        try {
            $client->fetchYear('EUR', '2025');
            self::fail('EUR source currency must be rejected.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('Explicit', $error->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $client->fetchYear('USD', 'current');
    }

    /**
     * @param list<array<string,string>> $rates
     */
    private function body(array $rates): string
    {
        return (string) json_encode([
            'resultsInfo' => [
                'isoCode' => 'USD',
                'totalRecords' => count($rates),
            ],
            'rates' => $rates,
        ], JSON_UNESCAPED_SLASHES);
    }
}
