/**
 * Purpose: Verifies DRAFT, REVIEW, BLOCKED, and FINALIZED are evidence-derived.
 * Boundaries:
 * - Uses synthetic volatile workspaces and performs no I/O or tax calculation.
 */
import {
  SessionWorkspace,
  createEmptyWorkspace,
} from '../workspace/workspace-model';
import { evaluateWorkspace } from './workspace-readiness.service';

describe('WorkspaceReadinessService', () => {
  it('allows explicit finalization only after all required evidence is complete', () => {
    const workspace = readyWorkspace();

    expect(evaluateWorkspace(workspace)).toEqual(
      expect.objectContaining({
        status: 'DRAFT',
        eligibleForFinalization: true,
        blockers: [],
        reviews: [],
      }),
    );
    expect(evaluateWorkspace(workspace, true).status).toBe('FINALIZED');
  });

  it('reports missing evidence as REVIEW without inventing completeness', () => {
    const workspace = {
      ...readyWorkspace(),
      sourceDocumentRefs: [],
      formMappings: [],
      state: 'needs_review' as const,
    };
    const result = evaluateWorkspace(workspace);

    expect(result.status).toBe('REVIEW');
    expect(result.eligibleForFinalization).toBe(false);
    expect(result.reviews).toContainEqual({
      code: 'DOCUMENT_REQUIRED',
      reference: 'activity',
    });
    expect(result.reviews).toContainEqual({
      code: 'FORM_MAPPING_REQUIRED',
      reference: 'RW',
    });
  });

  it('keeps unsupported evidence BLOCKED even when mappings exist', () => {
    const base = readyWorkspace();
    const workspace: SessionWorkspace = {
      ...base,
      state: 'blocked',
      rawRecords: [{
        schemaVersion: '1.0.0',
        recordId: 'record.synthetic.blocked',
        sourceDocumentId: 'document.activity',
        sourceLocator: 'synthetic:blocked',
        adapterId: 'ibkr-flex',
        adapterVersion: '1.0.0',
        recordType: 'CorporateAction',
        originalFields: {},
        status: 'unsupported',
        warnings: ['SYNTHETIC_UNSUPPORTED'],
      }],
    };
    const result = evaluateWorkspace(workspace, true);

    expect(result.status).toBe('BLOCKED');
    expect(result.eligibleForFinalization).toBe(false);
    expect(result.blockers).toContainEqual({
      code: 'SOURCE_RECORD_BLOCKED',
      reference: 'record.synthetic.blocked',
    });
  });
});

function readyWorkspace(): SessionWorkspace {
  const workspace = createEmptyWorkspace(
    {
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    },
    'case.synthetic.export',
    '2026-07-25T20:00:00Z',
  );
  return {
    ...workspace,
    state: 'calculated',
    sourceDocumentRefs: [
      {
        schemaVersion: '1.0.0',
        documentId: 'document.activity',
        contentSha256: 'a'.repeat(64),
        role: 'activity',
        adapterId: 'ibkr-flex',
        adapterVersion: '1.0.0',
      },
      {
        schemaVersion: '1.0.0',
        documentId: 'document.positions',
        contentSha256: 'b'.repeat(64),
        role: 'positions',
        adapterId: 'ibkr-flex',
        adapterVersion: '1.0.0',
      },
    ],
    reconciliation: [{ kind: 'quantity', status: 'complete' }],
    formMappings: [
      ...frameworkMapping('RT'),
      ...frameworkMapping('RM'),
      ...frameworkMapping('RW'),
      {
        kind: 'rw_scenario_selection',
        framework: 'RW',
        scenarioId: 'scenario.rw.analytical',
        confirmed: true,
      },
    ],
    brokerComparisons: [{ kind: 'control', status: 'match' }],
  };
}

function frameworkMapping(
  framework: 'RT' | 'RM' | 'RW',
): SessionWorkspace['formMappings'] {
  return [
    { kind: 'form_mapping', framework, mappingVersion: `${framework}.1` },
    {
      kind: 'form_mapping_field',
      framework,
      mappingVersion: `${framework}.1`,
      path: `${framework}1`,
      analytic: '1',
      rounded: '1',
      scale: '0',
      method: 'half_up',
      source: 'synthetic',
    },
  ];
}
