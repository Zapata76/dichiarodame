<?php

declare(strict_types=1);

/**
 * Purpose: Builds deterministic synthetic Quadro RW requests and evidence.
 * Boundaries:
 * - Contains no real identity, account, document, broker payload, or external data.
 */

namespace DichiaroDaMe\Tests\Support;

use DichiaroDaMe\Tax\Italy\Y2025\RwPolicy;

final class RwRequestFixture
{
    /**
     * @param list<array<string,mixed>> $holdings
     * @param list<array<string,mixed>> $relationships
     * @param array<string,mixed>|null $selection
     * @return array<string,mixed>
     */
    public static function request(
        array $holdings,
        array $relationships = [],
        ?array $selection = null
    ): array {
        return [
            'schemaVersion' => '1.0.0',
            'taxYear' => '2025',
            'formYear' => '2026',
            'ruleSetVersion' => RwPolicy::RULE_SET_VERSION,
            'holdingPeriods' => $holdings,
            'relationshipValuations' => $relationships,
            'scenarioSelection' => $selection,
        ];
    }

    /** @return array<string,mixed> */
    public static function holding(
        string $id,
        string $category,
        string $start,
        string $end,
        string $initial,
        string $final,
        ?string $average = null,
        string $relationship = 'relationship.synthetic.1',
        string $intermediary = 'intermediary.synthetic.1'
    ): array {
        return [
            'holdingId' => 'holding.synthetic.' . $id,
            'relationshipId' => $relationship,
            'intermediaryGroupId' => $intermediary,
            'assetId' => 'asset.synthetic.' . $id,
            'category' => $category,
            'stateCode' => '069',
            'ownershipPercent' => '100',
            'valueCriterion' => 'market_value',
            'periodStart' => $start,
            'periodEnd' => $end,
            'initialValue' => self::money($initial),
            'finalValue' => self::money($final),
            'averageValue' => $average === null ? null : self::money($average),
            'maximumValue' => null,
            'preferentialJurisdiction' => false,
            'sourceDocumentHash' => str_repeat('a', 64),
            'sourceLocator' => 'synthetic:holding:' . $id,
        ];
    }

    /** @return array<string,mixed> */
    public static function relationship(
        string $initial = '15000',
        string $final = '18000'
    ): array {
        return [
            'relationshipId' => 'relationship.synthetic.1',
            'stateCode' => '069',
            'ownershipPercent' => '100',
            'valueCriterion' => 'market_value',
            'periodStart' => '2025-01-01',
            'periodEnd' => '2025-12-31',
            'initialValue' => self::money($initial),
            'finalValue' => self::money($final),
            'preferentialJurisdiction' => false,
            'sourceDocumentHash' => str_repeat('b', 64),
            'sourceLocator' => 'synthetic:relationship',
        ];
    }

    /** @return array<string,mixed> */
    public static function selection(string $scenarioId, bool $confirmed = true): array
    {
        return [
            'scenarioId' => $scenarioId,
            'confirmed' => $confirmed,
            'rationale' => 'Synthetic explicit scenario confirmation.',
            'sourceDocumentHash' => str_repeat('c', 64),
            'sourceLocator' => 'synthetic:scenario-confirmation',
        ];
    }

    /** @return array{amount:string,currency:string} */
    private static function money(string $amount): array
    {
        return ['amount' => $amount, 'currency' => 'EUR'];
    }

    private function __construct()
    {
    }
}
