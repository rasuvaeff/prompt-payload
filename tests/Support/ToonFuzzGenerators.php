<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\ToonDelimiter;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;

/**
 * Hostile inputs for the TOON encoder and decoder: values built from tokens the
 * syntax gives a meaning to, and corpus documents with random damage.
 */
final class ToonFuzzGenerators
{
    /** Tokens that are structure, literals or escapes somewhere in TOON. */
    public const array ATOMS = [
        '', ' ', 'a', '-', '#', '- x', '[]', '{}', '[1]', 'a:b', 'a,b', 'a|b', "a\tb", "\n", "\r", '"', '\\', '\n',
        'true', 'null', '1', '-0', '1e5', '05', '+1', '0x1', '.5', "\u{FEFF}x", "\u{A0}", 'Ж', '😀', 'x ', ' x',
        'a b', '#c', "\0", "\x1f", 'key[2]', 'a{b}', '1.0', 'NaN', '--', ':', ',', '|', 'é',
    ];

    public const array FLOATS = [
        0.0, -0.0, 1.5, -2.25, 1.0E-7, 1.0E21, 1.0E20, 123456789.125, 5.0E-324, PHP_FLOAT_MAX, 0.1, 1 / 3, 1.0E-6,
        999999999999999999999.0, 1.0E15, -1.0E-10, 4.35, 0.000001234,
    ];

    /** Fragments spliced into documents: syntax characters and half-built constructs. */
    public const array DAMAGE = [
        ':', ',', '|', "\t", ' ', '  ', '"', '\\', '[', ']', '{', '}', '-', '- ', "\n", "\n  ", "\n    ", '#', '[2]:',
        '[1:]{a}:', '\u', '0', '1e999', '[]', "\r", "\xC3", '{a,b}', 'x',
    ];

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function roundTrip(): array
    {
        return [
            'value' => self::hostileJson(),
            'delimiter' => Gen::enum(ToonDelimiter::class),
            'indent' => Gen::elements([1, 2, 4]),
        ];
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function damaged(): array
    {
        $documents = self::corpusDocuments();
        $edit = Gen::tuple(Gen::intBetween(0, 3), Gen::intBetween(0, 1000), Gen::intBetween(0, 1000), Gen::elements(self::DAMAGE), Gen::elements($documents));

        return [
            'toon' => Gen::map(
                Gen::tuple(Gen::elements($documents), Gen::arrayOf($edit, 1, 3)),
                static fn(array $pair): string => self::damage((string) $pair[0], (array) $pair[1]),
            ),
            'strict' => Gen::bool(),
        ];
    }

    public static function text(): ArbitraryInterface
    {
        return Gen::map(Gen::arrayOf(Gen::elements(self::ATOMS), 1, 3), static fn(array $atoms): string => implode('', $atoms));
    }

    public static function hostileJson(): ArbitraryInterface
    {
        $leaf = self::primitive();

        return Gen::recursive(
            $leaf,
            static fn(ArbitraryInterface $inner): ArbitraryInterface => Gen::frequency([
                [2, Gen::arrayOf($inner, 0, 4)],
                [2, self::object($inner)],
                [2, self::uniform()],
            ]),
            3,
        );
    }

    /**
     * Every input and expected text of the conformance corpus.
     *
     * @return non-empty-list<string>
     */
    public static function corpusDocuments(): array
    {
        static $documents = null;

        if ($documents === null) {
            $documents = [];

            foreach (glob(__DIR__ . '/../ToonConformance/corpus/fixtures/*/*.json') ?: [] as $file) {
                /** @var array{tests: list<array{input: mixed, expected?: mixed}>} $fixture */
                $fixture = json_decode((string) file_get_contents($file), associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
                $field = str_contains($file, '/decode/') ? 'input' : 'expected';

                foreach ($fixture['tests'] as $case) {
                    if (\is_string($case[$field] ?? null)) {
                        $documents[] = $case[$field];
                    }
                }
            }

            \assert($documents !== []);
        }

        return $documents;
    }

    private static function primitive(): ArbitraryInterface
    {
        return Gen::frequency([
            [4, self::text()],
            [2, Gen::intBetween(-1000, 1000)],
            [1, Gen::oneOf(PHP_INT_MAX, PHP_INT_MIN, null, true, false)],
            [2, Gen::elements(self::FLOATS)],
            [1, Gen::elements([[], JsonObject::fromPairs([])])],
        ]);
    }

    private static function object(ArbitraryInterface $inner): ArbitraryInterface
    {
        return Gen::map(
            Gen::uniqueArrayOf(Gen::tuple(self::text(), $inner), 0, 4, static fn(array $pair): string => (string) $pair[0]),
            static fn(array $pairs): JsonObject => JsonObject::fromPairs(array_map(
                static fn(array $pair): array => [(string) $pair[0], $pair[1]],
                array_values($pairs),
            )),
        );
    }

    /**
     * Uniform objects, the shape TOON writes as a table: as a list or as the
     * values of an object, some columns nested groups, row keys rotated.
     */
    private static function uniform(): ArbitraryInterface
    {
        $cell = Gen::frequency([
            [3, self::text()],
            [1, Gen::intBetween(-5, 5)],
            [1, Gen::elements(self::FLOATS)],
            [1, Gen::oneOf(null, true)],
        ]);
        $group = Gen::map(Gen::tuple($cell, $cell), static fn(array $pair): JsonObject => JsonObject::fromPairs([['p', $pair[0]], ['q, r', $pair[1]]]));

        return Gen::flatMap(
            Gen::uniqueArrayOf(Gen::tuple(self::text(), Gen::frequency([[3, Gen::constant(value: false)], [1, Gen::constant(value: true)]])), 1, 3, static fn(array $column): string => (string) $column[0]),
            static fn(array $columns): ArbitraryInterface => Gen::map(
                Gen::tuple(
                    Gen::arrayOf(Gen::tuple(Gen::intBetween(0, 2), ...array_map(static fn(array $column): ArbitraryInterface => $column[1] === true ? $group : $cell, array_values($columns))), 1, 4),
                    Gen::bool(),
                    self::text(),
                ),
                static fn(array $drawn): mixed => self::table(array_values($columns), (array) $drawn[0], $drawn[1] === true, (string) $drawn[2]),
            ),
        );
    }

    /**
     * @param list<array<array-key, mixed>> $columns
     * @param array<array-key, mixed> $rows
     *
     * @return list<JsonObject>|JsonObject
     */
    private static function table(array $columns, array $rows, bool $keyed, string $prefix): array|JsonObject
    {
        $objects = [];

        foreach ($rows as $row) {
            \assert(\is_array($row) && array_is_list($row));
            $pairs = [];

            foreach ($columns as $index => $column) {
                $pairs[] = [(string) $column[0], $row[$index + 1]];
            }

            $shift = (int) $row[0] % \count($pairs);
            $objects[] = JsonObject::fromPairs([...\array_slice($pairs, $shift), ...\array_slice($pairs, 0, $shift)]);
        }

        if (!$keyed) {
            return $objects;
        }

        return JsonObject::fromPairs(array_map(static fn(int $index, JsonObject $object): array => [$prefix . $index, $object], array_keys($objects), $objects));
    }

    /**
     * @param array<array-key, mixed> $edits
     */
    private static function damage(string $document, array $edits): string
    {
        foreach ($edits as $edit) {
            \assert(\is_array($edit));
            [$kind, $at, $other, $fragment, $appended] = $edit;
            $from = intdiv((int) $at * \strlen($document), 1000);
            $to = intdiv((int) $other * \strlen($document), 1000);

            $document = match ((int) $kind) {
                0 => substr($document, 0, $from) . $fragment . substr($document, $from),
                1 => substr($document, 0, $from) . substr($document, $from + 1 + (int) $other % 3),
                2 => substr($document, 0, $from) . substr($document, $to),
                default => $document . $fragment . $appended,
            };
        }

        return $document;
    }
}
