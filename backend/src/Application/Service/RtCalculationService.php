<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates the explicit RT release and separate PF-2026 form mapper.
 * Boundaries:
 * - Keeps the pure tax engine request-local and performs no I/O or persistence.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\RtCalculationRequest;
use DichiaroDaMe\Domain\Error\DomainError;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Forms\RedditiPf2026\RtFormMapper;
use DichiaroDaMe\Kernel\Error\ApiError;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\RtCalculationEngine;
use DichiaroDaMe\Tax\Italy\Y2025\RtPolicy;

final class RtCalculationService
{
    /** @var RuleSetRegistry */
    private $registry;
    /** @var RtCalculationEngine */
    private $engine;
    /** @var RtFormMapper */
    private $mapper;

    public function __construct(
        RuleSetRegistry $registry,
        RtCalculationEngine $engine,
        RtFormMapper $mapper
    ) {
        $this->registry = $registry;
        $this->engine = $engine;
        $this->mapper = $mapper;
    }

    /** @return array<string,mixed> */
    public function run(RtCalculationRequest $request): array
    {
        try {
            if ($request->ruleSetVersion() !== RtPolicy::RULE_SET_VERSION) {
                throw new \DichiaroDaMe\Domain\Error\InvalidDomainValue(
                    'ruleSetVersion',
                    'RT-capable explicit release'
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
                $request->openingLots(),
                $request->adjustments(),
                $request->instruments(),
                $request->exchangeRates(),
                $request->classifications(),
                $request->priorLosses(),
                $request->realizedComparisons(),
                $manifest->semanticHash()
            );
            $result['calculationSemanticHash'] = $result['semanticHash'];
            unset($result['semanticHash']);
            $totals = $result['totals'] ?? null;
            if (!is_array($totals)) {
                throw new \LogicException('RT engine must return aggregate totals.');
            }
            $result['formMapping'] = $this->mapper->map($totals);
            $result['semanticHash'] = hash(
                'sha256',
                CanonicalJson::encode($result)
            );
            return $result;
        } catch (DomainError $error) {
            throw new ApiError(
                'UNSUPPORTED_RT_RULE_INPUT',
                'Regola, scenario o dato RT non supportato dalla release richiesta.',
                422
            );
        }
    }
}
