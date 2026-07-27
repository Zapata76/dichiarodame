/**
 * Purpose: Verifies accessible source selection and transient filename presentation.
 * Boundaries:
 * - Uses fake local intake services and bundled translations without network calls.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { BrowserFileIntakeService } from '../../../core/intake/browser-file-intake.service';
import { IntakeOutcome } from '../../../core/intake/intake-types';
import { WorkspaceIntakeService } from '../../../core/intake/workspace-intake.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { IntakePageComponent } from './intake-page.component';

class IntakeTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('IntakePageComponent', () => {
  const browserIntake = { process: vi.fn() };
  const workspaceIntake = {
    accept: vi.fn(),
    checklist: vi.fn(() => [
      { checklistId: 'activity', required: true, present: false },
      { checklistId: 'positions', required: true, present: false },
      { checklistId: 'security', required: false, present: false },
      { checklistId: 'cash', required: false, present: false },
    ]),
  };

  beforeEach(async () => {
    vi.clearAllMocks();
    await TestBed.configureTestingModule({
      imports: [IntakePageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: IntakeTestLoader,
        }),
        { provide: BrowserFileIntakeService, useValue: browserIntake },
        { provide: WorkspaceIntakeService, useValue: workspaceIntake },
      ],
    }).compileComponents();
  });

  it('requires a volatile workspace before accepting broker reports', async () => {
    const fixture = TestBed.createComponent(IntakePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa prima un workspace',
    );
    expect(fixture.nativeElement.querySelector('input[type="file"]')).toBeNull();
  });

  it('shows the selected name only as a transient local result', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    browserIntake.process.mockResolvedValue(outcome());
    workspaceIntake.accept.mockReturnValue({
      duplicateDocument: false,
      addedRecords: 1,
      addedEvents: 1,
      addedInstruments: 1,
    });
    const fixture = TestBed.createComponent(IntakePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    const input = fixture.nativeElement.querySelector(
      'input[type="file"]',
    ) as HTMLInputElement;
    const selected = new File(['synthetic'], 'only-in-component.csv', {
      type: 'text/csv',
    });
    Object.defineProperty(input, 'files', {
      configurable: true,
      value: [selected],
    });
    input.dispatchEvent(new Event('change'));

    await vi.waitFor(() => expect(browserIntake.process).toHaveBeenCalled());
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('only-in-component.csv');
    expect(store.workspace()?.sourceDocumentRefs).toHaveLength(0);
  });

  it('returns duplicate intake to the document checklist state', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    browserIntake.process.mockResolvedValue(outcome());
    workspaceIntake.accept.mockReturnValue({
      duplicateDocument: true,
      addedRecords: 0,
      addedEvents: 0,
      addedInstruments: 0,
    });
    const fixture = TestBed.createComponent(IntakePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    const input = fixture.nativeElement.querySelector(
      'input[type="file"]',
    ) as HTMLInputElement;
    Object.defineProperty(input, 'files', {
      configurable: true,
      value: [new File(['same'], 'same.csv', { type: 'text/csv' })],
    });
    input.dispatchEvent(new Event('change'));

    await vi.waitFor(() =>
      expect(store.workspace()?.state).toBe('needs_documents'),
    );
  });
});

function outcome(): IntakeOutcome {
  return {
    requestId: 'ui-1',
    document: {
      schemaVersion: '1.0.0',
      documentId: 'doc.synthetic',
      contentSha256: 'a'.repeat(64),
      role: 'activity',
      adapterId: 'ibkr-flex',
      adapterVersion: '1.0.0',
    },
    records: [],
    events: [],
    instruments: [],
    unsupportedRecords: [],
    formatId: 'ibkr-flex-csv',
    formatVersion: 'flex-v1',
    role: 'activity',
    warnings: [],
    elapsedMilliseconds: 1,
  };
}
