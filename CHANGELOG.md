# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.1.0 — 2026-12-04

- `AutoEncoder`: keeps the smallest of TOON, CSV and compact JSON by a `SizeMetric` (bytes by default), measuring the format hint with the block; ties prefer compact JSON, then TOON.
- `CompactJsonEncoder`: compact JSON with Unicode and slashes unescaped, numbers independent of `serialize_precision`.
- `CsvEncoder`: RFC 4180 CSV for tables of strings, refusing what it cannot read back as written.
- `EncodedPayload`, `Notation`, `JsonObject`, `SizeMetric`/`ByteSizeMetric`, `InvalidPayload` with a JSON path.
- `ToonEncoder` (+ `ToonDelimiter`): TOON spec v4.4 through `helgesverre/toon` ^3.3, forced to V4_4, objects passed as `stdClass` so `{}` and `"0"` keys survive.
- TOON conformance corpus v4.4.0 (MIT) in `tests/`, run through the adapters: encoding byte for byte, decoding in the array model.
