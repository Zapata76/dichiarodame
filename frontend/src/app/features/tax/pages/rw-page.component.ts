/**
 * Purpose: Collects RW evidence, compares independent scenarios, and confirms one explicitly.
 * Boundaries:
 * - Contains no tax algorithm, persistence, broker parsing, or filing submission.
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
  RW_RULE_SET_VERSION,
  RwCalculationRequest,
  RwCalculationResponse,
  RwCategory,
  RwComparison,
  RwHoldingPeriod,
  RwMoney,
  RwRelationshipValuation,
  RwScenarioId,
  RwValueCriterion,
} from '../../../core/tax/rw-model';
import { WorkspaceRwService } from '../../../core/tax/workspace-rw.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';

interface HoldingDraft {
  holdingId: string;
  relationshipId: string;
  intermediaryGroupId: string;
  assetId: string;
  category: RwCategory;
  stateCode: string;
  ownershipPercent: string;
  valueCriterion: RwValueCriterion;
  periodStart: string;
  periodEnd: string;
  initialValue: string;
  finalValue: string;
  averageValue: string;
  maximumValue: string;
  preferentialJurisdiction: boolean;
  sourceDocumentHash: string;
  sourceLocator: string;
}

@Component({
  selector: 'ddm-rw-page',
  imports: [FormsModule, RouterLink, TranslocoDirective],
  templateUrl: './rw-page.component.html',
  styleUrl: './rw-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RwPageComponent {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly workflow = inject(WorkspaceRwService);
  private nextHolding = 2;

  protected holdings: HoldingDraft[] = [holdingDraft(1)];
  protected relationshipEvidence = false;
  protected relationshipInitialValue = '';
  protected relationshipFinalValue = '';
  protected relationshipSourceHash = '';
  protected relationshipSourceLocator = '';
  protected selectedScenario: RwScenarioId | null = null;
  protected selectionConfirmed = false;
  protected selectionRationale = '';
  protected selectionSourceHash = '';
  protected selectionSourceLocator = '';
  protected readonly busy = signal(false);
  protected readonly result = signal<RwCalculationResponse | null>(null);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly canSubmit = computed(
    () => {
      const workspace = this.store.workspace();
      return (
        !this.busy() &&
        this.holdings.length > 0 &&
        workspace !== null &&
        workspace.taxYear === '2025' &&
        workspace.formYear === '2026' &&
        workspace.ruleSetVersion === RW_RULE_SET_VERSION &&
        (
          ['reconciled', 'calculated', 'exported'].includes(workspace.state) ||
          (
            workspace.state === 'blocked' &&
            workspace.brokerComparisons.some(
              (record) => record['kind'] === 'rw_scenario_comparison',
            )
          )
        )
      );
    },
  );

  protected addHolding(): void {
    this.holdings = [...this.holdings, holdingDraft(this.nextHolding++)];
  }

  protected removeHolding(index: number): void {
    if (this.holdings.length > 1) {
      this.holdings = this.holdings.filter((_, item) => item !== index);
    }
  }

  protected chooseScenario(scenarioId: RwScenarioId): void {
    this.selectedScenario = scenarioId;
    this.selectionConfirmed = false;
    this.statusKey.set('rw.selectionNeedsConfirmation');
  }

  protected async calculate(): Promise<void> {
    if (!this.canSubmit()) {
      return;
    }
    this.busy.set(true);
    this.statusKey.set(null);
    try {
      const response = await firstValueFrom(this.workflow.run(this.request()));
      this.result.set(response);
      this.statusKey.set(
        response.status === 'complete'
          ? 'rw.statusComplete'
          : 'rw.statusComparison',
      );
    } catch {
      this.statusKey.set('rw.error');
    } finally {
      this.busy.set(false);
    }
  }

  protected comparison(scenarioId: RwScenarioId): RwComparison | undefined {
    return this.result()?.comparisons.find(
      (comparison) => comparison.scenarioId === scenarioId,
    );
  }

  private request(): RwCalculationRequest {
    return {
      schemaVersion: '1.0.0',
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RW_RULE_SET_VERSION,
      holdingPeriods: this.holdings.map(toHolding),
      relationshipValuations: this.relationships(),
      scenarioSelection: this.selection(),
    };
  }

  private relationships(): readonly RwRelationshipValuation[] {
    if (!this.relationshipEvidence) {
      return [];
    }
    const source = this.holdings[0];
    return [{
      relationshipId: source.relationshipId.trim(),
      stateCode: source.stateCode.trim(),
      ownershipPercent: source.ownershipPercent.trim(),
      valueCriterion: source.valueCriterion,
      periodStart: source.periodStart,
      periodEnd: source.periodEnd,
      initialValue: money(this.relationshipInitialValue),
      finalValue: money(this.relationshipFinalValue),
      preferentialJurisdiction: source.preferentialJurisdiction,
      sourceDocumentHash: this.relationshipSourceHash.trim().toLowerCase(),
      sourceLocator: this.relationshipSourceLocator.trim(),
    }];
  }

  private selection(): RwCalculationRequest['scenarioSelection'] {
    if (this.selectedScenario === null || !this.selectionConfirmed) {
      return null;
    }
    return {
      scenarioId: this.selectedScenario,
      confirmed: true,
      rationale: this.selectionRationale.trim(),
      sourceDocumentHash: this.selectionSourceHash.trim().toLowerCase(),
      sourceLocator: this.selectionSourceLocator.trim(),
    };
  }
}

function holdingDraft(index: number): HoldingDraft {
  return {
    holdingId: `holding.local.${index}`,
    relationshipId: 'relationship.local.1',
    intermediaryGroupId: 'intermediary.local.1',
    assetId: `asset.local.${index}`,
    category: 'listed_equity',
    stateCode: '',
    ownershipPercent: '100',
    valueCriterion: 'market_value',
    periodStart: '2025-01-01',
    periodEnd: '2025-12-31',
    initialValue: '',
    finalValue: '',
    averageValue: '',
    maximumValue: '',
    preferentialJurisdiction: false,
    sourceDocumentHash: '',
    sourceLocator: '',
  };
}

function toHolding(draft: HoldingDraft): RwHoldingPeriod {
  return {
    holdingId: draft.holdingId.trim(),
    relationshipId: draft.relationshipId.trim(),
    intermediaryGroupId: draft.intermediaryGroupId.trim(),
    assetId: draft.assetId.trim(),
    category: draft.category,
    stateCode: draft.stateCode.trim(),
    ownershipPercent: draft.ownershipPercent.trim(),
    valueCriterion: draft.valueCriterion,
    periodStart: draft.periodStart,
    periodEnd: draft.periodEnd,
    initialValue: money(draft.initialValue),
    finalValue: money(draft.finalValue),
    averageValue: optionalMoney(draft.averageValue),
    maximumValue: optionalMoney(draft.maximumValue),
    preferentialJurisdiction: draft.preferentialJurisdiction,
    sourceDocumentHash: draft.sourceDocumentHash.trim().toLowerCase(),
    sourceLocator: draft.sourceLocator.trim(),
  };
}

function money(amount: string): RwMoney {
  return { amount: amount.trim(), currency: 'EUR' as const };
}

function optionalMoney(amount: string): RwMoney | null {
  return amount.trim() === '' ? null : money(amount);
}
