/**
 * Purpose: Edits motivated reversible adjustments as a focused presentation component.
 * Boundaries:
 * - Emits validated form intent; workspace mutation and calculation remain in core services.
 */
import {
  ChangeDetectionStrategy,
  Component,
  input,
  output,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { TranslocoDirective } from '@jsverse/transloco';
import { AdjustmentInput } from '../../../core/reconciliation/workspace-reconciliation.service';
import {
  Adjustment,
  CanonicalEvent,
} from '../../../domain/canonical-model';

@Component({
  selector: 'ddm-reconciliation-adjustments',
  imports: [FormsModule, TranslocoDirective],
  templateUrl: './reconciliation-adjustments.component.html',
  styleUrl: './reconciliation-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReconciliationAdjustmentsComponent {
  readonly events = input.required<readonly CanonicalEvent[]>();
  readonly adjustments = input.required<readonly Adjustment[]>();
  readonly addRequested = output<AdjustmentInput>();
  readonly removeRequested = output<string>();

  protected target = '';
  protected reason = '';
  protected field: 'quantity' | 'amount' = 'quantity';
  protected before = '';
  protected after = '';

  protected add(): void {
    this.addRequested.emit({
      targetFingerprint: this.target,
      reason: this.reason,
      field: this.field,
      before: this.before,
      after: this.after,
    });
    this.reason = '';
    this.before = '';
    this.after = '';
  }
}
