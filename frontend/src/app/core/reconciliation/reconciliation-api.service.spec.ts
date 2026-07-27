/**
 * Purpose: Verifies exact same-origin requests for all stateless reconciliation endpoints.
 * Boundaries:
 * - Uses Angular's in-memory HTTP backend and synthetic canonical data only.
 */
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ReconciliationApiService } from './reconciliation-api.service';
import {
  CanonicalWorkspaceRequest,
  LotsBuildResult,
  ReconciliationResult,
  WorkspaceValidationResult,
} from './reconciliation-model';

describe('ReconciliationApiService', () => {
  let service: ReconciliationApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        ReconciliationApiService,
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    service = TestBed.inject(ReconciliationApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('posts the same complete payload to validation, reconciliation, and lots', () => {
    const request = canonicalRequest();
    let completed = false;
    service.run(request).subscribe((bundle) => {
      completed = true;
      expect(bundle.validation.semanticHash).toBe('validation-hash');
      expect(bundle.reconciliation.semanticHash).toBe('reconciliation-hash');
      expect(bundle.lots.semanticHash).toBe('lots-hash');
    });

    const validation = http.expectOne('/api/v1/workspace/validate');
    const reconciliation = http.expectOne('/api/v1/reconciliation/run');
    const lots = http.expectOne('/api/v1/lots/build');
    for (const call of [validation, reconciliation, lots]) {
      expect(call.request.method).toBe('POST');
      expect(call.request.body).toEqual(request);
      expect(call.request.headers.get('X-Dichiaro-Request')).toBe(
        'local-browser',
      );
    }
    validation.flush(validationResult());
    reconciliation.flush(reconciliationResult());
    lots.flush(lotsResult());

    expect(completed).toBe(true);
  });

  it('exposes each endpoint independently', () => {
    const request = canonicalRequest();
    service.validate(request).subscribe((result) => {
      expect(result.status).toBe('complete');
    });
    http
      .expectOne('/api/v1/workspace/validate')
      .flush(validationResult());

    service.reconcile(request).subscribe((result) => {
      expect(result.quantity).toEqual([]);
    });
    http
      .expectOne('/api/v1/reconciliation/run')
      .flush(reconciliationResult());

    service.buildLots(request).subscribe((result) => {
      expect(result.strategy.order).toBe('oldest_first');
    });
    http.expectOne('/api/v1/lots/build').flush(lotsResult());
  });
});

function canonicalRequest(): CanonicalWorkspaceRequest {
  return {
    schemaVersion: '1.0.0',
    events: [],
    openingLots: [],
    adjustments: [],
    openingQuantities: [],
    closingQuantities: [],
    openingCash: [],
    closingCash: [],
    tolerances: { quantity: '0', cash: '0.01' },
    lotStrategy: {
      strategyId: 'explicit-lot-order',
      version: '1.0.0',
      order: 'oldest_first',
      costScale: '8',
      rounding: 'half_up',
    },
  };
}

function validationResult(): WorkspaceValidationResult {
  return {
    status: 'complete',
    semanticHash: 'validation-hash',
    counts: { eventCount: 0, openingLotCount: 0, adjustmentCount: 0 },
    blockers: [],
    warnings: [],
  };
}

function reconciliationResult(): ReconciliationResult {
  return {
    status: 'complete',
    semanticHash: 'reconciliation-hash',
    quantity: [],
    cash: [],
    incomeLinks: [],
    blockers: [],
    warnings: [],
  };
}

function lotsResult(): LotsBuildResult {
  return {
    status: 'complete',
    semanticHash: 'lots-hash',
    strategy: canonicalRequest().lotStrategy,
    lots: [],
    allocations: [],
    transferLinks: [],
    blockers: [],
    warnings: [],
  };
}
