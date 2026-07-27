/**
 * Purpose: Encrypts and decrypts portable payloads with authenticated browser Web Crypto.
 * Responsibilities:
 * - Bind the magic header and KDF parameters as AES-GCM associated data.
 * - Collapse wrong-passphrase and ciphertext-corruption failures into one safe error.
 * Boundaries:
 * - Never stores, logs, transmits, or returns the passphrase.
 */
import { Injectable, InjectionToken, inject } from '@angular/core';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import {
  concatenate,
  decodeUtf8,
  fromBase64,
  toArrayBuffer,
  toBase64,
  utf8,
} from './portable-bytes';
import { PortableFileError } from './portable-file-error';
import {
  CASE_MAGIC,
  EncryptedPortableEnvelope,
  PORTABLE_FORMAT_VERSION,
  PortableKind,
  STATE_MAGIC,
} from './portable-types';

export const PORTABLE_KDF_ITERATIONS = new InjectionToken<number>(
  'PORTABLE_KDF_ITERATIONS',
  { providedIn: 'root', factory: () => 600_000 },
);

const tagBytes = 16;

@Injectable({ providedIn: 'root' })
export class PortableCryptoService {
  private readonly iterations = inject(PORTABLE_KDF_ITERATIONS);

  async encrypt(
    kind: PortableKind,
    plaintext: string,
    passphrase: string,
  ): Promise<EncryptedPortableEnvelope> {
    if (passphrase.length < 12) {
      throw new PortableFileError('PASSPHRASE_TOO_SHORT');
    }
    const salt = randomBytes(16);
    const nonce = randomBytes(12);
    const header = headerFor(kind, this.iterations, salt, nonce);
    const key = await deriveKey(passphrase, salt, this.iterations);
    const encrypted = new Uint8Array(
      await crypto.subtle.encrypt(
        {
          name: 'AES-GCM',
          iv: toArrayBuffer(nonce),
          additionalData: toArrayBuffer(utf8(canonicalStringify(header))),
          tagLength: 128,
        },
        key,
        toArrayBuffer(utf8(plaintext)),
      ),
    );
    const boundary = encrypted.length - tagBytes;
    return {
      ...header,
      encryption: {
        ...header.encryption,
        ciphertextBase64: toBase64(encrypted.slice(0, boundary)),
        authenticationTagBase64: toBase64(encrypted.slice(boundary)),
      },
    };
  }

  async decrypt(
    serializedEnvelope: string,
    expectedKind: PortableKind,
    passphrase: string,
  ): Promise<string> {
    const envelope = parseEnvelope(serializedEnvelope, expectedKind);
    try {
      const salt = fromBase64(envelope.encryption.kdf.saltBase64);
      const nonce = fromBase64(envelope.encryption.nonceBase64);
      const ciphertext = fromBase64(envelope.encryption.ciphertextBase64);
      const tag = fromBase64(envelope.encryption.authenticationTagBase64);
      assertCryptoLengths(salt, nonce, tag);
      const header = headerFor(
        envelope.payloadKind,
        envelope.encryption.kdf.iterations,
        salt,
        nonce,
      );
      const key = await deriveKey(
        passphrase,
        salt,
        envelope.encryption.kdf.iterations,
      );
      const plaintext = await crypto.subtle.decrypt(
        {
          name: 'AES-GCM',
          iv: toArrayBuffer(nonce),
          additionalData: toArrayBuffer(utf8(canonicalStringify(header))),
          tagLength: 128,
        },
        key,
        toArrayBuffer(concatenate(ciphertext, tag)),
      );
      return decodeUtf8(new Uint8Array(plaintext));
    } catch {
      throw new PortableFileError('WRONG_PASSPHRASE_OR_CORRUPT');
    }
  }
}

function headerFor(
  kind: PortableKind,
  iterations: number,
  salt: Uint8Array,
  nonce: Uint8Array,
): Omit<EncryptedPortableEnvelope, 'encryption'> & {
  readonly encryption: Omit<
    EncryptedPortableEnvelope['encryption'],
    'ciphertextBase64' | 'authenticationTagBase64'
  >;
} {
  return {
    magic: kind === 'case' ? CASE_MAGIC : STATE_MAGIC,
    formatVersion: PORTABLE_FORMAT_VERSION,
    payloadKind: kind,
    encryption: {
      algorithm: 'AES-256-GCM',
      nonceBase64: toBase64(nonce),
      tagLengthBits: 128,
      kdf: {
        name: 'PBKDF2-HMAC-SHA-256',
        iterations,
        saltBase64: toBase64(salt),
      },
    },
  };
}

async function deriveKey(
  passphrase: string,
  salt: Uint8Array,
  iterations: number,
): Promise<CryptoKey> {
  const material = await crypto.subtle.importKey(
    'raw',
    toArrayBuffer(utf8(passphrase)),
    'PBKDF2',
    false,
    ['deriveKey'],
  );
  return crypto.subtle.deriveKey(
    {
      name: 'PBKDF2',
      hash: 'SHA-256',
      salt: toArrayBuffer(salt),
      iterations,
    },
    material,
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt', 'decrypt'],
  );
}

function parseEnvelope(
  serialized: string,
  expectedKind: PortableKind,
): EncryptedPortableEnvelope {
  let value: unknown;
  try {
    value = JSON.parse(serialized);
  } catch {
    throw new PortableFileError('INVALID_FILE');
  }
  if (!isEnvelope(value)) {
    throw new PortableFileError('INVALID_FILE');
  }
  if (value.formatVersion !== PORTABLE_FORMAT_VERSION) {
    throw new PortableFileError('FUTURE_VERSION');
  }
  const expectedMagic = expectedKind === 'case' ? CASE_MAGIC : STATE_MAGIC;
  if (value.payloadKind !== expectedKind || value.magic !== expectedMagic) {
    throw new PortableFileError('WRONG_FILE_KIND');
  }
  return value;
}

function isEnvelope(value: unknown): value is EncryptedPortableEnvelope {
  if (!isRecord(value) || !isRecord(value['encryption'])) {
    return false;
  }
  const encryption = value['encryption'];
  const kdf = encryption['kdf'];
  return (
    hasExactKeys(value, ['magic', 'formatVersion', 'payloadKind', 'encryption']) &&
    hasExactKeys(encryption, [
      'algorithm',
      'nonceBase64',
      'tagLengthBits',
      'kdf',
      'ciphertextBase64',
      'authenticationTagBase64',
    ]) &&
    (value['magic'] === CASE_MAGIC || value['magic'] === STATE_MAGIC) &&
    typeof value['formatVersion'] === 'string' &&
    (value['payloadKind'] === 'case' || value['payloadKind'] === 'state') &&
    encryption['algorithm'] === 'AES-256-GCM' &&
    encryption['tagLengthBits'] === 128 &&
    typeof encryption['nonceBase64'] === 'string' &&
    typeof encryption['ciphertextBase64'] === 'string' &&
    typeof encryption['authenticationTagBase64'] === 'string' &&
    isRecord(kdf) &&
    hasExactKeys(kdf, ['name', 'iterations', 'saltBase64']) &&
    kdf['name'] === 'PBKDF2-HMAC-SHA-256' &&
    Number.isInteger(kdf['iterations']) &&
    (kdf['iterations'] as number) >= 100_000 &&
    (kdf['iterations'] as number) <= 2_000_000 &&
    typeof kdf['saltBase64'] === 'string'
  );
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function hasExactKeys(
  value: Record<string, unknown>,
  expected: readonly string[],
): boolean {
  const actual = Object.keys(value).sort();
  return (
    actual.length === expected.length &&
    actual.every((key, index) => key === [...expected].sort()[index])
  );
}

function randomBytes(length: number): Uint8Array {
  return crypto.getRandomValues(new Uint8Array(length));
}

function assertCryptoLengths(
  salt: Uint8Array,
  nonce: Uint8Array,
  tag: Uint8Array,
): void {
  if (salt.length !== 16 || nonce.length !== 12 || tag.length !== tagBytes) {
    throw new Error('Invalid cryptographic parameter length.');
  }
}
