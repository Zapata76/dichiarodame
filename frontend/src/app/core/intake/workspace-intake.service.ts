/**
 * Purpose: Merges normalized intake outcomes into the volatile workspace idempotently.
 * Responsibilities:
 * - Deduplicate documents, overlapping records/events/instruments, and update checklist state.
 * Boundaries:
 * - Stores no original filename or file bytes and performs no network or tax work.
 */
import { Injectable, inject } from '@angular/core';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { SessionWorkspace } from '../workspace/workspace-model';
import { IntakeOutcome } from './intake-types';

export interface IntakeMergeResult {
  readonly duplicateDocument: boolean;
  readonly addedRecords: number;
  readonly addedEvents: number;
  readonly addedInstruments: number;
}

export interface DocumentChecklistItem {
  readonly checklistId: 'activity' | 'positions' | 'security' | 'cash';
  readonly required: boolean;
  readonly present: boolean;
}

@Injectable({ providedIn: 'root' })
export class WorkspaceIntakeService {
  private readonly store = inject(SessionWorkspaceStore);

  accept(outcome: IntakeOutcome): IntakeMergeResult {
    const current = this.requireWorkspace();
    if (
      current.sourceDocumentRefs.some(
        (document) => document.contentSha256 === outcome.document.contentSha256,
      )
    ) {
      return {
        duplicateDocument: true,
        addedRecords: 0,
        addedEvents: 0,
        addedInstruments: 0,
      };
    }
    const statusRecords = applyUnsupportedStatus(
      outcome.records,
      outcome.unsupportedRecords,
    );
    const records = mergeUnique(current.rawRecords, statusRecords, 'recordId');
    const events = mergeUnique(current.canonicalEvents, outcome.events, 'eventId');
    const instruments = mergeUnique(
      current.instruments,
      outcome.instruments,
      'instrumentId',
    );
    this.store.update(
      (workspace) => {
        const merged: SessionWorkspace = {
          ...workspace,
          sourceDocumentRefs: [...workspace.sourceDocumentRefs, outcome.document],
          rawRecords: records.values,
          canonicalEvents: events.values,
          instruments: instruments.values,
        };
        const complete = checklistFor(merged)
          .filter((item) => item.required)
          .every((item) => item.present);
        return { ...merged, state: complete ? 'needs_review' : 'needs_documents' };
      },
      'source_document_imported',
      outcome.formatId,
    );
    return {
      duplicateDocument: false,
      addedRecords: records.added,
      addedEvents: events.added,
      addedInstruments: instruments.added,
    };
  }

  checklist(): readonly DocumentChecklistItem[] {
    const workspace = this.store.workspace();
    return workspace === null ? emptyChecklist : checklistFor(workspace);
  }

  private requireWorkspace(): SessionWorkspace {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('No active workspace.');
    }
    return workspace;
  }
}

function checklistFor(
  workspace: SessionWorkspace,
): readonly DocumentChecklistItem[] {
  const recordTypes = new Set(workspace.rawRecords.map((record) => record.recordType));
  const roles = new Set(workspace.sourceDocumentRefs.map((document) => document.role));
  return [
    {
      checklistId: 'activity',
      required: true,
      present: roles.has('activity'),
    },
    {
      checklistId: 'positions',
      required: true,
      present: roles.has('positions') || recordTypes.has('OpenPositions'),
    },
    {
      checklistId: 'security',
      required: false,
      present: recordTypes.has('SecuritiesInfo'),
    },
    {
      checklistId: 'cash',
      required: false,
      present: roles.has('cash') || recordTypes.has('CashTransactions'),
    },
  ];
}

function mergeUnique<T, K extends keyof T>(
  existing: readonly T[],
  incoming: readonly T[],
  key: K,
): { readonly values: readonly T[]; readonly added: number } {
  const seen = new Set(existing.map((item) => String(item[key])));
  const additions = incoming.filter((item) => {
    const identity = String(item[key]);
    if (seen.has(identity)) {
      return false;
    }
    seen.add(identity);
    return true;
  });
  return { values: [...existing, ...additions], added: additions.length };
}

function applyUnsupportedStatus<T extends { readonly recordId: string }>(
  records: readonly T[],
  unsupported: readonly T[],
): readonly T[] {
  const replacements = new Map(
    unsupported.map((record) => [record.recordId, record]),
  );
  return records.map((record) => replacements.get(record.recordId) ?? record);
}

const emptyChecklist: readonly DocumentChecklistItem[] = [
  { checklistId: 'activity', required: true, present: false },
  { checklistId: 'positions', required: true, present: false },
  { checklistId: 'security', required: false, present: false },
  { checklistId: 'cash', required: false, present: false },
];
