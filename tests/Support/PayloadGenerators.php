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
    public static function stringTable(): ArbitraryInterface
    {
        $cell = Gen::frequency([
            [3, Gen::stringFrom('abcЖ😀1', 1, 6)],
            [1, Gen::stringFrom("ab ,\"\r\nЖ😀", 0, 6)],
        ]);
        $column = Gen::frequency([
            [3, Gen::stringFrom('abcdef', 1, 4)],
            [1, Gen::stringFrom("ab ,\"\r\nЖ", 0, 4)],
        ]);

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
                5,
            ),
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
