<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\Tests\Support\Canonical;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Rasuvaeff\PromptPayload\Tests\Support\PayloadGenerators;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(CompactJsonEncoder::class)]
#[Covers(CompactJsonWriter::class)]
final class CompactJsonEncoderTest
{
    #[DataProvider('textProvider')]
    public function writesCompactJson(mixed $payload, string $json): void
    {
        $encoded = (new CompactJsonEncoder())->encode($payload);

        Assert::same($encoded->text, $json);
        Assert::same($encoded->notation, Notation::CompactJson);
        Assert::same($encoded->formatHint, '');
        Assert::same($encoded->compactJsonBytes, \strlen($json));
        Assert::same($encoded->vsCompactJsonPercent, 0.0);
    }

    public static function textProvider(): iterable
    {
        yield 'empty list' => [[], '[]'];
        yield 'empty object' => [JsonObject::fromPairs([]), '{}'];
        yield 'empty stdClass' => [new \stdClass(), '{}'];
        yield 'object with only key "0" is not a list' => [JsonObject::fromPairs([['0', 1]]), '{"0":1}'];
        yield 'map with integer keys' => [[1 => 'a', 0 => 'b'], '{"1":"a","0":"b"}'];
        yield 'empty key' => [JsonObject::fromPairs([['', null]]), '{"":null}'];
        yield 'key with a leading NUL' => [JsonObject::fromPairs([["\0a", true]]), '{"\u0000a":true}'];
        yield 'Unicode and slashes stay unescaped' => [['ключ' => 'a/b 😀'], '{"ключ":"a/b 😀"}'];
        yield 'control characters are escaped' => [["\u{0008}\n\t\""], '["\b\n\t\""]'];
        yield 'nested' => [['a' => [1, ['b' => false]], 'c' => null], '{"a":[1,{"b":false}],"c":null}'];
        yield 'integral float' => [[1.0, -0.0, 10.0], '[1,-0,10]'];
        yield 'shortest float' => [[0.1, 0.30000000000000004, 1.0E100], '[0.1,0.30000000000000004,1.0e+100]'];
        yield 'int bounds' => [[PHP_INT_MIN, PHP_INT_MAX], '[-9223372036854775808,9223372036854775807]'];
        yield 'scalar root' => ['Ж', '"Ж"'];
        yield 'table of backspaces' => [[['s' => str_repeat("\u{0008}", 16)]], '[{"s":"' . str_repeat('\b', 16) . '"}]'];
    }

    public function backspaceTableIsFortyTwoBytes(): void
    {
        Assert::same((new CompactJsonEncoder())->encode([['s' => str_repeat("\u{0008}", 16)]])->bytes, 42);
    }

    public function numbersDoNotDependOnSerializePrecision(): void
    {
        $previous = (string) ini_get('serialize_precision');
        ini_set('serialize_precision', '17');

        try {
            $text = (new CompactJsonEncoder())->encode([0.1, 1.0E100])->text;
            $after = ini_get('serialize_precision');
        } finally {
            ini_set('serialize_precision', $previous);
        }

        Assert::same($text, '[0.1,1.0e+100]');
        Assert::same($after, '17');
    }

    public function rejectsInvalidInputWithItsPath(): void
    {
        $failure = Failure::of(static fn(): mixed => (new CompactJsonEncoder())->encode(['rows' => [['name' => NAN]]]));

        Assert::same($failure->path, '$.rows[0].name');
    }

    /**
     * json_decode() reads back the same value, up to the normalization of
     * integral floats, with object key order preserved.
     */
    #[Property(runs: 300, generators: [PayloadGenerators::class, 'value'])]
    public function roundTripsThroughJsonDecode(mixed $value): void
    {
        $text = (new CompactJsonEncoder())->encode($value)->text;

        Classify::when($value instanceof JsonObject, 'object root');
        Classify::when(\is_array($value), 'list root');
        Assert::true(json_validate($text));
        Assert::same(Canonical::of(json_decode($text, associative: false, depth: 512, flags: JSON_THROW_ON_ERROR)), Canonical::of($value));
    }

    public static function roundTripsThroughJsonDecodeExamples(): iterable
    {
        yield 'empty object' => [JsonObject::fromPairs([])];
        yield 'empty list' => [[]];
        yield 'integral floats' => [[1.0, -0.0]];
        yield 'keys "0" and ""' => [JsonObject::fromPairs([['0', 'a'], ['', 'b']])];
        yield 'float bounds' => [[1.0E100, 5.0E-324, -1.7976931348623157E308]];
        yield 'int bounds' => [[PHP_INT_MIN, PHP_INT_MAX]];
    }

    #[Property(runs: 200, generators: [PayloadGenerators::class, 'value'])]
    public function isDeterministic(mixed $value): void
    {
        $encoder = new CompactJsonEncoder();

        $first = $encoder->encode($value);

        Assert::equals($encoder->encode($value), $first);
        Assert::same($first->bytes, \strlen($first->text));
        Assert::same($first->compactJsonBytes, $first->bytes);
    }
}
