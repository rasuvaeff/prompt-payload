<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Internal;

use Rasuvaeff\PromptPayload\Internal\Path;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(PayloadNormalizer::class)]
#[Covers(Path::class)]
final class PayloadNormalizerTest
{
    #[DataProvider('scalarProvider')]
    public function keepsScalars(mixed $value): void
    {
        Assert::same(PayloadNormalizer::normalize($value), $value);
    }

    public static function scalarProvider(): iterable
    {
        yield 'null' => [null];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'int min' => [PHP_INT_MIN];
        yield 'negative zero' => [-0.0];
        yield 'float max' => [PHP_FLOAT_MAX];
        yield 'empty string' => [''];
        yield 'unicode' => ['Жa😀'];
        yield 'empty list' => [[]];
        yield 'list' => [[1, 'a', null]];
    }

    public function turnsMapsAndStdClassIntoJsonObjects(): void
    {
        $object = new \stdClass();
        $object->{'0'} = 'x';
        $object->name = ['k' => true];

        $normalized = PayloadNormalizer::normalize(['list' => [[3 => 'a']], 'object' => $object]);

        Assert::instanceOf($normalized, JsonObject::class);
        Assert::same($normalized->keys(), ['list', 'object']);
        [[, $list], [, $nested]] = $normalized->pairs();
        Assert::true(\is_array($list));
        Assert::instanceOf($list[0], JsonObject::class);
        Assert::same($list[0]->pairs(), [['3', 'a']]);
        Assert::instanceOf($nested, JsonObject::class);
        Assert::same($nested->keys(), ['0', 'name']);
        Assert::instanceOf($nested->pairs()[1][1], JsonObject::class);
    }

    public function normalizesValuesInsideAJsonObject(): void
    {
        $normalized = PayloadNormalizer::normalize(JsonObject::fromPairs([['a', ['b' => 1]], ['', new \stdClass()]]));

        Assert::instanceOf($normalized, JsonObject::class);
        Assert::instanceOf($normalized->pairs()[0][1], JsonObject::class);
        Assert::instanceOf($normalized->pairs()[1][1], JsonObject::class);
        Assert::same(\count($normalized->pairs()[1][1]), 0);
    }

    public function allowsTheSameObjectTwiceOutsideACycle(): void
    {
        $shared = JsonObject::fromPairs([['a', 1]]);

        $normalized = PayloadNormalizer::normalize([$shared, [$shared]]);

        Assert::true(\is_array($normalized));
        Assert::same(\count($normalized), 2);
    }

    #[DataProvider('invalidProvider')]
    public function rejectsWithThePathOfTheValue(mixed $payload, string $path, string $reason): void
    {
        $failure = Failure::of(static fn(): mixed => PayloadNormalizer::normalize($payload));

        Assert::same($failure->path, $path);
        Assert::same($failure->reason, $reason);
    }

    public static function invalidProvider(): iterable
    {
        yield 'NaN in a nested list' => [['a' => [1, NAN]], '$.a[1]', 'a JSON number must be finite'];
        yield 'infinity at the root' => [-INF, '$', 'a JSON number must be finite'];
        yield 'invalid UTF-8 string' => [['name' => "\xC3"], '$.name', 'string is not valid UTF-8'];
        yield 'invalid UTF-8 key' => [JsonObject::fromPairs([["k\xFF", 1]]), "\$[\"k\u{FFFD}\"]", 'key is not valid UTF-8'];
        yield 'foreign object' => [[new \DateTimeImmutable('2026-01-01')], '$[0]', 'unsupported value of type DateTimeImmutable'];
        yield 'closure' => [['f' => static fn(): int => 1], '$.f', 'unsupported value of type Closure'];
        yield 'key needing quotes' => [['a b' => [JsonObject::fromPairs([['0', NAN]])]], '$["a b"][0]["0"]', 'a JSON number must be finite'];
        yield 'key with a slash and Unicode' => [['ж/1' => NAN], '$["ж/1"]', 'a JSON number must be finite'];
        yield 'identifier key' => [['_x9' => NAN], '$._x9', 'a JSON number must be finite'];
        yield 'identifier key followed by a newline' => [["a\n" => NAN], '$["a\n"]', 'a JSON number must be finite'];
    }

    public function rejectsAResource(): void
    {
        $handle = fopen('php://memory', 'rb');

        $failure = Failure::of(static fn(): mixed => PayloadNormalizer::normalize(['h' => $handle]));

        Assert::same($failure->path, '$.h');
        Assert::same($failure->reason, 'unsupported value of type resource (stream)');
    }

    public function rejectsACycleThroughStdClass(): void
    {
        $node = new \stdClass();
        $node->next = new \stdClass();
        $node->next->back = $node;

        $failure = Failure::of(static fn(): mixed => PayloadNormalizer::normalize($node));

        Assert::same($failure->path, '$.next.back');
        Assert::same($failure->reason, 'the payload contains a cycle');
    }

    #[DataProvider('leafProvider')]
    public function acceptsNestingUpToTheLimit(mixed $leaf): void
    {
        Assert::notNull(PayloadNormalizer::normalize(self::nest($leaf, PayloadNormalizer::MAX_DEPTH)));
    }

    #[DataProvider('depthProvider')]
    public function rejectsNestingBeyondTheLimit(mixed $leaf, string $step): void
    {
        $failure = Failure::of(static fn(): mixed => PayloadNormalizer::normalize(self::nest($leaf, PayloadNormalizer::MAX_DEPTH + 1)));

        Assert::same($failure->reason, 'nesting is deeper than 512 levels');
        Assert::same($failure->path, '$' . str_repeat($step, PayloadNormalizer::MAX_DEPTH));
    }

    public static function depthProvider(): iterable
    {
        yield 'lists' => [[], '[0]'];
        yield 'objects' => [new \stdClass(), '.k'];
    }

    public static function leafProvider(): iterable
    {
        yield 'lists' => [[]];
        yield 'objects' => [new \stdClass()];
    }

    private static function nest(mixed $leaf, int $levels): mixed
    {
        $value = $leaf;

        for ($level = 1; $level < $levels; ++$level) {
            $value = $leaf instanceof \stdClass ? ['k' => $value] : [$value];
        }

        return $value;
    }
}
