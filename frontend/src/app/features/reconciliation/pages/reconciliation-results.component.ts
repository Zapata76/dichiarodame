/**
 * Purpose: Renders deterministic reconciliation, lot, transfer, blocker, and warning evidence.
 * Boundaries:
 * - Pure presentation: no HTTP, workspace mutation, persistence, or calculation.
 */
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  input,
} from '@angular/core';
import { TranslocoDirective } from '@jsverse/transloco';
import { ReconciliationRunBundle } from '../../../core/reconciliation/reconciliation-model';

@Component({
  selector: 'ddm-reconciliation-results',
  imports: [TranslocoDirective],
  templateUrl: './reconciliation-results.component.html',
  styleUrl: './reconciliation-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReconciliationResultsComponent {
  readonly result = input.required<ReconciliationRunBundle>();
  protected readonly findings = computed(() => {
    const result = this.result();
    return [
      ...result.validation.blockers,
      ...result.reconciliation.blockers,
      ...result.lots.blockers,
      ...result.validation.warnings,
      ...result.reconciliation.warnings,
      ...result.lots.warnings,
    ].filter(
      (finding, index, items) =>
        items.findIndex(
          (candidate) =>
            candidate.code === finding.code &&
            candidate.reference === finding.reference,
        ) === index,
    );
  });
}
