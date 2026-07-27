<?php

declare(strict_types=1);

/**
 * Purpose: Represents a strict complete stateless Quadro RW request.
 * Boundaries:
 * - Contains documentary values only; no identity, persistence, or calculation.
 */

namespace DichiaroDaMe\Application\Dto;

use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RecordFields;
use DichiaroDaMe\Kernel\Error\ApiError;
use JsonException;
use Throwable;

/**
 * @phpstan-import-type RwHolding from RwInputParser
 * @phpstan-import-type RwRelationship from RwInputParser
 * @phpstan-import-type RwSelection from RwInputParser
 */
final class RwCalculationRequest
{
    /** @var string */ private $taxYear;
    /** @var string */ private $formYear;
    /** @var string */ private $ruleSetVersion;
    /** @var list<RwHolding> */ private $holdings;
    /** @var list<RwRelationship> */ private $relationships;
    /** @var RwSelection|null */ private $selection;

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 128, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new InvalidDomainValue('request', 'JSON object');
            }
            return self::fromArray($data);
        } catch (JsonException $error) {
            throw new ApiError('INVALID_JSON', 'Il payload JSON non è valido.', 400);
        } catch (DomainError $error) {
            throw new ApiError('INVALID_RW_INPUT', 'Il payload RW non rispetta il contratto.', 422);
        } catch (Throwable $error) {
            throw new ApiError('INVALID_RW_INPUT', 'Il payload RW non rispetta il contratto.', 422);
        }
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'formYear', 'holdingPeriods', 'relationshipValuations',
            'ruleSetVersion', 'scenarioSelection', 'schemaVersion', 'taxYear',
        ]);
        RecordFields::schemaVersion($data);
        return new self(
            RwInputParser::year($data, 'taxYear'),
            RwInputParser::year($data, 'formYear'),
            RecordFields::string($data, 'ruleSetVersion'),
            RwInputParser::holdings($data['holdingPeriods']),
            RwInputParser::relationships($data['relationshipValuations']),
            RwInputParser::selection($data['scenarioSelection'])
        );
    }

    /**
     * @param list<RwHolding> $holdings
     * @param list<RwRelationship> $relationships
     * @param RwSelection|null $selection
     */
    private function __construct(
        string $taxYear,
        string $formYear,
        string $ruleSetVersion,
        array $holdings,
        array $relationships,
        ?array $selection
    ) {
        $this->taxYear = $taxYear;
        $this->formYear = $formYear;
        $this->ruleSetVersion = $ruleSetVersion;
        $this->holdings = $holdings;
        $this->relationships = $relationships;
        $this->selection = $selection;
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
    /** @return list<RwHolding> */ public function holdings(): array
    {
        return $this->holdings;
    }
    /** @return list<RwRelationship> */ public function relationships(): array
    {
        return $this->relationships;
    }
    /** @return RwSelection|null */ public function selection(): ?array
    {
        return $this->selection;
    }
}
