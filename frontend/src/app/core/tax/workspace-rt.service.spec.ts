/**
 * Purpose: Verifies RT request assembly, volatile commits, and lifecycle outcomes.
 * Boundaries:
 * - Uses fake APIs and synthetic canonical values with no network or persistence.
 */
import { TestBed } from '@angular/core/testing';
import { firstValueFrom, of, throwError } from 'rxjs';
import { StoredExchangeRateSnapshot } from '../reference-data/reference-data-model';
import { WorkspaceReferenceDataService } from '../reference-data/workspace-reference-data.service';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { RtApiService } from './rt-api.service';
import {
  RT_RULE_SET_VERSION,
  RtCalculationResponse,
  RtRunInput,
} from './rt-model';
import { WorkspaceRtService } from './workspace-rt.service';

describe('WorkspaceRtService', () => {
  const api = { calculate: vi.fn() };
  const referenceData = {
    snapshots: vi.fn((): readonly StoredExchangeRateSnapshot[] => []),
    ensureSnapshots: vi.fn(),
  };
  let store: SessionWorkspaceStore;
  let service: WorkspaceRtService;

  beforeEach(() => {
    vi.clearAllMocks();
    referenceData.snapshots.mockReturnValue([]);
    referenceData.ensureSnapshots.mockImplementation(
      () => of(referenceData.snapshots()),
    );
    api.calculate.mockReturnValue(of(response('complete')));
    TestBed.configureTestingModule({
      providers: [
        WorkspaceRtService,
        { provide: RtApiService, useValue: api },
        {
          provide: WorkspaceReferenceDataService,
          useValue: referenceData,
        },
      ],
    });
    store = TestBed.inject(SessionWorkspaceStore);
    service = TestBed.inject(WorkspaceRtService);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RT_RULE_SET_VERSION,
    });
    store.update((workspace) => ({ ...workspace, state: 'reconciled' }));
  });

  it('builds an identity-free request and commits the complete result', async () => {
    referenceData.snapshots.mockReturnValue([
      {
        requestId: 'rate.synthetic.rt',
        schemaVersion: '1.0.0',
        snapshotId: `rate.${'f'.repeat(64)}`,
        baseCurrency: 'EUR',
        quoteCurrency: 'USD',
        requestedDate: '2025-01-02',
        effectiveDate: '2025-01-02',
        rate: '1.2',
        sourceId: 'synthetic-official-rate',
        datasetSha256: 'a'.repeat(64),
        fallbackApplied: false,
        fallbackPolicy: 'exact_official_rate',
        manualReason: null,
        ruleSetVersion: RT_RULE_SET_VERSION,
      },
    ]);
    store.update((workspace) => ({
      ...workspace,
      brokerComparisons: [
        {
          kind: 'rt_realized_control',
          disposalFingerprint: 'a'.repeat(64),
          amount: '10',
          sourceDocumentHash: 'b'.repeat(64),
          sourceLocator: 'synthetic:broker-control',
        },
      ],
    }));
    await firstValueFrom(service.run(input()));

    const request = api.calculate.mock.calls[0][0];
    expect(request.taxYear).toBe('2025');
    expect(request.ruleSetVersion).toBe(RT_RULE_SET_VERSION);
    expect(request.instrumentClassifications).toEqual(
      input().classifications,
    );
    expect(request).not.toHaveProperty('caseId');
    expect(request.exchangeRates[0]).not.toHaveProperty('requestId');
    expect(request.realizedComparisons[0]).toEqual(
      expect.objectContaining({
        disposalFingerprint: 'a'.repeat(64),
        realizedResult: { amount: '10', currency: 'EUR' },
      }),
    );
    expect(store.workspace()?.state).toBe('calculated');
    expect(store.workspace()?.calculationScenarios[0]?.kind).toBe(
      'rt_ordinary_equity',
    );
    expect(store.workspace()?.formMappings).toContainEqual(
      expect.objectContaining({
        framework: 'RT',
        path: 'RT73',
        rounded: '5',
      }),
    );
  });

  it('keeps selective blockers and failed calls out of filing-ready state', async () => {
    api.calculate.mockReturnValueOnce(of(response('partial')));
    await firstValueFrom(service.run(input()));
    expect(store.workspace()?.state).toBe('blocked');

    store.transition('needs_review');
    store.transition('reconciled');
    api.calculate.mockReturnValueOnce(
      throwError(() => new Error('synthetic local failure')),
    );
    await expect(firstValueFrom(service.run(input()))).rejects.toThrow();
    expect(store.workspace()?.state).toBe('blocked');
  });

  it('requires the exact release and a reconciled workspace', () => {
    store.update((workspace) => ({
      ...workspace,
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    }));
    expect(service.request(input()).ruleSetVersion).toBe(RT_RULE_SET_VERSION);

    store.update((workspace) => ({
      ...workspace,
      ruleSetVersion: 'it-2025-pf2026.0.1.0',
    }));
    expect(() => service.request(input())).toThrow(
      'supported RT release',
    );

    store.clear();
    expect(() => service.request(input())).toThrow(
      'An active workspace is required.',
    );
  });

  it('lets an explicit comparison list override stored controls', () => {
    const request = service.request({
      ...input(),
      realizedComparisons: [],
    });
    expect(request.realizedComparisons).toEqual([]);

    store.update((workspace) => ({
      ...workspace,
      brokerComparisons: [{ kind: 'rt_realized_control' }],
    }));
    expect(() => service.request(input())).toThrow(
      'Invalid broker comparison field',
    );
  });
});

function input(): RtRunInput {
  return {
    classifications: [
      {
        instrumentId: 'instrument.synthetic',
        category: 'ordinary_equity_non_qualified',
        rationale: 'Synthetic documented classification.',
        sourceDocumentHash: 'a'.repeat(64),
        sourceLocator: 'synthetic:classification',
      },
    ],
    priorLosses: [],
  };
}

function response(
  status: 'complete' | 'partial',
): RtCalculationResponse {
  return {
    schemaVersion: '1.0.0',
    status,
    filingReadiness:
      status === 'complete' ? 'calculation_complete' : 'not_ready',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RT_RULE_SET_VERSION,
    ruleSetManifestSha256: 'b'.repeat(64),
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rt.standard',
      kind: 'rt_ordinary_equity',
      label: 'Synthetic RT',
      options: {
        costMethod: 'newest_first',
        proceedsDate: 'trade_date',
        costDate: 'acquisition_date',
      },
      selected: true,
    },
    operations: [],
    totals: {
      amounts: {
        substituteTax: {
          analytic: '4.68',
          rounded: '4.68',
          scale: '2',
          method: 'half_up',
        },
      },
      lossApplications: [],
    },
    residualLots: [],
    blockers:
      status === 'partial'
        ? [{ code: 'RT_INSTRUMENT_UNSUPPORTED', reference: 'c'.repeat(64) }]
        : [],
    calculationSemanticHash: 'd'.repeat(64),
    formMapping: {
      schemaVersion: '1.0.0',
      mappingVersion: 'redditi-pf-2026.rt.1.0.0',
      model: 'RedditiPf2026',
      framework: 'RT',
      section: 'II-A/II-B',
      fields: [
        {
          path: 'RT73',
          analytic: '4.68',
          rounded: '5',
          scale: '0',
          method: 'half_up',
          sourceTotal: 'substituteTax',
        },
      ],
    },
    semanticHash: 'e'.repeat(64),
  };
}
