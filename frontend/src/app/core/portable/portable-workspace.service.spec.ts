/**
 * Purpose: Verifies semantic exports, atomic imports, local verification, and client download.
 * Boundaries:
 * - Uses synthetic empty workspaces and never contacts a backend.
 */
import { TestBed } from '@angular/core/testing';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import {
  PORTABLE_KDF_ITERATIONS,
  PortableCryptoService,
} from './portable-crypto.service';
import {
  PortableWorkspaceService,
  downloadPortableArtifact,
} from './portable-workspace.service';
import { PortableCodecService } from './portable-codec.service';

describe('PortableWorkspaceService', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [{ provide: PORTABLE_KDF_ITERATIONS, useValue: 100_000 }],
    });
  });

  it('round-trips an encrypted case and commits imports atomically', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const service = TestBed.inject(PortableWorkspaceService);
    const original = store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    const artifact = await service.exportEncryptedCase(
      'correct horse battery staple',
    );
    const originalBytes = artifact.bytes.slice();
    const replacement = store.create({
      taxYear: '2024',
      formYear: '2025',
      ruleSetVersion: 'rules-2024.1',
    });

    await expect(
      service.importCase(artifact.bytes, 'incorrect but long passphrase'),
    ).rejects.toMatchObject({ code: 'WRONG_PASSPHRASE_OR_CORRUPT' });
    expect(store.workspace()?.caseId).toBe(replacement.caseId);
    expect(store.dirty()).toBe(true);

    const future = JSON.parse(new TextDecoder().decode(artifact.bytes)) as Record<
      string,
      unknown
    >;
    future['formatVersion'] = '9.0.0';
    await expect(
      service.importCase(
        new TextEncoder().encode(JSON.stringify(future)),
        'correct horse battery staple',
      ),
    ).rejects.toMatchObject({ code: 'FUTURE_VERSION' });
    expect(store.workspace()?.caseId).toBe(replacement.caseId);

    const corrupt = JSON.parse(
      new TextDecoder().decode(artifact.bytes),
    ) as Record<string, unknown>;
    const encryption = corrupt['encryption'] as Record<string, unknown>;
    encryption['authenticationTagBase64'] = 'A'.repeat(24);
    await expect(
      service.importCase(
        new TextEncoder().encode(JSON.stringify(corrupt)),
        'correct horse battery staple',
      ),
    ).rejects.toMatchObject({ code: 'WRONG_PASSPHRASE_OR_CORRUPT' });
    expect(store.workspace()?.caseId).toBe(replacement.caseId);

    await service.importCase(artifact.bytes, 'correct horse battery staple');
    expect(store.workspace()?.caseId).toBe(original.caseId);
    expect(store.workspace()?.taxYear).toBe('2025');
    expect(store.dirty()).toBe(false);
    expect(artifact.bytes).toEqual(originalBytes);
  });

  it('exports while backend and general network access are unavailable', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const service = TestBed.inject(PortableWorkspaceService);
    const network = vi
      .spyOn(globalThis, 'fetch')
      .mockRejectedValue(new Error('backend stopped'));
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });

    const artifact = await service.exportEncryptedCase(
      'correct horse battery staple',
    );

    expect(artifact.bytes.length).toBeGreaterThan(0);
    expect(network).not.toHaveBeenCalled();
  });

  it('verifies without changing the active workspace and supports explicit clear JSON', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    const service = TestBed.inject(PortableWorkspaceService);
    const workspace = store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    await expect(service.exportClearCase(false)).rejects.toMatchObject({
      code: 'INVALID_FILE',
    });
    const artifact = await service.exportClearCase(true);
    const before = store.workspace();
    const summary = await service.verifyCase(artifact.bytes, '');

    expect(artifact.encrypted).toBe(false);
    expect(artifact.filename.endsWith('.json')).toBe(true);
    expect(summary.caseId).toBe(workspace.caseId);
    expect(store.workspace()).toBe(before);
  });

  it('serializes minimal continuity state and imports no case-only content', async () => {
    const service = TestBed.inject(PortableWorkspaceService);
    const crypto = TestBed.inject(PortableCryptoService);
    const codec = TestBed.inject(PortableCodecService);
    const artifact = await service.exportEncryptedState(
      {
        sourceCaseManifestHash: '0'.repeat(64),
        taxYear: '2025',
        openTaxLots: [],
        openPositions: [],
        cashCarryForward: [],
        unusedCapitalLosses: [],
        rwOpeningValues: [],
        pendingTransfers: [],
        unsupportedItemsToCarry: [],
        ruleSetReference: 'rules',
      },
      'correct horse battery staple',
    );
    const plaintext = await crypto.decrypt(
      new TextDecoder().decode(artifact.bytes),
      'state',
      'correct horse battery staple',
    );
    const state = await codec.deserializeState(plaintext);

    expect(artifact.filename.endsWith('.ddmstate')).toBe(true);
    expect(state.openTaxLots).toEqual([]);
    expect(Object.hasOwn(state, 'rawRecords')).toBe(false);
  });

  it('downloads with a new Blob and no network transfer', () => {
    const create = vi
      .spyOn(URL, 'createObjectURL')
      .mockReturnValue('blob:synthetic');
    const revoke = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    const click = vi
      .spyOn(HTMLAnchorElement.prototype, 'click')
      .mockImplementation(() => {});
    const bytes = Uint8Array.from([1, 2, 3]);

    downloadPortableArtifact({
      filename: 'synthetic.ddmcase',
      bytes,
      contentSha256: '0'.repeat(64),
      encrypted: true,
      kind: 'case',
    });

    expect(create).toHaveBeenCalledOnce();
    expect(click).toHaveBeenCalledOnce();
    expect(revoke).toHaveBeenCalledWith('blob:synthetic');
    expect([...bytes]).toEqual([1, 2, 3]);
  });
});
