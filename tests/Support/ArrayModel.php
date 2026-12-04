<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\JsonObject;

/**
 * The JSON model helgesverre/toon decodes into: objects as PHP arrays, so `{}`
 * equals `[]` and `{"0":x}` equals `[x]`. Both sides of a TOON decode comparison
 * go through this one projection. Integral floats that fit an int become ints.
 */
final class ArrayModel
{
    public static function of(mixed $value): mixed
    {
        if ($value instanceof JsonObject || $value instanceof \stdClass) {
            $pairs = $value instanceof JsonObject ? $value->pairs() : JsonObject::fromArray(get_object_vars($value))->pairs();
            $array = [];

            foreach ($pairs as [$key, $item]) {
                $array[$key] = self::of($item);
            }

            return $array;
        }

        if (\is_array($value)) {
            return array_map(self::of(...), $value);
        }

        if (\is_float($value) && floor($value) === $value && $value >= -9.2E18 && $value <= 9.2E18) {
            return (int) $value;
        }

        return $value;
    }

    /**
     * The array model with object keys sorted, for forms that reorder fields.
     */
    public static function sorted(mixed $value): mixed
    {
        $value = self::of($value);

        return \is_array($value) ? self::sortKeys($value) : $value;
    }

    /**
     * True when the value holds an empty container or an object whose keys
     * read as a list: the shapes the array model cannot tell apart.
     */
    public static function isAmbiguous(mixed $value): bool
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);

            if ($properties === [] || array_is_list($properties)) {
                return true;
            }

            $value = array_values($properties);
        }

        if (!\is_array($value)) {
            return false;
        }

        if ($value === []) {
            return true;
        }

        foreach ($value as $item) {
            if (self::isAmbiguous($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function sortKeys(array $value): array
    {
        $value = array_map(static fn(mixed $item): mixed => \is_array($item) ? self::sortKeys($item) : $item, $value);

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
