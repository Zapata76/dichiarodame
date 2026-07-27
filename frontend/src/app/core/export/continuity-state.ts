/**
 * Purpose: Derives the minimal next-year continuity payload from a volatile workspace.
 * Boundaries:
 * - Excludes raw documents, raw records, identity, and source file bytes.
 */
import { PortableStatePayload } from '../portable/portable-types';
import {
  SessionWorkspace,
  WorkspaceRecord,
} from '../workspace/workspace-model';

export function continuityState(
  workspace: SessionWorkspace,
  sourceCaseManifestHash: string,
): Omit<PortableStatePayload, 'header' | 'integrity'> {
  return {
    sourceCaseManifestHash,
    taxYear: workspace.taxYear,
    openTaxLots: workspace.taxLots.filter(
      (lot) => lot.remainingQuantity !== '0',
    ),
    openPositions: workspace.reconciliation.filter(
      (record) => record['kind'] === 'quantity',
    ),
    cashCarryForward: workspace.reconciliation.filter(
      (record) => record['kind'] === 'cash',
    ),
    unusedCapitalLosses: lossRecords(workspace),
    rwOpeningValues: workspace.formMappings.filter(
      (record) =>
        record['framework'] === 'RW' &&
        typeof record['path'] === 'string' &&
        String(record['path']).endsWith('.8'),
    ),
    pendingTransfers: workspace.transferLinks.filter(
      (link) => link.status !== 'normalized',
    ),
    unsupportedItemsToCarry: unsupportedRecords(workspace),
    ruleSetReference: workspace.ruleSetVersion,
  };
}

function lossRecords(workspace: SessionWorkspace): readonly WorkspaceRecord[] {
  return workspace.formMappings.filter(
    (record) =>
      record['framework'] === 'RT' &&
      typeof record['sourceTotal'] === 'string' &&
      String(record['sourceTotal']).toLowerCase().includes('loss'),
  );
}

function unsupportedRecords(
  workspace: SessionWorkspace,
): readonly WorkspaceRecord[] {
  return workspace.rawRecords
    .filter(
      (record) =>
        record.status === 'unsupported' || record.status === 'blocked',
    )
    .map(
      (record): WorkspaceRecord => ({
        kind: 'unsupported_record',
        recordId: record.recordId,
        recordType: record.recordType,
        status: record.status,
        sourceDocumentId: record.sourceDocumentId,
      }),
    );
}
