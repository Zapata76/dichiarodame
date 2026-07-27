<?php

declare(strict_types=1);

/**
 * Purpose: Imports explicit annual public Banca d'Italia series into MyISAM reference data.
 * Boundaries:
 * - CLI only; requires an explicit year/currency list and stores no request or fiscal history.
 */

use DichiaroDaMe\Infrastructure\Database\PdoConnectionFactory;
use DichiaroDaMe\Infrastructure\ReferenceData\BancaDItaliaApiClient;
use DichiaroDaMe\Infrastructure\ReferenceData\NativePublicJsonClient;
use DichiaroDaMe\Infrastructure\ReferenceData\PdoExchangeRateRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

$options = getopt('', ['year:', 'currencies:']);
$year = isset($options['year']) && is_string($options['year'])
    ? $options['year']
    : '';
$currencyOption = isset($options['currencies']) && is_string($options['currencies'])
    ? $options['currencies']
    : '';
if (preg_match('/^\d{4}$/D', $year) !== 1 || $currencyOption === '') {
    fwrite(
        STDERR,
        "Usage: php scripts/import-reference-rates.php --year=YYYY --currencies=USD,GBP\n"
    );
    exit(2);
}
$currencies = array_values(array_unique(array_filter(array_map(
    'trim',
    explode(',', strtoupper($currencyOption))
))));
if ($currencies === [] || count($currencies) > 32) {
    fwrite(STDERR, "Provide between one and 32 explicit ISO currencies.\n");
    exit(2);
}

$repository = new PdoExchangeRateRepository(
    (new PdoConnectionFactory())->fromEnvironment()
);
$client = new BancaDItaliaApiClient(new NativePublicJsonClient());
$total = 0;
foreach ($currencies as $currency) {
    $rates = $client->fetchYear($currency, $year);
    $count = $repository->import($rates);
    $total += $count;
    fwrite(STDOUT, sprintf("%s %s: imported %d public rates.\n", $year, $currency, $count));
}
fwrite(STDOUT, sprintf("Imported %d public reference rates in total.\n", $total));
