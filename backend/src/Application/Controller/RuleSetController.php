<?php

declare(strict_types=1);

/**
 * Purpose: Lists public governed rule manifests and separately versioned form catalogs.
 * Boundaries:
 * - Returns no fiscal case data and never selects a release from the current date.
 */

namespace DichiaroDaMe\Application\Controller;

use DichiaroDaMe\Forms\RedditiPf2026\FormCatalog;
use DichiaroDaMe\Kernel\Http\Request;
use DichiaroDaMe\Kernel\Http\Response;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;

final class RuleSetController
{
    /** @var RuleSetRegistry */
    private $registry;

    public function __construct(RuleSetRegistry $registry)
    {
        $this->registry = $registry;
    }

    public function __invoke(Request $request): Response
    {
        return Response::json([
            'schemaVersion' => '1.0.0',
            'ruleSets' => $this->registry->all(),
            'formCatalogs' => [FormCatalog::definition()],
            'futureRuleSets' => 'unavailable_until_official_sources',
        ]);
    }
}
