/**
 * Purpose: Verifies explicit workspace binding, idempotent snapshot commit, and manual removal.
 * Boundaries:
 * - Uses a fake API and the volatile in-memory store only.
 */
import { TestBed } from '@angular/core/testing';
import { firstValueFrom, of } from 'rxjs';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { ReferenceDataApiService } from './reference-data-api.service';
import { ReferenceRateResponse } from './reference-data-model';
import {
  ResolveWorkspaceRateInput,
  WorkspaceReferenceDataService,
} from './workspace-reference-data.service';

describe('WorkspaceReferenceDataService', () => {
  const api = { resolve: vi.fn() };

  beforeEach(() => {
    vi.clearAllMocks();
    api.resolve.mockReturnValue(of(response('official')));
    TestBed.configureTestingModule({
      providers: [
        WorkspaceReferenceDataService,
        { provide: ReferenceDataApiService, useValue: api },
      ],
    });
  });

  it('requires a volatile workspace', () => {
    const service = TestBed.inject(WorkspaceReferenceDataService);
    expect(() => service.resolve(input())).toThrowError(
      'An active workspace is required.',
    );
  });

  it('binds explicit workspace years and replaces the same request id', () => {
    const store = workspace();
    const service = TestBed.inject(WorkspaceReferenceDataService);

    service.resolve(input()).subscribe();
    service.resolve(input()).subscribe();

    expect(api.resolve).toHaveBeenLastCalledWith({
      schemaVersion: '1.0.0',
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.1.0',
      requests: [input()],
    });
    expect(store.workspace()?.exchangeRates).toHaveLength(1);
    expect(service.snapshots()[0]?.effectiveDate).toBe('2025-01-03');
  });

  it('keeps blocked requests out and removes only manual snapshots', () => {
    const store = workspace();
    const service = TestBed.inject(WorkspaceReferenceDataService);
    api.resolve.mockReturnValueOnce(of(blockedResponse()));
    service.resolve(input()).subscribe();
    expect(store.workspace()?.exchangeRates).toEqual([]);

    api.resolve.mockReturnValueOnce(of(response('manual')));
    service.resolve(input()).subscribe();
    const snapshot = service.snapshots()[0];
    expect(snapshot?.manualReason).toContain('Synthetic');
    service.removeManual(snapshot!.snapshotId);
    expect(store.workspace()?.exchangeRates).toEqual([]);
    expect(() => service.removeManual('missing')).toThrowError();
  });

  it('resolves and retains the same public evidence for a specific tax release', async () => {
    const store = workspace();
    const service = TestBed.inject(WorkspaceReferenceDataService);
    service.resolve(input()).subscribe();
    api.resolve.mockImplementationOnce(
      (request: { readonly ruleSetVersion: string }) =>
        of(response('official', request.ruleSetVersion)),
    );

    const snapshots = await firstValueFrom(
      service.ensureSnapshots('it-2025-pf2026.0.2.0'),
    );

    expect(snapshots).toHaveLength(1);
    expect(snapshots[0]?.ruleSetVersion).toBe('it-2025-pf2026.0.2.0');
    expect(store.workspace()?.exchangeRates).toHaveLength(2);
    expect(api.resolve).toHaveBeenLastCalledWith(
      expect.objectContaining({
        ruleSetVersion: 'it-2025-pf2026.0.2.0',
        requests: [input()],
      }),
    );
  });

  it('rejects corrupted scalar snapshots loaded into the workspace', () => {
    const store = workspace();
    const service = TestBed.inject(WorkspaceReferenceDataService);
    service.resolve(input()).subscribe();
    const valid = store.workspace()!.exchangeRates[0]!;

    replaceSnapshot(store, { ...valid, schemaVersion: '2.0.0' });
    expect(() => service.snapshots()).toThrowError(
      'Unsupported exchange-rate snapshot version.',
    );

    replaceSnapshot(store, { ...valid, rate: null });
    expect(() => service.snapshots()).toThrowError(
      'Invalid exchange-rate snapshot field: rate.',
    );

    replaceSnapshot(store, { ...valid, datasetSha256: false });
    expect(() => service.snapshots()).toThrowError(
      'Invalid nullable snapshot field: datasetSha256.',
    );

    replaceSnapshot(store, { ...valid, fallbackApplied: 'yes' });
    expect(() => service.snapshots()).toThrowError(
      'Invalid exchange-rate snapshot flag: fallbackApplied.',
    );
  });
});

function workspace(): SessionWorkspaceStore {
  const store = TestBed.inject(SessionWorkspaceStore);
  store.create({
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: 'it-2025-pf2026.0.1.0',
  });
  return store;
}

function input(): ResolveWorkspaceRateInput {
  return {
    requestId: 'rate.2025-01-04.EUR.USD',
    date: '2025-01-04',
    baseCurrency: 'EUR',
    quoteCurrency: 'USD',
    manualAdjustment: null,
  } as const;
}

function response(
  kind: 'official' | 'manual',
  ruleSetVersion = 'it-2025-pf2026.0.1.0',
): ReferenceRateResponse {
  const manual = kind === 'manual';
  return {
    schemaVersion: '1.0.0',
    status: 'complete',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion,
    ruleSetManifestSha256: 'a'.repeat(64),
    results: [
      {
        requestId: input().requestId,
        status: 'resolved',
        snapshot: {
          schemaVersion: '1.0.0',
          snapshotId: `rate.${(manual ? 'c' : 'b').repeat(64)}`,
          baseCurrency: 'EUR',
          quoteCurrency: 'USD',
          requestedDate: '2025-01-04',
          effectiveDate: manual ? '2025-01-04' : '2025-01-03',
          rate: manual ? '1.04' : '1.03',
          sourceId: manual
            ? 'manual-adjustment'
            : 'bank-italy-rates-api-v1',
          datasetSha256: manual ? null : 'd'.repeat(64),
          fallbackApplied: true,
          fallbackPolicy: manual
            ? 'manual_adjustment'
            : 'previous_official_rate',
          manualReason: manual ? 'Synthetic explicit reason.' : null,
          ruleSetVersion,
        },
        finding: null,
      },
    ],
  };
}

function blockedResponse(): ReferenceRateResponse {
  return {
    ...response('official'),
    status: 'blocked',
    results: [
      {
        requestId: input().requestId,
        status: 'blocked',
        snapshot: null,
        finding: {
          code: 'REFERENCE_RATE_NOT_AVAILABLE',
          message: 'No rate.',
        },
      },
    ],
  };
}

function replaceSnapshot(
  store: SessionWorkspaceStore,
  snapshot: Readonly<Record<string, string | boolean | null>>,
): void {
  store.update((current) => ({ ...current, exchangeRates: [snapshot] }));
}
