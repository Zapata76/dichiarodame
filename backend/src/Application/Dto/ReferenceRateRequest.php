<?php

declare(strict_types=1);

/**
 * Purpose: Validates a stateless, explicitly year-bound exchange-rate resolution request.
 * Boundaries:
 * - Accepts no user/case identity, current-year default, native numeric rate, or hidden policy.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Value\Currency;
use DichiaroDaMe\Domain\Value\ExchangeRateValue;
use DichiaroDaMe\Kernel\Error\ApiError;
use JsonException;
use Throwable;

final class ReferenceRateRequest
{
    /** @var string */
    private $taxYear;
    /** @var string */
    private $formYear;
    /** @var string */
    private $ruleSetVersion;
    /** @var list<array{requestId:string,date:string,baseCurrency:string,quoteCurrency:string,manualAdjustment:?array{rate:string,reason:string}}> */
    private $requests;

    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new InvalidDomainValue('request', 'JSON object');
            }
            /** @var array<string,mixed> $decoded */
            return self::fromArray($decoded);
        } catch (JsonException $error) {
            throw new ApiError('INVALID_JSON', 'Il payload JSON non è valido.', 400);
        } catch (DomainError $error) {
            throw new ApiError(
                'INVALID_REFERENCE_RATE_INPUT',
                'La richiesta cambi non rispetta il contratto.',
                422
            );
        } catch (Throwable $error) {
            throw new ApiError(
                'INVALID_REFERENCE_RATE_INPUT',
                'La richiesta cambi non rispetta il contratto.',
                422
            );
        }
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'formYear',
            'requests',
            'ruleSetVersion',
            'schemaVersion',
            'taxYear',
        ]);
        RecordFields::schemaVersion($data);
        $instance = new self();
        $instance->taxYear = self::year($data, 'taxYear');
        $instance->formYear = self::year($data, 'formYear');
        $instance->ruleSetVersion = RecordFields::string($data, 'ruleSetVersion');
        $instance->requests = self::items($data['requests']);
        return $instance;
    }

    public function taxYear(): string
    {
        return $this->taxYear;
    }

    public function formYear(): string
    {
        return $this->formYear;
    }

    public function ruleSetVersion(): string
    {
        return $this->ruleSetVersion;
    }

    /** @return list<array{requestId:string,date:string,baseCurrency:string,quoteCurrency:string,manualAdjustment:?array{rate:string,reason:string}}> */
    public function requests(): array
    {
        return $this->requests;
    }

    /** @param array<string,mixed> $data */
    private static function year(array $data, string $field): string
    {
        $year = RecordFields::string($data, $field);
        if (preg_match('/^\d{4}$/D', $year) !== 1) {
            throw new InvalidDomainValue($field, 'four-digit explicit year');
        }
        return $year;
    }

    /**
     * @param mixed $items
     * @return list<array{requestId:string,date:string,baseCurrency:string,quoteCurrency:string,manualAdjustment:?array{rate:string,reason:string}}>
     */
    private static function items($items): array
    {
        if (
            !is_array($items)
            || array_values($items) !== $items
            || $items === []
            || count($items) > 1000
        ) {
            throw new InvalidDomainValue('requests', 'one to 1000 request objects');
        }
        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidDomainValue('requests', 'request object list');
            }
            RecordFields::exact($item, [
                'baseCurrency',
                'date',
                'manualAdjustment',
                'quoteCurrency',
                'requestId',
            ]);
            $normalized[] = [
                'requestId' => RecordFields::identifier(
                    RecordFields::string($item, 'requestId'),
                    'requestId'
                ),
                'date' => (string) RecordFields::date(
                    RecordFields::string($item, 'date'),
                    'date'
                ),
                'baseCurrency' => (string) Currency::fromString(
                    RecordFields::string($item, 'baseCurrency')
                ),
                'quoteCurrency' => (string) Currency::fromString(
                    RecordFields::string($item, 'quoteCurrency')
                ),
                'manualAdjustment' => self::manual($item['manualAdjustment']),
            ];
        }
        return $normalized;
    }

    /**
     * @param mixed $value
     * @return array{rate:string,reason:string}|null
     */
    private static function manual($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            throw new InvalidDomainValue('manualAdjustment', 'nullable object');
        }
        RecordFields::exact($value, ['rate', 'reason']);
        $reason = trim(RecordFields::string($value, 'reason'));
        if ($reason === '') {
            throw new InvalidDomainValue('manualAdjustment.reason', 'non-empty');
        }
        return [
            'rate' => (string) ExchangeRateValue::fromString(
                RecordFields::string($value, 'rate')
            ),
            'reason' => $reason,
        ];
    }

    private function __construct()
    {
        $this->taxYear = '';
        $this->formYear = '';
        $this->ruleSetVersion = '';
        $this->requests = [];
    }
}
