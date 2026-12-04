<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\CsvEncoder;
use Rasuvaeff\PromptPayload\Internal\CsvWriter;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Rasuvaeff\PromptPayload\Tests\Support\PayloadGenerators;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(CsvEncoder::class)]
#[Covers(CsvWriter::class)]
final class CsvEncoderTest
{
    public function writesHeaderAndRecordsSeparatedByCrlf(): void
    {
        $encoded = (new CsvEncoder())->encode([
            ['id' => '1', 'name' => 'Ann'],
            ['id' => '2', 'name' => 'Bob'],
        ]);

        Assert::same($encoded->text, "id,name\r\n1,Ann\r\n2,Bob");
        Assert::same($encoded->notation, Notation::Csv);
        Assert::same($encoded->formatHint, CsvEncoder::FORMAT_HINT);
        Assert::same($encoded->lines, 3);
        Assert::same($encoded->compactJsonBytes, \strlen('[{"id":"1","name":"Ann"},{"id":"2","name":"Bob"}]'));
    }

    #[DataProvider('quotingProvider')]
    public function quotesOnlyWhenNeeded(string $cell, string $field): void
    {
        Assert::same((new CsvEncoder())->encode([['c' => $cell]])->text, "c\r\n" . $field);
    }

    public static function quotingProvider(): iterable
    {
        yield 'plain' => ['abc', 'abc'];
        yield 'spaces stay bare' => [' a b ', ' a b '];
        yield 'empty is quoted so the record is not blank' => ['', '""'];
        yield 'comma' => ['a,b', '"a,b"'];
        yield 'quote is doubled' => ['say "hi"', '"say ""hi"""'];
        yield 'LF' => ["a\nb", "\"a\nb\""];
        yield 'CR' => ["a\rb", "\"a\rb\""];
        yield 'Unicode' => ['Ж😀', 'Ж😀'];
        yield 'looks like a number' => ['1', '1'];
    }

    public function writesScalarsAsTextOnRequest(): void
    {
        $encoded = (new CsvEncoder(scalarsAsText: true))->encode([
            ['n' => 42, 'f' => 1.5, 'big' => 1.0E25, 'b' => true, 'x' => false, 'z' => null, 's' => '7'],
        ]);

        Assert::same($encoded->text, "n,f,big,b,x,z,s\r\n42,1.5,1.0e+25,true,false,null,7");
        Assert::same($encoded->formatHint, CsvEncoder::SCALARS_AS_TEXT_HINT);
    }

    public function scalarsAsTextStillRefusesNestedValues(): void
    {
        $failure = Failure::of(static fn(): mixed => (new CsvEncoder(scalarsAsText: true))->encode([['a' => 1, 'b' => [1]]]));

        Assert::same([$failure->path, $failure->reason], ['$[0].b', 'a CSV cell must be a string, array given']);
    }

    public function refusesNumbersByDefault(): void
    {
        $failure = Failure::of(static fn(): mixed => (new CsvEncoder())->encode([['a' => 1]]));

        Assert::same([$failure->path, $failure->reason], ['$[0].a', 'a CSV cell must be a string, int given']);
    }

    public function quotesColumnNames(): void
    {
        Assert::same((new CsvEncoder())->encode([JsonObject::fromPairs([['', 'x'], ['a,b', 'y']])])->text, "\"\",\"a,b\"\r\nx,y");
    }

    public function acceptsStdClassRows(): void
    {
        Assert::same((new CsvEncoder())->encode([(object) ['a' => 'x']])->text, "a\r\nx");
    }

    #[DataProvider('invalidProvider')]
    public function rejectsWhatCsvCannotHoldWithThePath(mixed $payload, string $path, string $reason): void
    {
        $failure = Failure::of(static fn(): mixed => (new CsvEncoder())->encode($payload));

        Assert::same($failure->path, $path);
        Assert::same($failure->reason, $reason);
    }

    public static function invalidProvider(): iterable
    {
        yield 'empty list' => [[], '$', 'CSV needs a non-empty list of objects'];
        yield 'object root' => [['a' => 'b'], '$', 'CSV needs a non-empty list of objects'];
        yield 'scalar root' => ['a', '$', 'CSV needs a non-empty list of objects'];
        yield 'row is a list' => [[['a' => 'x'], ['x']], '$[1]', 'a CSV row must be an object'];
        yield 'row is a string' => [['x'], '$[0]', 'a CSV row must be an object'];
        yield 'empty row' => [[new \stdClass()], '$[0]', 'a CSV row must have at least one column'];
        yield 'missing column' => [[['a' => 'x', 'b' => 'y'], ['a' => 'x']], '$[1]', 'a CSV row must have the columns of the first row, in the same order'];
        yield 'other column order' => [[['a' => 'x', 'b' => 'y'], ['b' => 'y', 'a' => 'x']], '$[1]', 'a CSV row must have the columns of the first row, in the same order'];
        yield 'int cell' => [[['a' => 'x'], ['a' => 'y'], ['a' => 3]], '$[2].a', 'a CSV cell must be a string, int given'];
        yield 'null cell' => [[['n' => null]], '$[0].n', 'a CSV cell must be a string, null given'];
        yield 'nested cell' => [[['a b' => ['x']]], '$[0]["a b"]', 'a CSV cell must be a string, array given'];
        yield 'tab in a cell' => [[['a' => "x\ty"]], '$[0].a', 'a CSV cell may contain no control character other than CR and LF'];
        yield 'backspace in a cell' => [[['a' => "\u{0008}"]], '$[0].a', 'a CSV cell may contain no control character other than CR and LF'];
        yield 'DEL in a cell' => [[['a' => "\x7F"]], '$[0].a', 'a CSV cell may contain no control character other than CR and LF'];
        yield 'NUL in a column name' => [[JsonObject::fromPairs([["a\0", 'x']])], '$[0]["a\u0000"]', 'a CSV column name may contain no control character other than CR and LF'];
        yield 'invalid UTF-8 cell' => [[['a' => "\xFF"]], '$[0].a', 'string is not valid UTF-8'];
    }

    /**
     * fgetcsv() with the RFC escape (none) reads back the header and every
     * cell exactly, including empty cells, quotes, commas and line breaks.
     *
     * @param list<JsonObject> $rows
     */
    #[Property(runs: 300, generators: [PayloadGenerators::class, 'table'])]
    public function readsBackWithFgetcsv(array $rows): void
    {
        $encoded = (new CsvEncoder())->encode($rows);
        $expected = [$rows[0]->keys(), ...array_map(static fn(JsonObject $row): array => array_values(iterator_to_array($row)), $rows)];

        Classify::cover(!str_contains($encoded->text, '"'), 'no quoted field', 5.0);
        Classify::cover(str_contains($encoded->text, '"'), 'quoted field', 20.0);
        Classify::cover(str_contains($encoded->text, '""'), 'empty or doubled quote', 10.0);
        Assert::same($this->readCsv($encoded->text), $expected);
        Assert::same($encoded->compactJsonBytes, (new CompactJsonEncoder())->encode($rows)->bytes);
    }

    /**
     * @return list<list<string|null>>
     */
    private function readCsv(string $text): array
    {
        $handle = fopen('php://memory', 'w+b');
        \assert($handle !== false);
        fwrite($handle, $text);
        rewind($handle);
        $records = [];

        while (($record = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $records[] = $record;
        }

        fclose($handle);

        return $records;
    }
}
