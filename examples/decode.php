<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\ToonDecoder;

// A TOON answer from a model, read back into the JSON model.
$toon = <<<'TOON'
    match:
      home: Home FC
      score: "2:1"
    goals[2]{minute,player}:
      12,anna
      77,oleg
    tags: []
    extra:
    TOON;

$value = (new ToonDecoder())->decode($toon);
echo (new CompactJsonEncoder())->encode($value)->text, "\n"; // `extra` is {}, `tags` is []
echo $value->get('match')->get('score'), ' at ', $value->get('goals')[0]->get('minute'), "'\n";

// Strict mode catches a truncated table.
try {
    (new ToonDecoder())->decode("goals[3]{minute,player}:\n  12,anna\n  77,oleg");
} catch (InvalidToon $error) {
    printf("line %d: %s\n", $error->toonLine, $error->reason);
}

// Non-strict mode applies the spec's recoveries instead.
echo \count((array) (new ToonDecoder(strict: false))->decode("goals[3]: 12,77")->get('goals')), " goals\n";

// validate() also reports trailing spaces.
foreach ((new ToonDecoder())->validate("a: 1 \nb[2]: x") as $problem) {
    echo $problem->getMessage(), "\n";
}
