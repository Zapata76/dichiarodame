/**
 * Purpose: Verifies the guided workflow exposes empty and evidence-review states accessibly.
 * Boundaries:
 * - Uses bundled translations and volatile synthetic state without network or files.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { WorkflowPageComponent } from './workflow-page.component';

class WorkflowTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('WorkflowPageComponent', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [WorkflowPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: WorkflowTestLoader,
        }),
      ],
    }).compileComponents();
  });

  it('starts without login from an empty volatile workspace', async () => {
    const fixture = TestBed.createComponent(WorkflowPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Nessuna elaborazione attiva',
    );
    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa un’elaborazione',
    );
  });

  it('shows all guided steps and honest review findings', async () => {
    TestBed.inject(SessionWorkspaceStore).create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    });
    const fixture = TestBed.createComponent(WorkflowPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.querySelectorAll('.steps li')).toHaveLength(9);
    expect(fixture.nativeElement.textContent).toContain('REVIEW');
    expect(fixture.nativeElement.textContent).toContain('DOCUMENT_REQUIRED');
    expect(fixture.nativeElement.textContent).toContain(
      'FORM_MAPPING_REQUIRED',
    );
  });
});
