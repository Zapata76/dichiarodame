/**
 * Purpose: Verifies accessible reconciliation entry states and rendered deterministic evidence.
 * Boundaries:
 * - Uses a fake workflow and bundled translations without HTTP or persistence.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { ReconciliationRunBundle } from '../../../core/reconciliation/reconciliation-model';
import { WorkspaceReconciliationService } from '../../../core/reconciliation/workspace-reconciliation.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { CanonicalEvent } from '../../../domain/canonical-model';
import { ReconciliationPageComponent } from './reconciliation-page.component';

class ReconciliationTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('ReconciliationPageComponent', () => {
  const workflow = {
    run: vi.fn(),
    addAdjustment: vi.fn(),
    removeAdjustment: vi.fn(),
  };

  beforeEach(async () => {
    vi.clearAllMocks();
    workflow.run.mockReturnValue(of(resultBundle()));
    await TestBed.configureTestingModule({
      imports: [ReconciliationPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: ReconciliationTestLoader,
        }),
        {
          provide: WorkspaceReconciliationService,
          useValue: workflow,
        },
      ],
    }).compileComponents();
  });

  it('requires an active volatile workspace', async () => {
    const fixture = TestBed.createComponent(ReconciliationPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa prima un workspace',
    );
    expect(fixture.nativeElement.querySelector('button')).toBeNull();
  });

  it('runs the workflow and renders quantity evidence and semantic hash', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    store.update((workspace) => ({
      ...workspace,
      state: 'needs_review',
      canonicalEvents: [event()],
    }));
    const fixture = TestBed.createComponent(ReconciliationPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    const runButton = [...fixture.nativeElement.querySelectorAll('button')].find(
      (button: HTMLButtonElement) =>
        button.textContent?.includes('Valida e riconcilia'),
    ) as HTMLButtonElement;

    runButton.click();
    await vi.waitFor(() => expect(workflow.run).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain(
      'Riconciliazione completa',
    );
    expect(fixture.nativeElement.textContent).toContain('instrument.synthetic');
    expect(fixture.nativeElement.textContent).toContain('reconciliation-hash');
  });
});

function resultBundle(): ReconciliationRunBundle {
  return {
    validation: {
      status: 'complete',
      semanticHash: 'validation-hash',
      counts: { eventCount: 1, openingLotCount: 0, adjustmentCount: 0 },
      blockers: [],
      warnings: [],
    },
    reconciliation: {
      status: 'complete',
      semanticHash: 'reconciliation-hash',
      quantity: [
        {
          scopeId: 'scope.default',
          instrumentId: 'instrument.synthetic',
          opening: '0',
          eventDelta: '1',
          expectedClosing: '1',
          actualClosing: '1',
          difference: '0',
          tolerance: '0',
          status: 'complete',
        },
      ],
      cash: [],
      incomeLinks: [],
      blockers: [],
      warnings: [],
    },
    lots: {
      status: 'complete',
      semanticHash: 'lots-hash',
      strategy: {
        strategyId: 'explicit-lot-order',
        version: '1.0.0',
        order: 'oldest_first',
        costScale: '8',
        rounding: 'half_up',
      },
      lots: [],
      allocations: [],
      transferLinks: [],
      blockers: [],
      warnings: [],
    },
  };
}

function event(): CanonicalEvent {
  return {
    schemaVersion: '1.0.0',
    eventId: 'event.synthetic',
    fingerprint: 'a'.repeat(64),
    eventType: 'position_snapshot',
    status: 'normalized',
    source: {
      documentHash: 'b'.repeat(64),
      locator: 'synthetic:1',
      adapterId: 'synthetic',
      adapterVersion: '1.0.0',
      rawRecordId: 'raw.synthetic',
    },
    instrumentId: 'instrument.synthetic',
    tradeDate: null,
    settlementDate: null,
    paymentDate: null,
    snapshotDate: '2025-12-31',
    quantity: null,
    amount: null,
    attributes: {},
    warnings: [],
  };
}
