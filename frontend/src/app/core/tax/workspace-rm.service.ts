/**
 * Purpose: Builds and commits one governed RM run in the volatile workspace.
 * Responsibilities:
 * - Bind explicit classifications, withholding evidence, controls, snapshots, and lineage.
 * Boundaries:
 * - Contains no visual logic, browser persistence, broker parsing, or tax algorithm.
 */
import { Injectable, inject } from '@angular/core';
import { Observable, catchError, switchMap, tap, throwError } from 'rxjs';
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
import { RmApiService } from './rm-api.service';
import {
  RM_RULE_SET_VERSION,
  RmCalculationRequest,
  RmCalculationResponse,
  RmRunInput,
} from './rm-model';

@Injectable({ providedIn: 'root' })
export class WorkspaceRmService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(RmApiService);
  private readonly referenceData = inject(WorkspaceReferenceDataService);

  run(input: RmRunInput): Observable<RmCalculationResponse> {
    return this.referenceData.ensureSnapshots(RM_RULE_SET_VERSION).pipe(
      switchMap((snapshots) => {
        const request = this.request(input, snapshots);
        this.store.transition('calculating', 'rm_calculation_started');
        return this.api.calculate(request).pipe(
          tap((response) => this.commit(response)),
        );
      }),
      catchError((error: unknown) => {
        const state = this.store.workspace()?.state;
        if (state === 'calculating') {
          this.store.transition('blocked', 'rm_calculation_failed');
        }
        return throwError(() => error);
      }),
    );
  }

  request(
    input: RmRunInput,
    snapshots: readonly StoredExchangeRateSnapshot[] = this.referenceData
      .snapshots()
      .filter((item) => item.ruleSetVersion === RM_RULE_SET_VERSION),
  ): RmCalculationRequest {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    assertSupportedWorkspace(workspace);
    return {
      schemaVersion: '1.0.0',
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RM_RULE_SET_VERSION,
      scenario: scenario(),
      events: workspace.canonicalEvents,
      exchangeRates: snapshots.map(toRateSnapshot),
      incomeClassifications: input.classifications,
      withholdingLinks: input.withholdingLinks,
      controlReports: input.controlReports ?? [],
    };
  }

  private commit(response: RmCalculationResponse): void {
    this.store.update(
      (workspace) => ({
        ...workspace,
        calculationScenarios: [
          ...workspace.calculationScenarios.filter(
            (item) => item.kind !== 'rm_foreign_capital_income',
          ),
          response.scenario,
        ],
        taxDeterminations: [
          ...workspace.taxDeterminations.filter(
            (item) =>
              item.determinationType !== 'rm_foreign_capital_income',
          ),
          ...response.operations.map((operation) => operation.determination),
        ],
        formMappings: [
          ...workspace.formMappings.filter(
            (record) => record['framework'] !== 'RM',
          ),
          ...formRecords(response),
        ],
        brokerComparisons: [
          ...workspace.brokerComparisons.filter(
            (record) => record['kind'] !== 'rm_control_comparison',
          ),
          ...controlRecords(response),
        ],
      }),
      'rm_results_committed',
      response.semanticHash,
    );
    this.store.transition(
      response.status === 'complete' ? 'calculated' : 'blocked',
      response.status === 'complete'
        ? 'rm_calculation_complete'
        : 'rm_selective_blockers',
    );
  }
}

function assertSupportedWorkspace(workspace: SessionWorkspace): void {
  if (
    workspace.taxYear !== '2025' ||
    workspace.formYear !== '2026' ||
    ![
      RM_RULE_SET_VERSION,
      'it-2025-pf2026.0.4.0',
    ].includes(workspace.ruleSetVersion)
  ) {
    throw new Error('The workspace does not select the supported RM release.');
  }
  if (!['reconciled', 'calculated', 'exported'].includes(workspace.state)) {
    throw new Error('RM calculation requires a reconciled workspace.');
  }
}

function scenario(): RmCalculationRequest['scenario'] {
  return {
    schemaVersion: '1.0.0',
    scenarioId: 'scenario.rm.standard',
    kind: 'rm_foreign_capital_income',
    label: '2025 foreign capital income',
    options: {
      temporalCriterion: 'payment_date',
      taxableBase: 'gross_foreign_withholding',
      aggregation: 'type_and_state',
      foreignTaxCredit: 'out_of_scope',
    },
    selected: true,
  };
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
  response: RmCalculationResponse,
): readonly WorkspaceRecord[] {
  return [
    {
      kind: 'form_mapping',
      framework: 'RM',
      mappingVersion: response.formMapping.mappingVersion,
      model: response.formMapping.model,
      section: response.formMapping.section,
      semanticHash: response.semanticHash,
    },
    ...response.formMapping.rows.flatMap(
      (row): readonly WorkspaceRecord[] => [
        {
          kind: 'form_mapping_row',
          framework: 'RM',
          rowId: row.rowId,
          formLine: row.formLine,
          typeCode: row.typeCode,
          stateCode: row.stateCode,
          category: row.category,
          ratePercent: row.ratePercent,
        },
        ...row.fields.map(
          (field): WorkspaceRecord => ({
            kind: 'form_mapping_field',
            framework: 'RM',
            mappingVersion: response.formMapping.mappingVersion,
            path: field.path,
            analytic: field.analytic,
            rounded: field.rounded,
            scale: field.scale,
            method: field.method,
            sourceTotal: field.sourceTotal,
          }),
        ),
      ],
    ),
  ];
}

function controlRecords(
  response: RmCalculationResponse,
): readonly WorkspaceRecord[] {
  return response.totals.controls.map(
    (control): WorkspaceRecord => ({
      kind: 'rm_control_comparison',
      controlId: control.controlId,
      reportType: control.reportType,
      category: control.category,
      stateCode: control.stateCode,
      authority: control.authority,
      analyticAmount: control.analyticAmount,
      controlAmount: control.controlAmount,
      difference: control.difference,
      status: control.status,
    }),
  );
}
