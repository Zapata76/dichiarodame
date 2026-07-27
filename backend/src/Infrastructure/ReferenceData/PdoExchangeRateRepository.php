<?php

declare(strict_types=1);

/**
 * Purpose: Stores and queries public attributed exchange rates in MyISAM through PDO.
 * Boundaries:
 * - SQL bind values contain public reference data only, never case or query history.
 */

namespace DichiaroDaMe\Infrastructure\ReferenceData;

use DichiaroDaMe\Domain\Model\ReferenceExchangeRate;
use DichiaroDaMe\Domain\Port\ReferenceExchangeRateRepository;
use PDO;

final class PdoExchangeRateRepository implements ReferenceExchangeRateRepository
{
    /** @var PDO */
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function exact(string $base, string $quote, string $date): ?ReferenceExchangeRate
    {
        $statement = $this->pdo->prepare(
            'SELECT base_currency, quote_currency, reference_date, rate_value, '
            . 'source_id, dataset_sha256 FROM ddm_exchange_rates '
            . 'WHERE base_currency = :base AND quote_currency = :quote '
            . 'AND reference_date = :reference_date LIMIT 1'
        );
        $statement->execute([
            'base' => $base,
            'quote' => $quote,
            'reference_date' => $date,
        ]);
        return self::hydrate($statement->fetch());
    }

    public function previous(
        string $base,
        string $quote,
        string $date,
        int $maximumDays
    ): ?ReferenceExchangeRate {
        $statement = $this->pdo->prepare(
            'SELECT base_currency, quote_currency, reference_date, rate_value, '
            . 'source_id, dataset_sha256 FROM ddm_exchange_rates '
            . 'WHERE base_currency = :base AND quote_currency = :quote '
            . 'AND reference_date < :reference_date '
            . 'AND reference_date >= DATE_SUB(:minimum_date, INTERVAL :maximum_days DAY) '
            . 'ORDER BY reference_date DESC LIMIT 1'
        );
        $statement->bindValue('base', $base);
        $statement->bindValue('quote', $quote);
        $statement->bindValue('reference_date', $date);
        $statement->bindValue('minimum_date', $date);
        $statement->bindValue('maximum_days', $maximumDays, PDO::PARAM_INT);
        $statement->execute();
        return self::hydrate($statement->fetch());
    }

    public function import(array $rates): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO ddm_exchange_rates '
            . '(base_currency, quote_currency, reference_date, rate_value, '
            . 'source_id, dataset_sha256, imported_at) VALUES '
            . '(:base, :quote, :reference_date, :rate_value, :source_id, '
            . ':dataset_sha256, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE '
            . 'rate_value = VALUES(rate_value), source_id = VALUES(source_id), '
            . 'dataset_sha256 = VALUES(dataset_sha256), imported_at = UTC_TIMESTAMP()'
        );
        $count = 0;
        foreach ($rates as $rate) {
            $data = $rate->toArray();
            $statement->execute([
                'base' => $data['baseCurrency'],
                'quote' => $data['quoteCurrency'],
                'reference_date' => $data['referenceDate'],
                'rate_value' => $data['rate'],
                'source_id' => $data['sourceId'],
                'dataset_sha256' => $data['datasetSha256'],
            ]);
            $count++;
        }
        return $count;
    }

    /**
     * @param mixed $row
     */
    private static function hydrate($row): ?ReferenceExchangeRate
    {
        if (!is_array($row)) {
            return null;
        }
        return ReferenceExchangeRate::fromArray([
            'baseCurrency' => (string) $row['base_currency'],
            'quoteCurrency' => (string) $row['quote_currency'],
            'referenceDate' => (string) $row['reference_date'],
            'rate' => (string) $row['rate_value'],
            'sourceId' => (string) $row['source_id'],
            'datasetSha256' => (string) $row['dataset_sha256'],
        ]);
    }
}
