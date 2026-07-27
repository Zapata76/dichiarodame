/**
 * Purpose: Presents balances, stateless reconciliation evidence, lots, transfers, and adjustments.
 * Responsibilities:
 * - Collect explicit mechanics and render readable outcomes from the reconciliation workflow.
 * Boundaries:
 * - Contains no HttpClient, persistence, broker parsing, or annual tax-rule decisions.
 */
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { firstValueFrom } from 'rxjs';
import {
  CashBalance,
  QuantityBalance,
  ReconciliationRunBundle,
  ReconciliationSettings,
} from '../../../core/reconciliation/reconciliation-model';
import {
  AdjustmentInput,
  WorkspaceReconciliationService,
} from '../../../core/reconciliation/workspace-reconciliation.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { ReconciliationAdjustmentsComponent } from './reconciliation-adjustments.component';
import { ReconciliationResultsComponent } from './reconciliation-results.component';

interface EditablePosition {
  scopeId: string;
  instrumentId: string;
  opening: string;
  closing: string;
}

interface EditableCash {
  scopeId: string;
  currency: string;
  opening: string;
  closing: string;
}

@Component({
  selector: 'ddm-reconciliation-page',
  imports: [
    FormsModule,
    RouterLink,
    TranslocoDirective,
    ReconciliationAdjustmentsComponent,
    ReconciliationResultsComponent,
  ],
  templateUrl: './reconciliation-page.component.html',
  styleUrl: './reconciliation-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReconciliationPageComponent {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly workflow = inject(WorkspaceReconciliationService);

  protected positions: EditablePosition[] = [];
  protected cashBalances: EditableCash[] = [];
  protected quantityTolerance = '0';
  protected cashTolerance = '0.01';
  protected lotOrder: 'oldest_first' | 'newest_first' = 'oldest_first';
  protected costScale = '8';
  protected rounding: 'truncate' | 'half_up' = 'half_up';
  protected readonly busy = signal(false);
  protected readonly result = signal<ReconciliationRunBundle | null>(null);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly canRun = computed(() => {
    const workspace = this.store.workspace();
    return (
      workspace !== null &&
      workspace.canonicalEvents.length > 0 &&
      ['needs_review', 'blocked', 'reconciled'].includes(workspace.state)
    );
  });

  protected addPosition(): void {
    const instrument =
      this.store.workspace()?.instruments[0]?.instrumentId ??
      this.store.workspace()?.canonicalEvents.find(
        (event) => event.instrumentId !== null,
      )?.instrumentId ??
      '';
    this.positions = [
      ...this.positions,
      {
        scopeId: 'scope.default',
        instrumentId: instrument ?? '',
        opening: '0',
        closing: '0',
      },
    ];
  }

  protected removePosition(index: number): void {
    this.positions = this.positions.filter((_, itemIndex) => itemIndex !== index);
  }

  protected addCash(): void {
    this.cashBalances = [
      ...this.cashBalances,
      {
        scopeId: 'scope.default',
        currency: 'EUR',
        opening: '0',
        closing: '0',
      },
    ];
  }

  protected removeCash(index: number): void {
    this.cashBalances = this.cashBalances.filter(
      (_, itemIndex) => itemIndex !== index,
    );
  }

  protected async run(): Promise<void> {
    if (this.busy() || !this.canRun()) {
      return;
    }
    this.busy.set(true);
    this.statusKey.set(null);
    try {
      const result = await firstValueFrom(this.workflow.run(this.settings()));
      this.result.set(result);
      this.statusKey.set(`reconciliation.status.${combinedStatus(result)}`);
    } catch {
      this.statusKey.set('reconciliation.error');
    } finally {
      this.busy.set(false);
    }
  }

  protected addAdjustment(input: AdjustmentInput): void {
    try {
      this.workflow.addAdjustment(input);
      this.result.set(null);
      this.statusKey.set('reconciliation.adjustmentAdded');
    } catch {
      this.statusKey.set('reconciliation.adjustmentError');
    }
  }

  protected removeAdjustment(adjustmentId: string): void {
    try {
      this.workflow.removeAdjustment(adjustmentId);
      this.result.set(null);
      this.statusKey.set('reconciliation.adjustmentRemoved');
    } catch {
      this.statusKey.set('reconciliation.adjustmentError');
    }
  }

  private settings(): ReconciliationSettings {
    return {
      openingQuantities: this.positions.map(
        (row): QuantityBalance => ({
          scopeId: row.scopeId,
          instrumentId: row.instrumentId,
          quantity: row.opening,
        }),
      ),
      closingQuantities: this.positions.map(
        (row): QuantityBalance => ({
          scopeId: row.scopeId,
          instrumentId: row.instrumentId,
          quantity: row.closing,
        }),
      ),
      openingCash: this.cashBalances.map(
        (row): CashBalance => ({
          scopeId: row.scopeId,
          currency: row.currency,
          amount: row.opening,
        }),
      ),
      closingCash: this.cashBalances.map(
        (row): CashBalance => ({
          scopeId: row.scopeId,
          currency: row.currency,
          amount: row.closing,
        }),
      ),
      quantityTolerance: this.quantityTolerance,
      cashTolerance: this.cashTolerance,
      lotStrategy: {
        strategyId: 'explicit-lot-order',
        version: '1.0.0',
        order: this.lotOrder,
        costScale: this.costScale,
        rounding: this.rounding,
      },
    };
  }
}

function combinedStatus(
  result: ReconciliationRunBundle,
): 'complete' | 'needs_review' | 'blocked' {
  const statuses = [
    result.validation.status,
    result.reconciliation.status,
    result.lots.status,
  ];
  if (statuses.includes('blocked')) {
    return 'blocked';
  }
  return statuses.includes('needs_review') ? 'needs_review' : 'complete';
}
