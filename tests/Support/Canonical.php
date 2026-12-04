<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\JsonObject;

/**
 * A comparable form of a JSON value: integral floats that fit an int become
 * ints (1.0 and -0.0 are written as 1 and -0 and read back as ints), objects
 * keep their key order, lists and objects stay distinguishable.
 */
final class Canonical
{
    public static function of(mixed $value): mixed
    {
        if (\is_float($value) && floor($value) === $value && $value >= -9.2E18 && $value <= 9.2E18) {
            return (int) $value;
        }

        if ($value instanceof JsonObject) {
            return ['{}' => array_map(static fn(array $pair): array => [$pair[0], self::of($pair[1])], $value->pairs())];
        }

        if ($value instanceof \stdClass) {
            $pairs = [];

            foreach (get_object_vars($value) as $key => $item) {
                $pairs[] = [(string) $key, self::of($item)];
            }

            return ['{}' => $pairs];
        }

        if (\is_array($value)) {
            return ['[]' => array_map(self::of(...), $value)];
        }

        return $value;
    }
}
