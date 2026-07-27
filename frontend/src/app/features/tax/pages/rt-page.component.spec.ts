/**
 * Purpose: Verifies RT workspace gating, explicit classification, totals, and form drill-down.
 * Boundaries:
 * - Uses a fake workflow, bundled translations, and synthetic values only.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { currency, money, quantity } from '../../../domain/value-objects';
import {
  RT_RULE_SET_VERSION,
  RtCalculationResponse,
} from '../../../core/tax/rt-model';
import { WorkspaceRtService } from '../../../core/tax/workspace-rt.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { RtPageComponent } from './rt-page.component';

class RtTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('RtPageComponent', () => {
  const workflow = { run: vi.fn() };

  beforeEach(async () => {
    vi.clearAllMocks();
    workflow.run.mockReturnValue(of(response()));
    await TestBed.configureTestingModule({
      imports: [RtPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: RtTestLoader,
        }),
        { provide: WorkspaceRtService, useValue: workflow },
      ],
    }).compileComponents();
  });

  it('requires an active volatile workspace', async () => {
    const fixture = TestBed.createComponent(RtPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa prima un workspace',
    );
    expect(fixture.nativeElement.querySelector('select')).toBeNull();
  });

  it('shows missing instruments and reconciliation prerequisites', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RT_RULE_SET_VERSION,
    });
    const fixture = TestBed.createComponent(RtPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Nessuno strumento normalizzato',
    );
    expect(fixture.nativeElement.textContent).toContain(
      'Prima completa la riconciliazione',
    );
  });

  it('collects classification and renders analytic and mapped values', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RT_RULE_SET_VERSION,
    });
    store.update((workspace) => ({
      ...workspace,
      state: 'reconciled',
      sourceDocumentRefs: [
        {
          schemaVersion: '1.0.0',
          documentId: 'doc.synthetic.rt',
          contentSha256: 'a'.repeat(64),
          role: 'activity',
          adapterId: 'synthetic',
          adapterVersion: '1.0.0',
        },
      ],
      instruments: [
        {
          schemaVersion: '1.0.0',
          instrumentId: 'instrument.synthetic.rt',
          identifierType: 'stable',
          identifierValue: 'synthetic-rt',
          isin: null,
          conid: null,
          ticker: null,
          displayName: 'Synthetic equity',
          currency: currency('EUR'),
          instrumentType: 'STK',
          status: 'normalized',
        },
      ],
    }));
    const fixture = TestBed.createComponent(RtPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const classification = fixture.nativeElement.querySelector(
      'table select',
    ) as HTMLSelectElement;
    classification.value = 'ordinary_equity_non_qualified';
    classification.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    const calculate = [...fixture.nativeElement.querySelectorAll('button')].find(
      (button: HTMLButtonElement) =>
        button.textContent?.includes('Calcola il Quadro RT'),
    ) as HTMLButtonElement;
    calculate.click();
    await vi.waitFor(() => expect(workflow.run).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(workflow.run).toHaveBeenCalledWith(
      expect.objectContaining({
        classifications: [
          expect.objectContaining({
            category: 'ordinary_equity_non_qualified',
          }),
        ],
      }),
    );
    expect(fixture.nativeElement.textContent).toContain('Totali analitici');
    expect(fixture.nativeElement.textContent).toContain('RT73');
    expect(fixture.nativeElement.textContent).toContain('5');
  });
});

function response(): RtCalculationResponse {
  return {
    schemaVersion: '1.0.0',
    status: 'partial',
    filingReadiness: 'not_ready',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RT_RULE_SET_VERSION,
    ruleSetManifestSha256: 'b'.repeat(64),
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rt.standard',
      kind: 'rt_ordinary_equity',
      label: 'Synthetic RT',
      options: {
        costMethod: 'newest_first',
        proceedsDate: 'trade_date',
        costDate: 'acquisition_date',
      },
      selected: true,
    },
    operations: [
      {
        status: 'complete',
        instrumentId: 'instrument.synthetic.rt',
        disposalFingerprint: 'e'.repeat(64),
        tradeDate: '2025-04-10',
        quantity: '1',
        originalCurrency: 'EUR',
        analyticAmounts: {
          netProceeds: '20',
          historicalCost: '10',
          resultBeforeLosses: '10',
        },
        roundedAmounts: {},
        allocations: [
          {
            schemaVersion: '1.0.0',
            allocationId: 'allocation.synthetic.rt',
            disposalFingerprint: 'e'.repeat(64),
            taxLotId: 'lot.synthetic.rt',
            quantity: quantity('1'),
            allocatedCost: money('10', 'EUR'),
          },
        ],
        determination: {
          schemaVersion: '1.0.0',
          determinationId: 'determination.synthetic.rt',
          determinationType: 'rt_ordinary_equity_disposal',
          inputFingerprints: ['e'.repeat(64)],
          scenarioId: 'scenario.rt.standard',
          ruleSetVersion: RT_RULE_SET_VERSION,
          amounts: { resultBeforeLosses: money('10', 'EUR') },
          status: 'normalized',
          warnings: [],
        },
        lineage: {
          rateSnapshotIds: [],
          lotIds: ['lot.synthetic.rt'],
          ruleIds: ['RT-BASIS-001', 'RT-LOTS-001'],
          inputFingerprints: ['e'.repeat(64)],
        },
        realizedComparison: {
          authority: 'control_only',
          analyticResult: '10',
          brokerResult: '9',
          difference: '1',
          sourceDocumentHash: 'f'.repeat(64),
          sourceLocator: 'synthetic:broker-control',
        },
        finding: null,
        classification: {
          instrumentId: 'instrument.synthetic.rt',
          category: 'ordinary_equity_non_qualified',
          rationale: 'Synthetic documented classification.',
          sourceDocumentHash: 'a'.repeat(64),
          sourceLocator: 'synthetic:classification',
        },
      },
    ],
    totals: {
      amounts: {
        substituteTax: {
          analytic: '4.68',
          rounded: '4.68',
          scale: '2',
          method: 'half_up',
        },
      },
      lossApplications: [],
    },
    residualLots: [],
    blockers: [
      {
        code: 'RT_INSTRUMENT_UNSUPPORTED',
        reference: 'f'.repeat(64),
      },
    ],
    calculationSemanticHash: 'c'.repeat(64),
    formMapping: {
      schemaVersion: '1.0.0',
      mappingVersion: 'redditi-pf-2026.rt.1.0.0',
      model: 'RedditiPf2026',
      framework: 'RT',
      section: 'II-A/II-B',
      fields: [
        {
          path: 'RT73',
          analytic: '4.68',
          rounded: '5',
          scale: '0',
          method: 'half_up',
          sourceTotal: 'substituteTax',
        },
      ],
    },
    semanticHash: 'd'.repeat(64),
  };
}
