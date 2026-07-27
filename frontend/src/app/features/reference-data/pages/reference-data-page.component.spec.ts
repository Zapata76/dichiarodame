/**
 * Purpose: Verifies workspace gating, governed metadata, resolution, and snapshot rendering.
 * Boundaries:
 * - Uses fake services and bundled translations without HTTP or persistence.
 */
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { provideTransloco, TranslocoLoader } from '@jsverse/transloco';
import { Observable, of } from 'rxjs';
import italian from '../../../../../public/i18n/it.json';
import { ReferenceDataApiService } from '../../../core/reference-data/reference-data-api.service';
import {
  ReferenceRateResponse,
  RuleSetCatalogResponse,
  StoredExchangeRateSnapshot,
} from '../../../core/reference-data/reference-data-model';
import { WorkspaceReferenceDataService } from '../../../core/reference-data/workspace-reference-data.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { ReferenceDataPageComponent } from './reference-data-page.component';

class ReferenceTestLoader implements TranslocoLoader {
  getTranslation(): Observable<Record<string, unknown>> {
    return of(italian);
  }
}

describe('ReferenceDataPageComponent', () => {
  const api = { ruleSets: vi.fn() };
  const workflow = {
    resolve: vi.fn(),
    snapshots: vi.fn(),
    removeManual: vi.fn(),
  };

  beforeEach(async () => {
    vi.clearAllMocks();
    api.ruleSets.mockReturnValue(of(catalog()));
    workflow.resolve.mockReturnValue(of(response()));
    workflow.snapshots.mockReturnValue([]);
    await TestBed.configureTestingModule({
      imports: [ReferenceDataPageComponent],
      providers: [
        provideRouter([]),
        provideTransloco({
          config: { availableLangs: ['it'], defaultLang: 'it' },
          loader: ReferenceTestLoader,
        }),
        { provide: ReferenceDataApiService, useValue: api },
        { provide: WorkspaceReferenceDataService, useValue: workflow },
      ],
    }).compileComponents();
  });

  it('requires an active volatile workspace', async () => {
    const fixture = TestBed.createComponent(ReferenceDataPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();

    expect(fixture.nativeElement.textContent).toContain(
      'Crea o importa prima un workspace',
    );
    expect(fixture.nativeElement.querySelector('form')).toBeNull();
  });

  it('shows governance and resolves an explicit workspace-bound rate', async () => {
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.1.0',
    });
    const fixture = TestBed.createComponent(ReferenceDataPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain(
      'it-2025-pf2026.0.1.0',
    );
    const button = [...fixture.nativeElement.querySelectorAll('button')].find(
      (candidate: HTMLButtonElement) =>
        candidate.textContent?.includes('Risolvi e salva snapshot'),
    ) as HTMLButtonElement;
    button.click();
    await vi.waitFor(() => expect(workflow.resolve).toHaveBeenCalledOnce());
    fixture.detectChanges();

    expect(workflow.resolve).toHaveBeenCalledWith(
      expect.objectContaining({
        date: '2025-01-04',
        baseCurrency: 'EUR',
        quoteCurrency: 'USD',
      }),
    );
    expect(fixture.nativeElement.textContent).toContain(
      'Cambio risolto e salvato',
    );
  });

  it('renders and removes a motivated manual snapshot', async () => {
    workflow.snapshots.mockReturnValue([snapshot()]);
    const store = TestBed.inject(SessionWorkspaceStore);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'it-2025-pf2026.0.1.0',
    });
    const fixture = TestBed.createComponent(ReferenceDataPageComponent);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();

    expect(fixture.nativeElement.textContent).toContain('manual-adjustment');
    const remove = [...fixture.nativeElement.querySelectorAll('button')].find(
      (candidate: HTMLButtonElement) =>
        candidate.textContent?.includes('Rimuovi rettifica'),
    ) as HTMLButtonElement;
    remove.click();
    expect(workflow.removeManual).toHaveBeenCalledWith(snapshot().snapshotId);
  });
});

function catalog(): RuleSetCatalogResponse {
  return {
    schemaVersion: '1.0.0',
    ruleSets: [
      {
        schemaVersion: '1.0.0',
        taxYear: '2025',
        formYear: '2026',
        formModel: 'RedditiPf2026',
        version: 'it-2025-pf2026.0.1.0',
        status: 'validated',
        releasedAt: null,
        fallbackPolicy: {
          name: 'previous_official_rate',
          maximumPreviousDays: '7',
        },
        rules: [],
        sourceCatalog: [
          {
            id: 'bank-italy-rates-api-v1',
            document: 'Banca d Italia rates',
            pageOrSection: 'Daily series',
            url: 'https://www.bancaditalia.it/example',
          },
        ],
        manifestSha256: 'a'.repeat(64),
      },
    ],
    formCatalogs: [],
    futureRuleSets: 'unavailable_until_official_sources',
  };
}

function response(): ReferenceRateResponse {
  return {
    schemaVersion: '1.0.0',
    status: 'complete',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: 'it-2025-pf2026.0.1.0',
    ruleSetManifestSha256: 'a'.repeat(64),
    results: [
      {
        requestId: 'rate.2025-01-04.eur.usd',
        status: 'resolved',
        snapshot: snapshot(),
        finding: null,
      },
    ],
  };
}

function snapshot(): StoredExchangeRateSnapshot {
  return {
    requestId: 'rate.2025-01-04.eur.usd',
    schemaVersion: '1.0.0',
    snapshotId: `rate.${'b'.repeat(64)}`,
    baseCurrency: 'EUR',
    quoteCurrency: 'USD',
    requestedDate: '2025-01-04',
    effectiveDate: '2025-01-04',
    rate: '1.04',
    sourceId: 'manual-adjustment',
    datasetSha256: null,
    fallbackApplied: true,
    fallbackPolicy: 'manual_adjustment',
    manualReason: 'Synthetic explicit reason.',
    ruleSetVersion: 'it-2025-pf2026.0.1.0',
  };
}
