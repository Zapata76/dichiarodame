/**
 * Purpose: Verifies exact same-origin public metadata and stateless rate requests.
 * Boundaries:
 * - Uses Angular's in-memory HTTP backend and authored contract values only.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ReferenceDataApiService } from './reference-data-api.service';
import {
  ReferenceRateRequest,
  ReferenceRateResponse,
  RuleSetCatalogResponse,
} from './reference-data-model';

describe('ReferenceDataApiService', () => {
  let service: ReferenceDataApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        ReferenceDataApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(ReferenceDataApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('retrieves only the public governed catalog', () => {
    service.ruleSets().subscribe((catalog) => {
      expect(catalog.ruleSets[0]?.taxYear).toBe('2025');
    });
    const call = http.expectOne('/api/v1/reference/rule-sets');
    expect(call.request.method).toBe('GET');
    expect(call.request.body).toBeNull();
    call.flush(catalog());
  });

  it('posts an explicit year-bound request with the local header', () => {
    const request = rateRequest();
    service.resolve(request).subscribe((result) => {
      expect(result.results[0]?.snapshot?.rate).toBe('1.0321');
    });
    const call = http.expectOne(
      '/api/v1/reference/exchange-rates/resolve',
    );
    expect(call.request.method).toBe('POST');
    expect(call.request.body).toEqual(request);
    expect(call.request.headers.get('X-Dichiaro-Request')).toBe(
      'local-browser',
    );
    call.flush(rateResponse());
  });
});

function rateRequest(): ReferenceRateRequest {
  return {
    schemaVersion: '1.0.0',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: 'it-2025-pf2026.0.1.0',
    requests: [
      {
        requestId: 'rate.synthetic',
        date: '2025-01-02',
        baseCurrency: 'EUR',
        quoteCurrency: 'USD',
        manualAdjustment: null,
      },
    ],
  };
}

function rateResponse(): ReferenceRateResponse {
  return {
    schemaVersion: '1.0.0',
    status: 'complete',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: 'it-2025-pf2026.0.1.0',
    ruleSetManifestSha256: 'a'.repeat(64),
    results: [
      {
        requestId: 'rate.synthetic',
        status: 'resolved',
        snapshot: {
          schemaVersion: '1.0.0',
          snapshotId: `rate.${'b'.repeat(64)}`,
          baseCurrency: 'EUR',
          quoteCurrency: 'USD',
          requestedDate: '2025-01-02',
          effectiveDate: '2025-01-02',
          rate: '1.0321',
          sourceId: 'bank-italy-rates-api-v1',
          datasetSha256: 'c'.repeat(64),
          fallbackApplied: false,
          fallbackPolicy: 'exact',
          manualReason: null,
          ruleSetVersion: 'it-2025-pf2026.0.1.0',
        },
        finding: null,
      },
    ],
  };
}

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
        sourceCatalog: [],
        manifestSha256: 'a'.repeat(64),
      },
    ],
    formCatalogs: [],
    futureRuleSets: 'unavailable_until_official_sources',
  };
}
