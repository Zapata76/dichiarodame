/**
 * Purpose: Enforces deterministic transitions for the volatile workspace lifecycle.
 * Boundaries:
 * - Performs no I/O and does not infer fiscal outcomes.
 */
import { WorkspaceState } from './workspace-model';

const transitions: Readonly<Record<WorkspaceState, readonly WorkspaceState[]>> = {
  empty: ['selecting_files', 'import_failed', 'runtime_not_local'],
  selecting_files: ['parsing', 'needs_documents', 'empty'],
  parsing: ['normalizing', 'needs_documents', 'blocked'],
  normalizing: ['needs_review', 'needs_documents', 'blocked'],
  needs_documents: ['selecting_files', 'parsing', 'blocked'],
  needs_review: ['reconciled', 'blocked', 'selecting_files'],
  blocked: ['selecting_files', 'needs_review', 'unsupported_rule_set'],
  reconciled: ['calculating', 'needs_review'],
  calculating: ['calculated', 'blocked', 'unsupported_rule_set'],
  calculated: ['export_required', 'needs_review', 'calculating'],
  export_required: ['exported', 'needs_review'],
  exported: ['selecting_files', 'needs_review', 'calculating'],
  import_failed: ['empty', 'selecting_files'],
  runtime_not_local: ['empty'],
  unsupported_rule_set: ['empty', 'needs_review'],
};

export function canTransition(
  from: WorkspaceState,
  to: WorkspaceState,
): boolean {
  return from === to || transitions[from].includes(to);
}

export function assertWorkspaceTransition(
  from: WorkspaceState,
  to: WorkspaceState,
): void {
  if (!canTransition(from, to)) {
    throw new Error(`Invalid workspace transition: ${from} -> ${to}`);
  }
}
