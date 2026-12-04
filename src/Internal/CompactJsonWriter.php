<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\InvalidPayload;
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
        return self::withShortestFloats(static fn(): string => self::value($normalized));
    }

    /**
     * Runs the writer with serialize_precision = -1 and restores the setting,
     * so a whole document pays for the switch once.
     *
     * @template T of string|InvalidPayload
     *
     * @param \Closure(): T $write
     *
     * @return T
     */
    public static function withShortestFloats(\Closure $write): string|InvalidPayload
    {
        $precision = ini_get('serialize_precision');
        ini_set('serialize_precision', '-1');

        try {
            return $write();
        } finally {
            if ($precision !== false) {
                ini_set('serialize_precision', $precision);
            }
        }
    }

    /**
     * A scalar or null as JSON; call inside withShortestFloats().
     *
     * @return non-empty-string
     */
    public static function scalar(int|float|bool|null $value): string
    {
        return json_encode($value, self::FLAGS);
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
