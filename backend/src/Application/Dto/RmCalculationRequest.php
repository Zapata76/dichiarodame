<?php

declare(strict_types=1);

/**
 * Purpose: Validates the complete stateless Quadro RM calculation input.
 * Boundaries:
 * - Performs no classification inference, tax calculation, broker parsing, I/O, or mapping.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\CalculationScenario;
use DichiaroDaMe\Domain\Model\CanonicalEvent;
use DichiaroDaMe\Domain\Model\ExchangeRateSnapshot;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Kernel\Error\ApiError;
use JsonException;
use Throwable;

final class RmCalculationRequest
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
    /** @var list<ExchangeRateSnapshot> */
    private $exchangeRates;
    /** @var list<array<string,string>> */
    private $classifications;
    /** @var list<array<string,mixed>> */
    private $withholdingLinks;
    /** @var list<array<string,mixed>> */
    private $controls;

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
                'INVALID_RM_INPUT',
                'Il payload RM non rispetta il contratto.',
                422
            );
        } catch (Throwable $error) {
            throw new ApiError(
                'INVALID_RM_INPUT',
                'Il payload RM non rispetta il contratto.',
                422
            );
        }
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'controlReports',
            'events',
            'exchangeRates',
            'formYear',
            'incomeClassifications',
            'ruleSetVersion',
            'scenario',
            'schemaVersion',
            'taxYear',
            'withholdingLinks',
        ]);
        RecordFields::schemaVersion($data);
        RmInputParser::year($data, 'taxYear');
        RmInputParser::year($data, 'formYear');
        if (!is_array($data['scenario'])) {
            throw new InvalidDomainValue('scenario', 'calculation scenario object');
        }
        return new self(
            RecordFields::string($data, 'taxYear'),
            RecordFields::string($data, 'formYear'),
            RecordFields::string($data, 'ruleSetVersion'),
            CalculationScenario::fromArray($data['scenario']),
            RmInputParser::events($data['events']),
            RmInputParser::exchangeRates($data['exchangeRates']),
            RmInputParser::classifications($data['incomeClassifications']),
            RmInputParser::withholdingLinks($data['withholdingLinks']),
            RmInputParser::controls($data['controlReports'])
        );
    }

    /**
     * @param list<CanonicalEvent> $events
     * @param list<ExchangeRateSnapshot> $exchangeRates
     * @param list<array<string,string>> $classifications
     * @param list<array<string,mixed>> $withholdingLinks
     * @param list<array<string,mixed>> $controls
     */
    private function __construct(
        string $taxYear,
        string $formYear,
        string $ruleSetVersion,
        CalculationScenario $scenario,
        array $events,
        array $exchangeRates,
        array $classifications,
        array $withholdingLinks,
        array $controls
    ) {
        $this->taxYear = $taxYear;
        $this->formYear = $formYear;
        $this->ruleSetVersion = $ruleSetVersion;
        $this->scenario = $scenario;
        $this->events = $events;
        $this->exchangeRates = $exchangeRates;
        $this->classifications = $classifications;
        $this->withholdingLinks = $withholdingLinks;
        $this->controls = $controls;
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

    /** @return list<ExchangeRateSnapshot> */
    public function exchangeRates(): array
    {
        return $this->exchangeRates;
    }

    /** @return list<array<string,string>> */
    public function classifications(): array
    {
        return $this->classifications;
    }

    /** @return list<array<string,mixed>> */
    public function withholdingLinks(): array
    {
        return $this->withholdingLinks;
    }

    /** @return list<array<string,mixed>> */
    public function controls(): array
    {
        return $this->controls;
    }
}
