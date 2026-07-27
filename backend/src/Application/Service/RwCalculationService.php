<?php

declare(strict_types=1);

/**
 * Purpose: Runs the explicit RW release and its separate PF-2026 mapper.
 * Boundaries:
 * - Keeps calculation stateless and performs no persistence, broker parsing, or I/O.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\RwCalculationRequest;
use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Forms\RedditiPf2026\RwFormMapper;
use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RwCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RwPolicy;
use DichiaroDaMe\Tax\Italy\Y2025\RwScenarioService;

/** @phpstan-import-type RwScenario from RwScenarioService */
final class RwCalculationService
{
    /** @var RuleSetRegistry */ private $registry;
    /** @var RwCalculationEngine */ private $engine;
    /** @var RwFormMapper */ private $mapper;

    public function __construct(
        RuleSetRegistry $registry,
        RwCalculationEngine $engine,
        RwFormMapper $mapper
    ) {
        $this->registry = $registry;
        $this->engine = $engine;
        $this->mapper = $mapper;
    }

    /** @return array<string,mixed> */
    public function run(RwCalculationRequest $request): array
    {
        try {
            if ($request->ruleSetVersion() !== RwPolicy::RULE_SET_VERSION) {
                throw new InvalidDomainValue('ruleSetVersion', 'RW-capable explicit release');
            }
            $manifest = $this->registry->get(
                $request->taxYear(),
                $request->formYear(),
                $request->ruleSetVersion()
            );
            $result = $this->engine->calculate(
                $request->holdings(),
                $request->relationships(),
                $request->selection(),
                $manifest->semanticHash()
            );
            $result['calculationSemanticHash'] = $result['semanticHash'];
            unset($result['semanticHash']);
            $result['formMapping'] = $this->mapper->map(
                self::selectedScenario($result)
            );
            $result['semanticHash'] = hash('sha256', CanonicalJson::encode($result));
            return $result;
        } catch (DomainError $error) {
            throw new ApiError(
                'UNSUPPORTED_RW_RULE_INPUT',
                'Regola, scenario o dato RW non supportato dalla release richiesta.',
                422
            );
        }
    }

    /**
     * @param array<string,mixed> $result
     * @return RwScenario|null
     */
    private static function selectedScenario(array $result): ?array
    {
        if ($result['status'] !== 'complete' || $result['selectedScenarioId'] === null) {
            return null;
        }
        $scenarios = $result['scenarios'] ?? null;
        if (!is_array($scenarios)) {
            throw new \LogicException('RW engine must return scenarios.');
        }
        foreach ($scenarios as $scenario) {
            if (!is_array($scenario)) {
                throw new \LogicException('RW scenario must be an object.');
            }
            /** @var RwScenario $scenario */
            if ($scenario['scenarioId'] === $result['selectedScenarioId']) {
                return $scenario;
            }
        }
        return null;
    }
}
