/**
 * Purpose: Verifies accessible workspace creation, passphrase checks, and dirty clear confirmation.
 * Boundaries:
 * - Uses bundled translations and a synthetic portable service without files or network.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { PortableWorkspaceService } from '../../../core/portable/portable-workspace.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { WorkspacePageComponent } from './workspace-page.component';

class WorkspaceTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('WorkspacePageComponent', () => {
  const portable = {
    exportEncryptedCase: vi.fn(),
    exportClearCase: vi.fn(),
    importCase: vi.fn(),
    verifyCase: vi.fn(),
  };

  beforeEach(async () => {
    vi.clearAllMocks();
    await TestBed.configureTestingModule({
      imports: [WorkspacePageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: WorkspaceTestLoader,
        }),
        { provide: PortableWorkspaceService, useValue: portable },
      ],
    }).compileComponents();
  });

  it('creates a volatile workspace and proposes export before clearing it', async () => {
    const fixture = TestBed.createComponent(WorkspacePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    setInput(fixture.nativeElement, '#tax-year', '2025');
    setInput(fixture.nativeElement, '#form-year', '2026');
    setInput(fixture.nativeElement, '#rule-set', 'rules-2025.1');

    const form = fixture.nativeElement.querySelector('form') as HTMLFormElement;
    form.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
    await fixture.whenStable();

    const store = TestBed.inject(SessionWorkspaceStore);
    expect(store.workspace()?.taxYear).toBe('2025');
    expect(store.dirty()).toBe(true);
    const clear = findButton(fixture.nativeElement, 'Azzera workspace');
    clear.click();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).not.toBeNull();

    findButton(
      fixture.nativeElement,
      "Annulla e torna all'esportazione",
    ).click();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alertdialog"]')).toBeNull();
    expect(store.workspace()).not.toBeNull();
  });

  it('rejects mismatched passphrases before invoking portable export', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules',
    });
    const fixture = TestBed.createComponent(WorkspacePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    setInput(fixture.nativeElement, '#passphrase', 'first long passphrase');
    setInput(
      fixture.nativeElement,
      '#passphrase-confirm',
      'different long passphrase',
    );

    findButton(fixture.nativeElement, 'Esporta file cifrato').click();
    fixture.detectChanges();

    expect(portable.exportEncryptedCase).not.toHaveBeenCalled();
    expect(fixture.nativeElement.textContent).toContain(
      'Le passphrase non coincidono',
    );
    expect(fixture.nativeElement.textContent).toContain(
      'Verifica file scaricato',
    );
  });
});

function setInput(root: HTMLElement, selector: string, value: string): void {
  const input = root.querySelector(selector) as HTMLInputElement;
  input.value = value;
  input.dispatchEvent(new Event('input'));
}

function findButton(root: HTMLElement, label: string): HTMLButtonElement {
  const button = [...root.querySelectorAll('button')].find((candidate) =>
    candidate.textContent?.includes(label),
  );
  if (button === undefined) {
    throw new Error(`Button not found: ${label}`);
  }
  return button;
}
