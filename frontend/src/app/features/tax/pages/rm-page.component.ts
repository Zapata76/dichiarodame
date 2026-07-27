/**
 * Purpose: Presents explicit RM classification, withholding review, controls, and drill-down.
 * Boundaries:
 * - Contains no HttpClient, persistence, broker parsing, or tax algorithm.
 */
import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { firstValueFrom } from 'rxjs';
import { CanonicalEvent } from '../../../domain/canonical-model';
import {
  RM_RULE_SET_VERSION,
  RmCalculationResponse,
  RmClassificationCategory,
  RmControlReport,
  RmIncomeClassification,
  RmSupportedCategory,
  RmWithholdingLink,
} from '../../../core/tax/rm-model';
import { WorkspaceRmService } from '../../../core/tax/workspace-rm.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { RmResultComponent } from './rm-result.component';

interface IncomeRow {
  readonly fingerprint: string;
  readonly eventType: 'dividend' | 'interest';
  readonly paymentDate: string;
  readonly originalAmount: string;
  readonly originalCurrency: string;
  readonly instrumentId: string | null;
  category: RmClassificationCategory;
  stateCode: string;
  withholdingReviewed: boolean;
  selectedWithholdings: string[];
  readonly withholdingCandidates: readonly CanonicalEvent[];
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

@Component({
  selector: 'ddm-rm-page',
  imports: [FormsModule, RouterLink, TranslocoDirective, RmResultComponent],
  templateUrl: './rm-page.component.html',
  styleUrl: './rm-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RmPageComponent implements OnInit {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly workflow = inject(WorkspaceRmService);

  protected incomes: IncomeRow[] = [];
  protected controlType: RmControlReport['reportType'] = '1042_s';
  protected controlCategory: RmSupportedCategory =
    'foreign_dividend_non_qualified';
  protected controlStateCode = '069';
  protected controlAmount = '';
  protected controlPrecision: RmControlReport['precision'] = 'whole_euro';
  protected controlSourceHash = '';
  protected controlSourceLocator = '';
  protected readonly busy = signal(false);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly result = signal<RmCalculationResponse | null>(null);
  protected readonly canRun = computed(() => {
    const workspace = this.store.workspace();
    return (
      workspace !== null &&
      workspace.taxYear === '2025' &&
      workspace.formYear === '2026' &&
      [
        RM_RULE_SET_VERSION,
        'it-2025-pf2026.0.4.0',
      ].includes(workspace.ruleSetVersion) &&
      ['reconciled', 'calculated', 'exported'].includes(workspace.state)
    );
  });

  ngOnInit(): void {
    const workspace = this.store.workspace();
    if (workspace === null) {
      return;
    }
    const withholdings = workspace.canonicalEvents.filter(
      (event) => event.eventType === 'withholding_tax',
    );
    this.incomes = workspace.canonicalEvents
      .filter(isIncome)
      .map((event): IncomeRow => {
        const candidates = withholdings.filter(
          (withholding) =>
            withholding.paymentDate === event.paymentDate &&
            withholding.instrumentId === event.instrumentId &&
            withholding.amount?.currency === event.amount?.currency,
        );
        return {
          fingerprint: event.fingerprint,
          eventType: event.eventType,
          paymentDate: event.paymentDate ?? '',
          originalAmount: event.amount?.amount ?? '',
          originalCurrency: event.amount?.currency ?? '',
          instrumentId: event.instrumentId,
          category: 'unclassified',
          stateCode: '000',
          withholdingReviewed: false,
          selectedWithholdings: candidates.map(
            (candidate) => candidate.fingerprint,
          ),
          withholdingCandidates: candidates,
          sourceDocumentHash: event.source.documentHash,
          sourceLocator: event.source.locator,
        };
      });
  }

  protected toggleWithholding(
    row: IncomeRow,
    fingerprint: string,
    event: Event,
  ): void {
    const selected = (event.target as HTMLInputElement).checked;
    row.selectedWithholdings = selected
      ? [...new Set([...row.selectedWithholdings, fingerprint])]
      : row.selectedWithholdings.filter((item) => item !== fingerprint);
  }

  protected async calculate(): Promise<void> {
    if (this.busy() || !this.canRun()) {
      return;
    }
    this.busy.set(true);
    this.statusKey.set(null);
    try {
      const response = await firstValueFrom(
        this.workflow.run({
          classifications: this.incomes.map(toClassification),
          withholdingLinks: this.incomes
            .filter((row) => row.withholdingReviewed)
            .map(toWithholdingLink),
          controlReports: this.controlReports(),
        }),
      );
      this.result.set(response);
      this.statusKey.set(
        response.status === 'complete'
          ? 'rm.statusComplete'
          : 'rm.statusBlocked',
      );
    } catch {
      this.statusKey.set('rm.error');
    } finally {
      this.busy.set(false);
    }
  }

  private controlReports(): readonly RmControlReport[] {
    if (this.controlAmount.trim() === '') {
      return [];
    }
    return [{
      controlId: 'control.user.rm.1',
      reportType: this.controlType,
      category: this.controlCategory,
      stateCode: this.controlStateCode.trim(),
      amount: { amount: this.controlAmount.trim(), currency: 'EUR' },
      precision: this.controlPrecision,
      sourceDocumentHash: this.controlSourceHash.trim().toLowerCase(),
      sourceLocator: this.controlSourceLocator.trim(),
    }];
  }
}

function isIncome(
  event: CanonicalEvent,
): event is CanonicalEvent & { eventType: 'dividend' | 'interest' } {
  return event.eventType === 'dividend' || event.eventType === 'interest';
}

function toClassification(row: IncomeRow): RmIncomeClassification {
  return {
    eventFingerprint: row.fingerprint,
    category: row.category,
    stateCode: row.stateCode.trim(),
    rationale: supported(row.category)
      ? 'User-confirmed RM classification and foreign state.'
      : 'Income remains ambiguous, unclassified, or unsupported.',
    sourceDocumentHash: row.sourceDocumentHash,
    sourceLocator: row.sourceLocator,
  };
}

function toWithholdingLink(row: IncomeRow): RmWithholdingLink {
  return {
    incomeFingerprint: row.fingerprint,
    withholdingFingerprints: [...row.selectedWithholdings].sort(),
    rationale: row.selectedWithholdings.length === 0
      ? 'User reviewed the source and confirmed no linked foreign withholding.'
      : 'User reviewed same-date, same-instrument withholding candidates.',
    sourceDocumentHash: row.sourceDocumentHash,
    sourceLocator: row.sourceLocator,
  };
}

function supported(category: RmClassificationCategory): boolean {
  return [
    'foreign_dividend_non_qualified',
    'foreign_account_interest',
    'foreign_corporate_bond_coupon',
  ].includes(category);
}
