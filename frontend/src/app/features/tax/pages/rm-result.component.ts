/**
 * Purpose: Renders RM totals, controls, operation lineage, blockers, and form rows.
 * Boundaries:
 * - Presentation-only child with no HTTP, workspace mutation, or tax algorithm.
 */
import { Component, Input } from '@angular/core';
import { TranslocoDirective } from '@jsverse/transloco';
import { RmCalculationResponse } from '../../../core/tax/rm-model';

@Component({
  selector: 'ddm-rm-result',
  imports: [TranslocoDirective],
  templateUrl: './rm-result.component.html',
  styleUrl: './rm-page.component.scss',
})
export class RmResultComponent {
  @Input({ required: true }) calculation!: RmCalculationResponse;

  protected amount(name: string): string {
    return this.calculation.totals.amounts[name]?.analytic ?? '0';
  }

  protected operationAmount(
    operation: RmCalculationResponse['operations'][number],
    name: string,
  ): string {
    return operation.analyticAmounts[name] || '—';
  }
}
