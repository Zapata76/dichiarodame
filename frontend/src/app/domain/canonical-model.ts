/**
 * Purpose: Defines broker-neutral TypeScript contracts equivalent to the PHP domain.
 * Boundaries:
 * - Financial fields use branded decimal strings and contain no Angular, HTTP, database, or tax-form types.
 */
import {
  CurrencyCode,
  DecimalString,
  Money,
  QuantityString,
} from './value-objects';

export const DOMAIN_SCHEMA_VERSION = '1.0.0' as const;
export type DomainSchemaVersion = typeof DOMAIN_SCHEMA_VERSION;

export type EventType =
  | 'trade'
  | 'dividend'
  | 'interest'
  | 'withholding_tax'
  | 'fee'
  | 'cash_movement'
  | 'fx_conversion'
  | 'transfer_in'
  | 'transfer_out'
  | 'corporate_action'
  | 'position_snapshot'
  | 'unsupported';

export type EventStatus = 'normalized' | 'warning' | 'unsupported' | 'blocked';
export type DocumentRole =
  | 'activity'
  | 'cash'
  | 'positions'
  | 'tax_report'
  | 'prior_state'
  | 'supplemental';
export type AdapterCapability =
  | 'trades'
  | 'dividends'
  | 'interest'
  | 'withholding_taxes'
  | 'fees'
  | 'cash'
  | 'fx'
  | 'transfers'
  | 'corporate_actions'
  | 'positions';

export interface SourceDocumentRef {
  readonly schemaVersion: DomainSchemaVersion;
  readonly documentId: string;
  readonly contentSha256: string;
  readonly role: DocumentRole;
  readonly adapterId: string;
  readonly adapterVersion: string;
}

export interface RawRecord {
  readonly schemaVersion: DomainSchemaVersion;
  readonly recordId: string;
  readonly sourceDocumentId: string;
  readonly sourceLocator: string;
  readonly adapterId: string;
  readonly adapterVersion: string;
  readonly recordType: string;
  readonly originalFields: Readonly<Record<string, string | null>>;
  readonly status: EventStatus;
  readonly warnings: readonly string[];
}

export interface CanonicalSource {
  readonly documentHash: string;
  readonly locator: string;
  readonly adapterId: string;
  readonly adapterVersion: string;
  readonly rawRecordId: string;
}

export interface CanonicalEvent {
  readonly schemaVersion: DomainSchemaVersion;
  readonly eventId: string;
  readonly fingerprint: string;
  readonly eventType: EventType;
  readonly status: EventStatus;
  readonly source: CanonicalSource;
  readonly instrumentId: string | null;
  readonly tradeDate: string | null;
  readonly settlementDate: string | null;
  readonly paymentDate: string | null;
  readonly snapshotDate: string | null;
  readonly quantity: QuantityString | null;
  readonly amount: Money | null;
  readonly attributes: Readonly<Record<string, string | null>>;
  readonly warnings: readonly string[];
}

export interface Instrument {
  readonly schemaVersion: DomainSchemaVersion;
  readonly instrumentId: string;
  readonly identifierType: 'isin' | 'conid' | 'stable' | 'ticker';
  readonly identifierValue: string;
  readonly isin: string | null;
  readonly conid: string | null;
  readonly ticker: string | null;
  readonly displayName: string | null;
  readonly currency: CurrencyCode | null;
  readonly instrumentType: string;
  readonly status: EventStatus;
}

export interface TaxLot {
  readonly schemaVersion: DomainSchemaVersion;
  readonly lotId: string;
  readonly instrumentId: string;
  readonly openedOn: string;
  readonly quantity: QuantityString;
  readonly remainingQuantity: QuantityString;
  readonly historicalCost: Money;
  readonly sourceEventFingerprints: readonly string[];
}

export interface LotAllocation {
  readonly schemaVersion: DomainSchemaVersion;
  readonly allocationId: string;
  readonly disposalFingerprint: string;
  readonly taxLotId: string;
  readonly quantity: QuantityString;
  readonly allocatedCost: Money;
}

export interface TransferLink {
  readonly schemaVersion: DomainSchemaVersion;
  readonly transferLinkId: string;
  readonly outboundFingerprint: string;
  readonly inboundFingerprint: string;
  readonly quantity: QuantityString;
  readonly originalAcquisitionDate: string;
  readonly originalCost: Money;
  readonly status: EventStatus;
}

export interface Adjustment {
  readonly schemaVersion: DomainSchemaVersion;
  readonly adjustmentId: string;
  readonly targetFingerprint: string;
  readonly reason: string;
  readonly createdAtLocal: string;
  readonly impact: {
    readonly field: string;
    readonly before: string | null;
    readonly after: string | null;
  };
  readonly reversible: true;
}

export interface CalculationScenario {
  readonly schemaVersion: DomainSchemaVersion;
  readonly scenarioId: string;
  readonly kind: string;
  readonly label: string;
  readonly options: Readonly<Record<string, string | boolean | null>>;
  readonly selected: boolean;
}

export interface TaxDetermination {
  readonly schemaVersion: DomainSchemaVersion;
  readonly determinationId: string;
  readonly determinationType: string;
  readonly inputFingerprints: readonly string[];
  readonly scenarioId: string;
  readonly ruleSetVersion: string;
  readonly amounts: Readonly<Record<string, Money>>;
  readonly status: EventStatus;
  readonly warnings: readonly string[];
}

export interface CanonicalDomainBundle {
  readonly schemaVersion: DomainSchemaVersion;
  readonly sourceDocumentRefs: readonly SourceDocumentRef[];
  readonly rawRecords: readonly RawRecord[];
  readonly canonicalEvents: readonly CanonicalEvent[];
  readonly instruments: readonly Instrument[];
  readonly taxLots: readonly TaxLot[];
  readonly lotAllocations: readonly LotAllocation[];
  readonly transferLinks: readonly TransferLink[];
  readonly adjustments: readonly Adjustment[];
  readonly calculationScenarios: readonly CalculationScenario[];
  readonly taxDeterminations: readonly TaxDetermination[];
}

export interface DecimalContractProbe {
  readonly decimal: DecimalString;
}
