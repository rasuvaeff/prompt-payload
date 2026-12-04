<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\ToonConformance;

use Rasuvaeff\PromptPayload\Internal\Toon\Field;
use Rasuvaeff\PromptPayload\Internal\Toon\Header;
use Rasuvaeff\PromptPayload\Internal\Toon\Line;
use Rasuvaeff\PromptPayload\Internal\Toon\Lines;
use Rasuvaeff\PromptPayload\Internal\Toon\Pairs;
use Rasuvaeff\PromptPayload\Internal\Toon\Parser;
use Rasuvaeff\PromptPayload\Internal\Toon\Text;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\Tests\Support\JsonModel;
use Rasuvaeff\PromptPayload\ToonDecoder;
use Rasuvaeff\PromptPayload\ToonDelimiter;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * The TOON v4.4.0 corpus. Encoding is compared byte for byte, decoding
 * exactly in the JSON model: `{}` and `[]` are different values.
 */
#[Test]
#[Covers(ToonEncoder::class)]
#[Covers(ToonWriter::class)]
#[Covers(ToonDecoder::class)]
#[Covers(Parser::class)]
#[Covers(Lines::class)]
#[Covers(Line::class)]
#[Covers(Text::class)]
#[Covers(Header::class)]
#[Covers(Field::class)]
#[Covers(Pairs::class)]
#[Covers(InvalidToon::class)]
final class ToonConformanceTest
{
    private const string FIXTURES = __DIR__ . '/corpus/fixtures';

    #[DataProvider('encodeProvider')]
    public function encodesByteForByte(mixed $input, string $expected, ToonDelimiter $delimiter, int $indent): void
    {
        Assert::same((new ToonEncoder(delimiter: $delimiter, indent: $indent))->encode($input)->text, $expected);
    }

    public static function encodeProvider(): iterable
    {
        foreach (self::cases('encode') as $name => $case) {
            $options = self::options($case, ['delimiter', 'indentSize']);
            $delimiter = ToonDelimiter::from((string) ($options['delimiter'] ?? ','));

            yield $name => [$case->input, (string) $case->expected, $delimiter, (int) ($options['indentSize'] ?? 2)];
        }
    }

    #[DataProvider('decodeProvider')]
    public function decodesExactly(string $toon, mixed $expected, bool $shouldError, bool $strict, int $indent): void
    {
        $decoder = new ToonDecoder(strict: $strict, indent: $indent);

        if ($shouldError) {
            try {
                $decoder->decode($toon);
            } catch (InvalidToon) {
                Assert::true(actual: true);

                return;
            }

            Assert::fail('Expected InvalidToon');
        }

        Assert::same(JsonModel::of($decoder->decode($toon)), JsonModel::of($expected));
    }

    public static function decodeProvider(): iterable
    {
        foreach (self::cases('decode') as $name => $case) {
            $options = self::options($case, ['strict', 'indentSize']);

            yield $name => [
                (string) $case->input,
                $case->expected ?? null,
                (bool) ($case->shouldError ?? false),
                (bool) ($options['strict'] ?? true),
                (int) ($options['indentSize'] ?? 2),
            ];
        }
    }

    /**
     * @return iterable<string, \stdClass>
     */
    private static function cases(string $kind): iterable
    {
        foreach (glob(self::FIXTURES . '/' . $kind . '/*.json') ?: [] as $file) {
            $fixture = json_decode((string) file_get_contents($file), associative: false, depth: 512, flags: JSON_THROW_ON_ERROR);
            \assert($fixture instanceof \stdClass && \is_array($fixture->tests));

            foreach ($fixture->tests as $case) {
                \assert($case instanceof \stdClass);

                yield basename($file) . ': ' . $case->name => $case;
            }
        }
    }

    /**
     * Fails on an option the adapter would silently ignore.
     *
     * @param list<string> $known
     *
     * @return array<string, mixed>
     */
    private static function options(\stdClass $case, array $known): array
    {
        $options = get_object_vars($case->options ?? new \stdClass());
        $unknown = array_diff(array_keys($options), $known);

        if ($unknown !== []) {
            throw new \LogicException(\sprintf('Unsupported corpus option(s): %s', implode(', ', $unknown)));
        }

        return $options;
    }
}
