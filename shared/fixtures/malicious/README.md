# Synthetic malicious-input corpus

Every file in this directory was authored for security regression tests. None
contains customer, broker-account, identity, device-path or extracted fiscal
data. Files must never be replaced with a real rejected upload.

| File | Expected control |
| --- | --- |
| `xxe-doctype.xml` | Reject before XML parsing with `XML_DTD_OR_ENTITY_FORBIDDEN`. |
| `malformed-quotes.csv` | Reject with `CSV_CHARACTERS_AFTER_QUOTE`. |
| `formula-injection.csv` | Preserve source text; XLSX writer prefixes every formula-like value. |
| `archive-cases.json` | Exercise traversal, absolute path, nested archive, encryption and compression-ratio rejection. |
| `resource-limit-cases.json` | Generate boundary inputs in memory instead of committing oversized files. |

The executable equivalents live in the intake, ZIP, export and parser-security
tests. Archive attack cases are metadata recipes because extraction is outside
the MVP and a binary bomb would be unsafe and unnecessary.
