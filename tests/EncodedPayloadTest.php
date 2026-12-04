<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\Notation;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(EncodedPayload::class)]
final class EncodedPayloadTest
{
    public function keepsTheBlockAndComparesItWithCompactJson(): void
    {
        $payload = new EncodedPayload(text: "a,b\r\nЖ,2", notation: Notation::Csv, formatHint: 'CSV', compactJsonBytes: 18);

        Assert::same($payload->text, "a,b\r\nЖ,2");
        Assert::same($payload->notation, Notation::Csv);
        Assert::same($payload->formatHint, 'CSV');
        Assert::same($payload->bytes, 9);
        Assert::same($payload->lines, 2);
        Assert::same($payload->compactJsonBytes, 18);
        Assert::same($payload->vsCompactJsonPercent, -50.0);
    }

    public function largerThanCompactJsonIsPositive(): void
    {
        $payload = new EncodedPayload(text: 'abcde', notation: Notation::Toon, formatHint: '', compactJsonBytes: 4);

        Assert::same($payload->vsCompactJsonPercent, 25.0);
    }

    public function emptyBlockHasNoBytesAndNoLines(): void
    {
        $payload = new EncodedPayload(text: '', notation: Notation::Toon, formatHint: '', compactJsonBytes: 2);

        Assert::same($payload->bytes, 0);
        Assert::same($payload->lines, 0);
        Assert::same($payload->vsCompactJsonPercent, -100.0);
    }

    #[DataProvider('linesProvider')]
    public function countsPhysicalLines(string $text, int $lines): void
    {
        Assert::same((new EncodedPayload(text: $text, notation: Notation::Csv, formatHint: '', compactJsonBytes: 1))->lines, $lines);
    }

    public static function linesProvider(): iterable
    {
        yield 'one line' => ['a', 1];
        yield 'final LF adds no line' => ["a\n", 1];
        yield 'final CRLF adds no line' => ["a\r\n", 1];
        yield 'CRLF is one break' => ["a\r\nb", 2];
        yield 'lone CR breaks' => ["a\rb", 2];
        yield 'blank line inside' => ["a\n\nb", 3];
        yield 'only a break' => ["\n", 1];
        yield 'two final breaks' => ["a\n\n", 2];
        yield 'two final CRLF' => ["a\r\n\r\n", 2];
        yield 'leading blank lines' => ["\n\na\n", 3];
        yield 'break inside a quoted CSV field' => ["h\r\n\"x\ny\"", 3];
    }

    #[DataProvider('nonPositiveSizeProvider')]
    public function rejectsANonPositiveCompactJsonSize(int $size): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Compact JSON size must be positive');

        new EncodedPayload(text: 'a', notation: Notation::CompactJson, formatHint: '', compactJsonBytes: $size);
    }

    public static function nonPositiveSizeProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }
}
