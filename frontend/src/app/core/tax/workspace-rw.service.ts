/**
 * Purpose: Commits governed RW scenario comparison and confirmed mapping to volatile state.
 * Responsibilities:
 * - Keep independent scenario evidence, explicit confirmation, and output lineage together.
 * Boundaries:
 * - Contains no visual logic, persistence, broker parsing, or tax algorithm.
 */
import { Injectable, inject } from '@angular/core';
import { Observable, tap } from 'rxjs';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import {
  SessionWorkspace,
  WorkspaceRecord,
} from '../workspace/workspace-model';
import { RwApiService } from './rw-api.service';
import {
  RW_RULE_SET_VERSION,
  RwCalculationRequest,
  RwCalculationResponse,
} from './rw-model';

@Injectable({ providedIn: 'root' })
export class WorkspaceRwService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(RwApiService);

  run(request: RwCalculationRequest): Observable<RwCalculationResponse> {
    const workspace = this.requireSupportedWorkspace();
    if (
      request.taxYear !== workspace.taxYear ||
      request.formYear !== workspace.formYear ||
      request.ruleSetVersion !== RW_RULE_SET_VERSION
    ) {
      throw new Error('RW request does not match the active workspace.');
    }
    if (workspace.state === 'blocked') {
      this.store.transition('needs_review', 'rw_selection_supplied');
      this.store.transition('reconciled', 'rw_comparison_reopened');
    }
    this.store.transition('calculating', 'rw_calculation_started');
    return this.api.calculate(request).pipe(
      tap({
        next: (response) => this.commit(response),
        error: () => this.store.transition('blocked', 'rw_calculation_failed'),
      }),
    );
  }

  private commit(response: RwCalculationResponse): void {
    const scenario = response.scenarioSelection;
    this.store.update(
      (workspace) => ({
        ...workspace,
        calculationScenarios: [
          ...workspace.calculationScenarios.filter(
            (item) => item.kind !== 'rw_monitoring_aggregation',
          ),
          ...(scenario === null
            ? []
            : [{
                schemaVersion: '1.0.0' as const,
                scenarioId: scenario.scenarioId,
                kind: 'rw_monitoring_aggregation',
                label: scenario.scenarioId,
                options: {
                  rationale: scenario.rationale,
                  sourceDocumentHash: scenario.sourceDocumentHash,
                  sourceLocator: scenario.sourceLocator,
                },
                selected: scenario.confirmed,
              }]),
        ],
        formMappings: [
          ...workspace.formMappings.filter(
            (record) => record['framework'] !== 'RW',
          ),
          ...formRecords(response),
        ],
        brokerComparisons: [
          ...workspace.brokerComparisons.filter(
            (record) => record['kind'] !== 'rw_scenario_comparison',
          ),
          ...comparisonRecords(response),
        ],
      }),
      'rw_results_committed',
      response.semanticHash,
    );
    this.store.transition(
      response.status === 'complete' ? 'calculated' : 'blocked',
      response.status === 'complete'
        ? 'rw_calculation_complete'
        : 'rw_scenario_confirmation_required',
    );
  }

  private requireSupportedWorkspace(): SessionWorkspace {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    if (
      workspace.taxYear !== '2025' ||
      workspace.formYear !== '2026' ||
      workspace.ruleSetVersion !== RW_RULE_SET_VERSION
    ) {
      throw new Error('The workspace does not select the supported RW release.');
    }
    const canResumeSelection =
      workspace.state === 'blocked' &&
      workspace.brokerComparisons.some(
        (record) => record['kind'] === 'rw_scenario_comparison',
      );
    if (
      !['reconciled', 'calculated', 'exported'].includes(workspace.state) &&
      !canResumeSelection
    ) {
      throw new Error('RW calculation requires a reconciled workspace.');
    }
    return workspace;
  }
}

function formRecords(
  response: RwCalculationResponse,
): readonly WorkspaceRecord[] {
  if (
    response.status !== 'complete' ||
    response.scenarioSelection === null ||
    response.selectedScenarioId === null
  ) {
    return [];
  }
  return [
    {
      kind: 'form_mapping',
      framework: 'RW',
      mappingVersion: response.formMapping.mappingVersion,
      model: response.formMapping.model,
      section: response.formMapping.section,
      scenarioId: response.selectedScenarioId,
      semanticHash: response.semanticHash,
    },
    {
      kind: 'rw_scenario_selection',
      framework: 'RW',
      scenarioId: response.selectedScenarioId,
      confirmed: response.scenarioSelection.confirmed,
      rationale: response.scenarioSelection.rationale,
      sourceDocumentHash: response.scenarioSelection.sourceDocumentHash,
      sourceLocator: response.scenarioSelection.sourceLocator,
    },
    ...response.formMapping.rows.flatMap((row) =>
      row.fields.map(
        (field): WorkspaceRecord => ({
          kind: 'form_mapping_field',
          framework: 'RW',
          mappingVersion: response.formMapping.mappingVersion,
          rowId: row.rowId,
          path: field.path,
          analytic: field.analytic,
          rounded: field.rounded,
          scale: field.scale,
          method: field.method,
          source: field.source,
        }),
      ),
    ),
    ...response.formMapping.totals.map(
      (field): WorkspaceRecord => ({
        kind: 'form_mapping_field',
        framework: 'RW',
        mappingVersion: response.formMapping.mappingVersion,
        rowId: 'totals',
        path: field.path,
        analytic: field.analytic,
        rounded: field.rounded,
        scale: field.scale,
        method: field.method,
        source: field.source,
      }),
    ),
  ];
}

function comparisonRecords(
  response: RwCalculationResponse,
): readonly WorkspaceRecord[] {
  return response.comparisons.map(
    (comparison): WorkspaceRecord => ({
      kind: 'rw_scenario_comparison',
      scenarioId: comparison.scenarioId,
      available: comparison.available,
      rowCount: comparison.rowCount,
      rowCountDifference: comparison.rowCountDifference,
      initialValueDifference: comparison.initialValueDifference,
      finalValueDifference: comparison.finalValueDifference,
      ivafeDifference: comparison.ivafeDifference,
      explanation: comparison.explanation,
      status: comparison.available ? 'match' : 'unavailable',
    }),
  );
}
