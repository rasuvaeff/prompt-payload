# Examples

Run from the package root after `composer install`:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/encode.php
```

| Script | Shows | Needs server? |
|---|---|---|
| `encode.php` | One table encoded as compact JSON, TOON and CSV, TOON on a nested feed, `AutoEncoder`'s choice, sizes compared with compact JSON, a prompt built from `formatHint` + `text`, `JsonObject` keys, a refused CSV cell | no |
| `prompt.php` | A complete prompt template: fixed task, `formatHint` before the fenced block, data from `AutoEncoder` | no |
