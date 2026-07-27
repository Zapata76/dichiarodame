# Synthetic fixture policy

Every public fixture in this directory must be fabricated specifically for
tests, use obviously fictional identifiers, contain no real person or account,
and document the capability and expected outcome it covers.

Do not derive fixtures by redacting a real broker document: metadata,
identifiers and unusual value combinations may remain identifying. Construct
the format from public specifications and synthetic values instead.

The portable case/state fixtures cover logical schema shape and encrypted
envelope metadata only. Their hashes, ciphertext and identifiers are fabricated
and are not decryptable exports from an actual workspace.

The PII scanner is intentionally conservative. A matching fixture must be
rewritten or explicitly justified without weakening the scanner.

`ibkr-source-adapter-manifest.json` is the schema-valid capability declaration
used to detect drift from the TypeScript manifest.

`stateless-reconciliation-contract.json` is the minimal complete request and
three-response fixture for the stateless reconciliation API. Its identifiers and hashes are
synthetic constants and every financial value remains a JSON string.

`reference-rate-contract.json` covers the governed annual manifest and
stateless exchange-rate snapshot schema with authored values. It is not an
official dataset. The separately stored small public Banca d'Italia
reproducibility snapshot is under `shared/reference-data/` and records its
authority, source URL, retrieval time and exact response hash.

`stateless-rw-contract.json` covers documentary EUR holding periods,
relationship-only unitary evidence, independent scenario comparison and
explicit confirmation. All identifiers and values are fabricated.

`dossier-manifest.json` covers the memory-only control manifest with governed
sources, output state, findings and SHA-256 output inventory.
