<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\Internal\MarkdownTableWriter;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\MarkdownTableEncoder;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Rasuvaeff\PromptPayload\Tests\Support\PayloadGenerators;
use Rasuvaeff\PromptPayload\Tests\Support\Readback;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(MarkdownTableEncoder::class)]
#[Covers(MarkdownTableWriter::class)]
final class MarkdownTableEncoderTest
{
    public function writesACompactTable(): void
    {
        $rows = [['id' => '1', 'name' => 'Ann'], ['id' => '2', 'name' => 'Bob']];
        $encoded = (new MarkdownTableEncoder())->encode($rows);

        Assert::same($encoded->text, "|id|name|\n|-|-|\n|1|Ann|\n|2|Bob|");
        Assert::same($encoded->notation, Notation::MarkdownTable);
        Assert::same($encoded->formatHint, MarkdownTableEncoder::FORMAT_HINT);
        Assert::same($encoded->lines, 4);
        Assert::same($encoded->compactJsonBytes, (new CompactJsonEncoder())->encode($rows)->bytes);
    }

    #[DataProvider('cellProvider')]
    public function escapesOnlyBackslashAndPipe(string $cell, string $written): void
    {
        Assert::same((new MarkdownTableEncoder())->encode([['c' => $cell]])->text, "|c|\n|-|\n|" . $written . '|');
    }

    public static function cellProvider(): iterable
    {
        yield 'plain' => ['abc', 'abc'];
        yield 'empty' => ['', ''];
        yield 'pipe' => ['a|b', 'a\|b'];
        yield 'backslash' => ['a\b', 'a\\\b'];
        yield 'backslash before pipe' => ['\|', '\\\\\|'];
        yield 'quotes and commas' => ['say "hi", ok', 'say "hi", ok'];
        yield 'inner spaces' => ['a  b', 'a  b'];
        yield 'Unicode' => ['Ж😀', 'Ж😀'];
    }

    public function escapesColumnNames(): void
    {
        Assert::same((new MarkdownTableEncoder())->encode([JsonObject::fromPairs([['a|b', 'x'], ['', 'y']])])->text, "|a\|b||\n|-|-|\n|x|y|");
    }

    #[DataProvider('refusalProvider')]
    public function refusesWhatATableCannotHold(mixed $payload, string $path, string $reason): void
    {
        $failure = Failure::of(static fn(): mixed => (new MarkdownTableEncoder())->encode($payload));

        Assert::same([$failure->path, $failure->reason], [$path, $reason]);
    }

    public static function refusalProvider(): iterable
    {
        $cell = 'a Markdown cell may contain no line break, control character or edge whitespace';

        yield 'scalar' => ['x', '$', 'a Markdown table needs a non-empty list of objects'];
        yield 'empty list' => [[], '$', 'a Markdown table needs a non-empty list of objects'];
        yield 'list of scalars' => [['x'], '$[0]', 'a table row must be an object'];
        yield 'object root' => [JsonObject::fromPairs([['a', 'b']]), '$', 'a Markdown table needs a non-empty list of objects'];
        yield 'empty row' => [[JsonObject::fromPairs([])], '$[0]', 'a table row must have at least one column'];
        yield 'other columns' => [[['a' => 'x'], ['b' => 'y']], '$[1]', 'a table row must have the columns of the first row, in the same order'];
        yield 'other order' => [[['a' => 'x', 'b' => 'y'], ['b' => 'y', 'a' => 'x']], '$[1]', 'a table row must have the columns of the first row, in the same order'];
        yield 'number cell' => [[['a' => 1]], '$[0].a', 'a Markdown cell must be a string, int given'];
        yield 'LF' => [[['a' => "x\ny"]], '$[0].a', $cell];
        yield 'CR' => [[['a' => "x\ry"]], '$[0].a', $cell];
        yield 'tab' => [[['a' => "x\ty"]], '$[0].a', $cell];
        yield 'DEL' => [[['a' => "x\x7Fy"]], '$[0].a', $cell];
        yield 'leading space' => [[['a' => ' x']], '$[0].a', $cell];
        yield 'trailing space' => [[['a' => 'x ']], '$[0].a', $cell];
        yield 'leading tab in a later row' => [[['a' => 'x'], ['a' => "\tx"]], '$[1].a', $cell];
        yield 'column name' => [[[' a' => 'x']], '$[0][" a"]', 'a Markdown column name may contain no line break, control character or edge whitespace'];
    }

    /**
     * @param list<JsonObject> $rows
     */
    #[Property(runs: 200, generators: [PayloadGenerators::class, 'markdownTable'])]
    public function readsBackCellForCell(array $rows): void
    {
        $encoded = (new MarkdownTableEncoder())->encode($rows);
        $expected = array_map(static fn(JsonObject $row): array => array_combine($row->keys(), array_map(static fn(array $pair): mixed => $pair[1], $row->pairs())), $rows);

        Classify::cover(str_contains($encoded->text, '\|') || str_contains($encoded->text, '\\\\'), 'escaped cell', 10.0);
        Assert::same(Readback::markdownRows($encoded->text), $expected);
    }
}
