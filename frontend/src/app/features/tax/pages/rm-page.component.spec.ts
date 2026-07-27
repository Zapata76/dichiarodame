/**
 * Purpose: Verifies RM workspace gating, explicit review, totals, and mapping drill-down.
 * Boundaries:
 * - Uses a fake workflow, bundled translations, and synthetic values only.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import {
  RM_RULE_SET_VERSION,
  RmCalculationResponse,
  RmRoundedAmount,
} from '../../../core/tax/rm-model';
import { WorkspaceRmService } from '../../../core/tax/workspace-rm.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { CanonicalEvent } from '../../../domain/canonical-model';
import { money } from '../../../domain/value-objects';
import { RmPageComponent } from './rm-page.component';

class RmTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('RmPageComponent', () => {
  const workflow = { run: vi.fn() };

  beforeEach(async () => {
    vi.clearAllMocks();
    workflow.run.mockReturnValue(of(response()));
    await TestBed.configureTestingModule({
      imports: [RmPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: RmTestLoader,
        }),
        { provide: WorkspaceRmService, useValue: workflow },
      ],
    }).compileComponents();
  });

  it('requires an active volatile workspace', async () => {
    const fixture = TestBed.createComponent(RmPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa prima un workspace',
    );
    expect(fixture.nativeElement.querySelector('table select')).toBeNull();
    await (fixture.componentInstance as unknown as { calculate(): Promise<void> }).calculate();
  });
  it('collects classification and withholding review then renders mapping', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RM_RULE_SET_VERSION,
    });
    store.update((workspace) => ({
      ...workspace,
      state: 'reconciled',
      canonicalEvents: [incomeEvent(), withholdingEvent()],
    }));
    const fixture = TestBed.createComponent(RmPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const category = fixture.nativeElement.querySelector(
      'table select',
    ) as HTMLSelectElement;
    category.value = 'foreign_account_interest';
    category.dispatchEvent(new Event('change'));
    const state = fixture.nativeElement.querySelector(
      'table input[pattern]',
    ) as HTMLInputElement;
    state.value = '069';
    state.dispatchEvent(new Event('input'));
    const candidate = fixture.nativeElement.querySelector(
      'table td .checkbox input',
    ) as HTMLInputElement;
    candidate.click();
    candidate.click();
    const review = fixture.nativeElement.querySelector(
      'table .review input',
    ) as HTMLInputElement;
    review.click();
    const controlAmount = fixture.nativeElement.querySelector(
      'input[name="controlAmount"]',
    ) as HTMLInputElement;
    controlAmount.value = '10';
    controlAmount.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    const calculate = [...fixture.nativeElement.querySelectorAll('button')].find(
      (button: HTMLButtonElement) =>
        button.textContent?.includes('Calcola il Quadro RM'),
    ) as HTMLButtonElement;
    calculate.click();
    await vi.waitFor(() => expect(workflow.run).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(workflow.run).toHaveBeenCalledWith(
      expect.objectContaining({
        classifications: [
          expect.objectContaining({
            category: 'foreign_account_interest',
            stateCode: '069',
          }),
        ],
        withholdingLinks: [
          expect.objectContaining({
            incomeFingerprint: 'a'.repeat(64),
            withholdingFingerprints: ['c'.repeat(64)],
          }),
        ],
        controlReports: [
          expect.objectContaining({
            reportType: '1042_s',
            amount: { amount: '10', currency: 'EUR' },
          }),
        ],
      }),
    );
    expect(fixture.nativeElement.textContent).toContain('Totali analitici');
    expect(fixture.nativeElement.textContent).toContain('RM31.1');
    expect(fixture.nativeElement.textContent).toContain('3');
  });

  it('renders an empty completed result without optional drill-down rows', async () => {
    workflow.run.mockReturnValueOnce(of(emptyResponse()));
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RM_RULE_SET_VERSION,
    });
    store.update((workspace) => ({
      ...workspace,
      state: 'reconciled',
      canonicalEvents: [incomeEvent()],
    }));
    const fixture = TestBed.createComponent(RmPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const calculate = [...fixture.nativeElement.querySelectorAll('button')].find(
      (button: HTMLButtonElement) =>
        button.textContent?.includes('Calcola il Quadro RM'),
    ) as HTMLButtonElement;
    calculate.click();
    await vi.waitFor(() => expect(workflow.run).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('Totali analitici');
    expect(fixture.nativeElement.textContent).not.toContain(
      'RM_SYNTHETIC_VISIBLE_BLOCKER',
    );
  });
});

function incomeEvent(): CanonicalEvent {
  return {
    schemaVersion: '1.0.0' as const,
    eventId: 'event.synthetic.rm',
    fingerprint: 'a'.repeat(64),
    eventType: 'interest' as const,
    status: 'normalized' as const,
    source: {
      documentHash: 'b'.repeat(64), locator: 'synthetic:interest',
      adapterId: 'synthetic', adapterVersion: '1.0.0', rawRecordId: 'raw.synthetic.rm',
    },
    instrumentId: null,
    tradeDate: null,
    settlementDate: null,
    paymentDate: '2025-02-10',
    snapshotDate: null,
    quantity: null,
    amount: money('10', 'EUR'),
    attributes: { sourceType: 'Broker Interest Received' },
    warnings: [],
  };
}

function withholdingEvent(): CanonicalEvent {
  return {
    ...incomeEvent(),
    eventId: 'event.synthetic.rm.withholding',
    fingerprint: 'c'.repeat(64),
    eventType: 'withholding_tax',
    amount: money('-1', 'EUR'),
  };
}

function response(): RmCalculationResponse {
  return {
    schemaVersion: '1.0.0',
    status: 'complete',
    filingReadiness: 'calculation_complete',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RM_RULE_SET_VERSION,
    ruleSetManifestSha256: 'c'.repeat(64),
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rm.standard',
      kind: 'rm_foreign_capital_income',
      label: 'Synthetic RM',
      options: {
        temporalCriterion: 'payment_date',
        taxableBase: 'gross_foreign_withholding',
        aggregation: 'type_and_state',
        foreignTaxCredit: 'out_of_scope',
      },
      selected: true,
    },
    operations: [{
      status: 'complete',
      incomeFingerprint: 'a'.repeat(64),
      eventType: 'interest',
      paymentDate: '2025-02-10',
      originalCurrency: 'EUR',
      category: 'foreign_account_interest',
      stateCode: '069',
      formLine: 'RM31',
      rmTypeCode: 'G',
      taxRate: '26',
      analyticAmounts: {
        grossIncome: '10', foreignWithholding: '0', substituteTax: '2.6',
      },
      roundedAmounts: {
        grossIncome: amount('10'), foreignWithholding: amount('0'),
        substituteTax: amount('2.6'),
      },
      classification: {
        eventFingerprint: 'a'.repeat(64),
        category: 'foreign_account_interest',
        stateCode: '069',
        rationale: 'Synthetic documented classification.',
        sourceDocumentHash: 'b'.repeat(64),
        sourceLocator: 'synthetic:classification',
      },
      withholdingLink: {
        incomeFingerprint: 'a'.repeat(64),
        withholdingFingerprints: [],
        rationale: 'Synthetic reviewed empty link.',
        sourceDocumentHash: 'b'.repeat(64),
        sourceLocator: 'synthetic:withholding-review',
      },
      determination: {
        schemaVersion: '1.0.0',
        determinationId: 'determination.rm.synthetic',
        determinationType: 'rm_foreign_capital_income',
        inputFingerprints: ['a'.repeat(64)],
        scenarioId: 'scenario.rm.standard',
        ruleSetVersion: RM_RULE_SET_VERSION,
        amounts: { substituteTax: money('2.6', 'EUR') },
        status: 'normalized',
        warnings: [],
      },
      lineage: {
        rateSnapshotIds: ['rate.synthetic.rm'],
        ruleIds: ['RM-SCOPE-001', 'RM-TAX-001'],
        inputFingerprints: ['a'.repeat(64)],
        withholdingFingerprints: [],
        classificationSourceDocumentHash: 'b'.repeat(64),
        classificationSourceLocator: 'synthetic:classification',
      },
      finding: {
        code: 'RM_SYNTHETIC_VISIBLE_FINDING',
        reference: 'a'.repeat(64),
      },
    }],
    totals: {
      amounts: {
        grossIncome: amount('10'),
        foreignWithholding: amount('0'),
        substituteTax: amount('2.6'),
      },
      groups: [{
        groupKey: 'foreign_account_interest|069',
        category: 'foreign_account_interest',
        stateCode: '069',
        formLine: 'RM31',
        rmTypeCode: 'G',
        incomeFingerprints: ['a'.repeat(64)],
        amounts: {
          grossIncome: amount('10'),
          substituteTax: amount('2.6'),
        },
      }],
      controls: [{
        controlId: 'control.synthetic.rm',
        reportType: '1042_s',
        category: 'foreign_account_interest',
        stateCode: '069',
        authority: 'control_only',
        precision: 'whole_euro',
        analyticAmount: '10',
        comparableAmount: '10',
        controlAmount: '10',
        difference: '0',
        status: 'match',
        roundingExplanation: 'Whole-euro values match.',
        sourceDocumentHash: 'b'.repeat(64),
        sourceLocator: 'synthetic:control',
      }],
      authority: 'canonical_analytic_events',
    },
    blockers: [{
      code: 'RM_SYNTHETIC_VISIBLE_BLOCKER',
      reference: 'a'.repeat(64),
    }],
    calculationSemanticHash: 'd'.repeat(64),
    formMapping: {
      schemaVersion: '1.0.0',
      mappingVersion: 'redditi-pf-2026.rm.1.0.0',
      model: 'RedditiPf2026',
      framework: 'RM',
      section: 'II-A',
      rows: [{
        rowId: 'RM31.1',
        formLine: 'RM31',
        typeCode: 'G',
        stateCode: '069',
        category: 'foreign_account_interest',
        ratePercent: '26',
        sourceGroupKeys: ['foreign_account_interest|069'],
        fields: [{
          path: 'RM31.1.8',
          analytic: '2.6',
          rounded: '3',
          scale: '0',
          method: 'half_up',
          sourceTotal: 'substituteTax',
        }],
      }],
    },
    semanticHash: 'e'.repeat(64),
  };
}

function amount(value: string): RmRoundedAmount {
  return { analytic: value, rounded: value, scale: '2', method: 'half_up' };
}
function emptyResponse(): RmCalculationResponse {
  const complete = response();
  return {
    ...complete,
    operations: [],
    totals: { ...complete.totals, groups: [], controls: [] },
    blockers: [],
    formMapping: { ...complete.formMapping, rows: [] },
  };
}
