<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\ToonConformance;

use HelgeSverre\Toon\Exceptions\DecodeException;
use Rasuvaeff\PromptPayload\Internal\ToonDecoder;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;
use Rasuvaeff\PromptPayload\Tests\Support\ArrayModel;
use Rasuvaeff\PromptPayload\ToonDelimiter;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * The TOON v4.4.0 corpus through our adapters. Encoding is compared byte for
 * byte. Decoding is compared in the array model the dependency decodes into;
 * the cases that model cannot tell apart from a wrong answer are listed in
 * ARRAY_MODEL_ONLY, and the list must match what the corpus holds.
 */
#[Test]
#[Covers(ToonEncoder::class)]
#[Covers(ToonWriter::class)]
#[Covers(ToonDecoder::class)]
final class ToonConformanceTest
{
    public const array ARRAY_MODEL_ONLY = [
        'arrays-nested.json: accepts bare bracket pair as empty inner array list item',
        'arrays-nested.json: parses a legacy [0] header as a later field of a list-item object',
        'arrays-nested.json: parses an empty object as the first field of a list-item object',
        'arrays-nested.json: parses complex mixed object with arrays and nested objects',
        'arrays-nested.json: parses empty inner arrays',
        'arrays-nested.json: parses empty root-level array',
        'arrays-nested.json: parses list arrays with empty items',
        'arrays-nested.json: parses root-level array of arrays',
        'arrays-primitive.json: decodes canonical empty array key: []',
        'arrays-primitive.json: parses empty arrays',
        'comments.json: decodes a hash-leading root line as a comment, yielding an empty object',
        'comments.json: decodes comments and blank lines only to empty object',
        'objects-keyed.json: accepts a declared entry count of zero',
        'objects.json: decodes a bare key followed by trailing spaces as an empty object',
        'objects.json: decodes a bare key: as an empty object, not an empty array',
        'root-form.json: parses empty document as empty object',
        'root-form.json: parses literal [] at root as empty array',
        'whitespace.json: treats a hyphen followed by trailing spaces as the bare marker',
    ];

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
    public function decodesInTheArrayModel(string $toon, mixed $expected, bool $shouldError, bool $strict, int $indent): void
    {
        $decoder = new ToonDecoder(strict: $strict, indent: $indent);

        if ($shouldError) {
            try {
                $decoder->decode($toon);
            } catch (DecodeException) {
                Assert::true(actual: true);

                return;
            }

            Assert::fail('Expected a DecodeException');
        }

        Assert::same(ArrayModel::of($decoder->decode($toon)), ArrayModel::of($expected));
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

    public function arrayModelOnlyListMatchesTheCorpus(): void
    {
        $found = [];

        foreach (self::cases('decode') as $name => $case) {
            if (!($case->shouldError ?? false) && ArrayModel::isAmbiguous($case->expected)) {
                $found[] = $name;
            }
        }

        $expected = self::ARRAY_MODEL_ONLY;
        sort($found);
        sort($expected);
        Assert::same($found, $expected);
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
