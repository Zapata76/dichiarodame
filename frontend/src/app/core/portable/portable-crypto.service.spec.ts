/**
 * Purpose: Verifies authenticated Web Crypto round-trips and safe negative failures.
 * Boundaries:
 * - Uses synthetic plaintext and a reduced-but-schema-valid test KDF cost.
 */
import { TestBed } from '@angular/core/testing';
import { canonicalStringify } from '../../domain/serialization/canonical-serialization';
import {
  PORTABLE_KDF_ITERATIONS,
  PortableCryptoService,
} from './portable-crypto.service';

describe('PortableCryptoService', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [{ provide: PORTABLE_KDF_ITERATIONS, useValue: 100_000 }],
    });
  });

  it('round-trips UTF-8 and never serializes the passphrase', async () => {
    const service = TestBed.inject(PortableCryptoService);
    const passphrase = 'correct horse battery staple';
    const envelope = await service.encrypt('case', '{"label":"èuro"}', passphrase);
    const serialized = canonicalStringify(envelope);

    expect(serialized).not.toContain(passphrase);
    expect(envelope.encryption.algorithm).toBe('AES-256-GCM');
    expect(envelope.encryption.kdf.iterations).toBe(100_000);
    await expect(service.decrypt(serialized, 'case', passphrase)).resolves.toBe(
      '{"label":"èuro"}',
    );
  });

  it('uses a fresh salt and nonce for every encryption', async () => {
    const service = TestBed.inject(PortableCryptoService);
    const passphrase = 'twelve characters minimum';
    const first = await service.encrypt('case', '{}', passphrase);
    const second = await service.encrypt('case', '{}', passphrase);

    expect(first.encryption.kdf.saltBase64).not.toBe(
      second.encryption.kdf.saltBase64,
    );
    expect(first.encryption.nonceBase64).not.toBe(
      second.encryption.nonceBase64,
    );
  });

  it('merges wrong-key and corruption failures and rejects wrong kinds', async () => {
    const service = TestBed.inject(PortableCryptoService);
    const passphrase = 'twelve characters minimum';
    const envelope = await service.encrypt('case', '{}', passphrase);

    await expect(
      service.decrypt(canonicalStringify(envelope), 'case', 'another passphrase'),
    ).rejects.toMatchObject({ code: 'WRONG_PASSPHRASE_OR_CORRUPT' });

    const corrupt = {
      ...envelope,
      encryption: {
        ...envelope.encryption,
        authenticationTagBase64:
          toggleFirstCharacter(envelope.encryption.authenticationTagBase64),
      },
    };
    await expect(
      service.decrypt(canonicalStringify(corrupt), 'case', passphrase),
    ).rejects.toMatchObject({ code: 'WRONG_PASSPHRASE_OR_CORRUPT' });

    await expect(
      service.decrypt(canonicalStringify(envelope), 'state', passphrase),
    ).rejects.toMatchObject({ code: 'WRONG_FILE_KIND' });
  });

  it('fails closed on short keys, malformed JSON, future versions and bad Base64', async () => {
    const service = TestBed.inject(PortableCryptoService);
    await expect(service.encrypt('case', '{}', 'short')).rejects.toMatchObject({
      code: 'PASSPHRASE_TOO_SHORT',
    });
    await expect(service.decrypt('{', 'case', 'irrelevant')).rejects.toMatchObject(
      { code: 'INVALID_FILE' },
    );

    const envelope = await service.encrypt(
      'case',
      '{}',
      'twelve characters minimum',
    );
    await expect(
      service.decrypt(
        JSON.stringify({ ...envelope, formatVersion: '9.0.0' }),
        'case',
        'twelve characters minimum',
      ),
    ).rejects.toMatchObject({ code: 'FUTURE_VERSION' });
    const invalid = {
      ...envelope,
      encryption: { ...envelope.encryption, nonceBase64: '***=' },
    };
    await expect(
      service.decrypt(
        canonicalStringify(invalid),
        'case',
        'twelve characters minimum',
      ),
    ).rejects.toMatchObject({ code: 'WRONG_PASSPHRASE_OR_CORRUPT' });
  });
});

function toggleFirstCharacter(value: string): string {
  return `${value.startsWith('A') ? 'B' : 'A'}${value.slice(1)}`;
}
