<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Writes a normalized payload as compact JSON. Objects are written pair by
 * pair, so "0", "" and NUL-led keys survive, and an empty JsonObject is `{}`.
 * Floats are written with serialize_precision = -1 whatever the ini says.
 *
 * @internal
 */
final readonly class CompactJsonWriter
{
    private const int FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * @return non-empty-string
     */
    public static function write(mixed $normalized): string
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');

        try {
            return self::value($normalized);
        } finally {
            if ($precision !== false) {
                ini_set('serialize_precision', $precision);
            }
        }
    }

    /**
     * @return non-empty-string
     */
    private static function value(mixed $value): string
    {
        if (\is_array($value)) {
            return '[' . implode(',', array_map(self::value(...), $value)) . ']';
        }

        if ($value instanceof JsonObject) {
            $members = [];

            foreach ($value->pairs() as $pair) {
                $members[] = json_encode($pair[0], self::FLAGS) . ':' . self::value($pair[1]);
            }

            return '{' . implode(',', $members) . '}';
        }

        return json_encode($value, self::FLAGS);
    }
}
