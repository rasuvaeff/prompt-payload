<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\AutoEncoder;
use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\CsvEncoder;
use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\MarkdownTableEncoder;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\SizeMetric;
use Rasuvaeff\PromptPayload\Tests\Support\ArrayModel;
use Rasuvaeff\PromptPayload\Tests\Support\Failure;
use Rasuvaeff\PromptPayload\Tests\Support\PayloadGenerators;
use Rasuvaeff\PromptPayload\Tests\Support\Readback;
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
#[Covers(AutoEncoder::class)]
final class AutoEncoderTest
{
    #[DataProvider('choiceProvider')]
    public function picksTheNotationTheDataSuits(mixed $payload, Notation $notation): void
    {
        Assert::same((new AutoEncoder())->encode($payload)->notation, $notation);
    }

    public static function choiceProvider(): iterable
    {
        yield 'tiny object: the TOON hint costs more than it saves' => [['a' => 1], Notation::CompactJson];
        yield 'empty object: an empty TOON document still carries its hint' => [JsonObject::fromPairs([]), Notation::CompactJson];
        yield 'backspaces: TOON 108 bytes against JSON 42' => [[['s' => str_repeat("\u{0008}", 16)]], Notation::CompactJson];
        yield 'number table' => [self::numberRows(40), Notation::Toon];
        yield 'table nested in an object, not a CSV table' => [['report' => self::numberRows(40)], Notation::Toon];
        yield 'string table' => [self::stringRows(40), Notation::Csv];
    }

    public function returnsTheExplicitEncodersResult(): void
    {
        $rows = self::stringRows(40);

        Assert::equals((new AutoEncoder())->encode($rows), (new CsvEncoder())->encode($rows));
        Assert::equals((new AutoEncoder())->encode(self::numberRows(40)), (new ToonEncoder())->encode(self::numberRows(40)));
        Assert::equals((new AutoEncoder())->encode(['a' => 1]), (new CompactJsonEncoder())->encode(['a' => 1]));
    }

    public function passesTheToonOptionsOn(): void
    {
        $encoded = (new AutoEncoder(toonDelimiter: ToonDelimiter::Pipe, toonIndent: 4))->encode(['t' => self::numberRows(40)]);

        Assert::equals($encoded, (new ToonEncoder(delimiter: ToonDelimiter::Pipe, indent: 4))->encode(['t' => self::numberRows(40)]));
    }

    #[DataProvider('badIndentProvider')]
    public function rejectsAToonIndentOutsideTheRange(int $indent): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('TOON indent must be between 1 and 16 spaces');

        new AutoEncoder(toonIndent: $indent);
    }

    public static function badIndentProvider(): iterable
    {
        yield 'zero' => [0];
        yield 'seventeen' => [17];
    }

    public function measuresTheHintWithTheBlock(): void
    {
        $recorded = [];
        $metric = new class ($recorded) implements SizeMetric {
            /** @param list<string> $recorded */
            public function __construct(private array &$recorded) {}

            #[\Override]
            public function measure(string $text): int
            {
                $this->recorded[] = $text;

                return \strlen($text);
            }
        };

        (new AutoEncoder($metric))->encode([['a' => 'x']]);

        Assert::same($recorded, [
            '[{"a":"x"}]',
            (new ToonEncoder())->formatHint() . "\n[1]{a}:\n  x",
            CsvEncoder::FORMAT_HINT . "\na\r\nx",
            MarkdownTableEncoder::FORMAT_HINT . "\n|a|\n|-|\n|x|",
        ]);
    }

    public function aConstantMetricKeepsCompactJson(): void
    {
        $encoded = (new AutoEncoder(new class implements SizeMetric {
            #[\Override]
            public function measure(string $text): int
            {
                return 7;
            }
        }))->encode(self::stringRows(40));

        Assert::same($encoded->notation, Notation::CompactJson);
    }

    public function onATieToonBeatsCsv(): void
    {
        $encoded = (new AutoEncoder(new class implements SizeMetric {
            #[\Override]
            public function measure(string $text): int
            {
                return str_starts_with($text, '[') || str_starts_with($text, '{') ? 9 : 1;
            }
        }))->encode(self::stringRows(3));

        Assert::same($encoded->notation, Notation::Toon);
    }

    public function anInvertedMetricPicksTheLargest(): void
    {
        $encoded = (new AutoEncoder(new class implements SizeMetric {
            #[\Override]
            public function measure(string $text): int
            {
                return 1_000_000 - \strlen($text);
            }
        }))->encode(self::numberRows(5));

        Assert::same($encoded->notation, Notation::Toon);
    }

    public function rejectsInvalidInputWithItsPath(): void
    {
        $failure = Failure::of(static fn(): mixed => (new AutoEncoder())->encode(['rows' => [INF]]));

        Assert::same($failure->path, '$.rows[0]');
    }

    /**
     * Auto keeps the smallest of the applicable notations by the metric
     * (hint + block), never anything larger than compact JSON, breaks ties as
     * documented, returns exactly the explicit encoder's result, and the block
     * reads back to the value.
     */
    #[Property(runs: 300, generators: [PayloadGenerators::class, 'autoInput'])]
    public function choosesTheSmallestApplicableNotation(mixed $value): void
    {
        $candidates = $this->candidates($value);
        $sizes = array_map($this->size(...), $candidates);
        $expected = array_keys($sizes, min($sizes), strict: true)[0];

        $auto = (new AutoEncoder())->encode($value);

        Classify::cover($auto->notation === Notation::CompactJson, 'compact JSON', 10.0);
        Classify::cover($auto->notation === Notation::Toon, 'TOON', 10.0);
        Classify::cover($auto->notation === Notation::Csv, 'CSV', 10.0);
        Classify::when($auto->notation === Notation::MarkdownTable, 'Markdown table');
        Assert::equals($auto, $candidates[$expected]);
        Assert::true($this->size($auto) <= $sizes[Notation::CompactJson->value]);
        Assert::same(Readback::of($auto), ArrayModel::sorted($value));
    }

    public static function choosesTheSmallestApplicableNotationExamples(): iterable
    {
        yield 'backspace table' => [[['s' => str_repeat("\u{0008}", 16)]]];
        yield 'empty object' => [JsonObject::fromPairs([])];
        yield 'empty list' => [[]];
        yield 'string table' => [self::stringRows(40)];
        yield 'number table' => [self::numberRows(40)];
        yield 'quoted strings favour the Markdown table' => [self::quotedRows(20)];
    }

    public function quotedStringsPickTheMarkdownTable(): void
    {
        $auto = (new AutoEncoder())->encode(self::quotedRows(20));

        Assert::same($auto->notation, Notation::MarkdownTable);
        Assert::equals($auto, (new MarkdownTableEncoder())->encode(self::quotedRows(20)));
    }

    public function aTableTheMarkdownWriterRefusesKeepsTheBestSoFar(): void
    {
        $rows = array_map(static fn(array $row): array => ['q' => $row['q'] . "\n"] + $row, self::quotedRows(20));

        Assert::same((new AutoEncoder())->encode($rows)->notation, Notation::Csv);
    }

    /**
     * @return array<string, EncodedPayload> keyed by notation, in tie-break order
     */
    private function candidates(mixed $value): array
    {
        $candidates = [
            Notation::CompactJson->value => (new CompactJsonEncoder())->encode($value),
            Notation::Toon->value => (new ToonEncoder())->encode($value),
        ];

        try {
            $candidates[Notation::Csv->value] = (new CsvEncoder())->encode($value);
        } catch (InvalidPayload) {
        }

        try {
            $candidates[Notation::MarkdownTable->value] = (new MarkdownTableEncoder())->encode($value);
        } catch (InvalidPayload) {
        }

        return $candidates;
    }

    private function size(EncodedPayload $payload): int
    {
        return \strlen($payload->formatHint === '' ? $payload->text : $payload->formatHint . "\n" . $payload->text);
    }

    /**
     * @return list<array<string, int>>
     */
    private static function numberRows(int $count): array
    {
        return array_map(static fn(int $i): array => ['id' => $i, 'goals' => $i % 4, 'shots' => $i % 9], range(1, $count));
    }

    /**
     * @return list<array<string, string>>
     */
    private static function quotedRows(int $count): array
    {
        return array_map(static fn(int $i): array => ['q' => \sprintf('say "%d", ok', $i), 'r' => \sprintf('"x", "%d"', $i)], range(1, $count));
    }

    /**
     * @return list<array<string, string>>
     */
    private static function stringRows(int $count): array
    {
        return array_map(static fn(int $i): array => ['id' => (string) $i, 'name' => 'user ' . $i], range(1, $count));
    }
}
