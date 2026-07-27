<?php

declare(strict_types=1);

/**
 * Purpose: Validates the complete stateless Quadro RT calculation input.
 * Responsibilities:
 * - Require explicit years, release, scenario, classifications, rates, losses, and comparisons.
 * Boundaries:
 * - Performs no tax calculation, broker parsing, I/O, persistence, or form mapping.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\Adjustment;
use DichiaroDaMe\Domain\Model\CalculationScenario;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\Instrument;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Domain\Model\TaxLot;
use DichiaroDaMe\Kernel\Error\ApiError;
use JsonException;
use Throwable;

final class RtCalculationRequest
{
    /** @var string */
    private $taxYear;
    /** @var string */
    private $formYear;
    /** @var string */
    private $ruleSetVersion;
    /** @var CalculationScenario */
    private $scenario;
    /** @var list<CanonicalEvent> */
    private $events;
    /** @var list<TaxLot> */
    private $openingLots;
    /** @var list<Adjustment> */
    private $adjustments;
    /** @var list<Instrument> */
    private $instruments;
    /** @var list<ExchangeRateSnapshot> */
    private $exchangeRates;
    /** @var list<array<string,mixed>> */
    private $classifications;
    /** @var list<array<string,mixed>> */
    private $priorLosses;
    /** @var list<array<string,mixed>> */
    private $realizedComparisons;

    public static function fromJson(string $json): self
    {
        try {
            $decoded = json_decode($json, true, 128, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                throw new InvalidDomainValue('request', 'JSON object');
            }
            /** @var array<string,mixed> $decoded */
            return self::fromArray($decoded);
        } catch (JsonException $error) {
            throw new ApiError('INVALID_JSON', 'Il payload JSON non è valido.', 400);
        } catch (DomainError $error) {
            throw new ApiError(
                'INVALID_RT_INPUT',
                'Il payload RT non rispetta il contratto.',
                422
            );
        } catch (Throwable $error) {
            throw new ApiError(
                'INVALID_RT_INPUT',
                'Il payload RT non rispetta il contratto.',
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
            'adjustments',
            'exchangeRates',
            'formYear',
            'instrumentClassifications',
            'instruments',
            'events',
            'openingLots',
            'priorLosses',
            'realizedComparisons',
            'ruleSetVersion',
            'scenario',
            'schemaVersion',
            'taxYear',
        ]);
        RecordFields::schemaVersion($data);
        RtInputParser::year($data, 'taxYear');
        RtInputParser::year($data, 'formYear');
        if (!is_array($data['scenario'])) {
            throw new InvalidDomainValue('scenario', 'calculation scenario object');
        }
        return new self(
            RecordFields::string($data, 'taxYear'),
            RecordFields::string($data, 'formYear'),
            RecordFields::string($data, 'ruleSetVersion'),
            CalculationScenario::fromArray($data['scenario']),
            RtInputParser::events($data['events']),
            RtInputParser::openingLots($data['openingLots']),
            RtInputParser::adjustments($data['adjustments']),
            RtInputParser::instruments($data['instruments']),
            RtInputParser::exchangeRates(
                $data['exchangeRates'],
            ),
            RtInputParser::classifications($data['instrumentClassifications']),
            RtInputParser::priorLosses($data['priorLosses']),
            RtInputParser::comparisons($data['realizedComparisons'])
        );
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<TaxLot> $openingLots
     * @param list<Adjustment> $adjustments
     * @param list<Instrument> $instruments
     * @param list<ExchangeRateSnapshot> $exchangeRates
     * @param list<array<string,mixed>> $classifications
     * @param list<array<string,mixed>> $priorLosses
     * @param list<array<string,mixed>> $realizedComparisons
     */
    private function __construct(
        string $taxYear,
        string $formYear,
        string $ruleSetVersion,
        CalculationScenario $scenario,
        array $events,
        array $openingLots,
        array $adjustments,
        array $instruments,
        array $exchangeRates,
        array $classifications,
        array $priorLosses,
        array $realizedComparisons
    ) {
        $this->taxYear = $taxYear;
        $this->formYear = $formYear;
        $this->ruleSetVersion = $ruleSetVersion;
        $this->scenario = $scenario;
        $this->events = $events;
        $this->openingLots = $openingLots;
        $this->adjustments = $adjustments;
        $this->instruments = $instruments;
        $this->exchangeRates = $exchangeRates;
        $this->classifications = $classifications;
        $this->priorLosses = $priorLosses;
        $this->realizedComparisons = $realizedComparisons;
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

    public function scenario(): CalculationScenario
    {
        return $this->scenario;
    }

    /** @return list<CanonicalEvent> */
    public function events(): array
    {
        return $this->events;
    }

    /** @return list<TaxLot> */
    public function openingLots(): array
    {
        return $this->openingLots;
    }

    /** @return list<Adjustment> */
    public function adjustments(): array
    {
        return $this->adjustments;
    }

    /** @return list<Instrument> */
    public function instruments(): array
    {
        return $this->instruments;
    }

    /** @return list<ExchangeRateSnapshot> */
    public function exchangeRates(): array
    {
        return $this->exchangeRates;
    }

    /** @return list<array<string,mixed>> */
    public function classifications(): array
    {
        return $this->classifications;
    }

    /** @return list<array<string,mixed>> */
    public function priorLosses(): array
    {
        return $this->priorLosses;
    }

    /** @return list<array<string,mixed>> */
    public function realizedComparisons(): array
    {
        return $this->realizedComparisons;
    }
}
