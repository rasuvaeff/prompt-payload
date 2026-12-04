<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

/**
 * @internal
 */
final readonly class Path
{
    public const string ROOT = '$';

    /**
     * @param non-empty-string $parent
     *
     * @return non-empty-string
     */
    public static function index(string $parent, int $index): string
    {
        return \sprintf('%s[%d]', $parent, $index);
    }

    /**
     * @param non-empty-string $parent
     *
     * @return non-empty-string
     */
    public static function key(string $parent, string $key): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*\z/', $key) === 1) {
            return $parent . '.' . $key;
        }

        return \sprintf(
            '%s[%s]',
            $parent,
            json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
        );
    }
}
