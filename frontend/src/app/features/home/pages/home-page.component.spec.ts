/**
 * Purpose: Verifies the no-login home actions and local runtime state.
 * Boundaries:
 * - Uses synthetic runtime metadata and translation catalogs.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import { RuntimeApiService } from '../../../core/runtime/runtime-api.service';
import { RuntimeInfo } from '../../../core/runtime/runtime-info';
import { HomePageComponent } from './home-page.component';

class HomeTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of({
      home: {
        eyebrow: 'Elaborazione locale',
        title: 'La dichiarazione parte dai tuoi documenti',
        intro: 'Nessun account richiesto.',
        actionsLabel: 'Azioni iniziali',
        newCase: 'Nuova elaborazione',
        importCase: 'Importa file di lavoro',
        newCaseHint: 'Apri un workspace volatile',
        importCaseHint: 'Riprendi da un file portatile',
      },
      runtime: {
        loading: 'Verifica runtime',
        ready: 'Runtime locale pronto: {{version}}',
        unavailable: 'Backend locale non disponibile',
      },
    });
  }
}

describe('HomePageComponent', () => {
  const runtime: RuntimeInfo = {
    edition: 'community-local',
    version: '0.1.0-alpha.0',
    phpVersion: '7.4.33',
    localOnly: true,
    authentication: false,
    persistence: 'reference-data-only',
  };

  it('shows both controlled starting actions without login', async () => {
    await TestBed.configureTestingModule({
      imports: [HomePageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: HomeTestLoader,
        }),
        { provide: RuntimeApiService, useValue: { getRuntime: () => of(runtime) } },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(HomePageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    const element = fixture.nativeElement as HTMLElement;
    const actions = Array.from(element.querySelectorAll('a.action'));
    expect(actions).toHaveLength(2);
    expect(actions.map((action) => action.getAttribute('href'))).toEqual([
      '/workspace',
      '/workspace#import-case',
    ]);
    expect(element.textContent).toContain('Nessun account richiesto');
    expect(element.textContent).toContain('0.1.0-alpha.0');
  });
});
