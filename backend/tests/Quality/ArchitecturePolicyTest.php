<?php

declare(strict_types=1);

/**
 * Purpose: Exercises positive and negative dependency-direction sentinels.
 * Boundaries:
 * - Uses fictional source snippets and does not load application or user data.
 */

namespace DichiaroDaMe\Tests\Quality;

use DichiaroDaMe\Quality\ArchitecturePolicy;
use PHPUnit\Framework\TestCase;

final class ArchitecturePolicyTest extends TestCase
{
    public function testPhpDomainRejectsInfrastructureAndAllowsDomainPorts(): void
    {
        $forbidden = '<?php use DichiaroDaMe\\Infrastructure\\Database\\PdoConnectionFactory;';
        $allowed = '<?php use DichiaroDaMe\\Domain\\Port\\ExchangeRateProvider;';

        self::assertTrue(ArchitecturePolicy::hasForbiddenPhpDomainDependency($forbidden));
        self::assertFalse(ArchitecturePolicy::hasForbiddenPhpDomainDependency($allowed));
    }

    public function testTypeScriptDomainRejectsAngularAndAllowsSiblingContracts(): void
    {
        $forbidden = "import { HttpClient } from '@angular/common/http';";
        $allowed = "import { Money } from './value-objects';";

        self::assertTrue(
            ArchitecturePolicy::hasForbiddenTypeScriptDomainDependency($forbidden)
        );
        self::assertFalse(
            ArchitecturePolicy::hasForbiddenTypeScriptDomainDependency($allowed)
        );
    }
}
