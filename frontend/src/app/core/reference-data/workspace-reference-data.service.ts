/**
 * Purpose: Commits attributed exchange-rate snapshots to the volatile workspace.
 * Responsibilities:
 * - Bind requests to workspace years/version, replace idempotently, and remove manual snapshots.
 * Boundaries:
 * - Contains no visual logic, browser persistence, source documents, or form calculation.
 */
import { Injectable, inject } from '@angular/core';
import { Observable, map, of, tap } from 'rxjs';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { WorkspaceRecord } from '../workspace/workspace-model';
import { ReferenceDataApiService } from './reference-data-api.service';
import {
  ManualRateAdjustment,
  ReferenceRateResponse,
  StoredExchangeRateSnapshot,
} from './reference-data-model';

export interface ResolveWorkspaceRateInput {
  readonly requestId: string;
  readonly date: string;
  readonly baseCurrency: string;
  readonly quoteCurrency: string;
  readonly manualAdjustment: ManualRateAdjustment | null;
}

@Injectable({ providedIn: 'root' })
export class WorkspaceReferenceDataService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(ReferenceDataApiService);

  resolve(
    input: ResolveWorkspaceRateInput,
  ): Observable<ReferenceRateResponse> {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    return this.api
      .resolve({
        schemaVersion: '1.0.0',
        taxYear: workspace.taxYear,
        formYear: workspace.formYear,
        ruleSetVersion: workspace.ruleSetVersion,
        requests: [input],
      })
      .pipe(tap((response) => this.commit(response)));
  }

  snapshots(): readonly StoredExchangeRateSnapshot[] {
    const records = this.store.workspace()?.exchangeRates ?? [];
    return records
      .filter((record) => record['kind'] === 'exchange_rate_snapshot')
      .map((record) => fromRecord(record));
  }

  ensureSnapshots(
    ruleSetVersion: string,
  ): Observable<readonly StoredExchangeRateSnapshot[]> {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    const snapshots = this.snapshots();
    const exact = snapshots.filter(
      (snapshot) => snapshot.ruleSetVersion === ruleSetVersion,
    );
    const exactIds = new Set(exact.map((snapshot) => snapshot.requestId));
    const sources = uniqueRequests(snapshots).filter(
      (snapshot) => !exactIds.has(snapshot.requestId),
    );
    if (sources.length === 0) {
      return of(exact);
    }
    return this.api
      .resolve({
        schemaVersion: '1.0.0',
        taxYear: workspace.taxYear,
        formYear: workspace.formYear,
        ruleSetVersion,
        requests: sources.map(toResolutionInput),
      })
      .pipe(
        tap((response) => this.commit(response)),
        map(() =>
          this.snapshots().filter(
            (snapshot) => snapshot.ruleSetVersion === ruleSetVersion,
          ),
        ),
      );
  }

  removeManual(snapshotId: string): void {
    const snapshot = this.snapshots().find(
      (candidate) => candidate.snapshotId === snapshotId,
    );
    if (snapshot?.sourceId !== 'manual-adjustment') {
      throw new Error('Only a manual exchange-rate snapshot can be removed.');
    }
    this.store.update(
      (workspace) => ({
        ...workspace,
        exchangeRates: workspace.exchangeRates.filter(
          (record) => record['snapshotId'] !== snapshotId,
        ),
      }),
      'manual_exchange_rate_removed',
      snapshot.manualReason,
    );
  }

  private commit(response: ReferenceRateResponse): void {
    const resolved = response.results.filter(
      (result) => result.snapshot !== null,
    );
    if (resolved.length === 0) {
      return;
    }
    this.store.update(
      (workspace) => {
        const requestIds = new Set(resolved.map((result) => result.requestId));
        const retained = workspace.exchangeRates.filter(
          (record) =>
            record['kind'] !== 'exchange_rate_snapshot' ||
            !requestIds.has(String(record['requestId'])) ||
            record['ruleSetVersion'] !== response.ruleSetVersion,
        );
        return {
          ...workspace,
          exchangeRates: [
            ...retained,
            ...resolved.map((result) =>
              toRecord(result.requestId, result.snapshot!),
            ),
          ],
        };
      },
      'exchange_rate_snapshots_committed',
      response.ruleSetManifestSha256,
    );
  }
}

function uniqueRequests(
  snapshots: readonly StoredExchangeRateSnapshot[],
): readonly StoredExchangeRateSnapshot[] {
  const requests = new Map<string, StoredExchangeRateSnapshot>();
  for (const snapshot of snapshots) {
    if (!requests.has(snapshot.requestId)) {
      requests.set(snapshot.requestId, snapshot);
    }
  }
  return [...requests.values()];
}

function toResolutionInput(
  snapshot: StoredExchangeRateSnapshot,
): ResolveWorkspaceRateInput {
  const manualAdjustment = snapshot.sourceId === 'manual-adjustment'
    ? {
        rate: snapshot.rate,
        reason: snapshot.manualReason ?? 'Explicit manual rate review.',
      }
    : null;
  return {
    requestId: snapshot.requestId,
    date: snapshot.requestedDate,
    baseCurrency: snapshot.baseCurrency,
    quoteCurrency: snapshot.quoteCurrency,
    manualAdjustment,
  };
}

function toRecord(
  requestId: string,
  snapshot: StoredExchangeRateSnapshot | Omit<
    StoredExchangeRateSnapshot,
    'requestId'
  >,
): WorkspaceRecord {
  return {
    kind: 'exchange_rate_snapshot',
    requestId,
    schemaVersion: snapshot.schemaVersion,
    snapshotId: snapshot.snapshotId,
    baseCurrency: snapshot.baseCurrency,
    quoteCurrency: snapshot.quoteCurrency,
    requestedDate: snapshot.requestedDate,
    effectiveDate: snapshot.effectiveDate,
    rate: snapshot.rate,
    sourceId: snapshot.sourceId,
    datasetSha256: snapshot.datasetSha256,
    fallbackApplied: snapshot.fallbackApplied,
    fallbackPolicy: snapshot.fallbackPolicy,
    manualReason: snapshot.manualReason,
    ruleSetVersion: snapshot.ruleSetVersion,
  };
}

function fromRecord(record: WorkspaceRecord): StoredExchangeRateSnapshot {
  return {
    requestId: text(record, 'requestId'),
    schemaVersion: version(record),
    snapshotId: text(record, 'snapshotId'),
    baseCurrency: text(record, 'baseCurrency'),
    quoteCurrency: text(record, 'quoteCurrency'),
    requestedDate: text(record, 'requestedDate'),
    effectiveDate: text(record, 'effectiveDate'),
    rate: text(record, 'rate'),
    sourceId: text(record, 'sourceId'),
    datasetSha256: nullableText(record, 'datasetSha256'),
    fallbackApplied: flag(record, 'fallbackApplied'),
    fallbackPolicy: text(record, 'fallbackPolicy'),
    manualReason: nullableText(record, 'manualReason'),
    ruleSetVersion: text(record, 'ruleSetVersion'),
  };
}

function version(record: WorkspaceRecord): '1.0.0' {
  if (record['schemaVersion'] !== '1.0.0') {
    throw new Error('Unsupported exchange-rate snapshot version.');
  }
  return '1.0.0';
}

function text(record: WorkspaceRecord, field: string): string {
  const value = record[field];
  if (typeof value !== 'string' || value === '') {
    throw new Error(`Invalid exchange-rate snapshot field: ${field}.`);
  }
  return value;
}

function nullableText(
  record: WorkspaceRecord,
  field: string,
): string | null {
  const value = record[field];
  if (value !== null && typeof value !== 'string') {
    throw new Error(`Invalid nullable snapshot field: ${field}.`);
  }
  return value;
}

function flag(record: WorkspaceRecord, field: string): boolean {
  const value = record[field];
  if (typeof value !== 'boolean') {
    throw new Error(`Invalid exchange-rate snapshot flag: ${field}.`);
  }
  return value;
}
