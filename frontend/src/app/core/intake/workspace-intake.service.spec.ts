/**
 * Purpose: Verifies atomic, idempotent merging and the local document checklist.
 * Boundaries:
 * - Uses normalized synthetic outcomes and stores no selected names or source bytes.
 */
import { TestBed } from '@angular/core/testing';
import { SYNTHETIC_IBKR_CSV } from '../../adapters/ibkr/ibkr-test-data';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { processIntakeRequest } from './intake-processor';
import { IntakeOutcome } from './intake-types';
import { WorkspaceIntakeService } from './workspace-intake.service';

describe('WorkspaceIntakeService', () => {
  let store: SessionWorkspaceStore;
  let service: WorkspaceIntakeService;
  let outcome: IntakeOutcome;

  beforeEach(async () => {
    TestBed.configureTestingModule({});
    store = TestBed.inject(SessionWorkspaceStore);
    service = TestBed.inject(WorkspaceIntakeService);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    outcome = await processIntakeRequest({
      requestId: 'merge-1',
      bytes: Uint8Array.from(new TextEncoder().encode(SYNTHETIC_IBKR_CSV)).buffer,
      extension: 'csv',
      declaredMediaType: 'text/csv',
    });
  });

  it('merges one document and exposes required and optional checklist evidence', () => {
    const result = service.accept(outcome);

    expect(result).toMatchObject({
      duplicateDocument: false,
      addedEvents: 10,
    });
    expect(store.workspace()?.state).toBe('needs_review');
    expect(service.checklist()).toEqual([
      { checklistId: 'activity', required: true, present: true },
      { checklistId: 'positions', required: true, present: true },
      { checklistId: 'security', required: false, present: true },
      { checklistId: 'cash', required: false, present: true },
    ]);
    expect(
      store.workspace()?.rawRecords.find(
        (record) => record.recordId === 'raw.ibkr.CorporateActions.A-SYN-002',
      )?.status,
    ).toBe('unsupported');
  });

  it('is a no-op when the same source hash is imported again', () => {
    service.accept(outcome);
    store.markExported();

    expect(service.accept(outcome)).toEqual({
      duplicateDocument: true,
      addedRecords: 0,
      addedEvents: 0,
      addedInstruments: 0,
    });
    expect(store.dirty()).toBe(false);
    expect(store.workspace()?.sourceDocumentRefs).toHaveLength(1);
  });

  it('deduplicates overlapping events from a different document', () => {
    service.accept(outcome);
    const overlapping: IntakeOutcome = {
      ...outcome,
      requestId: 'merge-2',
      document: {
        ...outcome.document,
        documentId: 'doc.ibkr.overlap',
        contentSha256: 'c'.repeat(64),
      },
    };

    expect(service.accept(overlapping)).toMatchObject({
      duplicateDocument: false,
      addedRecords: 0,
      addedEvents: 0,
      addedInstruments: 0,
    });
    expect(store.workspace()?.sourceDocumentRefs).toHaveLength(2);
    expect(store.workspace()?.canonicalEvents).toHaveLength(10);
  });
});
