/**
 * Purpose: Presents governed rule metadata and attributed workspace rate snapshots.
 * Responsibilities:
 * - Collect explicit rate inputs, show fallback evidence, and remove manual snapshots.
 * Boundaries:
 * - Contains no HttpClient, browser persistence, tax determination, or current-year default.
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
import { ReferenceDataApiService } from '../../../core/reference-data/reference-data-api.service';
import {
  ReferenceRateResponse,
  RuleSetCatalogResponse,
} from '../../../core/reference-data/reference-data-model';
import { WorkspaceReferenceDataService } from '../../../core/reference-data/workspace-reference-data.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';

@Component({
  selector: 'ddm-reference-data-page',
  imports: [FormsModule, RouterLink, TranslocoDirective],
  templateUrl: './reference-data-page.component.html',
  styleUrl: './reference-data-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReferenceDataPageComponent implements OnInit {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly api = inject(ReferenceDataApiService);
  private readonly workflow = inject(WorkspaceReferenceDataService);

  protected date = '';
  protected baseCurrency = 'EUR';
  protected quoteCurrency = 'USD';
  protected manualEnabled = false;
  protected manualRate = '';
  protected manualReason = '';
  protected readonly busy = signal(false);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly catalog = signal<RuleSetCatalogResponse | null>(null);
  protected readonly lastResponse = signal<ReferenceRateResponse | null>(null);
  protected readonly snapshots = computed(() => {
    this.store.workspace();
    return this.workflow.snapshots();
  });
  protected readonly activeManifest = computed(() => {
    const workspace = this.store.workspace();
    return (
      this.catalog()?.ruleSets.find(
        (manifest) =>
          workspace !== null &&
          manifest.taxYear === workspace.taxYear &&
          manifest.formYear === workspace.formYear &&
          manifest.version === workspace.ruleSetVersion,
      ) ?? null
    );
  });

  async ngOnInit(): Promise<void> {
    const workspace = this.store.workspace();
    if (workspace !== null) {
      this.date = `${workspace.taxYear}-01-04`;
    }
    try {
      this.catalog.set(await firstValueFrom(this.api.ruleSets()));
    } catch {
      this.statusKey.set('referenceData.catalogError');
    }
  }

  protected async resolve(): Promise<void> {
    if (this.busy() || this.store.workspace() === null) {
      return;
    }
    this.busy.set(true);
    this.statusKey.set(null);
    try {
      const response = await firstValueFrom(
        this.workflow.resolve({
          requestId: requestId(
            this.date,
            this.baseCurrency,
            this.quoteCurrency,
          ),
          date: this.date,
          baseCurrency: this.baseCurrency.toUpperCase(),
          quoteCurrency: this.quoteCurrency.toUpperCase(),
          manualAdjustment: this.manualEnabled
            ? {
                rate: this.manualRate,
                reason: this.manualReason.trim(),
              }
            : null,
        }),
      );
      this.lastResponse.set(response);
      this.statusKey.set(
        response.status === 'complete'
          ? 'referenceData.resolved'
          : 'referenceData.blocked',
      );
    } catch {
      this.statusKey.set('referenceData.error');
    } finally {
      this.busy.set(false);
    }
  }

  protected removeManual(snapshotId: string): void {
    try {
      this.workflow.removeManual(snapshotId);
      this.lastResponse.set(null);
      this.statusKey.set('referenceData.manualRemoved');
    } catch {
      this.statusKey.set('referenceData.error');
    }
  }
}

function requestId(date: string, base: string, quote: string): string {
  const normalized = `rate.${date}.${base}.${quote}`.toUpperCase();
  if (!/^RATE\.\d{4}-\d{2}-\d{2}\.[A-Z]{3}\.[A-Z]{3}$/.test(normalized)) {
    throw new Error('Explicit date and ISO currencies are required.');
  }
  return normalized.toLowerCase();
}
