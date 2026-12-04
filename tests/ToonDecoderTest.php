<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\Internal\Toon\Field;
use Rasuvaeff\PromptPayload\Internal\Toon\Header;
use Rasuvaeff\PromptPayload\Internal\Toon\Line;
use Rasuvaeff\PromptPayload\Internal\Toon\Lines;
use Rasuvaeff\PromptPayload\Internal\Toon\Pairs;
use Rasuvaeff\PromptPayload\Internal\Toon\Parser;
use Rasuvaeff\PromptPayload\Internal\Toon\Text;
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Tests\Support\JsonModel;
use Rasuvaeff\PromptPayload\ToonDecoder;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(ToonDecoder::class)]
#[Covers(InvalidToon::class)]
#[Covers(Parser::class)]
#[Covers(Lines::class)]
#[Covers(Line::class)]
#[Covers(Text::class)]
#[Covers(Header::class)]
#[Covers(Field::class)]
#[Covers(Pairs::class)]
final class ToonDecoderTest
{
    public function keepsEmptyObjectsAndListsApart(): void
    {
        $decoded = (new ToonDecoder())->decode("o:\nl: []\nz[1]:\n  - [0]:");

        Assert::same(JsonModel::of($decoded), ['object' => [
            ['o', ['object' => []]],
            ['l', ['array' => []]],
            ['z', ['array' => [['array' => []]]]],
        ]]);
    }

    public function keepsKeysThatReadAsAList(): void
    {
        $decoded = (new ToonDecoder())->decode("\"0\": x\n\"1\": y");

        Assert::instanceOf($decoded, JsonObject::class);
        Assert::same($decoded->pairs(), [['0', 'x'], ['1', 'y']]);
    }

    public function anEmptyDocumentIsAnEmptyObject(): void
    {
        $decoded = (new ToonDecoder())->decode('');

        Assert::instanceOf($decoded, JsonObject::class);
        Assert::same($decoded->pairs(), []);
    }

    #[DataProvider('numberProvider')]
    public function decodesNumbers(string $token, int|float|string $expected): void
    {
        $decoded = (new ToonDecoder())->decode('n: ' . $token);

        Assert::instanceOf($decoded, JsonObject::class);
        Assert::same($decoded->pairs(), [['n', $expected]]);
    }

    public static function numberProvider(): iterable
    {
        yield 'int' => ['42', 42];
        yield 'negative int' => ['-7', -7];
        yield 'minus zero' => ['-0', 0];
        yield 'int max' => ['9223372036854775807', PHP_INT_MAX];
        yield 'int min' => ['-9223372036854775808', PHP_INT_MIN];
        yield 'beyond int range' => ['9223372036854775808', 9.2233720368547758E18];
        yield 'fraction' => ['1.50', 1.5];
        yield 'integral fraction stays float' => ['2.0', 2.0];
        yield 'exponent' => ['-1E+03', -1000.0];
        yield 'negative zero float' => ['-0.0', 0.0];
        yield 'leading zero is a string' => ['05', '05'];
        yield 'plus sign is a string' => ['+5', '+5'];
    }

    public function numbersOfMinusZeroCarryNoSign(): void
    {
        $decoded = (new ToonDecoder())->decode('n: -0.0');

        Assert::instanceOf($decoded, JsonObject::class);
        $zero = $decoded->pairs()[0][1];

        Assert::true(\is_float($zero) && fdiv(1, $zero) === INF);
    }

    #[DataProvider('errorProvider')]
    public function reportsTheLine(string $toon, int $line, string $reason): void
    {
        try {
            (new ToonDecoder())->decode($toon);
        } catch (InvalidToon $error) {
            Assert::same($error->toonLine, $line);
            Assert::same($error->reason, $reason);
            Assert::same($error->getMessage(), \sprintf('Invalid TOON at line %d: %s', $line, $reason));

            return;
        }

        Assert::fail('Expected InvalidToon');
    }

    public static function errorProvider(): iterable
    {
        yield 'count' => ["a: 1\nb[3]: x,y", 2, 'header declares 3, found 2'];
        yield 'width' => ["t[2]{a,b}:\n  1,2\n  3", 3, 'row has 1 cells, the header declares 2'];
        yield 'duplicate key' => ["a: 1\na: 2", 2, 'duplicate key "a"'];
        yield 'duplicate entry key' => ["m[2:]{x}:\n  k: 1\n  k: 2", 3, 'duplicate key "k"'];
        yield 'duplicate field' => ['t[1]{a,a}:', 1, 'duplicate field "a"'];
        yield 'blank line in a table' => ["t[2]{a}:\n  1\n\n  2", 3, 'blank line inside an array or table'];
        yield 'odd indentation' => ["a:\n   b: 1", 2, 'indentation of 3 spaces is not a multiple of 2'];
        yield 'tab indentation' => ["a:\n\tb: 1", 2, 'indentation must not contain tabs'];
        yield 'tab-only line' => ["a: 1\n\t\nb: 2", 2, 'a line of only whitespace must not contain a tab'];
        yield 'depth jump' => ["a:\n    b: 1", 2, 'indentation jumps more than one level'];
        yield 'over-indented' => ["a: 1\n  b: 2", 2, 'line is indented deeper than its scope'];
        yield 'indented first line' => ['  a: 1', 1, 'the first line must not be indented'];
        yield 'scalar line' => ["a: 1\nb", 2, 'expected "key: value"'];
        yield 'trailing content' => ["[1]: x\ny: 1", 2, 'unexpected content after the document\'s root value'];
        yield 'keyless header in a field' => ["a: 1\n[1]: x", 2, 'a keyless header is only valid at the root or as a list item'];
        yield 'keyless fields in an item' => ["a[1]:\n  - [1]{x}:", 2, 'a keyless header with fields is only valid at the root'];
        yield 'malformed bracket' => ['a[03]: x', 1, 'malformed bracket segment'];
        yield 'space before bracket' => ['a [1]: x', 1, 'whitespace before a bracket segment'];
        yield 'tab before bracket' => ["a\t[1]: x", 1, 'whitespace before a bracket segment'];
        yield 'nothing after bracket' => ['a[1]x: y', 1, 'expected ":" after the header'];
        yield 'keyed without fields' => ['a[1:]:', 1, 'a keyed header needs a field list'];
        yield 'inline values after fields' => ['a[1]{x}: 1', 1, 'a header with fields carries no inline values'];
        yield 'unmatched brace' => ['a[1]{x:', 1, 'unmatched "{" in a field list'];
        yield 'foreign delimiter' => ['a[1]{x|y}:', 1, 'a field list uses a delimiter other than the header\'s'];
        yield 'empty field' => ['a[1]{x,}:', 1, 'empty field name'];
        yield 'space before nested group' => ['a[1]{x {y}}:', 1, 'whitespace before a nested field group'];
        yield 'junk after nested group' => ['a[1]{x{y}z}:', 1, 'malformed field list'];
        yield 'entry row without colon' => ["m[1:]{x}:\n  k", 2, 'an entry row needs "key: cells"'];
        yield 'text after quote' => ['a: "x"y', 1, 'characters after a closing quote'];
        yield 'unterminated' => ['a: "x', 1, 'unterminated string'];
        yield 'bad escape' => ['a: "\q"', 1, 'invalid escape "\q"'];
        yield 'short unicode escape' => ['a: "\u12"', 1, '\u needs four hex digits'];
        yield 'surrogate escape' => ['a: "\uD83D"', 1, 'surrogate escapes are not allowed'];
        yield 'number beyond the float range' => ["a: 1\nb: 1e400", 2, 'number is out of range'];
        yield 'negative number beyond the float range' => ['-1e400', 1, 'number is out of range'];
        yield 'duplicate field far apart' => ['t[1]{a,b,c,a}:', 1, 'duplicate field "a"'];
        yield 'ill-formed UTF-8' => ["a: 1\nb: \xC3", 2, 'ill-formed UTF-8'];
        yield 'blank line after a nested list, inside the outer one' => ["a[2]:\n  - [1]:\n    - x\n\n  - [1]:\n    - y", 4, 'blank line inside an array or table'];
        yield 'over-indented line after a list item' => ["a[2]:\n  - x\n    - y", 3, 'line is indented deeper than its scope'];
        yield 'over-indented row' => ["t[2]{a}:\n  1\n    2", 3, 'line is indented deeper than its scope'];
        yield 'over-indented entry row' => ["m[2:]{a}:\n  k: 1\n    j: 2", 3, 'line is indented deeper than its scope'];
        yield 'trailing content after a root []' => ["[]\na: 1", 2, 'unexpected content after the document\'s root value'];
        yield 'surrogate escape at the top of the range' => ['a: "\uDFFF"', 1, 'surrogate escapes are not allowed'];
    }

    public function scopesEndWhereTheyShould(): void
    {
        $toon = "a[2]:\n  - [1]:\n    - x\n  - t[1]{p,q}:\n      1,2\n    r: 3\nm[2:]{v}:\n  k :1\n  \"j\":2\n\"[]\": x";

        Assert::same(JsonModel::of((new ToonDecoder())->decode($toon)), ['object' => [
            ['a', ['array' => [
                ['array' => ['x']],
                ['object' => [['t', ['array' => [['object' => [['p', 1], ['q', 2]]]]]], ['r', 3]]],
            ]]],
            ['m', ['object' => [['k', ['object' => [['v', 1]]]], ['j', ['object' => [['v', 2]]]]]]],
            ['[]', 'x'],
        ]]);
    }

    public function rowsEndAtAShallowerItem(): void
    {
        $toon = "a[2]:\n  - t[1]{p}:\n      1\n  - z";

        Assert::same(JsonModel::of((new ToonDecoder())->decode($toon)), ['object' => [
            ['a', ['array' => [['object' => [['t', ['array' => [['object' => [['p', 1]]]]]]]], 'z']]],
        ]]);
    }

    public function rootFormsAreRecognized(): void
    {
        $decoder = new ToonDecoder();

        Assert::same(JsonModel::of($decoder->decode("[]\n")), ['array' => []]);
        Assert::same(JsonModel::of($decoder->decode('[2]: a, b')), ['array' => ['a', 'b']]);
        Assert::same(JsonModel::of($decoder->decode('items[2]')), 'items[2]');
        Assert::same(JsonModel::of($decoder->decode('a:b[2]: x')), ['object' => [['a', 'b[2]: x']]]);
        Assert::same(JsonModel::of($decoder->decode("\u{FEFF}x")), 'x');
    }

    public function nonStrictModeKeepsTheFirstPositionOfARepeatedKey(): void
    {
        $decoded = (new ToonDecoder(strict: false))->decode("a: 1\nb: 2\na: 3\nt[1]{x,x}:\n  4,5");

        Assert::same(JsonModel::of($decoded), ['object' => [['a', 3], ['b', 2], ['t', ['array' => [['object' => [['x', 5]]]]]]]]);
    }

    public function theLargestFiniteNumberDecodes(): void
    {
        Assert::same((new ToonDecoder())->decode('1.7976931348623157e308'), PHP_FLOAT_MAX);
    }

    #[DataProvider('deepestProvider')]
    public function acceptsTheNestingTheEncodersAccept(string $toon): void
    {
        $decoded = (new ToonDecoder())->decode($toon);

        Assert::same((new ToonEncoder())->encode($decoded)->text, $toon);
    }

    public static function deepestProvider(): iterable
    {
        yield 'objects' => [self::nested(510) . 'k:'];
        yield 'empty list at the bottom' => [self::nested(510) . 'k: []'];
        yield 'inline list at the bottom' => [self::nested(510) . 'k[2]: 1,2'];
        yield 'table at the bottom' => [self::nested(509) . "k[1]{a}:\n" . str_repeat('  ', 510) . '1'];
        yield 'nested group at the bottom' => [self::nested(508) . "k[2]{a{b}}:\n" . str_repeat('  ', 509) . "1\n" . str_repeat('  ', 509) . '2'];
        yield 'empty object in a list' => [self::nested(509) . "k[2]:\n" . str_repeat('  ', 510) . "-\n" . str_repeat('  ', 510) . '- x'];
    }

    #[DataProvider('tooDeepProvider')]
    public function rejectsDeeperNesting(string $toon, int $line): void
    {
        try {
            (new ToonDecoder())->decode($toon);
        } catch (InvalidToon $error) {
            Assert::same([$error->toonLine, $error->reason], [$line, 'nesting is deeper than 512 levels']);

            return;
        }

        Assert::fail('Expected InvalidToon');
    }

    public static function tooDeepProvider(): iterable
    {
        yield 'objects' => [self::nested(511) . 'k:', 512];
        yield 'empty list' => [self::nested(511) . 'k: []', 512];
        yield 'inline list' => [self::nested(511) . 'k[2]: 1,2', 512];
        yield 'table rows' => [self::nested(510) . "k[1]{a}:\n" . str_repeat('  ', 511) . '1', 511];
        yield 'nested group' => [self::nested(509) . "k[1]{a{b}}:\n" . str_repeat('  ', 510) . '1', 510];
        yield 'empty object in a list' => [self::nested(510) . "k[1]:\n" . str_repeat('  ', 511) . '-', 512];
        yield 'empty list in a list' => [self::nested(510) . "k[1]:\n" . str_repeat('  ', 511) . '- []', 512];
        yield 'object in a list' => [self::nested(510) . "k[1]:\n" . str_repeat('  ', 511) . '- a: 1', 512];
    }

    #[DataProvider('siblingProvider')]
    public function siblingsDoNotAddUpToTheDepthLimit(string $toon): void
    {
        Assert::same(\count((new ToonDecoder())->decode($toon)), 600);
    }

    public static function siblingProvider(): iterable
    {
        $lines = static fn(\Closure $line): string => implode("\n", array_map($line, range(1, 600)));

        yield 'empty objects' => [$lines(static fn(int $i): string => "k{$i}:")];
        yield 'nested objects' => [$lines(static fn(int $i): string => "k{$i}:\n  a: 1")];
        yield 'empty lists' => [$lines(static fn(int $i): string => "k{$i}: []")];
        yield 'inline lists' => [$lines(static fn(int $i): string => "k{$i}[1]: x")];
        yield 'tables' => [$lines(static fn(int $i): string => "k{$i}[1]{a{b}}:\n  1")];
        yield 'empty objects in a list' => ["[600]:\n" . $lines(static fn(int $i): string => '  -')];
        yield 'empty lists in a list' => ["[600]:\n" . $lines(static fn(int $i): string => '  - []')];
        yield 'objects in a list' => ["[600]:\n" . $lines(static fn(int $i): string => '  - a: 1')];
    }

    public function theDecoderForgetsTheDepthOfAFailedDocument(): void
    {
        $decoder = new ToonDecoder();

        try {
            $decoder->decode(self::nested(511) . 'k:');
        } catch (InvalidToon) {
        }

        Assert::instanceOf($decoder->decode(self::nested(510) . 'k:'), JsonObject::class);
    }

    public function aWideHeaderDecodesInLinearTime(): void
    {
        $names = array_map(static fn(int $i): string => 'f' . $i, range(1, 20_000));
        $decoded = (new ToonDecoder())->decode('t[1]{' . implode(',', $names) . "}:\n  " . implode(',', range(1, 20_000)));

        Assert::instanceOf($decoded, JsonObject::class);
        $rows = $decoded->get('t');
        Assert::true(\is_array($rows) && $rows[0] instanceof JsonObject && $rows[0]->get('f20000') === 20_000);
    }

    /**
     * $levels nested `k:` lines, each one level deeper, ending with the indent of the next.
     */
    private static function nested(int $levels): string
    {
        $toon = '';

        for ($depth = 0; $depth < $levels; ++$depth) {
            $toon .= str_repeat('  ', $depth) . "k:\n";
        }

        return $toon . str_repeat('  ', $levels);
    }

    public function anErrorWithoutALineSaysSo(): void
    {
        Assert::same((new InvalidToon(0, 'x'))->getMessage(), 'Invalid TOON: x');
    }

    #[DataProvider('escapeProvider')]
    public function unescapes(string $quoted, string $expected): void
    {
        Assert::same((new ToonDecoder())->decode($quoted), $expected);
    }

    public static function escapeProvider(): iterable
    {
        yield 'simple escapes' => ['"\\\\\"\n\r\t"', "\\\"\n\r\t"];
        yield 'one byte' => ['"\u0041"', 'A'];
        yield 'two bytes' => ['"\u00e0"', 'à'];
        yield 'first two-byte' => ['"\u0080"', "\u{0080}"];
        yield 'three bytes' => ['"\u20AC"', '€'];
        yield 'last before surrogates' => ['"\uD7FF"', "\u{D7FF}"];
        yield 'first after surrogates' => ['"\uE000"', "\u{E000}"];
        yield 'two-byte boundary' => ['"\u07ff\u0800"', "\u{07FF}\u{0800}"];
        yield 'quoted colon and bracket' => ['"a:[b]"', 'a:[b]'];
    }

    public function nonStrictModeRecovers(): void
    {
        $decoder = new ToonDecoder(strict: false);

        Assert::same(JsonModel::of($decoder->decode("a: 1\na: 2\nb[3]: x\nc:\n\t  d: 1")), ['object' => [
            ['a', 2],
            ['b', ['array' => ['x']]],
            ['c', ['object' => [['d', 1]]]],
        ]]);
    }

    public function indentIsConfigurable(): void
    {
        Assert::same(JsonModel::of((new ToonDecoder(indent: 4))->decode("a:\n    b: 1")), ['object' => [['a', ['object' => [['b', 1]]]]]]);
    }

    public function rejectsAnIndentBelowOne(): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Indent must be positive, got 0');

        new ToonDecoder(indent: 0);
    }

    public function acceptsAnIndentOfOne(): void
    {
        Assert::same(JsonModel::of((new ToonDecoder(indent: 1))->decode("a:\n b: 1")), ['object' => [['a', ['object' => [['b', 1]]]]]]);
    }

    public function validatesTrailingSpacesAndTheFirstError(): void
    {
        $problems = (new ToonDecoder())->validate("a: 1 \r\nb: 2\nc[2]: x ");

        Assert::same(array_map(static fn(InvalidToon $p): string => $p->getMessage(), $problems), [
            'Invalid TOON at line 1: trailing spaces',
            'Invalid TOON at line 3: trailing spaces',
            'Invalid TOON at line 3: header declares 2, found 1',
        ]);
    }

    public function aValidDocumentHasNoProblems(): void
    {
        Assert::same((new ToonDecoder())->validate("a: 1\nb[2]: x,y\n"), []);
    }

    public function decoderIsReusable(): void
    {
        $decoder = new ToonDecoder();

        Assert::same(JsonModel::of($decoder->decode('a: 1')), JsonModel::of($decoder->decode('a: 1')));
        Expect::exception(InvalidToon::class);
        $decoder->decode("t[1]{a}:\n  1\n\n  2");
    }
}
