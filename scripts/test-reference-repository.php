<?php

declare(strict_types=1);

/**
 * Purpose: Exercises public PDO exchange-rate import and lookup against isolated MySQL.
 * Boundaries:
 * - Uses authored public-test rows only and writes no request, case, or fiscal payload.
 */

use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Infrastructure\Database\PdoConnectionFactory;
use DichiaroDaMe\Infrastructure\ReferenceData\PdoExchangeRateRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

$repository = new PdoExchangeRateRepository(
    (new PdoConnectionFactory())->fromEnvironment()
);
$hash = hash('sha256', 'authored-public-reference-repository-test');
$rates = [
    ReferenceExchangeRate::fromArray([
        'baseCurrency' => 'EUR',
        'quoteCurrency' => 'XTS',
        'referenceDate' => '2025-01-02',
        'rate' => '1.2',
        'sourceId' => 'synthetic-public-test',
        'datasetSha256' => $hash,
    ]),
    ReferenceExchangeRate::fromArray([
        'baseCurrency' => 'EUR',
        'quoteCurrency' => 'XTS',
        'referenceDate' => '2025-01-03',
        'rate' => '1.3',
        'sourceId' => 'synthetic-public-test',
        'datasetSha256' => $hash,
    ]),
];
if ($repository->import($rates) !== 2 || $repository->import($rates) !== 2) {
    throw new RuntimeException('Idempotent public reference import failed.');
}
$exact = $repository->exact('EUR', 'XTS', '2025-01-03');
$previous = $repository->previous('EUR', 'XTS', '2025-01-04', 7);
$outside = $repository->previous('EUR', 'XTS', '2025-02-01', 7);
if (
    $exact === null
    || $exact->rate() !== '1.3'
    || $previous === null
    || $previous->referenceDate() !== '2025-01-03'
    || $outside !== null
) {
    throw new RuntimeException('Public PDO reference lookup failed.');
}
fwrite(STDOUT, "PDO public exchange-rate repository: PASS\n");
