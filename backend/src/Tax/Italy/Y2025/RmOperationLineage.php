<?php

declare(strict_types=1);

/**
 * Purpose: Builds normalized lineage records for completed and blocked RM operations.
 * Boundaries:
 * - Contains identifiers only and performs no calculation or I/O.
 */

namespace DichiaroDaMe\Tax\Italy\Y2025;

use DichiaroDaMe\Domain\Model\CanonicalEvent;

final class RmOperationLineage
{
    /**
     * @param array<string,mixed> $classification
     * @param list<string> $inputs
     * @param list<string> $withholdings
     * @param list<string> $snapshots
     * @return array<string,mixed>
     */
    public static function complete(
        array $classification,
        array $inputs,
        array $withholdings,
        array $snapshots
    ): array {
        return [
            'rateSnapshotIds' => array_values(array_unique($snapshots)),
            'ruleIds' => [
                'RM-SCOPE-001',
                'RM-PAYMENT-001',
                'RM-WITHHOLDING-001',
                'RM-TAX-001',
                'FX-OFFICIAL-001',
            ],
            'inputFingerprints' => $inputs,
            'withholdingFingerprints' => $withholdings,
            'classificationSourceDocumentHash' => self::string(
                $classification,
                'sourceDocumentHash'
            ),
            'classificationSourceLocator' => self::string(
                $classification,
                'sourceLocator'
            ),
        ];
    }

    /**
     * @param array<string,mixed>|null $classification
     * @return array<string,mixed>
     */
    public static function blocked(
        CanonicalEvent $event,
        ?array $classification
    ): array {
        return [
            'rateSnapshotIds' => [],
            'ruleIds' => ['RM-SCOPE-001'],
            'inputFingerprints' => [$event->fingerprint()],
            'withholdingFingerprints' => [],
            'classificationSourceDocumentHash' => $classification === null
                ? ''
                : self::string($classification, 'sourceDocumentHash'),
            'classificationSourceLocator' => $classification === null
                ? ''
                : self::string($classification, 'sourceLocator'),
        ];
    }

    /** @param array<mixed> $data */
    private static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value)) {
            throw new \LogicException('Validated RM lineage field must be a string.');
        }
        return $value;
    }
}
