/**
 * Purpose: Bridges stateless reconciliation results into the volatile workspace.
 * Responsibilities:
 * - Build complete canonical requests, commit results atomically, and audit reversible adjustments.
 * Boundaries:
 * - Contains no visual logic, browser persistence, broker parsing, or tax-form rules.
 */
import { Injectable, inject } from '@angular/core';
import { Observable, tap } from 'rxjs';
import { Adjustment, TaxLot } from '../../domain/canonical-model';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { canTransition } from '../workspace/workspace-state-machine';
import {
  openingLotBasis,
  openingLotRecords,
} from './opening-lot-basis';
import { ReconciliationApiService } from './reconciliation-api.service';
import {
  CanonicalWorkspaceRequest,
  ReconciliationRunBundle,
  ReconciliationSettings,
  ReconciliationStatus,
} from './reconciliation-model';

export interface AdjustmentInput {
  readonly targetFingerprint: string;
  readonly reason: string;
  readonly field: 'quantity' | 'amount';
  readonly before: string;
  readonly after: string;
}

@Injectable({ providedIn: 'root' })
export class WorkspaceReconciliationService {
  private readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(ReconciliationApiService);

  run(
    settings: ReconciliationSettings,
  ): Observable<ReconciliationRunBundle> {
    const request = this.request(settings);
    return this.api.run(request).pipe(
      tap((bundle) => this.commit(bundle, request.openingLots)),
    );
  }

  request(settings: ReconciliationSettings): CanonicalWorkspaceRequest {
    const workspace = this.store.workspace();
    if (workspace === null) {
      throw new Error('An active workspace is required.');
    }
    return {
      schemaVersion: '1.0.0',
      events: workspace.canonicalEvents,
      openingLots: openingLotBasis(workspace),
      adjustments: workspace.adjustments,
      openingQuantities: settings.openingQuantities,
      closingQuantities: settings.closingQuantities,
      openingCash: settings.openingCash,
      closingCash: settings.closingCash,
      tolerances: {
        quantity: settings.quantityTolerance,
        cash: settings.cashTolerance,
      },
      lotStrategy: settings.lotStrategy,
    };
  }

  addAdjustment(input: AdjustmentInput): void {
    const reason = input.reason.trim();
    assertAdjustmentInput(input, reason);
    const adjustment: Adjustment = {
      schemaVersion: '1.0.0',
      adjustmentId: `adjustment.${crypto.randomUUID().replaceAll('-', '')}`,
      targetFingerprint: input.targetFingerprint,
      reason,
      createdAtLocal: localTimestamp(),
      impact: {
        field: input.field,
        before: input.before,
        after: input.after,
      },
      reversible: true,
    };
    this.returnToReview();
    this.store.update(
      (workspace) => ({
        ...workspace,
        adjustments: [...workspace.adjustments, adjustment],
      }),
      'adjustment_added',
      reason,
    );
  }

  removeAdjustment(adjustmentId: string): void {
    const workspace = this.store.workspace();
    const adjustment = workspace?.adjustments.find(
      (item) => item.adjustmentId === adjustmentId,
    );
    if (adjustment === undefined || !adjustment.reversible) {
      throw new Error('Only an existing reversible adjustment can be removed.');
    }
    this.returnToReview();
    this.store.update(
      (current) => ({
        ...current,
        adjustments: current.adjustments.filter(
          (item) => item.adjustmentId !== adjustmentId,
        ),
      }),
      'adjustment_reverted',
      adjustment.reason,
    );
  }

  private commit(
    bundle: ReconciliationRunBundle,
    openingLots: readonly TaxLot[],
  ): void {
    const desired = outcome(bundle);
    this.returnToReview();
    this.store.update(
      (workspace) => ({
        ...workspace,
        taxLots: bundle.lots.lots,
        lotAllocations: bundle.lots.allocations,
        transferLinks: bundle.lots.transferLinks,
        reconciliation: [
          ...openingLotRecords(openingLots),
          ...bundle.reconciliation.quantity.map((row) => ({
            kind: 'quantity',
            ...row,
          })),
          ...bundle.reconciliation.cash.map((row) => ({
            kind: 'cash',
            ...row,
          })),
          ...bundle.reconciliation.incomeLinks.map((row) => ({
            kind: 'income_withholding',
            dividendFingerprint: row.dividendFingerprint,
            withholdingFingerprints: row.withholdingFingerprints.join(','),
            status: row.status,
          })),
        ],
      }),
      'reconciliation_results_committed',
      bundle.reconciliation.semanticHash,
    );
    this.moveTo(desired);
  }

  private returnToReview(): void {
    const state = this.store.workspace()?.state;
    if (state === undefined || state === 'needs_review') {
      return;
    }
    if (canTransition(state, 'needs_review')) {
      this.store.transition('needs_review', 'reconciliation_changed');
    }
  }

  private moveTo(status: ReconciliationStatus): void {
    const target = status === 'complete' ? 'reconciled' : status;
    const current = this.store.workspace()?.state;
    if (current === undefined || current === target) {
      return;
    }
    if (!canTransition(current, target)) {
      throw new Error(`Cannot apply reconciliation outcome from ${current}.`);
    }
    this.store.transition(target, 'reconciliation_outcome');
  }
}

function outcome(bundle: ReconciliationRunBundle): ReconciliationStatus {
  if (
    bundle.validation.status === 'blocked' ||
    bundle.reconciliation.status === 'blocked' ||
    bundle.lots.status === 'blocked'
  ) {
    return 'blocked';
  }
  if (
    bundle.validation.status === 'needs_review' ||
    bundle.reconciliation.status === 'needs_review' ||
    bundle.lots.status === 'needs_review'
  ) {
    return 'needs_review';
  }
  return 'complete';
}

function assertAdjustmentInput(input: AdjustmentInput, reason: string): void {
  if (!/^[a-f0-9]{64}$/.test(input.targetFingerprint)) {
    throw new Error('Adjustment target must be a canonical fingerprint.');
  }
  if (reason.length < 8) {
    throw new Error('Adjustment reason must be explicit.');
  }
  if (!isDecimal(input.before) || !isDecimal(input.after)) {
    throw new Error('Adjustment values must be decimal strings.');
  }
}

function isDecimal(value: string): boolean {
  return /^-?(?:0|[1-9]\d*)(?:\.\d+)?$/.test(value);
}

function localTimestamp(): string {
  return new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');
}
