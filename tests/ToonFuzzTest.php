<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Rasuvaeff\PromptPayload\Internal\Toon\Field;
use Rasuvaeff\PromptPayload\Internal\Toon\Header;
use Rasuvaeff\PromptPayload\Internal\Toon\Line;
use Rasuvaeff\PromptPayload\Internal\Toon\Lines;
use Rasuvaeff\PromptPayload\Internal\Toon\Pairs;
use Rasuvaeff\PromptPayload\Internal\Toon\Parser;
use Rasuvaeff\PromptPayload\Internal\Toon\Text;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;
use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\Tests\Support\JsonModel;
use Rasuvaeff\PromptPayload\Tests\Support\ToonFuzzGenerators;
use Rasuvaeff\PromptPayload\ToonDecoder;
use Rasuvaeff\PromptPayload\ToonDelimiter;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

/**
 * Fuzzing of the TOON encoder and decoder with hostile values and damaged
 * documents (the scripts of the 2026-12-04 review, kept as properties).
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
final class ToonFuzzTest
{
    /**
     * Any value made of tokens TOON gives a meaning to decodes back exactly
     * (object keys sorted: tables write rows in header order), with every
     * delimiter and indent, and the text is what a validator accepts.
     */
    #[Property(runs: 400, generators: [ToonFuzzGenerators::class, 'roundTrip'])]
    public function hostileValuesRoundTrip(mixed $value, ToonDelimiter $delimiter, int $indent): void
    {
        $text = (new ToonEncoder(delimiter: $delimiter, indent: $indent))->encode($value)->text;
        $decoder = new ToonDecoder(indent: $indent);

        Classify::cover(str_contains($text, '{'), 'tabular or keyed form', 10.0);
        Classify::cover(str_contains($text, '"'), 'quoted token', 30.0);
        Classify::when(str_contains($text, "\n" . str_repeat(' ', $indent) . '- '), 'list form');
        Assert::same(JsonModel::sorted($decoder->decode($text)), JsonModel::sorted($value));
        Assert::same($decoder->validate($text), []);
        Assert::same(preg_match('/\n\n|\n\z|\A\n/', $text), 0);
    }

    public static function hostileValuesRoundTripExamples(): iterable
    {
        yield 'keyed table with a nested group and rotated keys' => [
            JsonObject::fromPairs([
                ['a:b0', JsonObject::fromPairs([['- x', JsonObject::fromPairs([['p', '[]'], ['q, r', 1.0E21]])], ['', "\u{FEFF}x"]])],
                ['a:b1', JsonObject::fromPairs([['', '#c'], ['- x', JsonObject::fromPairs([['p', null], ['q, r', -0.0]])]])],
            ]),
            ToonDelimiter::Pipe,
            1,
        ];
        yield 'list of literals that look like syntax' => [['[]', '{}', '-', '- x', 'null', '05', "a\tb", "\0", ' x'], ToonDelimiter::Tab, 4];
    }

    /**
     * A damaged document either decodes to a value the encoders accept or is
     * refused with InvalidToon naming a line of the document: nothing else
     * leaves decode(), in strict and non-strict mode.
     */
    #[Property(runs: 600, generators: [ToonFuzzGenerators::class, 'damaged'])]
    public function damagedDocumentsDecodeOrAreRefused(string $toon, bool $strict): void
    {
        try {
            $decoded = (new ToonDecoder(strict: $strict))->decode($toon);
        } catch (InvalidToon $error) {
            Classify::cover(condition: true, label: 'refused', minPercent: 20.0);
            Classify::cover(condition: false, label: 'decoded', minPercent: 20.0);
            Assert::true($error->toonLine >= 1 && $error->toonLine <= substr_count($toon, "\n") + 1);

            return;
        }

        Classify::cover(condition: false, label: 'refused', minPercent: 20.0);
        Classify::cover(condition: true, label: 'decoded', minPercent: 20.0);
        Assert::true((new CompactJsonEncoder())->encode($decoded)->bytes > 0);
    }

    public static function damagedDocumentsDecodeOrAreRefusedExamples(): iterable
    {
        yield 'number beyond the float range' => ['id: 1e9992', true];
        yield 'ill-formed UTF-8 after a valid line' => ["a: 1\nb: \xC3", false];
        yield 'unterminated quote and a stray bracket' => ["a[2]: \"x,y\n  - [", false];
        yield 'tabs as indentation in non-strict mode' => ["a:\n\t\tb: 1\n\tc: 2", false];
    }
}
