/**
 * Purpose: Verifies RM request assembly, volatile commits, and lifecycle outcomes.
 * Boundaries:
 * - Uses fake APIs and synthetic canonical values with no network or persistence.
 */
import { TestBed } from '@angular/core/testing';
import { firstValueFrom, of, throwError } from 'rxjs';
import { StoredExchangeRateSnapshot } from '../reference-data/reference-data-model';
import { WorkspaceReferenceDataService } from '../reference-data/workspace-reference-data.service';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { RmApiService } from './rm-api.service';
import {
  RM_RULE_SET_VERSION,
  RmCalculationResponse,
  RmRoundedAmount,
  RmRunInput,
} from './rm-model';
import { WorkspaceRmService } from './workspace-rm.service';

describe('WorkspaceRmService', () => {
  const api = { calculate: vi.fn() };
  const referenceData = {
    snapshots: vi.fn((): readonly StoredExchangeRateSnapshot[] => []),
    ensureSnapshots: vi.fn(),
  };
  let store: SessionWorkspaceStore;
  let service: WorkspaceRmService;

  beforeEach(() => {
    vi.clearAllMocks();
    referenceData.snapshots.mockReturnValue([]);
    referenceData.ensureSnapshots.mockImplementation(
      () => of(referenceData.snapshots()),
    );
    api.calculate.mockReturnValue(of(response('complete')));
    TestBed.configureTestingModule({
      providers: [
        WorkspaceRmService,
        { provide: RmApiService, useValue: api },
        {
          provide: WorkspaceReferenceDataService,
          useValue: referenceData,
        },
      ],
    });
    store = TestBed.inject(SessionWorkspaceStore);
    service = TestBed.inject(WorkspaceRmService);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RM_RULE_SET_VERSION,
    });
    store.update((workspace) => ({ ...workspace, state: 'reconciled' }));
  });

  it('builds an identity-free request and commits mapping and controls', async () => {
    referenceData.snapshots.mockReturnValue([snapshot()]);
    await firstValueFrom(service.run(input()));

    const request = api.calculate.mock.calls[0][0];
    expect(request.taxYear).toBe('2025');
    expect(request.ruleSetVersion).toBe(RM_RULE_SET_VERSION);
    expect(request.incomeClassifications).toEqual(input().classifications);
    expect(request.withholdingLinks).toEqual(input().withholdingLinks);
    expect(request).not.toHaveProperty('caseId');
    expect(request.exchangeRates[0]).not.toHaveProperty('requestId');
    expect(store.workspace()?.state).toBe('calculated');
    expect(store.workspace()?.calculationScenarios[0]?.kind).toBe(
      'rm_foreign_capital_income',
    );
    expect(store.workspace()?.formMappings).toContainEqual(
      expect.objectContaining({
        framework: 'RM',
        path: 'RM31.1.8',
        rounded: '3',
      }),
    );
    expect(store.workspace()?.brokerComparisons).toContainEqual(
      expect.objectContaining({
        kind: 'rm_control_comparison',
        authority: 'control_only',
      }),
    );
  });

  it('keeps selective blockers and failed calls out of ready state', async () => {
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
    expect(service.request(input()).ruleSetVersion).toBe(RM_RULE_SET_VERSION);

    store.update((workspace) => ({
      ...workspace,
      ruleSetVersion: 'it-2025-pf2026.0.2.0',
    }));
    expect(() => service.request(input())).toThrow('supported RM release');

    store.clear();
    expect(() => service.request(input())).toThrow(
      'An active workspace is required.',
    );
  });
});

function input(): RmRunInput {
  return {
    classifications: [{
      eventFingerprint: 'a'.repeat(64),
      category: 'foreign_account_interest',
      stateCode: '069',
      rationale: 'Synthetic documented classification.',
      sourceDocumentHash: 'b'.repeat(64),
      sourceLocator: 'synthetic:classification',
    }],
    withholdingLinks: [{
      incomeFingerprint: 'a'.repeat(64),
      withholdingFingerprints: [],
      rationale: 'Synthetic review confirms no withholding.',
      sourceDocumentHash: 'c'.repeat(64),
      sourceLocator: 'synthetic:withholding-review',
    }],
  };
}

function snapshot(): StoredExchangeRateSnapshot {
  return {
    requestId: 'rate.synthetic.rm',
    schemaVersion: '1.0.0',
    snapshotId: `rate.${'f'.repeat(64)}`,
    baseCurrency: 'EUR',
    quoteCurrency: 'USD',
    requestedDate: '2025-01-02',
    effectiveDate: '2025-01-02',
    rate: '1.2',
    sourceId: 'synthetic-official-rate',
    datasetSha256: 'd'.repeat(64),
    fallbackApplied: false,
    fallbackPolicy: 'exact_official_rate',
    manualReason: null,
    ruleSetVersion: RM_RULE_SET_VERSION,
  };
}

function response(
  status: 'complete' | 'partial',
): RmCalculationResponse {
  return {
    schemaVersion: '1.0.0',
    status,
    filingReadiness:
      status === 'complete' ? 'calculation_complete' : 'not_ready',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RM_RULE_SET_VERSION,
    ruleSetManifestSha256: 'e'.repeat(64),
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rm.standard',
      kind: 'rm_foreign_capital_income',
      label: 'Synthetic RM',
      options: {
        temporalCriterion: 'payment_date',
        taxableBase: 'gross_foreign_withholding',
        aggregation: 'type_and_state',
        foreignTaxCredit: 'out_of_scope',
      },
      selected: true,
    },
    operations: [],
    totals: {
      amounts: {
        substituteTax: amount('2.6'),
      },
      groups: [],
      controls: [{
        controlId: 'control.synthetic.rm',
        reportType: '1042_s',
        category: 'foreign_dividend_non_qualified',
        stateCode: '069',
        authority: 'control_only',
        precision: 'whole_euro',
        analyticAmount: '10.2',
        comparableAmount: '10',
        controlAmount: '10',
        difference: '0',
        status: 'match',
        roundingExplanation: 'Synthetic comparison.',
        sourceDocumentHash: 'f'.repeat(64),
        sourceLocator: 'synthetic:control',
      }],
      authority: 'canonical_analytic_events',
    },
    blockers:
      status === 'partial'
        ? [{ code: 'RM_INCOME_CLASSIFICATION_UNSUPPORTED', reference: 'a'.repeat(64) }]
        : [],
    calculationSemanticHash: '1'.repeat(64),
    formMapping: {
      schemaVersion: '1.0.0',
      mappingVersion: 'redditi-pf-2026.rm.1.0.0',
      model: 'RedditiPf2026',
      framework: 'RM',
      section: 'II-A',
      rows: [{
        rowId: 'RM31.1',
        formLine: 'RM31',
        typeCode: 'G',
        stateCode: '069',
        category: 'foreign_account_interest',
        ratePercent: '26',
        sourceGroupKeys: ['foreign_account_interest|069'],
        fields: [{
          path: 'RM31.1.8',
          analytic: '2.6',
          rounded: '3',
          scale: '0',
          method: 'half_up',
          sourceTotal: 'substituteTax',
        }],
      }],
    },
    semanticHash: '2'.repeat(64),
  };
}

function amount(value: string): RmRoundedAmount {
  return {
    analytic: value,
    rounded: value,
    scale: '2',
    method: 'half_up' as const,
  };
}
