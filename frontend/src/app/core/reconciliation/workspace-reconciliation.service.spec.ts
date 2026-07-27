/**
 * Purpose: Verifies request completeness, atomic volatile commits, outcomes, and adjustment reversal.
 * Boundaries:
 * - Uses a fake stateless API and no network, storage, or fiscal rule implementation.
 */
import { TestBed } from '@angular/core/testing';
import { firstValueFrom, of } from 'rxjs';
import { CanonicalEvent, TaxLot } from '../../domain/canonical-model';
import { money, quantity } from '../../domain/value-objects';
import { SessionWorkspaceStore } from '../workspace/session-workspace.store';
import { ReconciliationApiService } from './reconciliation-api.service';
import {
  ReconciliationRunBundle,
  ReconciliationSettings,
} from './reconciliation-model';
import { WorkspaceReconciliationService } from './workspace-reconciliation.service';

describe('WorkspaceReconciliationService', () => {
  const api = { run: vi.fn() };
  let store: SessionWorkspaceStore;
  let service: WorkspaceReconciliationService;

  beforeEach(() => {
    vi.clearAllMocks();
    TestBed.configureTestingModule({
      providers: [
        WorkspaceReconciliationService,
        { provide: ReconciliationApiService, useValue: api },
      ],
    });
    store = TestBed.inject(SessionWorkspaceStore);
    service = TestBed.inject(WorkspaceReconciliationService);
    store.create({
      taxYear: '2025',
      formYear: '2026',
      ruleSetVersion: 'rules-2025.1',
    });
    store.update((workspace) => ({
      ...workspace,
      state: 'needs_review',
      canonicalEvents: [canonicalEvent()],
    }));
  });

  it('builds a complete request and commits a complete outcome', async () => {
    const complete = bundle('complete');
    api.run.mockReturnValue(
      of({
        ...complete,
        lots: {
          ...complete.lots,
          lots: [
            {
              schemaVersion: '1.0.0',
              lotId: 'lot.synthetic.generated',
              instrumentId: 'instrument.synthetic',
              openedOn: '2025-01-01',
              quantity: quantity('1'),
              remainingQuantity: quantity('1'),
              historicalCost: money('10', 'EUR'),
              sourceEventFingerprints: ['a'.repeat(64)],
            },
          ],
        },
      }),
    );

    await firstValueFrom(service.run(settings()));

    const request = api.run.mock.calls[0][0];
    expect(request.events).toHaveLength(1);
    expect(request.openingLots).toEqual([]);
    expect(request.adjustments).toEqual([]);
    expect(request.tolerances).toEqual({ quantity: '0', cash: '0.01' });
    expect(store.workspace()?.state).toBe('reconciled');
    expect(store.workspace()?.reconciliation).toContainEqual({
      kind: 'quantity',
      scopeId: 'scope.default',
      instrumentId: 'instrument.synthetic',
      opening: '0',
      eventDelta: '1',
      expectedClosing: '1',
      actualClosing: '1',
      difference: '0',
      tolerance: '0',
      status: 'complete',
    });
    expect(service.request(settings()).openingLots).toEqual([]);
    expect(
      store
        .workspace()
        ?.workspaceAudit.some(
          (entry) => entry.action === 'reconciliation_results_committed',
        ),
    ).toBe(true);
  });

  it('commits blockers and moves the workspace to blocked', async () => {
    api.run.mockReturnValue(of(bundle('blocked')));

    await firstValueFrom(service.run(settings()));

    expect(store.workspace()?.state).toBe('blocked');
  });

  it('preserves the original opening-lot basis across repeated runs', async () => {
    const opening = taxLot('1');
    const consumed = taxLot('0');
    store.update((workspace) => ({ ...workspace, taxLots: [opening] }));
    const complete = bundle('complete');
    api.run.mockReturnValue(
      of({
        ...complete,
        lots: { ...complete.lots, lots: [consumed] },
      }),
    );

    await firstValueFrom(service.run(settings()));

    expect(api.run.mock.calls[0][0].openingLots).toEqual([opening]);
    expect(service.request(settings()).openingLots).toEqual([opening]);
    expect(store.workspace()?.taxLots).toEqual([consumed]);
  });

  it('keeps a review outcome in review and stores cash and income evidence', async () => {
    const complete = bundle('complete');
    const review: ReconciliationRunBundle = {
      ...complete,
      validation: { ...complete.validation, status: 'needs_review' },
      reconciliation: {
        ...complete.reconciliation,
        cash: [
          {
            scopeId: 'scope.default',
            currency: 'EUR',
            opening: '10',
            eventDelta: '-1',
            expectedClosing: '9',
            actualClosing: '8',
            difference: '-1',
            tolerance: '0.01',
            status: 'needs_review',
          },
        ],
        incomeLinks: [
          {
            dividendFingerprint: 'c'.repeat(64),
            withholdingFingerprints: ['d'.repeat(64)],
            status: 'complete',
          },
        ],
      },
    };
    api.run.mockReturnValue(of(review));

    await firstValueFrom(service.run(settings()));

    expect(store.workspace()?.state).toBe('needs_review');
    expect(store.workspace()?.reconciliation).toContainEqual({
      kind: 'income_withholding',
      dividendFingerprint: 'c'.repeat(64),
      withholdingFingerprints: 'd'.repeat(64),
      status: 'complete',
    });
  });

  it('classifies blockers returned by validation or reconciliation', async () => {
    const complete = bundle('complete');
    const validationBlocked: ReconciliationRunBundle = {
      ...complete,
      validation: { ...complete.validation, status: 'blocked' },
    };
    api.run.mockReturnValueOnce(of(validationBlocked));
    await firstValueFrom(service.run(settings()));
    expect(store.workspace()?.state).toBe('blocked');

    store.transition('needs_review');
    const reconciliationBlocked: ReconciliationRunBundle = {
      ...complete,
      reconciliation: { ...complete.reconciliation, status: 'blocked' },
    };
    api.run.mockReturnValueOnce(of(reconciliationBlocked));
    await firstValueFrom(service.run(settings()));
    expect(store.workspace()?.state).toBe('blocked');
  });

  it('records and reverses a motivated immutable adjustment', () => {
    store.update((workspace) => ({ ...workspace, state: 'reconciled' }));
    service.addAdjustment({
      targetFingerprint: 'a'.repeat(64),
      reason: 'Synthetic quantity correction',
      field: 'quantity',
      before: '2',
      after: '1',
    });
    const adjustment = store.workspace()?.adjustments[0];

    expect(adjustment?.impact).toEqual({
      field: 'quantity',
      before: '2',
      after: '1',
    });
    expect(adjustment?.reversible).toBe(true);
    expect(store.workspace()?.state).toBe('needs_review');
    expect(store.workspace()?.canonicalEvents[0]).toEqual(canonicalEvent());

    service.removeAdjustment(adjustment?.adjustmentId ?? '');
    expect(store.workspace()?.adjustments).toEqual([]);
    expect(
      store
        .workspace()
        ?.workspaceAudit.some(
          (entry) => entry.action === 'adjustment_reverted',
        ),
    ).toBe(true);
  });

  it('rejects an unmotivated or non-decimal adjustment', () => {
    expect(() =>
      service.addAdjustment({
        targetFingerprint: 'a'.repeat(64),
        reason: 'short',
        field: 'amount',
        before: 'invalid',
        after: '1',
      }),
    ).toThrow();
    expect(() =>
      service.addAdjustment({
        targetFingerprint: 'not-a-fingerprint',
        reason: 'Explicit synthetic correction',
        field: 'amount',
        before: '1',
        after: '2',
      }),
    ).toThrow();
    expect(() =>
      service.addAdjustment({
        targetFingerprint: 'a'.repeat(64),
        reason: 'Explicit synthetic correction',
        field: 'amount',
        before: 'invalid',
        after: '2',
      }),
    ).toThrow();
  });

  it('requires a workspace and rejects reversal of an unknown adjustment', () => {
    expect(() => service.removeAdjustment('adjustment.missing')).toThrow();
    store.clear();
    expect(() => service.request(settings())).toThrow(
      'An active workspace is required.',
    );
  });
});

function settings(): ReconciliationSettings {
  return {
    openingQuantities: [],
    closingQuantities: [],
    openingCash: [],
    closingCash: [],
    quantityTolerance: '0',
    cashTolerance: '0.01',
    lotStrategy: {
      strategyId: 'explicit-lot-order',
      version: '1.0.0',
      order: 'oldest_first',
      costScale: '8',
      rounding: 'half_up',
    },
  };
}

function bundle(
  status: 'complete' | 'blocked',
): ReconciliationRunBundle {
  const finding =
    status === 'blocked'
      ? [{ code: 'HISTORICAL_COST_MISSING', reference: 'a'.repeat(64) }]
      : [];
  return {
    validation: {
      status: 'complete',
      semanticHash: 'validation-hash',
      counts: { eventCount: 1, openingLotCount: 0, adjustmentCount: 0 },
      blockers: [],
      warnings: [],
    },
    reconciliation: {
      status: 'complete',
      semanticHash: 'reconciliation-hash',
      quantity: [
        {
          scopeId: 'scope.default',
          instrumentId: 'instrument.synthetic',
          opening: '0',
          eventDelta: '1',
          expectedClosing: '1',
          actualClosing: '1',
          difference: '0',
          tolerance: '0',
          status: 'complete',
        },
      ],
      cash: [],
      incomeLinks: [],
      blockers: [],
      warnings: [],
    },
    lots: {
      status,
      semanticHash: 'lots-hash',
      strategy: settings().lotStrategy,
      lots: [],
      allocations: [],
      transferLinks: [],
      blockers: finding,
      warnings: [],
    },
  };
}

function canonicalEvent(): CanonicalEvent {
  return {
    schemaVersion: '1.0.0',
    eventId: 'event.synthetic',
    fingerprint: 'a'.repeat(64),
    eventType: 'fee',
    status: 'normalized',
    source: {
      documentHash: 'b'.repeat(64),
      locator: 'synthetic:1',
      adapterId: 'synthetic',
      adapterVersion: '1.0.0',
      rawRecordId: 'raw.synthetic',
    },
    instrumentId: 'instrument.synthetic',
    tradeDate: '2025-01-10',
    settlementDate: null,
    paymentDate: null,
    snapshotDate: null,
    quantity: null,
    amount: null,
    attributes: {},
    warnings: [],
  };
}

function taxLot(remaining: string): TaxLot {
  return {
    schemaVersion: '1.0.0',
    lotId: 'lot.synthetic.prior',
    instrumentId: 'instrument.synthetic',
    openedOn: '2024-01-01',
    quantity: quantity('1'),
    remainingQuantity: quantity(remaining),
    historicalCost: money('10', 'EUR'),
    sourceEventFingerprints: ['e'.repeat(64)],
  };
}
