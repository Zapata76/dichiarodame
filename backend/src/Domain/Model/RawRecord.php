<?php

declare(strict_types=1);

/**
 * Purpose: Preserves a structured source record and its normalization status.
 * Boundaries:
 * - Contains no original document filename/content and is persisted only in explicit user files later.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Type\EventStatus;

final class RawRecord extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'recordId',
            'sourceDocumentId',
            'sourceLocator',
            'adapterId',
            'adapterVersion',
            'recordType',
            'originalFields',
            'status',
            'warnings',
        ]);
        $status = RecordFields::string($data, 'status');
        EventStatus::assert($status);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'recordId' => RecordFields::identifier(
                RecordFields::string($data, 'recordId'),
                'recordId'
            ),
            'sourceDocumentId' => RecordFields::identifier(
                RecordFields::string($data, 'sourceDocumentId'),
                'sourceDocumentId'
            ),
            'sourceLocator' => RecordFields::string($data, 'sourceLocator'),
            'adapterId' => RecordFields::identifier(
                RecordFields::string($data, 'adapterId'),
                'adapterId'
            ),
            'adapterVersion' => RecordFields::string($data, 'adapterVersion'),
            'recordType' => RecordFields::string($data, 'recordType'),
            'originalFields' => RecordFields::scalarMap(
                isset($data['originalFields']) ? $data['originalFields'] : null,
                'originalFields'
            ),
            'status' => $status,
            'warnings' => RecordFields::stringList(
                isset($data['warnings']) ? $data['warnings'] : null,
                'warnings'
            ),
        ]);
    }
}
