<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\JsonObject;

/**
 * The exact JSON model (§2): objects as ordered key/value pairs, arrays as
 * lists, so `{}` and `[]` differ. Only numbers are normalized: an integral
 * float equals its int and -0 equals 0.
 */
final class JsonModel
{
    public static function of(mixed $value): mixed
    {
        if ($value instanceof JsonObject || $value instanceof \stdClass || \is_array($value) && !array_is_list($value)) {
            $pairs = match (true) {
                $value instanceof JsonObject => $value->pairs(),
                $value instanceof \stdClass => JsonObject::fromArray(get_object_vars($value))->pairs(),
                default => JsonObject::fromArray($value)->pairs(),
            };

            return ['object' => array_map(static fn(array $pair): array => [$pair[0], self::of($pair[1])], $pairs)];
        }

        if (\is_array($value)) {
            return ['array' => array_map(self::of(...), $value)];
        }

        if (\is_float($value) && floor($value) === $value && $value >= -9.2E18 && $value <= 9.2E18) {
            return (int) $value;
        }

        return $value;
    }

    /**
     * The exact model with every object's pairs sorted by key, for forms
     * that write rows in header order.
     */
    public static function sorted(mixed $value): mixed
    {
        return self::sortPairs(self::of($value));
    }

    private static function sortPairs(mixed $model): mixed
    {
        if (!\is_array($model)) {
            return $model;
        }

        if (isset($model['object'])) {
            /** @var list<array{string, mixed}> $pairs */
            $pairs = array_map(static fn(array $pair): array => [$pair[0], self::sortPairs($pair[1])], $model['object']);
            usort($pairs, static fn(array $a, array $b): int => strcmp($a[0], $b[0]));

            return ['object' => $pairs];
        }

        return \is_array($model['array'] ?? null) ? ['array' => array_map(self::sortPairs(...), $model['array'])] : $model;
    }
}
