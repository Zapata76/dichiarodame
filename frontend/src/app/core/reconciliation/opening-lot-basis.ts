/**
 * Purpose: Preserves the immutable opening-lot basis shared by reconciliation and tax runs.
 * Boundaries:
 * - Converts only canonical lots and scalar volatile records; performs no allocation.
 */
import { TaxLot } from '../../domain/canonical-model';
import { money, quantity } from '../../domain/value-objects';
import {
  SessionWorkspace,
  WorkspaceRecord,
} from '../workspace/workspace-model';

export function openingLotBasis(
  workspace: SessionWorkspace,
): readonly TaxLot[] {
  const records = workspace.reconciliation.filter(
    (record) => record['kind'] === 'opening_lot_basis',
  );
  if (records.length === 0) {
    return workspace.taxLots;
  }
  return records
    .filter((record) => record['recordType'] === 'lot')
    .map((record) => lotFromRecord(record));
}

export function openingLotRecords(
  lots: readonly TaxLot[],
): readonly WorkspaceRecord[] {
  return [
    {
      kind: 'opening_lot_basis',
      recordType: 'marker',
    },
    ...lots.map(
      (lot): WorkspaceRecord => ({
        kind: 'opening_lot_basis',
        recordType: 'lot',
        lotId: lot.lotId,
        instrumentId: lot.instrumentId,
        openedOn: lot.openedOn,
        quantity: lot.quantity,
        remainingQuantity: lot.remainingQuantity,
        historicalCostAmount: lot.historicalCost.amount,
        historicalCostCurrency: lot.historicalCost.currency,
        sourceEventFingerprints: lot.sourceEventFingerprints.join(','),
      }),
    ),
  ];
}

function lotFromRecord(record: WorkspaceRecord): TaxLot {
  const source = stringValue(record, 'sourceEventFingerprints');
  return {
    schemaVersion: '1.0.0',
    lotId: stringValue(record, 'lotId'),
    instrumentId: stringValue(record, 'instrumentId'),
    openedOn: stringValue(record, 'openedOn'),
    quantity: quantity(stringValue(record, 'quantity')),
    remainingQuantity: quantity(stringValue(record, 'remainingQuantity')),
    historicalCost: money(
      stringValue(record, 'historicalCostAmount'),
      stringValue(record, 'historicalCostCurrency'),
    ),
    sourceEventFingerprints: source === '' ? [] : source.split(','),
  };
}

function stringValue(record: WorkspaceRecord, field: string): string {
  const value = record[field];
  if (typeof value !== 'string') {
    throw new Error(`Invalid opening lot basis field: ${field}.`);
  }
  return value;
}
