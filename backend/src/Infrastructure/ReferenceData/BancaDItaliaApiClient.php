<?php

declare(strict_types=1);

/**
 * Purpose: Fetches and validates an explicit annual Banca d'Italia daily-rate series.
 * Boundaries:
 * - Never selects the year from the clock and never applies tax fallback or rounding.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Domain\Value\Currency;
use RuntimeException;

final class BancaDItaliaApiClient
{
    private const BASE_URL = 'https://tassidicambio.bancaditalia.it/'
        . 'terzevalute-wf-web/rest/v1.0/dailyTimeSeries';

    /** @var PublicJsonClient */
    private $client;

    public function __construct(PublicJsonClient $client)
    {
        $this->client = $client;
    }

    /** @return list<ReferenceExchangeRate> */
    public function fetchYear(string $quoteCurrency, string $year): array
    {
        $quote = (string) Currency::fromString(strtoupper($quoteCurrency));
        if ($quote === 'EUR' || preg_match('/^\d{4}$/D', $year) !== 1) {
            throw new RuntimeException('Explicit non-EUR currency and four-digit year required.');
        }
        $url = self::BASE_URL . '?' . http_build_query([
            'startDate' => $year . '-01-01',
            'endDate' => $year . '-12-31',
            'baseCurrencyIsoCode' => $quote,
            'currencyIsoCode' => 'EUR',
            'lang' => 'it',
        ], '', '&', PHP_QUERY_RFC3986);
        $body = $this->client->get($url);
        $decoded = json_decode($body, true);
        if (
            !is_array($decoded)
            || !isset($decoded['resultsInfo'], $decoded['rates'])
            || !is_array($decoded['resultsInfo'])
            || !is_array($decoded['rates'])
        ) {
            throw new RuntimeException('Official exchange-rate response is invalid.');
        }
        $info = $decoded['resultsInfo'];
        if (
            !isset($info['isoCode'], $info['totalRecords'])
            || $info['isoCode'] !== $quote
            || !is_int($info['totalRecords'])
            || $info['totalRecords'] !== count($decoded['rates'])
            || count($decoded['rates']) > 370
        ) {
            throw new RuntimeException('Official exchange-rate metadata is invalid.');
        }
        $hash = hash('sha256', $body);
        $rates = [];
        $dates = [];
        foreach ($decoded['rates'] as $rate) {
            if (
                !is_array($rate)
                || !isset(
                    $rate['referenceDate'],
                    $rate['avgRate'],
                    $rate['exchangeConvention']
                )
                || !is_string($rate['referenceDate'])
                || !is_string($rate['avgRate'])
                || !is_string($rate['exchangeConvention'])
                || strpos($rate['referenceDate'], $year . '-') !== 0
                || strpos($rate['exchangeConvention'], '1 Euro') === false
                || isset($dates[$rate['referenceDate']])
            ) {
                throw new RuntimeException('Official exchange-rate entry is invalid.');
            }
            $dates[$rate['referenceDate']] = true;
            $rates[] = ReferenceExchangeRate::fromArray([
                'baseCurrency' => 'EUR',
                'quoteCurrency' => $quote,
                'referenceDate' => $rate['referenceDate'],
                'rate' => $rate['avgRate'],
                'sourceId' => 'bank-italy-rates-api-v1',
                'datasetSha256' => $hash,
            ]);
        }
        return $rates;
    }
}
