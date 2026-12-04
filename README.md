# rasuvaeff/prompt-payload

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/prompt-payload/v)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/prompt-payload/downloads)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![Build](https://github.com/rasuvaeff/prompt-payload/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/prompt-payload/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/prompt-payload/php)](https://packagist.org/packages/rasuvaeff/prompt-payload)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

Token-efficient serialization of structured data for LLM prompts: TOON, CSV, Markdown tables and compact JSON with automatic format selection, plus a strict TOON v4.4 decoder for reading TOON back.

[Русская версия](README.ru.md)

> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.

## Requirements

- PHP 8.3+
- `ext-json`
- No runtime dependencies: the TOON encoder and decoder are this package's own

## Installation

```bash
composer require rasuvaeff/prompt-payload
```

## Usage

Every encoder takes a JSON-shaped PHP value and returns an `EncodedPayload`:
the block, a short format hint for the prompt, and its size next to the compact
JSON of the same value.

```php
use Rasuvaeff\PromptPayload\CsvEncoder;

$payload = (new CsvEncoder())->encode([
    ['author' => 'anna', 'text' => 'Great match!'],
    ['author' => 'oleg', 'text' => "Two lines:\nfirst and second"],
]);

$prompt = $payload->formatHint . "\n```csv\n" . $payload->text . "\n```";

$payload->bytes;                // bytes of the block, without the hint
$payload->compactJsonBytes;     // bytes of the same value as compact JSON
$payload->vsCompactJsonPercent; // negative when smaller than compact JSON
```

### Picking the notation

`AutoEncoder` encodes the value in every notation that can hold it and keeps
the smallest. It measures the format hint and the block together, the way they
go into the prompt (`hint . "\n" . block`), so TOON does not win on small data
by leaving its explanation out of the count.

```php
use Rasuvaeff\PromptPayload\AutoEncoder;

$payload = (new AutoEncoder())->encode($rows);

$payload->notation; // Notation::Toon, ::Csv, ::MarkdownTable or ::CompactJson
$prompt = ($payload->formatHint === '' ? '' : $payload->formatHint . "\n") . $payload->text;
```

- Compact JSON and TOON take any supported value, CSV and the Markdown table
  only a table of strings, so a valid payload always gets a result and is never
  larger than its compact JSON by the chosen metric.
- On a tie: compact JSON, then TOON, then CSV, then the Markdown table.
- CSV runs in its default strings-only mode: `scalarsAsText` loses types and is
  never chosen automatically.
- The result is exactly what the explicit encoder for that notation returns.
- Sizes are bytes by default; pass `new AutoEncoder(metric: $yourTokenCounter)`
  to choose by tokens. Byte order matched token order on our measurements
  except for tab against comma, which is why comma is the default delimiter.
- `toonDelimiter:` and `toonIndent:` configure the TOON candidate.
- Choosing costs about 1.5 times the explicit encoder it ends up picking (every
  candidate is written once).

### Data model

| PHP value | JSON |
|---|---|
| `null`, `bool`, `int`, finite `float`, UTF-8 `string` | scalar |
| array with `array_is_list()`, including `[]` | array |
| `JsonObject`, `stdClass`, any other array | object; integer keys become strings |

`JsonObject` keeps string keys in insertion order, including `"0"` and `""`,
which a PHP array turns into an integer key or a list:

```php
use Rasuvaeff\PromptPayload\JsonObject;

JsonObject::fromPairs([['0', 'zero'], ['', 'empty']]); // {"0":"zero","":"empty"}
JsonObject::fromArray([]);                             // {} rather than []

$object->has('0');   // true
$object->get('0');   // 'zero'; OutOfBoundsException when absent
$object->toArray();  // plain PHP array, recursively; lossy: {} becomes [], "0" an int key
```

Anything else (`NAN`/`INF`, invalid UTF-8, resources, closures, other objects,
cycles, nesting deeper than 512 levels) throws `InvalidPayload`, an
`InvalidArgumentException` whose `path` names the value, e.g. `$.rows[2].name`.

### Notations

| Encoder | Notation | Accepts | Format hint |
|---|---|---|---|
| `ToonEncoder` | `Notation::Toon` | any supported value | `$encoder->formatHint()`, names the delimiter |
| `CompactJsonEncoder` | `Notation::CompactJson` | any supported value | none |
| `CsvEncoder` | `Notation::Csv` | non-empty list of non-empty objects with the same columns in the same order and string values only | `CsvEncoder::FORMAT_HINT` |
| `new CsvEncoder(scalarsAsText: true)` | `Notation::Csv` | the same tables, also with number, boolean and null cells | `CsvEncoder::SCALARS_AS_TEXT_HINT` |
| `MarkdownTableEncoder` | `Notation::MarkdownTable` | the same tables of strings; no line breaks, control characters or edge whitespace in cells and column names | `MarkdownTableEncoder::FORMAT_HINT` |

TOON follows [spec v4.4](https://github.com/toon-format/spec/blob/v4.4.0/SPEC.md):
uniform arrays of objects become tables (`rows[2]{id,name}:` plus one row per
line), so it wins most on tables of short values. On arrays of objects with
nested objects it can be larger than compact JSON — let `AutoEncoder` choose. `new ToonEncoder(delimiter: ToonDelimiter::Tab, indent: 4)`
changes the delimiter (comma by default; tab and pipe) and the indent (1–16).
Integral floats are written as integers, `-0.0` as `0`, and table rows in
header order. An empty object is an empty document (`''`, 0 bytes, 0 lines).

Numbers outside 1e-6 ≤ |n| < 1e21 use exponent form (`1e-7`, `1.5e+21`) with the
fewest digits that round-trip. The encoder is this package's own and writes
`{}`, `"0"` and `""` keys exactly; the full TOON v4.4.0 conformance corpus runs
in the test suite and every encode case matches byte for byte.

Compact JSON leaves Unicode and slashes unescaped (the default `json_encode`
escaping costs far more tokens on non-Latin text) and writes floats with the
shortest round-trip form whatever `serialize_precision` says. Integral floats
come out as integers (`1.0` → `1`, `-0.0` → `-0`).

CSV follows RFC 4180: header first, CRLF between records, doubled quotes,
quoted empty fields, line breaks kept inside quoted fields. By default cells are
strings only, so every value reads back exactly as written; numbers, `null` and
nested values are refused rather than turned into text. Control characters
other than CR and LF are refused too. `new CsvEncoder(scalarsAsText: true)`
writes numbers, `true`, `false` and `null` as their compact JSON text (`42`,
`1.5`, `null`) and switches the hint to say so: smaller tables of numbers, but
the cell types are lost on reading. Nested values are still refused.

The Markdown table is written compactly (`|a|b|`, delimiter row `|-|-|`, LF
between rows). Cells are verbatim except `\` and `|`, which get a backslash; a
cell a table cannot hold as written (a line break, a control character, leading
or trailing whitespace) is refused. Other Markdown markup in a cell (`*`, `` ` ``,
`<b>`) is not escaped: the block is data for a model, not a page to render.

### Decoding TOON

`ToonDecoder` reads TOON spec v4.4 back (all 404 decode cases of the v4.4.0
corpus pass exactly, strict and non-strict). Objects come back as `JsonObject`,
arrays as lists, so `{}` and `[]`, and `{"0": x}` and `[x]`, stay apart.

```php
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\ToonDecoder;

$value = (new ToonDecoder())->decode("users[2]{id,name}:\n  1,Ann\n  2,Bob");

try {
    (new ToonDecoder())->decode("items[3]: a,b");
} catch (InvalidToon $e) {
    $e->toonLine; // 1
    $e->reason;   // 'header declares 3, found 2'
}

(new ToonDecoder())->validate($text); // list<InvalidToon>: trailing spaces, then the first decode error
new ToonDecoder(strict: false, indent: 4);
```

- Strict mode (default) errors on every condition of spec §14: count and
  width mismatches, duplicate keys, bad indentation, blank lines inside a
  table, malformed headers and escapes, trailing content. `strict: false`
  applies exactly the five recoveries of §14.4.
- Numbers: a token without fraction or exponent that fits a PHP `int` becomes
  an `int`, every other number a `float` (an integer beyond `PHP_INT_MAX`
  becomes an approximate `float`); `-0` is `0`. A number beyond the float range
  (`1e400`) is an error, never `INF`.
- Nesting deeper than 512 levels is an error, the same limit the encoders have,
  so whatever decodes can be encoded again.
- Reading is linear in the document; the decoded value takes roughly 0.7 KB per
  table row of two cells.
- Input is bytes: ill-formed UTF-8 is an error, never replaced.
- `validate()` reports what a validator should (§13.3): every line with
  trailing spaces, then the first decode error; an empty list means valid.

### Size

`SizeMetric` measures prompt text; `ByteSizeMetric` (`strlen`) is the default
`AutoEncoder` uses. Plug in your tokenizer by implementing
`measure(string $text): int`; the package ships none.

`EncodedPayload::$lines` counts physical lines: CRLF is one break, a final
break adds no line, an empty block has 0 lines.

### Public API

| Type | Description |
|---|---|
| `PayloadEncoder` | `encode(mixed $payload): EncodedPayload` |
| `AutoEncoder` | smallest of TOON, CSV, Markdown table and compact JSON by a `SizeMetric` |
| `CompactJsonEncoder` | compact JSON, the baseline for every comparison |
| `CsvEncoder` | RFC 4180 CSV for tables of strings; `scalarsAsText` option |
| `MarkdownTableEncoder` | GitHub-flavored Markdown table for tables of strings |
| `ToonEncoder` | TOON spec v4.4; `formatHint()` |
| `ToonDecoder` | TOON spec v4.4 decoder: `decode()`, `validate()`; strict or not |
| `InvalidToon` | `toonLine` and `reason` of a document that does not decode |
| `ToonDelimiter` | `Comma`, `Tab`, `Pipe` |
| `EncodedPayload` | `text`, `notation`, `formatHint`, `bytes`, `lines`, `compactJsonBytes`, `vsCompactJsonPercent` |
| `Notation` | `Toon`, `Csv`, `CompactJson`, `MarkdownTable` |
| `JsonObject` | ordered string-keyed object: `fromPairs()`, `fromArray()`, `has()`, `get()`, `keys()`, `pairs()`, `toArray()`, iterable, countable |
| `SizeMetric` / `ByteSizeMetric` | size of prompt text |
| `InvalidPayload` | `path` and `reason` of a refused value |

## Measurements

Token counts for the synthetic datasets in `tools/token-table/datasets/`,
full prompt (fixed task + format hint + fenced block), tiktoken 0.14.0
`o200k_base`, against the same prompt with compact JSON. **Bold** is what
`AutoEncoder` picks by bytes. Full table, `cl100k_base` included:
[tools/token-table/RESULTS.md](tools/token-table/RESULTS.md); `make token-table`
regenerates it.

| Dataset | Shape | Default `json_encode` | TOON | CSV | Markdown |
|---|---|---|---|---|---|
| `player_stats` | 48 rows of numbers | +0.0% | **−37.5%** | — | — |
| `match_report` | object with two tables | +0.0% | **−29.3%** | — | — |
| `english_messages` | 100 rows of English text | +0.0% | −16.4% | **−25.4%** | −17.6% |
| `messages` | 200 rows of Cyrillic text | +465.7% | −10.8% | **−14.3%** | −11.0% |
| `short_table` | 5 rows of strings | +146.8% | +38.5% | **−7.3%** | +5.5% |
| `tool_feed` | 20 items with nested objects | +331.3% | +16.8% | — (**JSON**) | — |
| `articles` | 10 long multi-line texts | +673.7% | +5.1% | — (**JSON**) | — |

On these datasets `AutoEncoder` never produced a prompt with more tokens than
compact JSON. The Markdown table never won here: it beats compact JSON and
TOON on text tables but not CSV; it wins when cells are full of quotes and
commas that CSV has to escape. The largest saving on non-Latin text comes from not escaping
Unicode at all. TOON loses on nested tool output, which is why choosing per
payload matters. These are token counts only: answer quality across notations
was not measured.

CPU (`composer bench`, 500 rows × 6 string columns, PHP 8.5): `json_encode`
0.5 ms, `CompactJsonEncoder` 2.4 ms, `CsvEncoder` 3.5 ms, `MarkdownTableEncoder`
3.5 ms, `ToonEncoder` 4.3 ms, `AutoEncoder` 5.3 ms (picks CSV); `ToonDecoder` on
the same table 2.4 ms against 1.1 ms for `json_decode`. Validation, the
ordered-key object model and the compact JSON baseline cost about ×5 over bare
`json_encode`.

## Security

- Encoders only serialize; they never evaluate or fetch anything.
- The output goes into a prompt. Text inside the data stays data for the
  encoder, but a model may still follow instructions written in it: treat
  user-supplied values in a prompt as untrusted whatever the notation.
- CSV output is meant for a model, not a spreadsheet: cells starting with
  `=`, `+`, `-` or `@` are not neutralised against formula injection.

## Examples

See [examples/](examples/) for runnable scripts.
Examples are expected to execute without fatal errors and stay aligned with the
documented public API.

| Script | Shows | Needs server? |
|---|---|---|
| `encode.php` | TOON, compact JSON, CSV and Markdown of one table, `AutoEncoder`'s choice, a prompt from `formatHint` + `text`, refused CSV cell, CSV with `scalarsAsText` | no |
| `decode.php` | reading TOON back with `ToonDecoder`, `validate()` and an `InvalidToon` line | no |
| `prompt.php` | a complete prompt template fed by `AutoEncoder` | no |

## Development

No PHP/Composer on the host — run in Docker via the `composer:2` image:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer bench
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

`make token-table` regenerates `tools/token-table/RESULTS.md` (needs network for
pip and tiktoken's encodings).

Or with Make:

```bash
make install
make build
make cs-fix
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

The TOON conformance corpus (toon-format/spec v4.4.0, MIT) lives in
`tests/ToonConformance/corpus/` with its license; `bin/import-toon-fixtures`
re-imports it. `tests/` is not part of the distributed package.
`ToonConformanceTest` compares encoding byte for byte and decoding exactly in the
JSON model, where `{}` and `[]` differ.

## License

[BSD-3-Clause](LICENSE.md)
