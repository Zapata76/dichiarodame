/**
 * Purpose: Verifies ZIP bomb, traversal, recursion, encryption, and structure defenses.
 * Boundaries:
 * - Builds central-directory-only synthetic byte arrays and never extracts content.
 */
import { inspectZip } from './zip-safety';
import { zip } from './zip-test-builder';

describe('ZIP safety inspection', () => {
  it('accepts bounded flat metadata', () => {
    expect(inspectZip(zip([{ name: 'report.csv', compressed: 20, raw: 100 }]))).toEqual({
      entryCount: 1,
      compressedBytes: 20,
      uncompressedBytes: 100,
    });
  });

  it.each([
    ['path traversal', '../report.csv', 20, 100, 0, 'ZIP_PATH_OR_RECURSION_FORBIDDEN'],
    ['absolute path', '/report.csv', 20, 100, 0, 'ZIP_PATH_OR_RECURSION_FORBIDDEN'],
    ['nested archive', 'inside.zip', 20, 100, 0, 'ZIP_PATH_OR_RECURSION_FORBIDDEN'],
    ['compression bomb', 'report.csv', 1, 101, 0, 'ZIP_ENTRY_SIZE_OR_RATIO_LIMIT'],
    ['encrypted entry', 'report.csv', 20, 100, 1, 'ZIP_ENTRY_INVALID_OR_ENCRYPTED'],
  ])('blocks %s', (_label, name, compressed, raw, flags, code) => {
    expect(() => inspectZip(zip([{ name, compressed, raw, flags }]))).toThrow(code);
  });

  it('blocks truncated and non-ZIP input', () => {
    expect(() => inspectZip(new Uint8Array([1, 2, 3]))).toThrow(
      'ZIP_END_RECORD_MISSING',
    );
  });
});
