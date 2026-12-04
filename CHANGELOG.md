# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Unreleased

- `CompactJsonEncoder`: compact JSON with Unicode and slashes unescaped, numbers independent of `serialize_precision`.
- `CsvEncoder`: RFC 4180 CSV for tables of strings, refusing what it cannot read back as written.
- `EncodedPayload`, `Notation`, `JsonObject`, `SizeMetric`/`ByteSizeMetric`, `InvalidPayload` with a JSON path.
- TOON conformance corpus v4.4.0 (MIT) imported into `tests/` for the coming TOON encoder.
