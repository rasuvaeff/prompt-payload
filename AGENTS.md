# AGENTS.md — prompt-payload

Guidance for AI agents working on this package. Read before changing code.

## What this is

`rasuvaeff/prompt-payload` (`Rasuvaeff\PromptPayload`) serializes JSON-shaped PHP
values for LLM prompts and reports their size against compact JSON. Public API:
`PayloadEncoder` with `ToonEncoder`, `CompactJsonEncoder`, `CsvEncoder`,
`MarkdownTableEncoder` and `AutoEncoder` (plan in the monorepo
`_plans/PROMPT-PAYLOAD-PACKAGE-PLAN.md`), `ToonDecoder` + `InvalidToon`,
`ToonDelimiter`, `EncodedPayload`, `Notation`, `JsonObject`,
`SizeMetric`/`ByteSizeMetric`, `InvalidPayload`. `Internal\` holds the input
normalizer, the JSON path helper, the compact JSON, CSV, Markdown and TOON
writers, and `Internal\Toon\` the TOON decoder (line preparation, quote-aware
scanner, recursive-descent parser), all `@internal`. No runtime dependencies.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **Every value reads back as written, or it is refused.** An encoder never
   coerces a value to make it fit (a number into a CSV string, `null` into an
   empty cell); it throws `InvalidPayload` with the JSON path. The only
   normalization is the documented one: integral floats are written as integers.
   The single opt-in exception is `CsvEncoder(scalarsAsText: true)`: explicit,
   announced by its own format hint, and never used by `AutoEncoder`.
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
  strict `<` in the order compact JSON, TOON, CSV, Markdown table, so ties keep
  the earlier one. CSV and Markdown applicability is `CsvWriter::render()` /
  `MarkdownTableWriter::render()` returning `InvalidPayload` instead of throwing. The property in `AutoEncoderTest` checks all of this against the
  public encoders; keep both paths on the writers, never duplicate a writer.
- **CSV cells are strings only by default.** `scalarsAsText` is the explicit
  opt-in; `AutoEncoder` never passes it.
- **TOON encoder and decoder are our own, spec v4.4.** Any change must keep the
  whole v4.4.0 corpus green: 160 encode cases byte for byte, 404 decode cases
  exactly in the JSON model (`tests/Support/JsonModel`, `{}` ≠ `[]`), errors as
  `InvalidToon`. An unknown corpus option fails the test. Moving to a newer
  spec means re-importing the corpus first.
- **The decoder's scanner is the hot path.** `Internal\Toon\Text::find()` and
  `unquote()` jump with `strcspn`; a byte-by-byte rewrite doubled decode time.
- **The decoder reads untrusted text (model output).** Keep it linear: lines come
  from the `Lines` cursor one at a time, field names are checked through a set,
  cells are read by index. It returns only JSON-model values (no `INF`) and
  enforces the encoders' 512-level limit, so every decoded value encodes again;
  `ToonDecoderTest` pins both bounds. Only `InvalidToon` may leave `decode()`.
  `ToonFuzzTest` keeps the review's fuzzers as properties: hostile values round-trip
  exactly, and damaged corpus documents either decode to an encodable value or are
  refused with `InvalidToon` on a real line. New syntax goes into
  `ToonFuzzGenerators::ATOMS`/`DAMAGE`.
- **`serialize_precision` is switched once per document**, in
  `CompactJsonWriter::withShortestFloats()`; writers inside it call `var_export`
  or `CompactJsonWriter::scalar()` and never touch the ini themselves.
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
