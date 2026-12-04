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
    public function readsValuesByKey(): void
    {
        $object = JsonObject::fromPairs([['0', 'zero'], ['', null], ['a', 1]]);

        Assert::true($object->has('0') && $object->has('') && $object->has('a'));
        Assert::false($object->has('b'));
        Assert::same([$object->get('0'), $object->get(''), $object->get('a')], ['zero', null, 1]);
    }

    public function getThrowsOnAnAbsentKey(): void
    {
        Expect::exception(\OutOfBoundsException::class)->withMessage('No key "b"');

        JsonObject::fromPairs([['a', 1]])->get('b');
    }

    public function convertsToAPlainArrayRecursively(): void
    {
        $object = JsonObject::fromPairs([
            ['a', JsonObject::fromPairs([['b', [JsonObject::fromPairs([['c', 1]]), 2]]])],
            ['e', JsonObject::fromPairs([])],
            ['7', 'x'],
        ]);

        Assert::same($object->toArray(), ['a' => ['b' => [['c' => 1], 2]], 'e' => [], 7 => 'x']);
    }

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
