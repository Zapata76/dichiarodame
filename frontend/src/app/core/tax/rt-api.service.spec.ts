/**
 * Purpose: Verifies the exact same-origin stateless RT HTTP request.
 * Boundaries:
 * - Uses Angular's in-memory HTTP backend and synthetic contract values.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { RtApiService } from './rt-api.service';
import {
  RT_RULE_SET_VERSION,
  RtCalculationRequest,
} from './rt-model';

describe('RtApiService', () => {
  it('posts the complete payload with the local request header', () => {
    TestBed.configureTestingModule({
      providers: [
        RtApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    const service = TestBed.inject(RtApiService);
    const http = TestBed.inject(HttpTestingController);
    const request = rtRequest();

    service.calculate(request).subscribe();
    const call = http.expectOne('/api/v1/tax/rt/calculate');
    expect(call.request.method).toBe('POST');
    expect(call.request.body).toEqual(request);
    expect(call.request.headers.get('X-Dichiaro-Request')).toBe(
      'local-browser',
    );
    expect(call.request.body).not.toHaveProperty('caseId');
    call.flush({});
    http.verify();
  });
});

function rtRequest(): RtCalculationRequest {
  return {
    schemaVersion: '1.0.0',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RT_RULE_SET_VERSION,
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rt.standard',
      kind: 'rt_ordinary_equity',
      label: 'Synthetic RT',
      options: {
        costMethod: 'newest_first',
        proceedsDate: 'trade_date',
        costDate: 'acquisition_date',
      },
      selected: true,
    },
    events: [],
    openingLots: [],
    adjustments: [],
    instruments: [],
    exchangeRates: [],
    instrumentClassifications: [],
    priorLosses: [],
    realizedComparisons: [],
  };
}
