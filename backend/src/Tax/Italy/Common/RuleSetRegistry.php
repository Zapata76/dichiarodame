<?php

declare(strict_types=1);

/**
 * Purpose: Resolves only explicitly registered year/model/version rule-set manifests.
 * Boundaries:
 * - Has no clock default, discovery I/O, mutable global, or future-year inference.
 */

namespace DichiaroDaMe\Tax\Italy\Common;

use DichiaroDaMe\Domain\Error\InvalidDomainValue;

final class RuleSetRegistry
{
    /** @var list<RuleSetManifest> */
    private $manifests;

    /** @param list<RuleSetManifest> $manifests */
    public function __construct(array $manifests)
    {
        $this->manifests = $manifests;
    }

    public function get(string $taxYear, string $formYear, string $version): RuleSetManifest
    {
        foreach ($this->manifests as $manifest) {
            if (
                $manifest->taxYear() === $taxYear
                && $manifest->formYear() === $formYear
                && $manifest->version() === $version
            ) {
                return $manifest;
            }
        }
        throw new InvalidDomainValue(
            'ruleSetVersion',
            'explicitly registered tax-year/form-year release'
        );
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return array_map(static function (RuleSetManifest $manifest): array {
            return $manifest->jsonSerialize();
        }, $this->manifests);
    }
}
