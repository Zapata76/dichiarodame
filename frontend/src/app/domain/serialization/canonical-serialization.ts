/**
 * Purpose: Provides deterministic browser serialization, event hashing, and sorting.
 * Responsibilities:
 * - Sort object keys recursively, preserve array order, and hash canonical event facts.
 * Boundaries:
 * - Performs no persistence, network access, numeric coercion, or broker/tax mapping.
 */
import { CanonicalEvent } from '../canonical-model';

const identityKeys = [
  'schemaVersion',
  'eventType',
  'source',
  'instrumentId',
  'tradeDate',
  'settlementDate',
  'paymentDate',
  'snapshotDate',
  'quantity',
  'amount',
  'attributes',
] as const;

export function canonicalStringify(value: unknown): string {
  return JSON.stringify(sortObjectKeys(value));
}

export async function eventFingerprint(
  event: Omit<CanonicalEvent, 'fingerprint' | 'eventId' | 'status' | 'warnings'> &
    Partial<Pick<CanonicalEvent, 'fingerprint' | 'eventId' | 'status' | 'warnings'>>,
): Promise<string> {
  const record = event as unknown as Record<string, unknown>;
  const identity: Record<string, unknown> = {};
  for (const key of identityKeys) {
    identity[key] = record[key] ?? null;
  }
  const bytes = new TextEncoder().encode(canonicalStringify(identity));
  const digest = await crypto.subtle.digest('SHA-256', bytes);
  return [...new Uint8Array(digest)]
    .map((value) => value.toString(16).padStart(2, '0'))
    .join('');
}

export function stableSortEvents(
  events: readonly CanonicalEvent[],
): readonly CanonicalEvent[] {
  return [...events].sort((left, right) =>
    compareUtf8(sortKey(left), sortKey(right)),
  );
}

function sortKey(event: CanonicalEvent): string {
  const date =
    event.tradeDate ??
    event.paymentDate ??
    event.settlementDate ??
    event.snapshotDate ??
    '9999-12-31';
  return [
    date,
    event.eventType,
    event.source.documentHash,
    event.source.locator,
    event.fingerprint,
    event.eventId,
  ].join('\u001f');
}

function sortObjectKeys(value: unknown): unknown {
  if (Array.isArray(value)) {
    return value.map(sortObjectKeys);
  }
  if (value !== null && typeof value === 'object') {
    return Object.fromEntries(
      Object.entries(value)
        .sort(([left], [right]) => compareUtf8(left, right))
        .map(([key, item]) => [key, sortObjectKeys(item)]),
    );
  }
  return value;
}

function compareUtf8(left: string, right: string): -1 | 0 | 1 {
  const leftBytes = new TextEncoder().encode(left);
  const rightBytes = new TextEncoder().encode(right);
  const sharedLength = Math.min(leftBytes.length, rightBytes.length);
  for (let index = 0; index < sharedLength; index += 1) {
    if (leftBytes[index] !== rightBytes[index]) {
      return leftBytes[index] < rightBytes[index] ? -1 : 1;
    }
  }
  return leftBytes.length === rightBytes.length
    ? 0
    : leftBytes.length < rightBytes.length
      ? -1
      : 1;
}
