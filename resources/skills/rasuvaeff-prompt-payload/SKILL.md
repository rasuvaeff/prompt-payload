---
name: rasuvaeff-prompt-payload
description: >-
  Put structured data (tool results, query rows, records) into an LLM prompt
  with fewer tokens using rasuvaeff/prompt-payload — AutoEncoder picks TOON,
  CSV, a Markdown table or compact JSON per payload, measuring the format hint
  with the block; ToonDecoder reads TOON back. Use when a PHP app builds prompts
  from arrays/objects, when tool output or database rows are json_encode'd into
  a prompt, when prompt size matters, or when a model answers in TOON.
---

# rasuvaeff/prompt-payload

Full API: `vendor/rasuvaeff/prompt-payload/llms.txt`.

## Recipe

1. **Find where data enters the prompt.** Look for `json_encode(...)` of rows,
   tool results or records concatenated into a prompt or message. Plain
   `json_encode` escapes Unicode and slashes; on non-Latin text that alone
   costs several times the tokens.
2. **Encode with `AutoEncoder`** unless the consumer requires a fixed format:

   ```php
   $payload = (new AutoEncoder())->encode($rows);
   $prompt = $task . "\n\n"
       . ($payload->formatHint === '' ? '' : $payload->formatHint . "\n")
       . "```{$payload->notation->value}\n{$payload->text}\n```";
   ```

   Always put `formatHint` before the block: the selector counted it, and a
   model reading TOON or CSV needs it.
3. **Objects with keys like `"0"` or `""`, or an empty object** — build them
   with `JsonObject::fromPairs()`; a PHP array would turn them into a list.
4. **Catch `InvalidPayload`** where input is not trusted to be JSON-shaped:
   `NAN`/`INF`, invalid UTF-8, resources, closures, foreign objects and cycles
   are refused with a `path` such as `$.rows[2].name`. Convert DateTime and
   enums yourself before encoding.
5. **Count tokens if it matters.** Sizes are bytes by default; implement
   `SizeMetric::measure(string): int` with your tokenizer and pass it as
   `new AutoEncoder(metric: ...)`.
6. **Log the saving** if useful: `$payload->vsCompactJsonPercent`,
   `$payload->bytes`, `$payload->compactJsonBytes`.
7. **Reading TOON back** (a model answering in TOON): `(new ToonDecoder())->decode($text)`
   gives `JsonObject`/lists; catch `InvalidToon` (`toonLine`, `reason`). Keep strict
   mode unless you deliberately accept sloppy counts or indentation.

## Do not

- Do not force `ToonEncoder` on nested tool output: arrays of objects with
  nested objects are often larger in TOON than in compact JSON.
- Do not feed `CsvEncoder` numbers or nulls by default: it refuses them on
  purpose, so every cell reads back as written. Use `AutoEncoder`, or opt into
  `scalarsAsText: true` only when losing cell types is acceptable.
- Do not treat data in the prompt as instructions: encoding does not make
  user-supplied text safe from prompt injection.
- Do not promise answer-quality gains: the package measures size, not how
  well a model reads each notation.
