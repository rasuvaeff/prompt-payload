<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Rasuvaeff\PromptPayload\AutoEncoder;
use Rasuvaeff\PromptPayload\EncodedPayload;

/**
 * One prompt template for every notation: the task stays the same, the
 * format hint (if any) goes right before the fenced block.
 */
function prompt(string $task, EncodedPayload $payload): string
{
    return $task . "\n\n"
        . ($payload->formatHint === '' ? '' : $payload->formatHint . "\n")
        . "```{$payload->notation->value}\n{$payload->text}\n```\n";
}

$standings = [
    ['team' => 'North', 'played' => 18, 'won' => 12, 'drawn' => 4, 'lost' => 2, 'points' => 40],
    ['team' => 'River', 'played' => 18, 'won' => 11, 'drawn' => 3, 'lost' => 4, 'points' => 36],
    ['team' => 'Harbour', 'played' => 18, 'won' => 9, 'drawn' => 6, 'lost' => 3, 'points' => 33],
    ['team' => 'Forest', 'played' => 18, 'won' => 8, 'drawn' => 5, 'lost' => 5, 'points' => 29],
    ['team' => 'Valley', 'played' => 18, 'won' => 7, 'drawn' => 6, 'lost' => 5, 'points' => 27],
    ['team' => 'Coast', 'played' => 18, 'won' => 6, 'drawn' => 7, 'lost' => 5, 'points' => 25],
    ['team' => 'Hill', 'played' => 18, 'won' => 6, 'drawn' => 4, 'lost' => 8, 'points' => 22],
    ['team' => 'Bridge', 'played' => 18, 'won' => 5, 'drawn' => 5, 'lost' => 8, 'points' => 20],
    ['team' => 'Mill', 'played' => 18, 'won' => 4, 'drawn' => 5, 'lost' => 9, 'points' => 17],
    ['team' => 'Lake', 'played' => 18, 'won' => 2, 'drawn' => 5, 'lost' => 11, 'points' => 11],
    ['team' => 'Field', 'played' => 18, 'won' => 2, 'drawn' => 4, 'lost' => 12, 'points' => 10],
    ['team' => 'Stone', 'played' => 18, 'won' => 1, 'drawn' => 4, 'lost' => 13, 'points' => 7],
];

$payload = (new AutoEncoder())->encode(['season' => '2026', 'standings' => $standings]);

echo prompt('Which teams are within six points of the leader? Answer with team names only.', $payload);
printf("\n-- %s, %d bytes, %+.1f%% vs compact JSON\n", $payload->notation->name, $payload->bytes, $payload->vsCompactJsonPercent);
