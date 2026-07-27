<?php

declare(strict_types=1);

/**
 * Purpose: Orchestrates canonical lot and transfer construction after semantic validation.
 * Boundaries:
 * - Has no repository, filesystem, HTTP, broker, annual tax, or form dependency.
 */

namespace DichiaroDaMe\Application\Service;

use DichiaroDaMe\Application\Dto\CanonicalWorkspaceRequest;
use DichiaroDaMe\Domain\Serialization\CanonicalJson;
use DichiaroDaMe\Domain\Service\LotBuilder;

final class LotsBuildService
{
    /** @var WorkspaceValidationService */
    private $validation;
    /** @var LotBuilder */
    private $builder;

    public function __construct(
        WorkspaceValidationService $validation,
        LotBuilder $builder
    ) {
        $this->validation = $validation;
        $this->builder = $builder;
    }

    /**
     * @return array{
     *   status:string,
     *   semanticHash:string,
     *   strategy:array<string,string>,
     *   lots:list<array<string,mixed>>,
     *   allocations:list<array<string,mixed>>,
     *   transferLinks:list<array<string,mixed>>,
     *   blockers:list<array<string,string>>,
     *   warnings:list<array<string,string>>
     * }
     */
    public function run(CanonicalWorkspaceRequest $request): array
    {
        $validation = $this->validation->validate($request);
        if ($validation['blockers'] !== []) {
            return [
                'status' => 'blocked',
                'semanticHash' => $validation['semanticHash'],
                'strategy' => $request->lotStrategy()->toArray(),
                'lots' => [],
                'allocations' => [],
                'transferLinks' => [],
                'blockers' => $validation['blockers'],
                'warnings' => $validation['warnings'],
            ];
        }
        $strategy = [
            'order' => $request->lotStrategy()->order(),
            'costScale' => $request->lotStrategy()->costScale(),
            'rounding' => $request->lotStrategy()->rounding(),
        ];
        $result = $this->builder->build(
            $request->events(),
            $request->openingLots(),
            $request->adjustments(),
            $strategy
        );
        $result['strategy'] = $request->lotStrategy()->toArray();
        $result['warnings'] = array_merge($validation['warnings'], $result['warnings']);
        $result['semanticHash'] = hash('sha256', CanonicalJson::encode($result));
        return $result;
    }
}
