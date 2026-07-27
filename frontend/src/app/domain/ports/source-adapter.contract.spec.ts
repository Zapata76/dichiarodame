/**
 * Purpose: Runs the reusable SourceAdapter contract against a deterministic fake adapter.
 * Boundaries:
 * - Source content and records are synthetic and remain in test memory.
 */
import bundleFixture from '../../../../../shared/fixtures/synthetic/canonical-domain-roundtrip.json';
import manifestFixture from '../../../../../shared/fixtures/synthetic/source-adapter-manifest.json';
import {
  CanonicalDomainBundle,
  SourceDocumentRef,
} from '../canonical-model';
import {
  AdapterInput,
  AdapterManifest,
  DetectionResult,
  NormalizationResult,
  SourceAdapter,
} from './source-adapter';
import { verifySourceAdapterContract } from './source-adapter.contract';
import { RawRecord } from '../canonical-model';

class FakeSourceAdapter implements SourceAdapter {
  readonly manifest = manifestFixture as AdapterManifest;
  private readonly bundle = bundleFixture as unknown as CanonicalDomainBundle;

  detect(input: AdapterInput): DetectionResult {
    const detected = input.content.startsWith('SYNTHETIC|1');
    return {
      detected,
      formatId: detected ? 'synthetic-lines' : null,
      formatVersion: detected ? '1' : null,
      reasonCode: detected ? 'SUPPORTED_SYNTHETIC' : 'UNKNOWN_FORMAT',
    };
  }

  async parse(
    input: AdapterInput,
    document: SourceDocumentRef,
  ): Promise<readonly (typeof this.bundle.rawRecords)[number][]> {
    void input;
    void document;
    return this.bundle.rawRecords;
  }

  async normalize(): Promise<NormalizationResult> {
    return {
      events: this.bundle.canonicalEvents,
      instruments: this.bundle.instruments,
      consumedRawRecordIds: [],
      unsupportedRecords: this.bundle.rawRecords.filter(
        (record) => record.status === 'unsupported',
      ),
    };
  }
}

describe('SourceAdapter contract', () => {
  const bundle = bundleFixture as unknown as CanonicalDomainBundle;
  const input: AdapterInput = {
    content: 'SYNTHETIC|1\nTRADE\nUNKNOWN',
    contentSha256: 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',
    mediaType: 'text/plain',
  };

  it('accounts for detection, parse, normalize, capability, and unsupported records', async () => {
    await expect(
      verifySourceAdapterContract(
        new FakeSourceAdapter(),
        input,
        bundle.sourceDocumentRefs[0],
      ),
    ).resolves.toEqual({
      detectedFormat: 'synthetic-lines',
      parsedRecordCount: 2,
      normalizedEventCount: 1,
      unsupportedRecordCount: 1,
    });
  });

  it('does not claim unsupported source content', () => {
    expect(
      new FakeSourceAdapter().detect({ ...input, content: 'UNKNOWN' }),
    ).toEqual({
      detected: false,
      formatId: null,
      formatVersion: null,
      reasonCode: 'UNKNOWN_FORMAT',
    });
  });

  it.each([
    [
      'non-local manifest',
      adapterWith({
        manifest: {
          ...manifestFixture,
          dataLocality: 'server-upload',
        } as unknown as AdapterManifest,
      }),
    ],
    [
      'missing capability',
      adapterWith({
        manifest: { ...manifestFixture, capabilities: [] } as AdapterManifest,
      }),
    ],
    [
      'negative detection',
      adapterWith({
        detect: () => ({
          detected: false,
          formatId: null,
          formatVersion: null,
          reasonCode: 'UNKNOWN_FORMAT',
        }),
      }),
    ],
    [
      'empty parse result',
      adapterWith({ parse: async () => [] }),
    ],
    [
      'unaccounted record',
      adapterWith({
        normalize: async () => ({
          events: [],
          instruments: [],
          consumedRawRecordIds: [],
          unsupportedRecords: [],
        }),
      }),
    ],
    [
      'duplicate raw record identifier',
      adapterWith({
        parse: async () => [
          bundle.rawRecords[0],
          { ...bundle.rawRecords[1], recordId: bundle.rawRecords[0].recordId },
        ],
      }),
    ],
    [
      'output references unknown raw record',
      adapterWith({
        normalize: async () => ({
          events: [
            {
              ...bundle.canonicalEvents[0],
              source: {
                ...bundle.canonicalEvents[0].source,
                rawRecordId: 'raw.unknown',
              },
            },
          ],
          instruments: [],
          consumedRawRecordIds: [],
          unsupportedRecords: [bundle.rawRecords[1]],
        }),
      }),
    ],
    [
      'record is both normalized and unsupported',
      adapterWith({
        normalize: async () => ({
          events: [bundle.canonicalEvents[0]],
          instruments: [],
          consumedRawRecordIds: [],
          unsupportedRecords: [
            { ...bundle.rawRecords[0], status: 'unsupported' },
            bundle.rawRecords[1],
          ],
        }),
      }),
    ],
    [
      'unsupported list with normalized status',
      adapterWith({
        normalize: async () => ({
          events: [bundle.canonicalEvents[0]],
          instruments: [],
          consumedRawRecordIds: [],
          unsupportedRecords: [
            { ...bundle.rawRecords[1], status: 'normalized' } as RawRecord,
          ],
        }),
      }),
    ],
  ])('rejects %s', async (_label, adapter) => {
    await expect(
      verifySourceAdapterContract(
        adapter,
        input,
        bundle.sourceDocumentRefs[0],
      ),
    ).rejects.toMatchObject({ code: 'ADAPTER_CONTRACT_VIOLATION' });
  });

  it('allows one raw record to produce multiple canonical events', async () => {
    const secondEvent = {
      ...bundle.canonicalEvents[0],
      eventId: 'event.synthetic.trade.1.fee',
    };
    const adapter = adapterWith({
      normalize: async () => ({
        events: [bundle.canonicalEvents[0], secondEvent],
        instruments: [],
        consumedRawRecordIds: [],
        unsupportedRecords: [bundle.rawRecords[1]],
      }),
    });

    await expect(
      verifySourceAdapterContract(
        adapter,
        input,
        bundle.sourceDocumentRefs[0],
      ),
    ).resolves.toMatchObject({ normalizedEventCount: 2 });
  });
});

function adapterWith(overrides: Partial<SourceAdapter>): SourceAdapter {
  const base = new FakeSourceAdapter();
  return {
    manifest: base.manifest,
    detect: (value) => base.detect(value),
    parse: (value, document) => base.parse(value, document),
    normalize: () => base.normalize(),
    ...overrides,
  };
}
