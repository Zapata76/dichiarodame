/**
 * Purpose: Verifies the root shell and its persistent privacy notice.
 * Boundaries:
 * - Uses synthetic translations and no network services.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import { App } from './app';

class TestTranslationLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of({
      a11y: { skipToContent: 'Vai al contenuto' },
      app: {
        name: 'Dichiaro da me',
        edition: 'Community Local',
        homeLabel: 'Pagina iniziale',
      },
      privacy: { sessionOnly: 'I dati non vengono salvati.' },
    });
  }
}

describe('App', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: TestTranslationLoader,
        }),
      ],
    }).compileComponents();
  });

  it('renders local edition and privacy notice', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const compiled = fixture.nativeElement as HTMLElement;
    expect(compiled.textContent).toContain('Community Local');
    expect(compiled.textContent).toContain('I dati non vengono salvati');
    expect(compiled.querySelector('.skip-link')).not.toBeNull();
  });
});
