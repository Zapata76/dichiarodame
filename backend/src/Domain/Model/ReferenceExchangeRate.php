<?php

declare(strict_types=1);

/**
 * Purpose: Represents one attributed public exchange-rate observation.
 * Boundaries:
 * - Contains public reference data only and performs no lookup, fallback, or persistence.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;

final class ReferenceExchangeRate extends ArrayDomainRecord
{
    /** @var string */
    private $baseCurrency;
    /** @var string */
    private $quoteCurrency;
    /** @var string */
    private $referenceDate;
    /** @var string */
    private $rate;
    /** @var string */
    private $sourceId;
    /** @var string */
    private $datasetSha256;

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'baseCurrency',
            'datasetSha256',
            'rate',
            'quoteCurrency',
            'referenceDate',
            'sourceId',
        ]);
        $date = RecordFields::date(
            RecordFields::string($data, 'referenceDate'),
            'referenceDate'
        );
        $base = (string) Currency::fromString(
            RecordFields::string($data, 'baseCurrency')
        );
        $quote = (string) Currency::fromString(
            RecordFields::string($data, 'quoteCurrency')
        );
        $value = (string) ExchangeRateValue::fromString(
            RecordFields::string($data, 'rate')
        );
        $source = RecordFields::identifier(
            RecordFields::string($data, 'sourceId'),
            'sourceId'
        );
        $hash = RecordFields::sha256(
            RecordFields::string($data, 'datasetSha256'),
            'datasetSha256'
        );
        $instance = new self([
            'baseCurrency' => $base,
            'datasetSha256' => $hash,
            'rate' => $value,
            'quoteCurrency' => $quote,
            'referenceDate' => (string) $date,
            'sourceId' => $source,
        ]);
        $instance->baseCurrency = $base;
        $instance->quoteCurrency = $quote;
        $instance->referenceDate = (string) $date;
        $instance->rate = $value;
        $instance->sourceId = $source;
        $instance->datasetSha256 = $hash;
        return $instance;
    }

    public function baseCurrency(): string
    {
        return $this->baseCurrency;
    }

    public function quoteCurrency(): string
    {
        return $this->quoteCurrency;
    }

    public function referenceDate(): string
    {
        return $this->referenceDate;
    }

    public function rate(): string
    {
        return $this->rate;
    }

    public function sourceId(): string
    {
        return $this->sourceId;
    }

    public function datasetSha256(): string
    {
        return $this->datasetSha256;
    }
}
