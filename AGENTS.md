# AGENTS.md — prompt-payload

Guidance for AI agents working on this package. Read before changing code.

## What this is

`rasuvaeff/prompt-payload` (`Rasuvaeff\PromptPayload`) serializes JSON-shaped PHP
values for LLM prompts and reports their size against compact JSON. Public API:
`PayloadEncoder` with `ToonEncoder`, `CompactJsonEncoder` and `CsvEncoder`
and `AutoEncoder` (plan in the monorepo `_plans/PROMPT-PAYLOAD-PACKAGE-PLAN.md`),
`ToonDelimiter`, `EncodedPayload`, `Notation`, `JsonObject`, `SizeMetric`/`ByteSizeMetric`,
`InvalidPayload`. `Internal\` holds the input normalizer, the JSON path helper
the compact JSON, CSV and TOON writers and `ToonDecoder` (tests only for now),
all `@internal`.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **Every value reads back as written, or it is refused.** An encoder never
   coerces a value to make it fit (a number into a CSV string, `null` into an
   empty cell); it throws `InvalidPayload` with the JSON path. The only
   normalization is the documented one: integral floats are written as integers.
4. **Preserve the public contract.** Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`composer.lock` is gitignored (library).
`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **Encoders walk the normalized tree, never raw input.** `PayloadNormalizer`
  validates once (finite floats, UTF-8 strings and keys, no cycles, depth ≤ 512)
  and turns `stdClass` and non-list arrays into `JsonObject`; an encoder that
  reads input directly re-opens every case it already closed.
- **`JsonObject` is the only object form.** A key `"0"` or `""` in a PHP array
  becomes an int key or a list; object output is written pair by pair
  (`CompactJsonWriter`), never by handing a PHP array to `json_encode`.
- **Compact JSON is the baseline and must not depend on ini settings.**
  `CompactJsonWriter` sets `serialize_precision = -1` for the call and restores
  it in `finally`; `compactJsonBytes` of every encoder comes from it.
- **`AutoEncoder` returns exactly the explicit encoder's result.** It normalizes
  once and calls the same writers; candidates are measured as
  `hint . "\n" . text` (bare `text` when the hint is empty), compared with a
  strict `<` in the order compact JSON, TOON, CSV, so ties keep the earlier one.
  CSV applicability is `CsvWriter::render()` returning `InvalidPayload` instead
  of throwing. The property in `AutoEncoderTest` checks all of this against the
  public encoders; keep both paths on the writers, never duplicate a writer.
- **CSV cells are strings only.** Coercing numbers or `null` to text would make
  the output smaller and unreadable back as the same value; a numbers-as-text
  mode is a 0.2.0 candidate behind an explicit flag, never the default.
- **TOON is `helgesverre/toon` in V4_4 mode, always.** The library defaults to
  v3.3; every `EncodeOptions`/`DecodeOptions` the adapters build names
  `SpecVersion::V4_4`. Never hand a `JsonObject` to the library: it reads public
  properties, finds none and writes `{}` without an error. `ToonEncoder` converts
  the normalized tree to `stdClass` by array cast, which keeps `"0"`, `""` and
  NUL-led keys (property assignment throws on the last).
- **The dependency decodes objects into PHP arrays.** `{}` and `[]`, `{"0":x}` and
  `[x]` collapse in `ToonDecoder`. Decode conformance and round-trip properties
  compare in that array model (`tests/Support/ArrayModel`); the exact forms are
  pinned by encode text. `ToonConformanceTest::ARRAY_MODEL_ONLY` lists the
  corpus cases the model cannot settle and must match the corpus. A public
  decoder needs an upstream option for `stdClass` output or an own parser.
- **Raising the `helgesverre/toon` constraint needs a green corpus.** A red
  `ToonConformanceTest` blocks the bump; error cases count only as a
  `DecodeException`, and an unknown corpus option fails the test.
- **The TOON corpus is MIT and stays in `tests/`.** `tests/` is export-ignored,
  so the corpus never ships in the BSD-3-Clause archive. Move the pin only
  through `bin/import-toon-fixtures`; `CorpusTest` fails on a partial import.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- **Validation patterns anchor with `\z`, never `$`.** In PCRE `$` also matches
  immediately before a trailing newline, so `/^…$/` silently accepts one `\n` —
  the value the whitelist was supposed to reject then travels on as if it were
  clean. `/D` does the same job. Cover it with a data-provider case carrying
  `"value\n"`, or the regression comes back unnoticed.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit; and
  `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects the public API or release
  process, also run `make release-check`. Paste the output.
