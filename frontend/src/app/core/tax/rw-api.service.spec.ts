/**
 * Purpose: Verifies the exact same-origin stateless RW HTTP request.
 * Boundaries:
 * - Uses Angular's in-memory HTTP backend and synthetic contract values.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { RwApiService } from './rw-api.service';
import {
  RW_RULE_SET_VERSION,
  RwCalculationRequest,
} from './rw-model';

describe('RwApiService', () => {
  it('posts the complete payload with the local request header', () => {
    TestBed.configureTestingModule({
      providers: [RwApiService, provideHttpClient(), provideHttpClientTesting()],
    });
    const service = TestBed.inject(RwApiService);
    const http = TestBed.inject(HttpTestingController);
    const request: RwCalculationRequest = {
      schemaVersion: '1.0.0',
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: RW_RULE_SET_VERSION,
      holdingPeriods: [],
      relationshipValuations: [],
      scenarioSelection: null,
    };

    service.calculate(request).subscribe();
    const call = http.expectOne('/api/v1/tax/rw/calculate');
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
