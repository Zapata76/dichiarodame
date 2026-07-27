/**
 * Purpose: Verifies pure migrations, future-version rejection, and minimal-state boundaries.
 * Boundaries:
 * - Does not perform encryption or mutate fixtures.
 */
import {
  assertCasePayload,
  assertStatePayload,
  validateWorkspace,
} from './portable-validation';
import {
  migratePortableCase,
  migratePortableState,
} from './portable-migrations';
import caseFixture from '../../../../../shared/fixtures/synthetic/portable-case-payload.json';
import stateFixture from '../../../../../shared/fixtures/synthetic/portable-state-payload.json';
import {
  SessionWorkspace,
  createEmptyWorkspace,
} from '../workspace/workspace-model';

describe('portable schema migrations', () => {
  it('migrates a legacy case without mutating the source', () => {
    const legacy = {
      header: { schemaVersion: '0.9.0' },
      manifest: { caseSchemaVersion: '0.9.0' },
      caseMetadata: { caseId: 'legacy' },
    };
    const snapshot = structuredClone(legacy);
    const migrated = migratePortableCase(legacy) as Record<string, unknown>;

    expect(legacy).toEqual(snapshot);
    expect((migrated['header'] as Record<string, unknown>)['schemaVersion']).toBe(
      '1.0.0',
    );
    expect(migrated['workspaceMetadata']).toEqual({ caseId: 'legacy' });
    expect(migrated['workspaceAudit']).toEqual([]);
  });

  it('migrates state defaults and rejects unknown/future inputs', () => {
    const legacy = { header: { schemaVersion: '0.9.0' } };
    const migrated = migratePortableState(legacy) as Record<string, unknown>;
    expect(migrated['unsupportedItemsToCarry']).toEqual([]);
    expect(() =>
      migratePortableState({ header: { schemaVersion: '9.0.0' } }),
    ).toThrowError(expect.objectContaining({ code: 'FUTURE_VERSION' }));
    expect(() => migratePortableCase(null)).toThrowError(
      expect.objectContaining({ code: 'INVALID_FILE' }),
    );
    expect(() =>
      migratePortableCase({
        header: { schemaVersion: '8.0.0' },
        caseMetadata: {},
      }),
    ).toThrowError(expect.objectContaining({ code: 'FUTURE_VERSION' }));
    expect(() => migratePortableState(null)).toThrowError(
      expect.objectContaining({ code: 'INVALID_FILE' }),
    );
  });

  it('accepts current synthetic payloads and rejects extra continuity fields', () => {
    expect(() => assertCasePayload(structuredClone(caseFixture))).not.toThrow();
    expect(() => assertStatePayload(structuredClone(stateFixture))).not.toThrow();
    const value = { ...structuredClone(stateFixture), rawRecords: [] };
    expect(() => assertStatePayload(value)).toThrowError(
      expect.objectContaining({ code: 'INVALID_FILE' }),
    );
  });

  it('rejects malformed case roots, headers, containers, and forbidden bytes', () => {
    expectInvalidCase(null);
    expectInvalidCase(mutateCase((value) => delete value['manifest']));
    expectInvalidCase(
      mutateCase((value) => {
        value['manifest'] = null;
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['header'] as Record<string, unknown>)['extra'] = true;
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['header'] as Record<string, unknown>)['magic'] = 'OTHER';
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        value['rawRecords'] = {};
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        value['rawRecords'] = [{ originalFileBytes: 'forbidden' }];
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['integrity'] as Record<string, unknown>)['extra'] = true;
      }),
    );
  });

  it('rejects malformed manifests and workspace metadata', () => {
    expectInvalidCase(
      mutateCase((value) => {
        (value['manifest'] as Record<string, unknown>)['appVersion'] = '';
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['manifest'] as Record<string, unknown>)['adapterVersions'] = [7];
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['manifest'] as Record<string, unknown>)['taxYear'] = '25';
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['workspaceMetadata'] as Record<string, unknown>)['state'] =
          'unknown';
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        (value['workspaceMetadata'] as Record<string, unknown>)[
          'createdAtLocal'
        ] = 'yesterday';
      }),
    );
  });

  it('rejects malformed audit and scalar workspace sections', () => {
    expectInvalidCase(
      mutateCase((value) => {
        value['workspaceAudit'] = {};
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        value['workspaceAudit'] = [
          {
            auditId: 'audit',
            actor: 'remote',
            action: 'changed',
            occurredAtLocal: '2026-07-25T13:00:00Z',
            reason: null,
          },
        ];
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        value['workspaceAudit'] = [null];
      }),
    );
    expectInvalidCase(
      mutateCase((value) => {
        value['reconciliation'] = [{ nested: {} }];
      }),
    );
  });

  it('rejects malformed state content and non-minimal nested records', () => {
    expect(() => assertStatePayload(null)).toThrowError(
      expect.objectContaining({ code: 'INVALID_FILE' }),
    );
    expectInvalidState((value) => {
      value['integrity'] = null;
    });
    expectInvalidState((value) => {
      value['sourceCaseManifestHash'] = 'bad';
    });
    expectInvalidState((value) => {
      value['ruleSetReference'] = '';
    });
    expectInvalidState((value) => {
      value['taxYear'] = 2025;
    });
    expectInvalidState((value) => {
      value['openTaxLots'] = {};
    });
    expectInvalidState((value) => {
      value['openPositions'] = [{ amount: 1 }];
    });
    expectInvalidState((value) => {
      value['openPositions'] = [{ filePath: 'forbidden' }];
    });
  });

  it('validates workspace identity, years, schema, and rule-set reference', () => {
    const current = createEmptyWorkspace(
      { taxYear: '2025', formYear: '2026', ruleSetVersion: 'rules' },
      'case',
      '2026-07-25T13:00:00Z',
    );
    expect(() => validateWorkspace(current)).not.toThrow();
    expectInvalidWorkspace({ ...current, taxYear: '25' });
    expectInvalidWorkspace({ ...current, formYear: '26' });
    expectInvalidWorkspace({ ...current, schemaVersion: '9.0.0' as '1.0.0' });
    expectInvalidWorkspace({ ...current, caseId: '' });
    expectInvalidWorkspace({ ...current, ruleSetVersion: '' });
  });
});

function mutateCase(
  mutation: (value: Record<string, unknown>) => void,
): Record<string, unknown> {
  const value = structuredClone(caseFixture) as Record<string, unknown>;
  mutation(value);
  return value;
}

function expectInvalidCase(value: unknown): void {
  expect(() => assertCasePayload(value)).toThrowError(
    expect.objectContaining({ code: 'INVALID_FILE' }),
  );
}

function expectInvalidState(
  mutation: (value: Record<string, unknown>) => void,
): void {
  const value = structuredClone(stateFixture) as Record<string, unknown>;
  mutation(value);
  expect(() => assertStatePayload(value)).toThrowError(
    expect.objectContaining({ code: 'INVALID_FILE' }),
  );
}

function expectInvalidWorkspace(value: SessionWorkspace): void {
  expect(() => validateWorkspace(value)).toThrowError(
    expect.objectContaining({ code: 'INVALID_FILE' }),
  );
}
