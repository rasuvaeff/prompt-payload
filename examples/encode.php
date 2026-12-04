<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Rasuvaeff\PromptPayload\AutoEncoder;
use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\CsvEncoder;
use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\MarkdownTableEncoder;
use Rasuvaeff\PromptPayload\ToonEncoder;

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

foreach ([new CompactJsonEncoder(), new ToonEncoder(), new CsvEncoder()] as $encoder) {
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

// Nested objects: TOON can be larger than compact JSON here.
$feed = [
    ['id' => 101, 'author' => ['id' => 7, 'name' => 'anna'], 'reply_to' => null, 'text' => 'Goal!'],
    ['id' => 102, 'author' => ['id' => 9, 'name' => 'oleg'], 'reply_to' => ['id' => 101, 'author' => 'anna'], 'text' => 'Yes'],
    ['id' => 103, 'author' => ['id' => 7, 'name' => 'anna'], 'reply_to' => ['id' => 102, 'author' => 'oleg'], 'text' => 'Again'],
];
printf("TOON %+.1f%% vs compact JSON on a nested feed\n", (new ToonEncoder())->encode($feed)->vsCompactJsonPercent);
printf("AutoEncoder picks %s for the feed, %s for the messages\n\n", (new AutoEncoder())->encode($feed)->notation->name, (new AutoEncoder())->encode($messages)->notation->name);

// JsonObject keeps keys a PHP array would lose or turn into a list.
echo (new CompactJsonEncoder())->encode(JsonObject::fromPairs([['0', 'zero'], ['', 'empty']]))->text, "\n";

// CSV refuses what it cannot read back as written, and names the value.
try {
    (new CsvEncoder())->encode([['goals' => 2]]);
} catch (InvalidPayload $failure) {
    echo $failure->getMessage(), "\n";
}

// Markdown table: single-line cells only; quotes and commas need no escaping.
echo (new MarkdownTableEncoder())->encode([
    ['author' => 'anna', 'text' => 'Great match, "finally"!'],
    ['author' => 'oleg', 'text' => 'a | b'],
])->text, "\n\n";

// Numbers as text: an explicit opt-in, the cell types are lost on reading.
echo (new CsvEncoder(scalarsAsText: true))->encode([['player' => 'anna', 'goals' => 2, 'rating' => 7.5, 'injured' => null]])->text, "\n";
