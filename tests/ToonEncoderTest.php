<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Rasuvaeff\PromptPayload\Tests\Support\JsonModel;
use Rasuvaeff\PromptPayload\Tests\Support\PayloadGenerators;
use Rasuvaeff\PromptPayload\ToonDecoder;
use Rasuvaeff\PromptPayload\ToonDelimiter;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ToonEncoder::class)]
#[Covers(ToonWriter::class)]
#[Covers(ToonDelimiter::class)]
final class ToonEncoderTest
{
    public function writesATableWithItsMetadata(): void
    {
        $rows = [['id' => 1, 'name' => 'Ann'], ['id' => 2, 'name' => 'Bob']];

        $encoded = (new ToonEncoder())->encode($rows);

        Assert::same($encoded->text, "[2]{id,name}:\n  1,Ann\n  2,Bob");
        Assert::same($encoded->notation, Notation::Toon);
        Assert::same($encoded->lines, 3);
        Assert::same($encoded->compactJsonBytes, (new CompactJsonEncoder())->encode($rows)->bytes);
        Assert::string($encoded->formatHint)->contains('`name[N]{f,g}:`');
        Assert::string($encoded->formatHint)->contains('one comma-separated row per line');
    }

    #[DataProvider('textProvider')]
    public function writesTheJsonModelFaithfully(mixed $payload, string $toon): void
    {
        Assert::same((new ToonEncoder())->encode($payload)->text, $toon);
    }

    public static function textProvider(): iterable
    {
        yield 'empty object is an empty document' => [JsonObject::fromPairs([]), ''];
        yield 'empty stdClass' => [new \stdClass(), ''];
        yield 'empty list' => [[], '[]'];
        yield 'key "0" stays an object key' => [JsonObject::fromPairs([['0', 'x']]), '"0": x'];
        yield 'empty key' => [JsonObject::fromPairs([['', 'x']]), '"": x'];
        yield 'key with a leading NUL' => [JsonObject::fromPairs([["\0a", 1]]), '"\u0000a": 1'];
        yield 'nested empty object and list' => [JsonObject::fromPairs([['a', JsonObject::fromPairs([])], ['b', []]]), "a:\nb: []"];
        yield 'JsonObject inside a list inside a JsonObject' => [
            JsonObject::fromPairs([['rows', [JsonObject::fromPairs([['0', 'x'], ['k', JsonObject::fromPairs([['y', true]])]])]]]),
            "rows[1]{\"0\",k{y}}:\n  x,true",
        ];
        yield 'integral floats and negative zero' => [[1.0, -0.0, 0.1], '[3]: 1,0,0.1'];
        yield 'strings that need quotes' => [['a,b', 'true', '1', '', 'Ж'], '[5]: "a,b","true","1","",Ж'];
    }

    public function backspaceTableIsLargerThanCompactJson(): void
    {
        $encoded = (new ToonEncoder())->encode([['s' => str_repeat("\u{0008}", 16)]]);

        Assert::same($encoded->bytes, 108);
        Assert::same($encoded->compactJsonBytes, 42);
    }

    #[DataProvider('delimiterProvider')]
    public function usesTheChosenDelimiterAndIndent(ToonDelimiter $delimiter, int $indent, string $toon, string $word): void
    {
        $encoder = new ToonEncoder(delimiter: $delimiter, indent: $indent);

        Assert::same($encoder->encode(['t' => [['a' => 1, 'b' => 2]]])->text, $toon);
        Assert::string($encoder->formatHint())->contains(\sprintf('one %s-separated row per line', $word));
        Assert::string($encoder->formatHint())->contains(\sprintf('`name[N]{f%sg}:`', $delimiter->value));
    }

    public static function delimiterProvider(): iterable
    {
        yield 'comma' => [ToonDelimiter::Comma, 2, "t[1]{a,b}:\n  1,2", 'comma'];
        yield 'tab' => [ToonDelimiter::Tab, 2, "t[1\t]{a\tb}:\n  1\t2", 'tab'];
        yield 'pipe, indent 4' => [ToonDelimiter::Pipe, 4, "t[1|]{a|b}:\n    1|2", 'pipe'];
        yield 'indent 1' => [ToonDelimiter::Comma, 1, "t[1]{a,b}:\n 1,2", 'comma'];
        yield 'indent 16' => [ToonDelimiter::Comma, 16, "t[1]{a,b}:\n" . str_repeat(' ', 16) . '1,2', 'comma'];
    }

    #[DataProvider('badIndentProvider')]
    public function rejectsAnIndentOutsideTheRange(int $indent): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('TOON indent must be between 1 and 16 spaces');

        new ToonEncoder(indent: $indent);
    }

    public static function badIndentProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'seventeen' => [17];
    }

    #[DataProvider('numberProvider')]
    public function writesCanonicalNumbers(float $number, string $text): void
    {
        Assert::same((new ToonEncoder())->encode($number)->text, $text);
    }

    public static function numberProvider(): iterable
    {
        yield 'zero' => [0.0, '0'];
        yield 'minus zero' => [-0.0, '0'];
        yield 'fraction' => [123.456, '123.456'];
        yield 'negative fraction' => [-0.5, '-0.5'];
        yield 'smallest plain' => [0.000001, '0.000001'];
        yield 'below the plain range' => [1.0E-7, '1e-7'];
        yield 'below, with digits' => [-2.5E-8, '-2.5e-8'];
        yield 'largest plain' => [1.0E20, '100000000000000000000'];
        yield 'at the exponent bound' => [1.0E21, '1e+21'];
        yield 'above, with digits' => [1.5E21, '1.5e+21'];
        yield 'integral' => [3.0, '3'];
        yield 'shortest digits' => [0.1, '0.1'];
        yield 'plain down to 1e-4' => [0.0001, '0.0001'];
        yield 'five places' => [0.00001, '0.00001'];
        yield 'five places with digits' => [0.0000125, '0.0000125'];
        yield 'negative, five places' => [-0.000025, '-0.000025'];
        yield 'six places with digits' => [0.0000015, '0.0000015'];
        yield 'exponent with digits below' => [1.25E-7, '1.25e-7'];
        yield 'sixteen digits' => [1.0E15, '1000000000000000'];
        yield 'fraction at sixteen digits' => [-1234567890123456.5, '-1234567890123456.5'];
        yield 'twenty-one digits' => [1.2345678901234568E20, '123456789012345680000'];
        yield 'negative, largest plain' => [-1.0E20, '-100000000000000000000'];
        yield 'negative exponent form' => [-1.5E21, '-1.5e+21'];
        yield 'largest float' => [PHP_FLOAT_MAX, '1.7976931348623157e+308'];
        yield 'smallest float' => [PHP_FLOAT_EPSILON, '2.220446049250313e-16'];
    }

    public function keepsTheSerializePrecisionSetting(): void
    {
        $before = ini_get('serialize_precision');
        (new ToonEncoder())->encode(0.1);

        Assert::same(ini_get('serialize_precision'), $before);
    }

    public function writesAnEmptyInnerArrayWithTheDelimiter(): void
    {
        Assert::same((new ToonEncoder(delimiter: ToonDelimiter::Pipe))->encode(['t' => [[]]])->text, "t[1|]:\n  - [0|]:");
    }

    public function writesAKeyedTableWithTheDelimiter(): void
    {
        $value = JsonObject::fromPairs([['m', JsonObject::fromPairs([['a', ['x' => 1, 'y' => 2]], ['b', ['x' => 3, 'y' => 4]]])]]);

        Assert::same((new ToonEncoder(delimiter: ToonDelimiter::Pipe))->encode($value)->text, "m[2:|]{x|y}:\n  a: 1|2\n  b: 3|4");
    }

    public function numbersDoNotDependOnSerializePrecision(): void
    {
        $previous = (string) ini_get('serialize_precision');
        ini_set('serialize_precision', '17');

        try {
            $encoded = (new ToonEncoder())->encode([0.1, 1.0E100]);
        } finally {
            ini_set('serialize_precision', $previous);
        }

        Assert::same($encoded->text, '[2]: 0.1,1e+100');
        Assert::same($encoded->compactJsonBytes, \strlen('[0.1,1.0e+100]'));
    }

    public function rejectsInvalidInputBeforeWriting(): void
    {
        $failure = Failure::of(static fn(): mixed => (new ToonEncoder())->encode(['a' => [NAN]]));

        Assert::same($failure->path, '$.a[0]');
    }

    /**
     * Decoding the TOON text gives the value back exactly, `{}` and `[]` apart,
     * with object keys sorted: tables write every row in header order. Key order
     * outside tables is pinned by writesTheJsonModelFaithfully.
     */
    #[Property(runs: 300, generators: [PayloadGenerators::class, 'value'])]
    public function roundTripsThroughTheDecoder(mixed $value): void
    {
        $text = (new ToonEncoder())->encode($value)->text;

        Classify::cover(\is_array($value) || $value instanceof JsonObject, 'container root', 30.0);
        Classify::when(str_contains($text, '{'), 'tabular form');
        Assert::same(JsonModel::sorted((new ToonDecoder())->decode($text)), JsonModel::sorted($value));
    }

    public static function roundTripsThroughTheDecoderExamples(): iterable
    {
        yield 'table with nested field group' => [[['a' => ['x' => 1, 'y' => 2], 'b' => 'q'], ['a' => ['x' => 3, 'y' => 4], 'b' => 'r']]];
        yield 'rows with keys in a different order' => [[['a' => 1, 'b' => 2], ['b' => 3, 'a' => 4]]];
        yield 'awkward strings' => [["\u{0008}\0", "-\t#", ' x ', '[1]: a', 'a: b', '"', '\\']];
        yield 'keys with delimiters and Unicode' => [JsonObject::fromPairs([['a,b', 1], ['ключ|x', 2], ['', 3]])];
        yield 'int bounds' => [[PHP_INT_MIN, PHP_INT_MAX]];
        yield 'key with a leading NUL' => [JsonObject::fromPairs([["\0a", 'x']])];
        yield 'empty object and empty list' => [JsonObject::fromPairs([['o', JsonObject::fromPairs([])], ['l', []]])];
        yield 'object keyed like a list' => [[JsonObject::fromPairs([['0', 'x'], ['1', 'y']])]];
    }

    /**
     * @param list<JsonObject> $rows
     */
    #[Property(runs: 200, generators: [PayloadGenerators::class, 'table'])]
    public function readsTablesBackCellForCell(array $rows): void
    {
        $decoded = (new ToonDecoder())->decode((new ToonEncoder())->encode($rows)->text);

        Assert::same(JsonModel::of($decoded), JsonModel::of($rows));
        Classify::cover(\count($rows) > 1, 'several rows', 30.0);
    }

    #[Property(runs: 200, generators: [PayloadGenerators::class, 'value'])]
    public function isDeterministic(mixed $value): void
    {
        $encoder = new ToonEncoder();
        $first = $encoder->encode($value);

        Assert::equals($encoder->encode($value), $first);
        Assert::same($first->bytes, \strlen($first->text));
        Assert::same($first->compactJsonBytes, (new CompactJsonEncoder())->encode($value)->bytes);
    }
}
