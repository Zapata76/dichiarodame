/**
 * Purpose: Inspects hostile ZIP central directories for bombs, traversal, and recursion.
 * Boundaries:
 * - Does not extract entries or trust local headers and returns metadata only.
 */
import { IntakeError } from './intake-error';

export interface SafeZipMetadata {
  readonly entryCount: number;
  readonly compressedBytes: number;
  readonly uncompressedBytes: number;
}

const maximumEntries = 100;
const maximumEntryBytes = 50 * 1024 * 1024;
const maximumTotalBytes = 100 * 1024 * 1024;
const maximumRatio = 100;
const maximumDepth = 10;

export function inspectZip(bytes: Uint8Array): SafeZipMetadata {
  const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
  const end = findEndOfCentralDirectory(view);
  const entryCount = view.getUint16(end + 10, true);
  const centralBytes = view.getUint32(end + 12, true);
  const centralOffset = view.getUint32(end + 16, true);
  if (
    entryCount === 0xffff ||
    centralBytes === 0xffffffff ||
    centralOffset === 0xffffffff ||
    entryCount > maximumEntries ||
    centralOffset + centralBytes > end
  ) {
    throw new IntakeError('ZIP_LIMIT_OR_ZIP64_FORBIDDEN');
  }
  let offset = centralOffset;
  let compressedTotal = 0;
  let uncompressedTotal = 0;
  for (let index = 0; index < entryCount; index += 1) {
    if (offset + 46 > end || view.getUint32(offset, true) !== 0x02014b50) {
      throw new IntakeError('ZIP_CENTRAL_DIRECTORY_INVALID');
    }
    const flags = view.getUint16(offset + 8, true);
    const compressed = view.getUint32(offset + 20, true);
    const uncompressed = view.getUint32(offset + 24, true);
    const nameLength = view.getUint16(offset + 28, true);
    const extraLength = view.getUint16(offset + 30, true);
    const commentLength = view.getUint16(offset + 32, true);
    const next = offset + 46 + nameLength + extraLength + commentLength;
    if (next > end || nameLength === 0 || (flags & 0x1) !== 0) {
      throw new IntakeError('ZIP_ENTRY_INVALID_OR_ENCRYPTED');
    }
    const name = decodeName(bytes.subarray(offset + 46, offset + 46 + nameLength));
    assertSafeName(name);
    assertSafeSize(compressed, uncompressed);
    compressedTotal += compressed;
    uncompressedTotal += uncompressed;
    if (uncompressedTotal > maximumTotalBytes) {
      throw new IntakeError('ZIP_TOTAL_SIZE_LIMIT');
    }
    offset = next;
  }
  if (offset !== centralOffset + centralBytes) {
    throw new IntakeError('ZIP_CENTRAL_SIZE_MISMATCH');
  }
  return {
    entryCount,
    compressedBytes: compressedTotal,
    uncompressedBytes: uncompressedTotal,
  };
}

function findEndOfCentralDirectory(view: DataView): number {
  const minimum = Math.max(0, view.byteLength - 65_557);
  for (let offset = view.byteLength - 22; offset >= minimum; offset -= 1) {
    if (view.getUint32(offset, true) === 0x06054b50) {
      const commentLength = view.getUint16(offset + 20, true);
      if (offset + 22 + commentLength === view.byteLength) {
        return offset;
      }
    }
  }
  throw new IntakeError('ZIP_END_RECORD_MISSING');
}

function decodeName(bytes: Uint8Array): string {
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
  } catch {
    throw new IntakeError('ZIP_ENTRY_NAME_ENCODING');
  }
}

function assertSafeName(name: string): void {
  const normalized = name.replace(/\\/g, '/');
  const segments = normalized.split('/').filter((segment) => segment !== '');
  if (
    normalized.startsWith('/') ||
    /^[A-Za-z]:/.test(normalized) ||
    segments.includes('..') ||
    segments.length > maximumDepth ||
    /\.(?:zip|jar|7z|rar|gz)$/i.test(normalized)
  ) {
    throw new IntakeError('ZIP_PATH_OR_RECURSION_FORBIDDEN');
  }
}

function assertSafeSize(compressed: number, uncompressed: number): void {
  if (
    uncompressed > maximumEntryBytes ||
    (compressed === 0 && uncompressed > 0) ||
    (compressed > 0 && uncompressed / compressed > maximumRatio)
  ) {
    throw new IntakeError('ZIP_ENTRY_SIZE_OR_RATIO_LIMIT');
  }
}
