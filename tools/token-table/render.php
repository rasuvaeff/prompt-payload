<?php

declare(strict_types=1);

/*
 * Renders every dataset in every applicable notation into the same prompt
 * template and prints one JSON line per (dataset, notation) for count.py.
 */

require __DIR__ . '/../../vendor/autoload.php';

use Rasuvaeff\PromptPayload\AutoEncoder;
use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\CsvEncoder;
use Rasuvaeff\PromptPayload\MarkdownTableEncoder;
use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\ToonEncoder;

const TASK = "Answer the question using only the data below.\nQuestion: which entries stand out, and why?\n";

$prompt = static fn(string $hint, string $fence, string $block): string => TASK . "\n"
    . ($hint === '' ? '' : $hint . "\n")
    . "```{$fence}\n{$block}\n```\n";

$files = glob(__DIR__ . '/datasets/*.json') ?: [];
sort($files);

foreach ($files as $file) {
    $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $name = basename($file, '.json');
    $auto = (new AutoEncoder())->encode($data)->notation;

    $escaped = json_encode($data, JSON_THROW_ON_ERROR);
    echo json_encode([
        'dataset' => $name,
        'notation' => 'json (default escaping)',
        'auto' => false,
        'bytes' => strlen($escaped),
        'block' => $escaped,
        'prompt' => $prompt('', 'json', $escaped),
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";

    foreach ([new CompactJsonEncoder(), new ToonEncoder(), new CsvEncoder(), new MarkdownTableEncoder()] as $encoder) {
        try {
            $payload = $encoder->encode($data);
        } catch (InvalidPayload) {
            continue;
        }

        \assert($payload instanceof EncodedPayload);
        echo json_encode([
            'dataset' => $name,
            'notation' => $payload->notation->value,
            'auto' => $payload->notation === $auto,
            'bytes' => $payload->bytes,
            'block' => $payload->text,
            'prompt' => $prompt($payload->formatHint, $payload->notation->value, $payload->text),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
    }
}
