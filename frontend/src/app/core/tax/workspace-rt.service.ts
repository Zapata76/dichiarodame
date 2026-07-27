/**
 * Purpose: Builds and commits one governed RT run in the volatile workspace.
 * Responsibilities:
 * - Bind the explicit release, opening basis, snapshots, evidence, and result lineage.
 * Boundaries:
 * - Contains no visual logic, browser persistence, broker parsing, or tax algorithm.
 */
import { Injectable, inject } from '@angular/core';
import { Observable, catchError, switchMap, tap, throwError } from 'rxjs';
import { openingLotBasis } from '../reconciliation/opening-lot-basis';
import {
  ExchangeRateSnapshot,
  StoredExchangeRateSnapshot,
} from '../reference-data/reference-data-model';
import { WorkspaceReferenceDataService } from '../reference-data/workspace-reference-data.service';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import {
  SessionWorkspace,
  WorkspaceRecord,
} from '../workspace/workspace-model';
import { RtApiService } from './rt-api.service';
import {
  RT_RULE_SET_VERSION,
  RtCalculationRequest,
  RtCalculationResponse,
  RtRealizedComparison,
  RtRunInput,
} from './rt-model';

@Injectable({ providedIn: 'root' })
export class WorkspaceRtService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(RtApiService);
  private readonly referenceData = inject(WorkspaceReferenceDataService);

  run(input: RtRunInput): Observable<RtCalculationResponse> {
    return this.referenceData.ensureSnapshots(RT_RULE_SET_VERSION).pipe(
      switchMap((snapshots) => {
        const request = this.request(input, snapshots);
        this.store.transition('calculating', 'rt_calculation_started');
        return this.api.calculate(request).pipe(
          tap((response) => this.commit(response)),
        );
      }),
      catchError((error: unknown) => {
        const state = this.store.workspace()?.state;
        if (state === 'calculating') {
          this.store.transition('blocked', 'rt_calculation_failed');
        }
        return throwError(() => error);
      }),
    );
  }

  request(
    input: RtRunInput,
    snapshots: readonly StoredExchangeRateSnapshot[] = this.referenceData
      .snapshots()
      .filter((item) => item.ruleSetVersion === RT_RULE_SET_VERSION),
  ): RtCalculationRequest {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    assertSupportedWorkspace(workspace);
    return {
      schemaVersion: '1.0.0',
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RT_RULE_SET_VERSION,
      scenario: scenario(),
      events: workspace.canonicalEvents,
      openingLots: openingLotBasis(workspace),
      adjustments: workspace.adjustments,
      instruments: workspace.instruments,
      exchangeRates: snapshots.map(toRateSnapshot),
      instrumentClassifications: input.classifications,
      priorLosses: input.priorLosses,
      realizedComparisons:
        input.realizedComparisons ?? comparisons(workspace.brokerComparisons),
    };
  }

  private commit(response: RtCalculationResponse): void {
    this.store.update(
      (workspace) => ({
        ...workspace,
        calculationScenarios: [
          ...workspace.calculationScenarios.filter(
            (item) => item.kind !== 'rt_ordinary_equity',
          ),
          response.scenario,
        ],
        taxDeterminations: [
          ...workspace.taxDeterminations.filter(
            (item) =>
              item.determinationType !== 'rt_ordinary_equity_disposal',
          ),
          ...response.operations.map((operation) => operation.determination),
        ],
        formMappings: [
          ...workspace.formMappings.filter(
            (record) => record['framework'] !== 'RT',
          ),
          ...formRecords(response),
        ],
      }),
      'rt_results_committed',
      response.semanticHash,
    );
    this.store.transition(
      response.status === 'complete' ? 'calculated' : 'blocked',
      response.status === 'complete'
        ? 'rt_calculation_complete'
        : 'rt_selective_blockers',
    );
  }
}

function assertSupportedWorkspace(workspace: SessionWorkspace): void {
  if (
    workspace.taxYear !== '2025' ||
    workspace.formYear !== '2026' ||
    ![
      RT_RULE_SET_VERSION,
      'it-2025-pf2026.0.3.0',
      'it-2025-pf2026.0.4.0',
    ].includes(workspace.ruleSetVersion)
  ) {
    throw new Error('The workspace does not select the supported RT release.');
  }
  if (!['reconciled', 'calculated', 'exported'].includes(workspace.state)) {
    throw new Error('RT calculation requires a reconciled workspace.');
  }
}

function scenario(): RtCalculationRequest['scenario'] {
  return {
    schemaVersion: '1.0.0',
    scenarioId: 'scenario.rt.standard',
    kind: 'rt_ordinary_equity',
    label: '2025 ordinary non-qualified equity',
    options: {
      costMethod: 'newest_first',
      proceedsDate: 'trade_date',
      costDate: 'acquisition_date',
    },
    selected: true,
  };
}

function comparisons(
  records: readonly WorkspaceRecord[],
): readonly RtRealizedComparison[] {
  return records
    .filter((record) => record['kind'] === 'rt_realized_control')
    .map((record) => ({
      disposalFingerprint: text(record, 'disposalFingerprint'),
      realizedResult: {
        amount: text(record, 'amount'),
        currency: 'EUR',
      },
      sourceDocumentHash: text(record, 'sourceDocumentHash'),
      sourceLocator: text(record, 'sourceLocator'),
    }));
}

function toRateSnapshot(
  stored: ReturnType<WorkspaceReferenceDataService['snapshots']>[number],
): ExchangeRateSnapshot {
  return {
    schemaVersion: stored.schemaVersion,
    snapshotId: stored.snapshotId,
    baseCurrency: stored.baseCurrency,
    quoteCurrency: stored.quoteCurrency,
    requestedDate: stored.requestedDate,
    effectiveDate: stored.effectiveDate,
    rate: stored.rate,
    sourceId: stored.sourceId,
    datasetSha256: stored.datasetSha256,
    fallbackApplied: stored.fallbackApplied,
    fallbackPolicy: stored.fallbackPolicy,
    manualReason: stored.manualReason,
    ruleSetVersion: stored.ruleSetVersion,
  };
}

function formRecords(
  response: RtCalculationResponse,
): readonly WorkspaceRecord[] {
  return [
    {
      kind: 'form_mapping',
      framework: 'RT',
      mappingVersion: response.formMapping.mappingVersion,
      model: response.formMapping.model,
      section: response.formMapping.section,
      semanticHash: response.semanticHash,
    },
    ...response.formMapping.fields.map(
      (field): WorkspaceRecord => ({
        kind: 'form_mapping_field',
        framework: 'RT',
        mappingVersion: response.formMapping.mappingVersion,
        path: field.path,
        analytic: field.analytic,
        rounded: field.rounded,
        scale: field.scale,
        method: field.method,
        sourceTotal: field.sourceTotal,
      }),
    ),
  ];
}

function text(record: WorkspaceRecord, field: string): string {
  const value = record[field];
  if (typeof value !== 'string' || value === '') {
    throw new Error(`Invalid broker comparison field: ${field}.`);
  }
  return value;
}
