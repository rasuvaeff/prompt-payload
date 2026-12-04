<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Validates a payload once and rewrites it to the canonical tree every
 * encoder walks: scalars, lists and JsonObject with normalized values.
 * stdClass and non-list arrays become JsonObject; integer keys become strings.
 *
 * @internal
 *
 * @psalm-type NormalizedValue = null|bool|int|float|string|list<mixed>|JsonObject
 */
final readonly class PayloadNormalizer
{
    public const int MAX_DEPTH = 512;

    /**
     * @throws InvalidPayload
     *
     * @return NormalizedValue
     */
    public static function normalize(mixed $payload): mixed
    {
        return self::value($payload, Path::ROOT, null, 0, []);
    }

    /**
     * The value's path is its parent's plus $segment (none at the root); it is
     * built only for containers and errors, not for every scalar.
     *
     * @param non-empty-string $parent
     * @param array<int, true> $ancestors object ids on the current path
     *
     * @return NormalizedValue
     */
    private static function value(mixed $value, string $parent, int|string|null $segment, int $depth, array $ancestors): mixed
    {
        return match (true) {
            $value === null, \is_bool($value), \is_int($value) => $value,
            \is_float($value) => is_finite($value) ? $value : throw new InvalidPayload(self::path($parent, $segment), 'a JSON number must be finite'),
            \is_string($value) => self::isUtf8($value) ? $value : throw new InvalidPayload(self::path($parent, $segment), 'string is not valid UTF-8'),
            \is_array($value) => self::container($value, self::path($parent, $segment), $depth, $ancestors),
            $value instanceof JsonObject, $value instanceof \stdClass => self::object($value, self::path($parent, $segment), $depth, $ancestors),
            default => throw new InvalidPayload(self::path($parent, $segment), \sprintf('unsupported value of type %s', get_debug_type($value))),
        };
    }

    /**
     * @param non-empty-string $parent
     *
     * @return non-empty-string
     */
    private static function path(string $parent, int|string|null $segment): string
    {
        return match (true) {
            $segment === null => $parent,
            \is_int($segment) => Path::index($parent, $segment),
            default => Path::key($parent, $segment),
        };
    }

    /**
     * @param array<array-key, mixed> $value
     * @param non-empty-string $path
     * @param array<int, true> $ancestors
     *
     * @return list<mixed>|JsonObject
     */
    private static function container(array $value, string $path, int $depth, array $ancestors): array|JsonObject
    {
        if (!array_is_list($value)) {
            return self::pairs(JsonObject::fromArray($value)->pairs(), $path, $depth, $ancestors);
        }

        self::guardDepth($path, $depth);
        $items = [];

        foreach (array_keys($value) as $index) {
            $items[] = self::value($value[$index], $path, $index, $depth + 1, $ancestors);
        }

        return $items;
    }

    /**
     * @param non-empty-string $path
     * @param array<int, true> $ancestors
     */
    private static function object(JsonObject|\stdClass $value, string $path, int $depth, array $ancestors): JsonObject
    {
        $id = spl_object_id($value);

        if (isset($ancestors[$id])) {
            throw new InvalidPayload($path, 'the payload contains a cycle');
        }

        $ancestors[$id] = true;
        $pairs = $value instanceof JsonObject ? $value->pairs() : JsonObject::fromArray(get_object_vars($value))->pairs();

        return self::pairs($pairs, $path, $depth, $ancestors);
    }

    /**
     * @param list<array{string, mixed}> $pairs
     * @param non-empty-string $path
     * @param array<int, true> $ancestors
     */
    private static function pairs(array $pairs, string $path, int $depth, array $ancestors): JsonObject
    {
        self::guardDepth($path, $depth);
        $normalized = [];

        foreach ($pairs as $pair) {
            if (!self::isUtf8($pair[0])) {
                throw new InvalidPayload(Path::key($path, $pair[0]), 'key is not valid UTF-8');
            }

            $normalized[] = [$pair[0], self::value($pair[1], $path, $pair[0], $depth + 1, $ancestors)];
        }

        return JsonObject::fromPairs($normalized);
    }

    /**
     * @param non-empty-string $path
     */
    private static function guardDepth(string $path, int $depth): void
    {
        if ($depth >= self::MAX_DEPTH) {
            throw new InvalidPayload($path, \sprintf('nesting is deeper than %d levels', self::MAX_DEPTH));
        }
    }

    private static function isUtf8(string $value): bool
    {
        return preg_match('//u', $value) === 1;
    }
}
