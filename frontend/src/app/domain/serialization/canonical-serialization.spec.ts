/**
 * Purpose: Verifies JSON round-trip, cross-runtime fingerprint, and stable event sorting.
 * Boundaries:
 * - Imports only the repository-owned synthetic canonical fixture.
 */
import fixture from '../../../../../shared/fixtures/synthetic/canonical-domain-roundtrip.json';
import { CanonicalDomainBundle, CanonicalEvent } from '../canonical-model';
import {
  canonicalStringify,
  eventFingerprint,
  stableSortEvents,
} from './canonical-serialization';

describe('canonical serialization', () => {
  const bundle = fixture as unknown as CanonicalDomainBundle;

  it('round-trips the shared bundle without coercing financial strings', () => {
    const roundTrip = JSON.parse(JSON.stringify(bundle)) as CanonicalDomainBundle;

    expect(roundTrip).toEqual(bundle);
    expect(typeof roundTrip.canonicalEvents[0].amount?.amount).toBe('string');
    expect(roundTrip.rawRecords[1].status).toBe('unsupported');
  });

  it('matches the fingerprint emitted by the PHP domain', async () => {
    const event = bundle.canonicalEvents[0];

    await expect(eventFingerprint(event)).resolves.toBe(event.fingerprint);
    expect(canonicalStringify({ b: '2', a: '1' })).toBe('{"a":"1","b":"2"}');
    expect(canonicalStringify([{ z: '2', a: null }, 'value'])).toBe(
      '[{"a":null,"z":"2"},"value"]',
    );
    expect(
      canonicalStringify({ é: '1', z: '2', text: 'line\u2028break' }),
    ).toBe('{"text":"line\u2028break","z":"2","é":"1"}');
    expect(canonicalStringify({ aa: '2', a: '1' })).toBe('{"a":"1","aa":"2"}');
    expect(canonicalStringify({ a: '1', aa: '2' })).toBe('{"a":"1","aa":"2"}');
    expect(stableSortEvents([event, event])).toEqual([event, event]);
  });

  it('uses date, provenance, fingerprint, and event ID tie-breakers', async () => {
    const base = bundle.canonicalEvents[0];
    const events = await Promise.all([
      changedEvent(base, 'event.c', '2025-03-11', 'row:3'),
      changedEvent(base, 'event.a', '2025-03-10', 'row:2'),
      changedEvent(base, 'event.b', '2025-03-10', 'row:1'),
    ]);

    expect(stableSortEvents([events[0], events[1], events[2]]).map(id)).toEqual([
      'event.b',
      'event.a',
      'event.c',
    ]);
    expect(stableSortEvents([events[2], events[0], events[1]]).map(id)).toEqual([
      'event.b',
      'event.a',
      'event.c',
    ]);
  });

  it('orders each alternative date and places undated events last', () => {
    const base = bundle.canonicalEvents[0];
    const events: CanonicalEvent[] = [
      {
        ...base,
        eventId: 'event.undated',
        tradeDate: null,
        settlementDate: null,
        paymentDate: null,
        snapshotDate: null,
      },
      {
        ...base,
        eventId: 'event.snapshot',
        tradeDate: null,
        settlementDate: null,
        paymentDate: null,
        snapshotDate: '2025-04-04',
      },
      {
        ...base,
        eventId: 'event.settlement',
        tradeDate: null,
        settlementDate: '2025-04-03',
        paymentDate: null,
        snapshotDate: null,
      },
      {
        ...base,
        eventId: 'event.payment',
        tradeDate: null,
        settlementDate: null,
        paymentDate: '2025-04-02',
        snapshotDate: null,
      },
    ];

    expect(stableSortEvents(events).map(id)).toEqual([
      'event.payment',
      'event.settlement',
      'event.snapshot',
      'event.undated',
    ]);
  });

  it('uses UTF-8 byte ordering for non-ASCII provenance tie-breakers', () => {
    const base = bundle.canonicalEvents[0];
    const accented = {
      ...base,
      eventId: 'event.accented',
      source: { ...base.source, locator: 'é' },
    };
    const ascii = {
      ...base,
      eventId: 'event.ascii',
      source: { ...base.source, locator: 'z' },
    };

    expect(stableSortEvents([accented, ascii]).map(id)).toEqual([
      'event.ascii',
      'event.accented',
    ]);
  });
});

async function changedEvent(
  base: CanonicalEvent,
  eventId: string,
  tradeDate: string,
  locator: string,
): Promise<CanonicalEvent> {
  const candidate = {
    ...base,
    eventId,
    tradeDate,
    source: { ...base.source, locator, rawRecordId: `raw.${eventId}` },
  };
  return { ...candidate, fingerprint: await eventFingerprint(candidate) };
}

function id(event: CanonicalEvent): string {
  return event.eventId;
}
