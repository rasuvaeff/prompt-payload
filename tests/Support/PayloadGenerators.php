<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;

final class PayloadGenerators
{
    /** Characters every notation has to quote or escape somewhere. */
    public const string AWKWARD = "aZ09 ,:;\"'\\[]{}-#|\t\r\n\u{0008}\u{0000}/éЖ漢😀";

    /**
     * JSON values with JsonObject objects. Keys never start with NUL, so the
     * value is also representable by json_decode() in object mode.
     *
     * @return array<string, ArbitraryInterface>
     */
    public static function value(): array
    {
        return ['value' => self::json()];
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function table(): array
    {
        return ['rows' => self::stringTable()];
    }

    public static function json(): ArbitraryInterface
    {
        $leaf = Gen::frequency([
            [1, Gen::oneOf(null, true, false)],
            [2, Gen::int()],
            [1, Gen::floatBetween(-1.0E6, 1.0E6)],
            [1, Gen::oneOf(0.1, 1.0, -0.0, 1.0E100, 5.0E-324, -1.7976931348623157E308, 0.30000000000000004)],
            [3, Gen::stringFrom(self::AWKWARD, 0, 8)],
        ]);

        return Gen::recursive(
            $leaf,
            static fn(ArbitraryInterface $inner): ArbitraryInterface => Gen::frequency([
                [1, Gen::arrayOf($inner, 0, 4)],
                [1, self::object($inner)],
            ]),
            3,
        );
    }

    public static function key(): ArbitraryInterface
    {
        return Gen::frequency([
            [3, Gen::stringFrom('abcXYZ_09 ,"é', 1, 5)],
            [1, Gen::oneOf('', '0', '1', '-1', '01', 'a b', 'ключ')],
        ]);
    }

    /**
     * Same columns in the same order, string cells only.
     */
    public static function stringTable(int $maxRows = 5): ArbitraryInterface
    {
        $cell = Gen::frequency([
            [3, Gen::stringFrom('abcЖ😀1', 1, 6)],
            [1, Gen::stringFrom("ab ,\"\r\nЖ😀", 0, 6)],
        ]);
        $column = Gen::frequency([
            [3, Gen::stringFrom('abcdef', 1, 4)],
            [1, Gen::stringFrom("ab ,\"\r\nЖ", 0, 4)],
        ]);

        return self::tableOf($column, $cell, $maxRows);
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function markdownTable(): array
    {
        $cell = Gen::frequency([
            [3, Gen::stringFrom('ab|\\,"Ж😀', 0, 6)],
            [1, Gen::elements(['a b', 'x | y', '\\|', ''])],
        ]);

        return ['rows' => self::tableOf(Gen::stringFrom('ab|\\Ж', 0, 4), $cell, 5)];
    }

    /**
     * Rows with the same columns in the same order.
     */
    public static function tableOf(ArbitraryInterface $column, ArbitraryInterface $cell, int $maxRows): ArbitraryInterface
    {
        return Gen::flatMap(
            Gen::uniqueArrayOf($column, 1, 4),
            static fn(array $columns): ArbitraryInterface => Gen::nonEmptyArrayOf(
                Gen::map(
                    Gen::tuple(...array_fill(0, \count($columns), $cell)),
                    static fn(array $cells): JsonObject => JsonObject::fromPairs(array_map(
                        static fn(string $column, string $cell): array => [$column, $cell],
                        array_map(strval(...), $columns),
                        array_map(strval(...), $cells),
                    )),
                ),
                $maxRows,
            ),
        );
    }

    /**
     * @return array<string, ArbitraryInterface>
     */
    public static function autoInput(): array
    {
        return ['value' => Gen::frequency([
            [2, self::stringTable(maxRows: 40)],
            [2, self::numberTable(minRows: 8, maxRows: 40)],
            [2, self::feed()],
            [2, self::json()],
        ])];
    }

    /**
     * Uniform rows of small numbers: where TOON tables are at their best.
     */
    public static function numberTable(int $minRows = 1, int $maxRows = 12): ArbitraryInterface
    {
        return Gen::flatMap(
            Gen::uniqueArrayOf(Gen::stringFrom('abcdefgh', 1, 6), 1, 5),
            static fn(array $columns): ArbitraryInterface => Gen::arrayOf(
                Gen::map(
                    Gen::tuple(...array_fill(0, \count($columns), Gen::frequency([[4, Gen::intBetween(-999, 999)], [1, Gen::oneOf(true, null, 1.5)]]))),
                    static fn(array $cells): JsonObject => JsonObject::fromPairs(array_map(
                        static fn(string $column, mixed $cell): array => [$column, $cell],
                        array_map(strval(...), $columns),
                        $cells,
                    )),
                ),
                $minRows,
                $maxRows,
            ),
        );
    }

    /**
     * Rows with nested objects, like a tool's message feed: TOON falls back
     * to list items here and compact JSON tends to win.
     */
    public static function feed(): ArbitraryInterface
    {
        $author = Gen::map(
            Gen::tuple(Gen::intBetween(1, 99), Gen::stringFrom('abcdefЖ', 1, 8)),
            static fn(array $pair): JsonObject => JsonObject::fromPairs([['id', $pair[0]], ['name', $pair[1]]]),
        );

        return Gen::arrayOf(
            Gen::map(
                Gen::tuple(Gen::intBetween(1, 9999), $author, Gen::nullable($author), Gen::stringFrom('abc ЖЁ,.!', 0, 30)),
                static fn(array $row): JsonObject => JsonObject::fromPairs([['id', $row[0]], ['author', $row[1]], ['reply_to', $row[2]], ['text', $row[3]]]),
            ),
            1,
            8,
        );
    }

    private static function object(ArbitraryInterface $inner): ArbitraryInterface
    {
        return Gen::map(
            Gen::uniqueArrayOf(Gen::tuple(self::key(), $inner), 0, 4, static fn(array $pair): string => (string) $pair[0]),
            static fn(array $pairs): JsonObject => JsonObject::fromPairs(array_map(
                static fn(array $pair): array => [(string) $pair[0], $pair[1]],
                array_values($pairs),
            )),
        );
    }
}
