/**
 * Purpose: Verifies the exact same-origin stateless RM HTTP request.
 * Boundaries:
 * - Uses Angular's in-memory HTTP backend and synthetic contract values.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { RmApiService } from './rm-api.service';
import {
  RM_RULE_SET_VERSION,
  RmCalculationRequest,
} from './rm-model';

describe('RmApiService', () => {
  it('posts the complete payload with the local request header', () => {
    TestBed.configureTestingModule({
      providers: [
        RmApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    const service = TestBed.inject(RmApiService);
    const http = TestBed.inject(HttpTestingController);
    const request = rmRequest();

    service.calculate(request).subscribe();
    const call = http.expectOne('/api/v1/tax/rm/calculate');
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

function rmRequest(): RmCalculationRequest {
  return {
    schemaVersion: '1.0.0',
    taxYear: '2025',
    formYear: '2026',
    ruleSetVersion: RM_RULE_SET_VERSION,
    scenario: {
      schemaVersion: '1.0.0',
      scenarioId: 'scenario.rm.standard',
      kind: 'rm_foreign_capital_income',
      label: 'Synthetic RM',
      options: {
        temporalCriterion: 'payment_date',
        taxableBase: 'gross_foreign_withholding',
        aggregation: 'type_and_state',
        foreignTaxCredit: 'out_of_scope',
      },
      selected: true,
    },
    events: [],
    exchangeRates: [],
    incomeClassifications: [],
    withholdingLinks: [],
    controlReports: [],
  };
}
