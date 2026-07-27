/**
 * Purpose: Verifies every explicit workspace state and forbidden lifecycle transitions.
 * Boundaries:
 * - Exercises only the pure state machine.
 */
import {
  assertWorkspaceTransition,
  canTransition,
} from './workspace-state-machine';
import { WorkspaceState } from './workspace-model';

describe('workspace state machine', () => {
  it('represents every required lifecycle state', () => {
    const states: readonly WorkspaceState[] = [
      'empty',
      'selecting_files',
      'parsing',
      'normalizing',
      'needs_documents',
      'needs_review',
      'blocked',
      'reconciled',
      'calculating',
      'calculated',
      'export_required',
      'exported',
      'import_failed',
      'runtime_not_local',
      'unsupported_rule_set',
    ];

    for (const state of states) {
      expect(canTransition(state, state)).toBe(true);
    }
  });

  it('allows the normal workflow and recovery paths', () => {
    expect(canTransition('empty', 'selecting_files')).toBe(true);
    expect(canTransition('selecting_files', 'parsing')).toBe(true);
    expect(canTransition('parsing', 'normalizing')).toBe(true);
    expect(canTransition('normalizing', 'needs_review')).toBe(true);
    expect(canTransition('needs_review', 'reconciled')).toBe(true);
    expect(canTransition('reconciled', 'calculating')).toBe(true);
    expect(canTransition('calculating', 'calculated')).toBe(true);
    expect(canTransition('calculated', 'export_required')).toBe(true);
    expect(canTransition('export_required', 'exported')).toBe(true);
    expect(canTransition('blocked', 'unsupported_rule_set')).toBe(true);
    expect(canTransition('import_failed', 'empty')).toBe(true);
  });

  it('rejects skipped or backward transitions not explicitly modeled', () => {
    expect(canTransition('empty', 'calculated')).toBe(false);
    expect(() => assertWorkspaceTransition('parsing', 'exported')).toThrow(
      'Invalid workspace transition',
    );
  });
});
