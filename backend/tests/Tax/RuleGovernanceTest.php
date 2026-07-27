<?php

declare(strict_types=1);

/**
 * Purpose: Verifies annual manifests, tax sources, release immutability, and rounding.
 * Boundaries:
 * - Exercises metadata only and implements no tax determination.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;
use DichiaroDaMe\Domain\Model\RuleDecision;
use DichiaroDaMe\Forms\RedditiPf2026\FormCatalog;
use DichiaroDaMe\Tax\Italy\Common\ExplicitRoundingService;
use DichiaroDaMe\Tax\Italy\Common\RuleReleaseGuard;
use DichiaroDaMe\Tax\Italy\Common\RuleSetManifest;
use DichiaroDaMe\Tax\Italy\Common\RuleSetRegistry;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RmRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RwRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RtRuleSet;
use DichiaroDaMe\Tax\Italy\Y2025\Y2025RuleSet;
use PHPUnit\Framework\TestCase;

final class RuleGovernanceTest extends TestCase
{
    public function testY2025ManifestHasExplicitYearsSourcesAndPolicy(): void
    {
        $manifest = Y2025RuleSet::manifest();
        $data = $manifest->jsonSerialize();

        self::assertSame('2025', $manifest->taxYear());
        self::assertSame('2026', $manifest->formYear());
        self::assertSame('validated', $manifest->status());
        self::assertSame('previous_official_rate', $manifest->fallbackPolicy()['name']);
        self::assertSame('7', $manifest->fallbackPolicy()['maximumPreviousDays']);
        self::assertIsArray($data['sourceCatalog']);
        self::assertCount(3, $data['sourceCatalog']);
        self::assertSame(64, strlen($manifest->semanticHash()));
        self::assertSame($manifest->semanticHash(), $data['manifestSha256']);
    }

    public function testRegistryNeverInfersUnknownOrFutureYear(): void
    {
        $registry = new RuleSetRegistry([
            Y2025RuleSet::manifest(),
            Y2025RtRuleSet::manifest(),
            Y2025RmRuleSet::manifest(),
            Y2025RwRuleSet::manifest(),
        ]);
        self::assertCount(4, $registry->all());
        self::assertSame(
            'it-2025-pf2026.0.1.0',
            $registry->get('2025', '2026', 'it-2025-pf2026.0.1.0')->version()
        );
        self::assertSame(
            'it-2025-pf2026.0.2.0',
            $registry->get('2025', '2026', 'it-2025-pf2026.0.2.0')->version()
        );
        self::assertSame(
            'it-2025-pf2026.0.3.0',
            $registry->get('2025', '2026', 'it-2025-pf2026.0.3.0')->version()
        );
        self::assertSame(
            'it-2025-pf2026.0.4.0',
            $registry->get('2025', '2026', 'it-2025-pf2026.0.4.0')->version()
        );

        $this->expectException(InvalidDomainValue::class);
        $registry->get('2026', '2027', 'current');
    }

    public function testReleasedSameVersionCannotBeChanged(): void
    {
        $current = $this->releasedManifest();
        $data = $this->manifestData($current);
        self::assertIsArray($data['fallbackPolicy']);
        $fallback = $data['fallbackPolicy'];
        $fallback['maximumPreviousDays'] = '6';
        $data['fallbackPolicy'] = $fallback;
        $candidate = RuleSetManifest::fromArray($data);

        $this->expectException(InvalidDomainValue::class);
        (new RuleReleaseGuard())->assertReplacementAllowed($current, $candidate);
    }

    public function testNewPatchMaySupersedeReleasedVersion(): void
    {
        $current = $this->releasedManifest();
        $data = $this->manifestData($current);
        $data['version'] = 'it-2025-pf2026.0.1.1';
        self::assertIsArray($data['fallbackPolicy']);
        $fallback = $data['fallbackPolicy'];
        $fallback['maximumPreviousDays'] = '6';
        $data['fallbackPolicy'] = $fallback;
        $candidate = RuleSetManifest::fromArray($data);

        (new RuleReleaseGuard())->assertReplacementAllowed($current, $candidate);
        self::assertNotSame($current->semanticHash(), $candidate->semanticHash());
    }

    /**
     * @dataProvider invalidManifestProvider
     * @param callable(array<string,mixed>):void $mutation
     */
    public function testManifestFailsClosedOnGovernanceDefects(callable $mutation): void
    {
        $data = $this->manifestData(Y2025RuleSet::manifest());
        $mutation($data);

        $this->expectException(InvalidDomainValue::class);
        RuleSetManifest::fromArray($data);
    }

    /** @return iterable<string,array{callable(array<string,mixed>):void}> */
    public function invalidManifestProvider(): iterable
    {
        yield 'unofficial source' => [static function (array &$data): void {
            $data['sourceCatalog'][0]['url'] = 'https://example.invalid/rule';
        }];
        yield 'unknown source reference' => [static function (array &$data): void {
            $data['rules'][0]['sourceIds'] = ['missing-source'];
        }];
        yield 'unbounded fallback' => [static function (array &$data): void {
            $data['fallbackPolicy']['maximumPreviousDays'] = '365';
        }];
        yield 'released without timestamp' => [static function (array &$data): void {
            $data['status'] = 'released';
            $data['releasedAt'] = null;
        }];
    }

    public function testRoundingKeepsAnalyticAndRoundedValuesSeparate(): void
    {
        $service = new ExplicitRoundingService();
        self::assertSame([
            'analytic' => '12.345',
            'rounded' => '12.35',
            'scale' => '2',
            'method' => 'half_up',
        ], $service->round('12.3450', 2, 'half_up'));
        self::assertSame('12.34', $service->round('12.349', 2, 'truncate')['rounded']);
    }

    public function testDecisionAndFormModelsRemainExplicitAndSeparate(): void
    {
        $decision = RuleDecision::fromArray([
            'decisionId' => 'decision.fx.1',
            'option' => 'previous_official_rate',
            'rationale' => 'The exact date has no official observation.',
            'ruleId' => 'FX-OFFICIAL-001',
            'scenarioId' => 'scenario.default',
            'sourceIds' => ['bank-italy-rates-api-v1'],
        ]);
        $form = FormCatalog::definition();

        self::assertSame('FX-OFFICIAL-001', $decision->toArray()['ruleId']);
        self::assertSame('RedditiPf2026', $form['model']);
        self::assertIsArray($form['mappings']);
        /** @var list<array<string,string>> $mappings */
        $mappings = $form['mappings'];
        self::assertSame('validated', $mappings[0]['status']);
        self::assertSame(
            'redditi-pf-2026.rt.1.0.0',
            $mappings[0]['mappingVersion']
        );
        self::assertArrayNotHasKey('algorithm', $mappings[0]);
        self::assertSame('validated', $mappings[1]['status']);
        self::assertSame(
            'redditi-pf-2026.rm.1.0.0',
            $mappings[1]['mappingVersion']
        );
        self::assertArrayNotHasKey('algorithm', $mappings[1]);
        self::assertSame('validated', $mappings[2]['status']);
        self::assertSame(
            'redditi-pf-2026.rw.1.0.0',
            $mappings[2]['mappingVersion']
        );
        self::assertArrayNotHasKey('algorithm', $mappings[2]);
    }

    public function testPublishedArtifactsAndMyIsamSeedCannotDrift(): void
    {
        $root = dirname(__DIR__, 3);
        $manifest = $this->jsonFile(
            $root . '/shared/rules/italy/2025/rule-set-manifest.json'
        );
        $sources = $this->jsonFile(
            $root . '/shared/rules/italy/2025/source-catalog.json'
        );
        $rtManifest = $this->jsonFile(
            $root . '/shared/rules/italy/2025/rule-set-manifest-rt.json'
        );
        $rtSources = $this->jsonFile(
            $root . '/shared/rules/italy/2025/source-catalog-rt.json'
        );
        $rmManifest = $this->jsonFile(
            $root . '/shared/rules/italy/2025/rule-set-manifest-rm.json'
        );
        $rmSources = $this->jsonFile(
            $root . '/shared/rules/italy/2025/source-catalog-rm.json'
        );
        $rwManifest = $this->jsonFile(
            $root . '/shared/rules/italy/2025/rule-set-manifest-rw.json'
        );
        $rwSources = $this->jsonFile(
            $root . '/shared/rules/italy/2025/source-catalog-rw.json'
        );
        $forms = $this->jsonFile(
            $root . '/shared/forms/redditi-pf-2026/form-catalog.json'
        );
        $authoritative = Y2025RuleSet::manifest()->jsonSerialize();

        self::assertSame($authoritative, $manifest);
        self::assertSame($authoritative['sourceCatalog'], $sources['sources']);
        self::assertSame(
            Y2025RtRuleSet::manifest()->jsonSerialize(),
            $rtManifest
        );
        self::assertSame($rtManifest['sourceCatalog'], $rtSources['sources']);
        self::assertSame(
            Y2025RmRuleSet::manifest()->jsonSerialize(),
            $rmManifest
        );
        self::assertSame($rmManifest['sourceCatalog'], $rmSources['sources']);
        self::assertSame(
            Y2025RwRuleSet::manifest()->jsonSerialize(),
            $rwManifest
        );
        self::assertSame($rwManifest['sourceCatalog'], $rwSources['sources']);
        self::assertSame(FormCatalog::definition(), $forms);

        $seed = file_get_contents(
            $root . '/database/migrations/002_exchange_rate_reference.sql'
        );
        self::assertIsString($seed);
        self::assertIsString($authoritative['manifestSha256']);
        self::assertStringContainsString(
            $authoritative['manifestSha256'],
            $seed
        );
    }

    private function releasedManifest(): RuleSetManifest
    {
        $data = $this->manifestData(Y2025RuleSet::manifest());
        $data['status'] = 'released';
        $data['releasedAt'] = '2026-05-20T00:00:00Z';
        return RuleSetManifest::fromArray($data);
    }

    /** @return array<string,mixed> */
    private function manifestData(RuleSetManifest $manifest): array
    {
        $data = $manifest->jsonSerialize();
        unset($data['manifestSha256']);
        return $data;
    }

    /** @return array<string,mixed> */
    private function jsonFile(string $path): array
    {
        $json = file_get_contents($path);
        self::assertIsString($json);
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        /** @var array<string,mixed> $data */
        return $data;
    }
}
