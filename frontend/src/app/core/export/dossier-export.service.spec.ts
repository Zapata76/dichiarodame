/**
 * Purpose: Verifies a complete encrypted dossier, hashes, finalization, and failure safety.
 * Boundaries:
 * - Uses only synthetic volatile evidence and never contacts a backend or filesystem.
 */
import { TestBed } from '@angular/core/testing';
import { SYNTHETIC_IBKR_CSV } from '../../adapters/ibkr/ibkr-test-data';
import { processIntakeRequest } from '../intake/intake-processor';
import { WorkspaceIntakeService } from '../intake/workspace-intake.service';
import {
  PORTABLE_KDF_ITERATIONS,
} from '../portable/portable-crypto.service';
import { sha256Hex } from '../portable/portable-bytes';
import { PortableWorkspaceService } from '../portable/portable-workspace.service';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { DossierExportService } from './dossier-export.service';

describe('DossierExportService', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [{ provide: PORTABLE_KDF_ITERATIONS, useValue: 100_000 }],
    });
  });

  it('generates, verifies, and finalizes every required artifact in memory', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const dossier = TestBed.inject(DossierExportService);
    const portable = TestBed.inject(PortableWorkspaceService);
    prepareReadyWorkspace(store);
    const network = vi
      .spyOn(globalThis, 'fetch')
      .mockRejectedValue(new Error('backend stopped'));

    const bundle = await dossier.generate({
      passphrase: 'correct horse battery staple',
      finalizationConfirmed: true,
      includeZip: true,
    });

    expect(bundle.status).toBe('FINALIZED');
    expect(bundle.artifacts.map((item) => item.role)).toEqual([
      'case',
      'state',
      'rt',
      'rm',
      'rw',
      'summary',
      'manifest',
      'dossier',
    ]);
    expect(network).not.toHaveBeenCalled();
    for (const item of bundle.artifacts) {
      expect(await sha256Hex(item.bytes)).toBe(item.contentSha256);
    }
    const manifest = JSON.parse(
      new TextDecoder().decode(
        bundle.artifacts.find((item) => item.role === 'manifest')?.bytes,
      ),
    ) as Record<string, unknown>;
    expect(manifest['status']).toBe('FINALIZED');
    expect(manifest['ruleReleases']).toHaveLength(3);
    expect(manifest['outputs']).toHaveLength(6);
    const workbook = bundle.artifacts.find((item) => item.role === 'rt');
    expect(new TextDecoder().decode(workbook?.bytes)).toContain('&apos;=2+2');
    const archive = bundle.artifacts.find((item) => item.role === 'dossier');
    expect(new TextDecoder().decode(archive?.bytes)).toContain(
      'Manifest_2025.json',
    );
    const portableCase = bundle.artifacts.find((item) => item.role === 'case');
    const verified = await portable.verifyCase(
      portableCase?.bytes ?? new Uint8Array(),
      'correct horse battery staple',
    );
    expect(verified.state).toBe('exported');
    expect(store.workspace()?.state).toBe('exported');
    expect(store.workspace()?.workspaceAudit).toContainEqual(
      expect.objectContaining({ action: 'dossier_finalized' }),
    );
    expect(store.dirty()).toBe(false);
  });

  it('refuses dishonest finalization without clearing or mutating the workspace', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const dossier = TestBed.inject(DossierExportService);
    const workspace = store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    });

    await expect(
      dossier.generate({
        passphrase: 'correct horse battery staple',
        finalizationConfirmed: true,
        includeZip: false,
      }),
    ).rejects.toThrow('FINALIZATION_BLOCKED');
    expect(store.workspace()?.caseId).toBe(workspace.caseId);
    expect(store.workspace()?.state).toBe('empty');
    expect(store.dirty()).toBe(true);
  });

  it('exports an imported synthetic fixture for review without hiding its blocker', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const intake = TestBed.inject(WorkspaceIntakeService);
    const dossier = TestBed.inject(DossierExportService);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    });
    const outcome = await processIntakeRequest({
      requestId: 'fixture-to-export',
      bytes: Uint8Array.from(
        new TextEncoder().encode(SYNTHETIC_IBKR_CSV),
      ).buffer,
      extension: 'csv',
      declaredMediaType: 'text/csv',
    });
    intake.accept(outcome);

    const bundle = await dossier.generate({
      passphrase: 'correct horse battery staple',
      finalizationConfirmed: false,
      includeZip: false,
    });

    expect(bundle.status).toBe('BLOCKED');
    expect(bundle.artifacts.map((item) => item.role)).toEqual([
      'case',
      'state',
      'rt',
      'rm',
      'rw',
      'summary',
      'manifest',
    ]);
    const manifest = JSON.parse(
      new TextDecoder().decode(
        bundle.artifacts.find((item) => item.role === 'manifest')?.bytes,
      ),
    ) as Record<string, unknown>;
    expect(manifest['status']).toBe('BLOCKED');
    expect(manifest['blockers']).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          code: 'SOURCE_RECORD_BLOCKED',
          reference: 'raw.ibkr.CorporateActions.A-SYN-002',
        }),
      ]),
    );
    expect(store.workspace()?.state).toBe('needs_review');
    expect(store.dirty()).toBe(false);
  });
});

function prepareReadyWorkspace(store: SessionWorkspaceStore): void {
  store.create({
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: 'it-2025-pf2026.0.4.0',
  });
  store.update((workspace) => ({
    ...workspace,
    state: 'calculated',
    sourceDocumentRefs: [
      {
        schemaVersion: '1.0.0',
        documentId: 'document.activity',
        contentSha256: 'a'.repeat(64),
        role: 'activity',
        adapterId: 'ibkr-flex',
        adapterVersion: '1.0.0',
      },
      {
        schemaVersion: '1.0.0',
        documentId: 'document.positions',
        contentSha256: 'b'.repeat(64),
        role: 'positions',
        adapterId: 'ibkr-flex',
        adapterVersion: '1.0.0',
      },
    ],
    reconciliation: [{ kind: 'quantity', status: 'complete' }],
    formMappings: [
      ...mapping('RT', '=2+2'),
      ...mapping('RM', '3'),
      ...mapping('RW', '4'),
      {
        kind: 'rw_scenario_selection',
        framework: 'RW',
        scenarioId: 'scenario.rw.analytical',
        confirmed: true,
      },
    ],
    brokerComparisons: [{ kind: 'control', status: 'match' }],
  }));
}

function mapping(
  framework: 'RT' | 'RM' | 'RW',
  analytic: string,
): readonly Readonly<Record<string, string | boolean | null>>[] {
  return [
    {
      kind: 'form_mapping',
      framework,
      mappingVersion: `${framework}.1`,
    },
    {
      kind: 'form_mapping_field',
      framework,
      mappingVersion: `${framework}.1`,
      path: `${framework}1`,
      analytic,
      rounded: '1',
      scale: '0',
      method: 'half_up',
      source: 'synthetic',
    },
  ];
}
