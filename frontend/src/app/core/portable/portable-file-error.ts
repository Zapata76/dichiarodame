/**
 * Purpose: Exposes payload-safe portable-file failures without leaking passphrases or content.
 * Boundaries:
 * - Error messages distinguish compatibility from the intentionally merged wrong-key/corruption case.
 */
export type PortableFileErrorCode =
  | 'INVALID_FILE'
  | 'WRONG_FILE_KIND'
  | 'FUTURE_VERSION'
  | 'WRONG_PASSPHRASE_OR_CORRUPT'
  | 'INTEGRITY_MISMATCH'
  | 'PASSPHRASE_TOO_SHORT';

export class PortableFileError extends Error {
  constructor(readonly code: PortableFileErrorCode) {
    super(messageFor(code));
    this.name = 'PortableFileError';
  }
}

function messageFor(code: PortableFileErrorCode): string {
  switch (code) {
    case 'INVALID_FILE':
      return 'The portable file is invalid.';
    case 'WRONG_FILE_KIND':
      return 'The portable file has a different kind.';
    case 'FUTURE_VERSION':
      return 'The portable file requires a newer application version.';
    case 'WRONG_PASSPHRASE_OR_CORRUPT':
      return 'The passphrase is incorrect or the file is corrupt.';
    case 'INTEGRITY_MISMATCH':
      return 'The portable payload failed its integrity check.';
    case 'PASSPHRASE_TOO_SHORT':
      return 'The passphrase must contain at least twelve characters.';
  }
}
