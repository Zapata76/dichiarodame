/**
 * Purpose: Benchmarks the reviewed IBKR intake path at the SRS desktop scale target.
 * Boundaries:
 * - Uses a generated synthetic 20 MiB/50,000-event CSV and performs no network or persistence.
 */
import { processIntakeRequest } from '../app/core/intake/intake-processor';

describe('IBKR scale benchmark', () => {
  it('processes at least 20 MiB and 50,000 canonical events', async () => {
    const header =
      '"Trades","Header","TransactionID","TradeDate","Quantity","Proceeds","Currency","Description"';
    const padding = `Synthetic scale row ${'X'.repeat(336)}`;
    const rows = Array.from(
      { length: 50_000 },
      (_item, index) =>
        `"Trades","Data","SCALE-${String(index).padStart(5, '0')}",` +
        `"2025-01-10","1","-1.00","EUR","${padding}"`,
    );
    const bytes = Uint8Array.from(
      new TextEncoder().encode([header, ...rows].join('\n')),
    );
    expect(bytes.byteLength).toBeGreaterThanOrEqual(20 * 1024 * 1024);
    expect(bytes.byteLength).toBeLessThanOrEqual(25 * 1024 * 1024);

    const wallStarted = performance.now();
    const outcome = await processIntakeRequest({
      requestId: 'synthetic-scale-benchmark',
      bytes: bytes.buffer,
      extension: 'csv',
      declaredMediaType: 'text/csv',
    });
    const wallMilliseconds = performance.now() - wallStarted;

    expect(outcome.events).toHaveLength(50_000);
    expect(outcome.unsupportedRecords).toHaveLength(0);
    expect(wallMilliseconds).toBeLessThan(30_000);
    console.info(
      'IBKR_SCALE_BENCHMARK',
      JSON.stringify({
        inputBytes: bytes.byteLength,
        canonicalEvents: outcome.events.length,
        processorMilliseconds: Math.round(outcome.elapsedMilliseconds),
        wallMilliseconds: Math.round(wallMilliseconds),
      }),
    );
  }, 60_000);
});
