<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates the explicit RM release and separate PF-2026 form mapper.
 * Boundaries:
 * - Keeps the pure tax engine request-local and performs no I/O or persistence.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\RmCalculationRequest;
use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Forms\RedditiPf2026\RmFormMapper;
use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RmCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RmPolicy;

final class RmCalculationService
{
    /** @var RuleSetRegistry */
    private $registry;
    /** @var RmCalculationEngine */
    private $engine;
    /** @var RmFormMapper */
    private $mapper;

    public function __construct(
        RuleSetRegistry $registry,
        RmCalculationEngine $engine,
        RmFormMapper $mapper
    ) {
        $this->registry = $registry;
        $this->engine = $engine;
        $this->mapper = $mapper;
    }

    /** @return array<string,mixed> */
    public function run(RmCalculationRequest $request): array
    {
        try {
            if ($request->ruleSetVersion() !== RmPolicy::RULE_SET_VERSION) {
                throw new InvalidDomainValue(
                    'ruleSetVersion',
                    'RM-capable explicit release'
                );
            }
            $manifest = $this->registry->get(
                $request->taxYear(),
                $request->formYear(),
                $request->ruleSetVersion()
            );
            $result = $this->engine->calculate(
                $request->scenario(),
                $request->events(),
                $request->exchangeRates(),
                $request->classifications(),
                $request->withholdingLinks(),
                $request->controls(),
                $manifest->semanticHash()
            );
            $result['calculationSemanticHash'] = $result['semanticHash'];
            unset($result['semanticHash']);
            $totals = $result['totals'] ?? null;
            if (!is_array($totals)) {
                throw new \LogicException('RM engine must return aggregate totals.');
            }
            $result['formMapping'] = $this->mapper->map($totals);
            $result['semanticHash'] = hash(
                'sha256',
                CanonicalJson::encode($result)
            );
            return $result;
        } catch (DomainError $error) {
            throw new ApiError(
                'UNSUPPORTED_RM_RULE_INPUT',
                'Regola, scenario o dato RM non supportato dalla release richiesta.',
                422
            );
        }
    }
}
