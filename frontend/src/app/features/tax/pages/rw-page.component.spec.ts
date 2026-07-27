/**
 * Purpose: Verifies RW comparison is visible before explicit selection and mapping.
 * Boundaries:
 * - Uses a fake local API, bundled translations, and synthetic values only.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { RwApiService } from '../../../core/tax/rw-api.service';
import {
  RW_RULE_SET_VERSION,
  RwCalculationResponse,
  RwScenario,
} from '../../../core/tax/rw-model';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { RwPageComponent } from './rw-page.component';

class RwTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('RwPageComponent', () => {
  const api = { calculate: vi.fn() };

  beforeEach(async () => {
    vi.clearAllMocks();
    api.calculate.mockReturnValue(of(response(false)));
    await TestBed.configureTestingModule({
      imports: [RwPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: RwTestLoader,
        }),
        { provide: RwApiService, useValue: api },
      ],
    }).compileComponents();
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RW_RULE_SET_VERSION,
    });
    store.update((workspace) => ({ ...workspace, state: 'reconciled' }));
  });

  it('compares all scenarios before a confirmed mapping', async () => {
    const fixture = TestBed.createComponent(RwPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const compare = button(fixture.nativeElement, 'Confronta gli scenari RW');
    compare.click();
    await vi.waitFor(() => expect(api.calculate).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(api.calculate.mock.calls[0][0].scenarioSelection).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('Analytical holdings');
    expect(fixture.nativeElement.textContent).toContain(
      'Homogeneous code/state aggregation',
    );
    expect(fixture.nativeElement.textContent).toContain(
      'Unitary financial relationship',
    );
    expect(fixture.nativeElement.textContent).toContain(
      'RW_SCENARIO_CONFIRMATION_REQUIRED',
    );
    expect(TestBed.inject(SessionWorkspaceStore).workspace()?.state).toBe(
      'blocked',
    );
  });

  it('sends documentary explicit selection before rendering form fields', async () => {
    api.calculate
      .mockReturnValueOnce(of(response(false)))
      .mockReturnValueOnce(of(response(true)));
    const fixture = TestBed.createComponent(RwPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    button(fixture.nativeElement, 'Confronta gli scenari RW').click();
    await vi.waitFor(() => expect(api.calculate).toHaveBeenCalledOnce());
    fixture.detectChanges();
    const choices = [
      ...fixture.nativeElement.querySelectorAll('article button'),
    ] as HTMLButtonElement[];
    choices[0].click();
    fixture.detectChanges();
    setInput(fixture.nativeElement, 'selectionRationale', 'Verified analytical rows');
    setInput(fixture.nativeElement, 'selectionHash', 'f'.repeat(64));
    setInput(fixture.nativeElement, 'selectionLocator', 'synthetic:selection');
    const confirmation = fixture.nativeElement.querySelector(
      'input[name="selectionConfirmed"]',
    ) as HTMLInputElement;
    confirmation.click();
    fixture.detectChanges();
    button(fixture.nativeElement, 'Conferma e genera il mapping').click();
    await vi.waitFor(() => expect(api.calculate).toHaveBeenCalledTimes(2));
    fixture.detectChanges();

    expect(api.calculate.mock.calls[1][0].scenarioSelection).toEqual(
      expect.objectContaining({
        scenarioId: 'scenario.rw.analytical',
        confirmed: true,
        sourceDocumentHash: 'f'.repeat(64),
      }),
    );
    expect(fixture.nativeElement.textContent).toContain('RW1.3');
    const workspace = TestBed.inject(SessionWorkspaceStore).workspace();
    expect(workspace?.state).toBe('calculated');
    expect(workspace?.formMappings).toContainEqual(
      expect.objectContaining({
        kind: 'rw_scenario_selection',
        framework: 'RW',
        confirmed: true,
      }),
    );
  });
});

function response(complete: boolean): RwCalculationResponse {
  return {
    schemaVersion: '1.0.0',
    status: complete ? 'complete' : 'blocked',
    filingReadiness: complete ? 'calculation_complete' : 'not_ready',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RW_RULE_SET_VERSION,
    ruleSetManifestSha256: 'a'.repeat(64),
    scenarioSelection: complete ? {
      scenarioId: 'scenario.rw.analytical',
      confirmed: true,
      rationale: 'Synthetic selection',
      sourceDocumentHash: 'f'.repeat(64),
      sourceLocator: 'synthetic:selection',
    } : null,
    selectedScenarioId: complete ? 'scenario.rw.analytical' : null,
    scenarios: [
      scenario('scenario.rw.analytical', 'Analytical holdings', true, '1'),
      scenario(
        'scenario.rw.homogeneous',
        'Homogeneous code/state aggregation',
        true,
        '1',
      ),
      scenario(
        'scenario.rw.unitary',
        'Unitary financial relationship',
        false,
        '0',
      ),
    ],
    comparisons: [
      {
        scenarioId: 'scenario.rw.analytical',
        available: true,
        rowCount: '1',
        rowCountDifference: '0',
        initialValueDifference: '0',
        finalValueDifference: '0',
        ivafeDifference: '0',
        explanation: 'Synthetic analytical comparison.',
      },
    ],
    blockers: complete ? [] : [{
      code: 'RW_SCENARIO_CONFIRMATION_REQUIRED',
      reference: 'scenarioSelection',
    }],
    calculationSemanticHash: 'b'.repeat(64),
    formMapping: {
      mappingVersion: 'redditi-pf-2026.rw.1.0.0',
      model: 'RedditiPf2026',
      framework: 'RW',
      section: 'RW',
      scenarioId: complete ? 'scenario.rw.analytical' : null,
      rows: complete ? [{
        rowId: 'RW1',
        sourceRowId: 'holding.local.1',
        sourceHoldingIds: ['holding.local.1'],
        fields: [{
          path: 'RW1.3',
          analytic: '2',
          rounded: '2',
          scale: 'literal',
          method: 'none',
          source: 'activityCode',
        }],
      }] : [],
      totals: [],
    },
    semanticHash: 'c'.repeat(64),
  };
}

function scenario(
  scenarioId: RwScenario['scenarioId'],
  label: string,
  available: boolean,
  rowCount: string,
): RwScenario {
  return {
    scenarioId,
    label,
    available,
    rows: [],
    summary: {
      rowCount,
      initialValue: rowCount === '0' ? '0' : '1000',
      finalValue: rowCount === '0' ? '0' : '1200',
      ivafe: {
        analytic: rowCount === '0' ? '0' : '2.4',
        rounded: rowCount === '0' ? '0' : '2.4',
        scale: '2',
        method: 'half_up',
      },
    },
    blockers: [],
  };
}

function button(root: HTMLElement, text: string): HTMLButtonElement {
  const match = [...root.querySelectorAll('button')].find(
    (candidate) => candidate.textContent?.includes(text),
  );
  if (!(match instanceof HTMLButtonElement)) {
    throw new Error(`Button not found: ${text}`);
  }
  return match;
}

function setInput(root: HTMLElement, name: string, value: string): void {
  const input = root.querySelector(`input[name="${name}"]`);
  if (!(input instanceof HTMLInputElement)) {
    throw new Error(`Input not found: ${name}`);
  }
  input.value = value;
  input.dispatchEvent(new Event('input'));
}
