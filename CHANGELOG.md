# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.1.0 — 2026-12-04

- `AutoEncoder`: keeps the smallest of TOON, CSV, Markdown table and compact JSON by a `SizeMetric` (bytes by default), measuring the format hint with the block; ties prefer compact JSON, then TOON, then CSV.
- `CompactJsonEncoder`: compact JSON with Unicode and slashes unescaped, numbers independent of `serialize_precision`.
- `CsvEncoder`: RFC 4180 CSV for tables of strings, refusing what it cannot read back as written; `scalarsAsText: true` opts into numbers, booleans and null as text.
- `MarkdownTableEncoder`: compact GitHub-flavored Markdown table for tables of strings.
- `ToonEncoder` (+ `ToonDelimiter`): own TOON spec v4.4 encoder; `{}` and `"0"` keys written exactly.
- `ToonDecoder` + `InvalidToon`: own TOON spec v4.4 decoder, strict and non-strict, objects as `JsonObject` so `{}` and `[]` stay apart; `validate()`; numbers beyond the float range and nesting deeper than 512 levels are errors.
- `EncodedPayload`, `Notation`, `JsonObject` (`has()`, `get()`, `toArray()`), `SizeMetric`/`ByteSizeMetric`, `InvalidPayload` with a JSON path.
- No runtime dependencies.
- TOON conformance corpus v4.4.0 (MIT) in `tests/`: every encode case byte for byte, every decode case exactly.
