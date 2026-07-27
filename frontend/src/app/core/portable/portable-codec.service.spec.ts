/**
 * Purpose: Verifies deterministic case manifests, logical integrity, and safe parse failures.
 * Boundaries:
 * - Uses synthetic empty workspaces without encryption or application-state mutation.
 */
import { TestBed } from '@angular/core/testing';
import { createEmptyWorkspace } from '../workspace/workspace-model';
import { PortableCodecService } from './portable-codec.service';

describe('PortableCodecService', () => {
  it('round-trips semantics and adds release/source/export audit metadata', async () => {
    const codec = TestBed.inject(PortableCodecService);
    const workspace = {
      ...createEmptyWorkspace(
        { taxYear: '2025', formYear: '2026', ruleSetVersion: 'rules' },
        'case-synthetic',
        '2026-07-25T12:00:00Z',
      ),
      sourceDocumentRefs: [
        {
          schemaVersion: '1.0.0' as const,
          documentId: 'document-synthetic',
          contentSha256: '0'.repeat(64),
          role: 'activity' as const,
          adapterId: 'synthetic-adapter',
          adapterVersion: '1.0.0',
        },
      ],
    };
    const serialized = await codec.serializeCase(
      workspace,
      '2026-07-25T13:00:00Z',
    );
    const payload = JSON.parse(serialized) as Record<string, unknown>;
    const manifest = payload['manifest'] as Record<string, unknown>;
    const audit = payload['workspaceAudit'] as Record<string, unknown>[];
    const restored = await codec.deserializeCase(serialized);

    expect(manifest['buildRevision']).toBe('release:0.1.0-alpha.0');
    expect(manifest['adapterVersions']).toEqual(['synthetic-adapter@1.0.0']);
    expect(audit.at(-1)?.['action']).toBe('case_exported');
    expect(restored.caseId).toBe(workspace.caseId);
    expect(restored.sourceDocumentRefs).toEqual(workspace.sourceDocumentRefs);
  });

  it('rejects malformed JSON, absent integrity, and changed logical content', async () => {
    const codec = TestBed.inject(PortableCodecService);
    const workspace = createEmptyWorkspace(
      { taxYear: '2025', formYear: '2026', ruleSetVersion: 'rules' },
      'case-synthetic',
      '2026-07-25T12:00:00Z',
    );
    await expect(codec.deserializeCase('{')).rejects.toMatchObject({
      code: 'INVALID_FILE',
    });
    await expect(codec.deserializeCase('{}')).rejects.toMatchObject({
      code: 'INVALID_FILE',
    });

    const payload = JSON.parse(
      await codec.serializeCase(workspace, '2026-07-25T13:00:00Z'),
    ) as Record<string, unknown>;
    (payload['manifest'] as Record<string, unknown>)['taxYear'] = '2024';
    await expect(codec.deserializeCase(JSON.stringify(payload))).rejects.toMatchObject(
      { code: 'INTEGRITY_MISMATCH' },
    );
    (payload['integrity'] as Record<string, unknown>)['contentSha256'] = 'bad';
    await expect(codec.deserializeCase(JSON.stringify(payload))).rejects.toMatchObject(
      { code: 'INTEGRITY_MISMATCH' },
    );
  });

  it('rejects invalid state input before producing continuity JSON', async () => {
    const codec = TestBed.inject(PortableCodecService);
    await expect(
      codec.serializeState({
        sourceCaseManifestHash: 'bad',
        taxYear: '2025',
        openTaxLots: [],
        openPositions: [],
        cashCarryForward: [],
        unusedCapitalLosses: [],
        rwOpeningValues: [],
        pendingTransfers: [],
        unsupportedItemsToCarry: [],
        ruleSetReference: 'rules',
      }),
    ).rejects.toMatchObject({ code: 'INVALID_FILE' });
  });
});
