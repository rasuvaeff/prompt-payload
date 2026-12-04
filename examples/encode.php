<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\CsvEncoder;
use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;

$messages = [
    ['author' => 'anna', 'posted' => '2026-12-01 19:02', 'text' => 'Great match, "finally"!'],
    ['author' => 'oleg', 'posted' => '2026-12-01 19:05', 'text' => "Two lines:\nfirst and second"],
    ['author' => 'ivan', 'posted' => '2026-12-01 19:11', 'text' => ''],
];

$prompt = static fn(EncodedPayload $payload): string => implode("\n", array_filter([
    'Summarise the fan messages below in one sentence.',
    $payload->formatHint,
    "```{$payload->notation->value}\n{$payload->text}\n```",
]));

foreach ([new CompactJsonEncoder(), new CsvEncoder()] as $encoder) {
    $payload = $encoder->encode($messages);

    printf(
        "== %s: %d bytes, %d lines, %+.1f%% vs compact JSON (%d bytes)\n%s\n\n",
        $payload->notation->name,
        $payload->bytes,
        $payload->lines,
        $payload->vsCompactJsonPercent,
        $payload->compactJsonBytes,
        $prompt($payload),
    );
}

// JsonObject keeps keys a PHP array would lose or turn into a list.
echo (new CompactJsonEncoder())->encode(JsonObject::fromPairs([['0', 'zero'], ['', 'empty']]))->text, "\n";

// CSV refuses what it cannot read back as written, and names the value.
try {
    (new CsvEncoder())->encode([['goals' => 2]]);
} catch (InvalidPayload $failure) {
    echo $failure->getMessage(), "\n";
}
