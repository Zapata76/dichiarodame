<?php

declare(strict_types=1);

/**
 * Purpose: Identifies a browser-side source document by hash and semantic role.
 * Boundaries:
 * - Never stores an original filename, path, file content, or server location.
 */

namespace DichiaroDaMe\Domain\Model;

use DichiaroDaMe\Domain\Type\DocumentRole;

final class SourceDocumentRef extends ArrayDomainRecord
{
    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        RecordFields::exact($data, [
            'schemaVersion',
            'documentId',
            'contentSha256',
            'role',
            'adapterId',
            'adapterVersion',
        ]);
        $role = RecordFields::string($data, 'role');
        DocumentRole::assert($role);
        return new self([
            'schemaVersion' => RecordFields::schemaVersion($data),
            'documentId' => RecordFields::identifier(
                RecordFields::string($data, 'documentId'),
                'documentId'
            ),
            'contentSha256' => RecordFields::sha256(
                RecordFields::string($data, 'contentSha256'),
                'contentSha256'
            ),
            'role' => $role,
            'adapterId' => RecordFields::identifier(
                RecordFields::string($data, 'adapterId'),
                'adapterId'
            ),
            'adapterVersion' => RecordFields::string($data, 'adapterVersion'),
        ]);
    }
}
