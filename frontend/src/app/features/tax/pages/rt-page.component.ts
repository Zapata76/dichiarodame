/**
 * Purpose: Presents explicit RT scope inputs and traceable calculation drill-down.
 * Responsibilities:
 * - Collect classification/loss evidence and render operations, totals, blockers, and form mapping.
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
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import {
  RT_RULE_SET_VERSION,
  RtCalculationResponse,
  RtClassificationCategory,
  RtInstrumentClassification,
  RtPriorLoss,
} from '../../../core/tax/rt-model';
import { WorkspaceRtService } from '../../../core/tax/workspace-rt.service';

interface ClassificationRow {
  readonly instrumentId: string;
  category: RtClassificationCategory;
  readonly sourceDocumentHash: string;
  readonly sourceLocator: string;
}

@Component({
  selector: 'ddm-rt-page',
  imports: [FormsModule, RouterLink, TranslocoDirective],
  templateUrl: './rt-page.component.html',
  styleUrl: './rt-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RtPageComponent implements OnInit {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly workflow = inject(WorkspaceRtService);

  protected classifications: ClassificationRow[] = [];
  protected lossYear = '2024';
  protected lossAmount = '';
  protected lossSourceType: RtPriorLoss['sourceType'] = 'prior_return';
  protected lossSourceHash = '';
  protected lossSourceLocator = '';
  protected readonly busy = signal(false);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly result = signal<RtCalculationResponse | null>(null);
  protected readonly canRun = computed(() => {
    const workspace = this.store.workspace();
    return (
      workspace !== null &&
      workspace.taxYear === '2025' &&
      workspace.formYear === '2026' &&
      [
        RT_RULE_SET_VERSION,
        'it-2025-pf2026.0.3.0',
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
    this.classifications = workspace.instruments.map((instrument) => {
      const event = workspace.canonicalEvents.find(
        (candidate) => candidate.instrumentId === instrument.instrumentId,
      );
      const document = workspace.sourceDocumentRefs[0];
      return {
        instrumentId: instrument.instrumentId,
        category: 'unreviewed',
        sourceDocumentHash:
          event?.source.documentHash ?? document?.contentSha256 ?? '',
        sourceLocator:
          event?.source.locator ??
          (document === undefined ? '' : `document:${document.documentId}`),
      };
    });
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
          classifications: this.classifications.map(toClassification),
          priorLosses: this.priorLosses(),
        }),
      );
      this.result.set(response);
      this.statusKey.set(
        response.status === 'complete'
          ? 'rt.statusComplete'
          : 'rt.statusBlocked',
      );
    } catch {
      this.statusKey.set('rt.error');
    } finally {
      this.busy.set(false);
    }
  }

  protected amount(name: string): string {
    return this.result()?.totals.amounts[name]?.analytic ?? '0';
  }

  private priorLosses(): readonly RtPriorLoss[] {
    if (this.lossAmount.trim() === '') {
      return [];
    }
    return [
      {
        lossId: `loss.user.${this.lossYear}`,
        taxYear: this.lossYear,
        sourceType: this.lossSourceType,
        amount: { amount: this.lossAmount.trim(), currency: 'EUR' },
        sourceDocumentHash: this.lossSourceHash.trim().toLowerCase(),
        sourceLocator: this.lossSourceLocator.trim(),
      },
    ];
  }
}

function toClassification(
  row: ClassificationRow,
): RtInstrumentClassification {
  return {
    instrumentId: row.instrumentId,
    category: row.category,
    rationale:
      row.category === 'ordinary_equity_non_qualified'
        ? 'User-confirmed ordinary non-qualified equity classification.'
        : 'Instrument classification is not supported or remains unreviewed.',
    sourceDocumentHash: row.sourceDocumentHash,
    sourceLocator: row.sourceLocator,
  };
}
