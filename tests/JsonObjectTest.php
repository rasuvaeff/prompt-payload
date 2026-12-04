<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\JsonObject;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(JsonObject::class)]
final class JsonObjectTest
{
    public function keepsKeysAsStringsInInsertionOrder(): void
    {
        $object = JsonObject::fromPairs([['b', 1], ['0', 2], ['', 3], ["\0a", 4]]);

        Assert::same($object->keys(), ['b', '0', '', "\0a"]);
        Assert::same($object->pairs(), [['b', 1], ['0', 2], ['', 3], ["\0a", 4]]);
        Assert::same(\count($object), 4);
    }

    public function iteratesWithStringKeys(): void
    {
        $seen = [];

        foreach (JsonObject::fromPairs([['10', 'x'], ['a', 'y']]) as $key => $value) {
            $seen[] = [$key, $value];
        }

        Assert::same($seen, [['10', 'x'], ['a', 'y']]);
    }

    public function fromArrayTurnsIntegerKeysIntoStrings(): void
    {
        Assert::same(JsonObject::fromArray([0 => 'a', 'b' => 'c', 7 => 'd'])->keys(), ['0', 'b', '7']);
    }

    public function emptyObjectHasNoPairs(): void
    {
        Assert::same(JsonObject::fromPairs([])->pairs(), []);
        Assert::same(\count(JsonObject::fromArray([])), 0);
    }

    public function rejectsDuplicateKeys(): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Duplicate key "1"');

        JsonObject::fromPairs([['1', 'a'], ['x', 'b'], ['1', 'c']]);
    }
}
