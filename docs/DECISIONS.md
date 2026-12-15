# Decisions

## 1. Handling of Additional / Unknown CSV Columns

### Ambiguity in Specification
The supplied sample CSV includes an extra `notes` column that is not part of the core enrolment schema, and the specification does not explicitly state whether unexpected columns should trigger a validation failure or be silently ignored.

### Decision & Implementation
* **Tolerant Reader (Ignore Extra Columns):** Unknown columns (such as `notes`) are accepted by the CSV parser without failing the file or individual rows.
* **Strict Core Extraction:** Only the recognized enrolment fields are extracted, validated, and persisted by the import pipeline; any extra columns are disregarded during processing.
* **Rationale:** Adopting a tolerant reader pattern ensures forward compatibility with enriched exports from upstream systems while keeping the database schema and validation logic strictly scoped to required fields.

## 2, In-File Duplicate & Stale Source Resolution

### Ambiguity in Specification
The assessment criteria define two overlapping skip reasons for rows sharing the same `(email, course, role)` within a single CSV file:
1. **`duplicate_in_file`**: States that the first occurrence wins and any subsequent duplicate row is skipped.
2. **`stale_source`**: States "as above, but the later row has an older `source_updated_at` than the earlier row. The later row is skipped."

Because `duplicate_in_file` unconditionally skips all later rows regardless of timestamp, `stale_source` would never trigger under a strict first-occurrence-wins rule, and the expected behavior when a later row has a **newer** `source_updated_at` is left unspecified.

### Decision & Implementation
To ensure both skip reasons are meaningful and data freshness is preserved while maintaining deterministic behavior:
* **Newer `source_updated_at`:** If a later row has a strictly newer `source_updated_at` than the earlier row in the same file, the newer row supersedes the earlier one (the earlier row is effectively replaced/skipped in favor of the fresher record).
* **Older `source_updated_at`:** If a later row has a strictly older `source_updated_at` than the earlier row, the later row is skipped with the reason `stale_source`.
* **Equal (or missing) `source_updated_at`:** If both rows share the exact same `source_updated_at` timestamp, the first occurrence wins and the later row is skipped with the reason `duplicate_in_file`.

## 3. Validation Mapping for Unsupported `role` and `status` Values

### Ambiguity in Specification
The specification enforces a strict closed set of valid `reason` codes for row-level output:
`ok`, `invalid_email`, `missing_field`, `bad_date`, `ends_before_start`, `role_conflict_in_file`, `stale_source`, `duplicate_in_file`.

While dedicated validation reason codes exist for malformed emails (`invalid_email`) and invalid date values/ranges (`bad_date`, `ends_before_start`), there is no distinct reason code defined for unrecognized or unsupported enum values in `role` or `status` (e.g., an unknown role string outside the allowed set).

### Decision & Implementation
* **Map to `missing_field` (with `action: skip`):** Any row containing an empty, null, or unsupported `role` or `status` value fails validation and is recorded with `action: skip` and `reason: missing_field`.
* **Rationale:** Because the output schema strictly restricts `reason` to the eight enumerated codes, introducing a custom reason code would break contract compatibility with automated evaluation checks. Treating an invalid/unrecognized enum value as the absence of a valid required field (`missing_field`) keeps the output schema compliant while safely skipping invalid records.
