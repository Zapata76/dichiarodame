/**
 * Purpose: Verifies draft-only UI, passphrase checks, and memory export invocation.
 * Boundaries:
 * - Uses a fake dossier generator and bundled translations without file or network I/O.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { DossierExportService } from '../../../core/export/dossier-export.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { ExportPageComponent } from './export-page.component';

class ExportTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('ExportPageComponent', () => {
  const dossier = { generate: vi.fn() };

  beforeEach(async () => {
    vi.clearAllMocks();
    dossier.generate.mockResolvedValue({
      status: 'REVIEW',
      exportedAtLocal: '2026-07-25T20:00:00Z',
      artifacts: [],
    });
    await TestBed.configureTestingModule({
      imports: [ExportPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: ExportTestLoader,
        }),
        { provide: DossierExportService, useValue: dossier },
      ],
    }).compileComponents();
    TestBed.inject(SessionWorkspaceStore).create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.4.0',
    });
  });

  it('disables dishonest finalization while review findings remain', async () => {
    const fixture = TestBed.createComponent(ExportPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    const finalize = fixture.nativeElement.querySelector(
      '#finalize',
    ) as HTMLInputElement;
    expect(finalize.disabled).toBe(true);
    expect(fixture.nativeElement.textContent).toContain(
      'La finalizzazione è disabilitata',
    );
  });

  it('checks matching passphrases before invoking memory generation', async () => {
    const fixture = TestBed.createComponent(ExportPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    setInput(fixture.nativeElement, '#dossier-passphrase', 'first passphrase');
    setInput(
      fixture.nativeElement,
      '#dossier-passphrase-confirm',
      'second passphrase',
    );
    submit(fixture.nativeElement);
    fixture.detectChanges();
    expect(dossier.generate).not.toHaveBeenCalled();
    expect(fixture.nativeElement.textContent).toContain(
      'Le passphrase non coincidono',
    );

    setInput(
      fixture.nativeElement,
      '#dossier-passphrase-confirm',
      'first passphrase',
    );
    submit(fixture.nativeElement);
    await vi.waitFor(() => expect(dossier.generate).toHaveBeenCalledOnce());
    expect(dossier.generate).toHaveBeenCalledWith(
      expect.objectContaining({ finalizationConfirmed: false }),
    );
  });
});

function setInput(root: HTMLElement, selector: string, value: string): void {
  const input = root.querySelector(selector) as HTMLInputElement;
  input.value = value;
  input.dispatchEvent(new Event('input'));
}

function submit(root: HTMLElement): void {
  const form = root.querySelector('form') as HTMLFormElement;
  form.dispatchEvent(new Event('submit'));
}
