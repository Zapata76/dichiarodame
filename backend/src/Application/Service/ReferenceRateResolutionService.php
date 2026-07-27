<?php

declare(strict_types=1);

/**
 * Purpose: Resolves workspace exchange-rate snapshots under an explicit annual manifest.
 * Boundaries:
 * - Returns request-local JSON and never writes query history, cases, or calculations.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\ReferenceRateRequest;
use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Port\ReferenceExchangeRateRepository;
use DichiaroDaMe\Tax\Italy\Common\OfficialExchangeRateProvider;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;

final class ReferenceRateResolutionService
{
    /** @var ReferenceExchangeRateRepository */
    private $repository;
    /** @var RuleSetRegistry */
    private $registry;

    public function __construct(
        ReferenceExchangeRateRepository $repository,
        RuleSetRegistry $registry
    ) {
        $this->repository = $repository;
        $this->registry = $registry;
    }

    /** @return array<string,mixed> */
    public function resolve(ReferenceRateRequest $request): array
    {
        $manifest = $this->registry->get(
            $request->taxYear(),
            $request->formYear(),
            $request->ruleSetVersion()
        );
        $provider = new OfficialExchangeRateProvider($this->repository, $manifest);
        $results = [];
        $status = 'complete';
        foreach ($request->requests() as $item) {
            try {
                $snapshot = $provider->resolve(
                    $item['baseCurrency'],
                    $item['quoteCurrency'],
                    $item['date'],
                    $item['manualAdjustment']
                );
                $results[] = [
                    'requestId' => $item['requestId'],
                    'status' => 'resolved',
                    'snapshot' => $snapshot->toArray(),
                    'finding' => null,
                ];
            } catch (InvalidDomainValue $error) {
                $status = 'blocked';
                $results[] = [
                    'requestId' => $item['requestId'],
                    'status' => 'blocked',
                    'snapshot' => null,
                    'finding' => [
                        'code' => 'REFERENCE_RATE_NOT_AVAILABLE',
                        'message' => 'Nessun cambio ufficiale o manuale motivato disponibile.',
                    ],
                ];
            }
        }
        return [
            'schemaVersion' => '1.0.0',
            'status' => $status,
            'taxYear' => $manifest->taxYear(),
            'formYear' => $manifest->formYear(),
            'ruleSetVersion' => $manifest->version(),
            'ruleSetManifestSha256' => $manifest->semanticHash(),
            'results' => $results,
        ];
    }
}
