<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

use Rasuvaeff\PromptPayload\InvalidToon;

/**
 * Quote-aware scanning and token decoding (§4, §5.2, §7). A `"` opens a quoted
 * span wherever it occurs; the next unescaped `"` closes it, otherwise the span
 * runs to the end of the line.
 *
 * @internal
 */
final readonly class Text
{
    private const string NUMBER = '/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/';

    /**
     * Position of the first unquoted byte of $chars at or after $from.
     *
     * @param int<0, max> $from
     *
     * @return int<0, max>|null
     */
    public static function find(string $text, string $chars, int $from = 0): ?int
    {
        $length = \strlen($text);
        $quoted = false;

        for ($i = $from; $i < $length; ++$i) {
            $char = $text[$i];

            if ($quoted) {
                if ($char === '\\') {
                    ++$i;
                } elseif ($char === '"') {
                    $quoted = false;
                }

                continue;
            }

            if ($char === '"') {
                $quoted = true;
            } elseif (str_contains($chars, $char)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Splits on the unquoted delimiter, keeping empty tokens and trimming spaces.
     *
     * @return list<string>
     */
    public static function split(string $text, string $delimiter): array
    {
        $tokens = [];
        $start = 0;

        while (($at = self::find($text, $delimiter, $start)) !== null) {
            $tokens[] = trim(substr($text, $start, $at - $start), ' ');
            $start = $at + 1;
        }

        $tokens[] = trim(substr($text, $start), ' ');

        return $tokens;
    }

    /**
     * A trimmed value token: quoted string, literal, number or bare string.
     */
    public static function value(string $token, int $line): string|int|float|bool|null
    {
        if (str_starts_with($token, '"')) {
            return self::unquote($token, $line);
        }

        return match ($token) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => preg_match(self::NUMBER, $token) === 1 ? self::number($token) : $token,
        };
    }

    /**
     * A trimmed key token: quoted keys are unescaped, any other token is literal.
     */
    public static function key(string $token, int $line): string
    {
        return str_starts_with($token, '"') ? self::unquote($token, $line) : $token;
    }

    /**
     * A token starting with `"` that must close on its last byte.
     */
    public static function unquote(string $token, int $line): string
    {
        $length = \strlen($token);
        $out = '';

        for ($i = 1; $i < $length; ++$i) {
            $char = $token[$i];

            if ($char === '"') {
                if ($i !== $length - 1) {
                    throw new InvalidToon(self::lineOf($line), 'characters after a closing quote');
                }

                return $out;
            }

            if ($char !== '\\') {
                $out .= $char;

                continue;
            }

            $escape = $token[++$i] ?? '';
            $out .= match ($escape) {
                '\\' => '\\',
                '"' => '"',
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'u' => self::unicode(substr($token, $i + 1, 4), $line),
                default => throw new InvalidToon(self::lineOf($line), \sprintf('invalid escape "\\%s"', $escape)),
            };

            if ($escape === 'u') {
                $i += 4;
            }
        }

        throw new InvalidToon(self::lineOf($line), 'unterminated string');
    }

    /**
     * @return int<0, max>
     */
    public static function lineOf(int $line): int
    {
        return max(0, $line);
    }

    private static function unicode(string $hex, int $line): string
    {
        if (preg_match('/\A[0-9A-Fa-f]{4}\z/', $hex) !== 1) {
            throw new InvalidToon(self::lineOf($line), '\u needs four hex digits');
        }

        $code = (int) hexdec($hex);

        if ($code >= 0xD800 && $code <= 0xDFFF) {
            throw new InvalidToon(self::lineOf($line), 'surrogate escapes are not allowed');
        }

        if ($code < 0x80) {
            return \chr($code);
        }

        if ($code < 0x800) {
            return \chr(0xC0 | $code >> 6) . \chr(0x80 | $code & 0x3F);
        }

        return \chr(0xE0 | $code >> 12) . \chr(0x80 | $code >> 6 & 0x3F) . \chr(0x80 | $code & 0x3F);
    }

    private static function number(string $token): int|float
    {
        if (strpbrk($token, '.eE') === false) {
            $int = (int) $token;

            if ((string) $int === ltrim($token, '-') || (string) $int === $token) {
                return $int;
            }
        }

        $float = (float) $token;

        return $float === 0.0 ? 0.0 : $float;
    }
}
