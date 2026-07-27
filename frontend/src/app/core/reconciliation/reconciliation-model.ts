/**
 * Purpose: Defines the stateless reconciliation HTTP contracts used by the local browser.
 * Boundaries:
 * - Financial values remain decimal strings; no rule-set, persistence, or visual logic lives here.
 */
import {
  Adjustment,
  CanonicalEvent,
  LotAllocation,
  TaxLot,
  TransferLink,
} from '../../domain/canonical-model';

export type ReconciliationStatus = 'complete' | 'needs_review' | 'blocked';

export interface QuantityBalance {
  readonly scopeId: string;
  readonly instrumentId: string;
  readonly quantity: string;
}

export interface CashBalance {
  readonly scopeId: string;
  readonly currency: string;
  readonly amount: string;
}

export interface LotStrategyContract {
  readonly strategyId: string;
  readonly version: string;
  readonly order: 'oldest_first' | 'newest_first';
  readonly costScale: string;
  readonly rounding: 'truncate' | 'half_up';
}

export interface ReconciliationSettings {
  readonly openingQuantities: readonly QuantityBalance[];
  readonly closingQuantities: readonly QuantityBalance[];
  readonly openingCash: readonly CashBalance[];
  readonly closingCash: readonly CashBalance[];
  readonly quantityTolerance: string;
  readonly cashTolerance: string;
  readonly lotStrategy: LotStrategyContract;
}

export interface CanonicalWorkspaceRequest {
  readonly schemaVersion: '1.0.0';
  readonly events: readonly CanonicalEvent[];
  readonly openingLots: readonly TaxLot[];
  readonly adjustments: readonly Adjustment[];
  readonly openingQuantities: readonly QuantityBalance[];
  readonly closingQuantities: readonly QuantityBalance[];
  readonly openingCash: readonly CashBalance[];
  readonly closingCash: readonly CashBalance[];
  readonly tolerances: {
    readonly quantity: string;
    readonly cash: string;
  };
  readonly lotStrategy: LotStrategyContract;
}

export interface Finding {
  readonly code: string;
  readonly reference: string;
}

export interface WorkspaceValidationResult {
  readonly status: ReconciliationStatus;
  readonly semanticHash: string;
  readonly counts: {
    readonly eventCount: number;
    readonly openingLotCount: number;
    readonly adjustmentCount: number;
  };
  readonly blockers: readonly Finding[];
  readonly warnings: readonly Finding[];
}

export interface ReconciliationRow {
  readonly scopeId: string;
  readonly opening: string;
  readonly eventDelta: string;
  readonly expectedClosing: string;
  readonly actualClosing: string | null;
  readonly difference: string | null;
  readonly tolerance: string;
  readonly status: Exclude<ReconciliationStatus, 'blocked'>;
}

export interface QuantityReconciliationRow extends ReconciliationRow {
  readonly instrumentId: string;
}

export interface CashReconciliationRow extends ReconciliationRow {
  readonly currency: string;
}

export interface IncomeLink {
  readonly dividendFingerprint: string;
  readonly withholdingFingerprints: readonly string[];
  readonly status: Exclude<ReconciliationStatus, 'blocked'>;
}

export interface ReconciliationResult {
  readonly status: ReconciliationStatus;
  readonly semanticHash: string;
  readonly quantity: readonly QuantityReconciliationRow[];
  readonly cash: readonly CashReconciliationRow[];
  readonly incomeLinks: readonly IncomeLink[];
  readonly blockers: readonly Finding[];
  readonly warnings: readonly Finding[];
}

export interface LotsBuildResult {
  readonly status: ReconciliationStatus;
  readonly semanticHash: string;
  readonly strategy: LotStrategyContract;
  readonly lots: readonly TaxLot[];
  readonly allocations: readonly LotAllocation[];
  readonly transferLinks: readonly TransferLink[];
  readonly blockers: readonly Finding[];
  readonly warnings: readonly Finding[];
}

export interface ReconciliationRunBundle {
  readonly validation: WorkspaceValidationResult;
  readonly reconciliation: ReconciliationResult;
  readonly lots: LotsBuildResult;
}
