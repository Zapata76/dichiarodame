<?php

declare(strict_types=1);

/**
 * Purpose: Records an explicit rule choice or interpretation without selecting it implicitly.
 * Boundaries:
 * - Contains stable decision evidence only and does not execute tax calculations.
 */

namespace DichiaroDaMe\Domain\Model;

final class RuleDecision extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'decisionId',
            'option',
            'rationale',
            'ruleId',
            'scenarioId',
            'sourceIds',
        ]);
        return new self([
            'decisionId' => RecordFields::identifier(
                RecordFields::string($data, 'decisionId'),
                'decisionId'
            ),
            'option' => RecordFields::identifier(
                RecordFields::string($data, 'option'),
                'option'
            ),
            'rationale' => RecordFields::string($data, 'rationale'),
            'ruleId' => RecordFields::identifier(
                RecordFields::string($data, 'ruleId'),
                'ruleId'
            ),
            'scenarioId' => RecordFields::identifier(
                RecordFields::string($data, 'scenarioId'),
                'scenarioId'
            ),
            'sourceIds' => RecordFields::stringList($data['sourceIds'], 'sourceIds'),
        ]);
    }
}
