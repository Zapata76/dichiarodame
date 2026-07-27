/**
 * Purpose: Derives an honest guided-workflow and dossier status from volatile evidence.
 * Boundaries:
 * - Never mutates the workspace, infers tax treatment, or contacts the backend.
 */
import { Injectable } from '@angular/core';
import { SessionWorkspace } from '../workspace/workspace-model';
import {
  DossierReadiness,
  WorkflowIssue,
  WorkflowStep,
} from './export-model';

@Injectable({ providedIn: 'root' })
export class WorkspaceReadinessService {
  evaluate(
    workspace: SessionWorkspace,
    finalizationConfirmed = false,
  ): DossierReadiness {
    return evaluateWorkspace(workspace, finalizationConfirmed);
  }
}

export function evaluateWorkspace(
  workspace: SessionWorkspace,
  finalizationConfirmed = false,
): DossierReadiness {
  const documents = documentIssues(workspace);
  const blockers = [
    ...statusIssues(workspace),
    ...reconciliationIssues(workspace, 'blocked'),
  ];
  const reviews = [
    ...documents,
    ...reconciliationIssues(workspace, 'needs_review'),
    ...mappingIssues(workspace),
    ...comparisonIssues(workspace),
  ];
  const warnings = warningIssues(workspace);
  const eligible = blockers.length === 0 && reviews.length === 0;
  const finalized =
    finalizationConfirmed ||
    workspace.workspaceAudit.some((entry) => entry.action === 'dossier_finalized');
  const status = blockers.length > 0
    ? 'BLOCKED'
    : reviews.length > 0
      ? 'REVIEW'
      : finalized
        ? 'FINALIZED'
        : 'DRAFT';
  return {
    status,
    eligibleForFinalization: eligible,
    blockers,
    reviews,
    warnings,
    steps: workflowSteps(workspace, documents, blockers),
  };
}

function statusIssues(workspace: SessionWorkspace): readonly WorkflowIssue[] {
  const issues: WorkflowIssue[] = [];
  for (const record of workspace.rawRecords) {
    if (record.status === 'unsupported' || record.status === 'blocked') {
      issues.push(issue('SOURCE_RECORD_BLOCKED', record.recordId));
    }
  }
  for (const event of workspace.canonicalEvents) {
    if (event.status === 'unsupported' || event.status === 'blocked') {
      issues.push(issue('CANONICAL_EVENT_BLOCKED', event.fingerprint));
    }
  }
  for (const determination of workspace.taxDeterminations) {
    if (
      determination.status === 'unsupported' ||
      determination.status === 'blocked'
    ) {
      issues.push(issue('TAX_DETERMINATION_BLOCKED', determination.determinationId));
    }
  }
  if (workspace.state === 'blocked') {
    issues.push(issue('WORKSPACE_BLOCKED', workspace.state));
  }
  return uniqueIssues(issues);
}

function documentIssues(workspace: SessionWorkspace): readonly WorkflowIssue[] {
  const roles = new Set(workspace.sourceDocumentRefs.map((item) => item.role));
  const recordTypes = new Set(workspace.rawRecords.map((item) => item.recordType));
  const issues: WorkflowIssue[] = [];
  if (!roles.has('activity')) {
    issues.push(issue('DOCUMENT_REQUIRED', 'activity'));
  }
  if (!roles.has('positions') && !recordTypes.has('OpenPositions')) {
    issues.push(issue('DOCUMENT_REQUIRED', 'positions'));
  }
  return issues;
}

function reconciliationIssues(
  workspace: SessionWorkspace,
  expected: 'blocked' | 'needs_review',
): readonly WorkflowIssue[] {
  return workspace.reconciliation
    .filter((record) => record['status'] === expected)
    .map((record, index) =>
      issue(
        expected === 'blocked'
          ? 'RECONCILIATION_BLOCKED'
          : 'RECONCILIATION_REVIEW_REQUIRED',
        String(record['kind'] ?? index),
      ),
    );
}

function mappingIssues(workspace: SessionWorkspace): readonly WorkflowIssue[] {
  const frameworks = new Set(
    workspace.formMappings
      .map((record) => record['framework'])
      .filter((value): value is string => typeof value === 'string'),
  );
  const issues = ['RT', 'RM', 'RW']
    .filter((framework) => !frameworks.has(framework))
    .map((framework) => issue('FORM_MAPPING_REQUIRED', framework));
  const rwConfirmed = workspace.formMappings.some(
    (record) =>
      record['kind'] === 'rw_scenario_selection' &&
      record['confirmed'] === true,
  );
  if (frameworks.has('RW') && !rwConfirmed) {
    issues.push(issue('RW_SCENARIO_CONFIRMATION_REQUIRED', 'RW'));
  }
  if (!['calculated', 'exported'].includes(workspace.state)) {
    issues.push(issue('CALCULATION_REVIEW_REQUIRED', workspace.state));
  }
  return issues;
}

function comparisonIssues(workspace: SessionWorkspace): readonly WorkflowIssue[] {
  return workspace.brokerComparisons
    .filter((record) => record['status'] === 'needs_review')
    .map((record, index) =>
      issue('BROKER_COMPARISON_REVIEW_REQUIRED', String(
        record['controlId'] ?? record['scenarioId'] ?? index,
      )),
    );
}

function warningIssues(workspace: SessionWorkspace): readonly WorkflowIssue[] {
  const warnings: WorkflowIssue[] = [];
  if (workspace.brokerComparisons.length === 0) {
    warnings.push(issue('BROKER_COMPARISON_NOT_PROVIDED', 'optional'));
  }
  if (workspace.exchangeRates.length === 0) {
    warnings.push(issue('EXCHANGE_RATE_SNAPSHOT_NOT_USED', 'workspace'));
  }
  return warnings;
}

function workflowSteps(
  workspace: SessionWorkspace,
  documentReviews: readonly WorkflowIssue[],
  blockers: readonly WorkflowIssue[],
): readonly WorkflowStep[] {
  const reconciled = workspace.reconciliation.length > 0;
  const mapped = (framework: string): boolean =>
    workspace.formMappings.some((record) => record['framework'] === framework);
  return [
    step('case', '/workspace', 'complete'),
    step('documents', '/intake', documentReviews.length === 0 ? 'complete' : 'current'),
    step('reconciliation', '/reconciliation', reconciled ? 'complete' : 'pending'),
    step('reference', '/reference-data', 'complete'),
    step('rt', '/tax/rt', mapped('RT') ? 'complete' : 'pending'),
    step('rm', '/tax/rm', mapped('RM') ? 'complete' : 'pending'),
    step('rw', '/tax/rw', mapped('RW') ? 'complete' : 'pending'),
    step('comparison', '/workflow', comparisonStatus(workspace)),
    step(
      'export',
      '/export',
      blockers.length > 0
        ? 'blocked'
        : mapped('RT') && mapped('RM') && mapped('RW')
          ? 'current'
          : 'pending',
    ),
  ];
}

function comparisonStatus(workspace: SessionWorkspace): WorkflowStep['status'] {
  if (workspace.brokerComparisons.some((item) => item['status'] === 'needs_review')) {
    return 'blocked';
  }
  return workspace.brokerComparisons.length > 0 ? 'complete' : 'current';
}

function step(
  stepId: string,
  route: string,
  status: WorkflowStep['status'],
): WorkflowStep {
  return { stepId, route, status };
}

function issue(code: string, reference: string): WorkflowIssue {
  return { code, reference };
}

function uniqueIssues(issues: readonly WorkflowIssue[]): readonly WorkflowIssue[] {
  const seen = new Set<string>();
  return issues.filter((item) => {
    const key = `${item.code}|${item.reference}`;
    if (seen.has(key)) {
      return false;
    }
    seen.add(key);
    return true;
  });
}
