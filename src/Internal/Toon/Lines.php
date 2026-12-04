<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

use Rasuvaeff\PromptPayload\InvalidToon;

/**
 * Line preparation of §12, in the order it prescribes: byte-order mark, CR,
 * trailing spaces, comment lines, blank lines; then indentation to depth.
 *
 * @internal
 */
final readonly class Lines
{
    /**
     * @return list<Line>
     */
    public static function prepare(string $document, int $indent, bool $strict): array
    {
        self::guardUtf8($document);

        if (str_starts_with($document, "\u{FEFF}")) {
            $document = substr($document, 3);
        }

        $lines = [];

        foreach (explode("\n", $document) as $index => $raw) {
            $number = $index + 1;

            if (str_ends_with($raw, "\r")) {
                $raw = substr($raw, 0, -1);
            }

            $raw = rtrim($raw, ' ');
            $content = ltrim($raw, " \t");
            $indentation = substr($raw, 0, \strlen($raw) - \strlen($content));

            if ($content !== '' && $content[0] === '#' && !str_contains($indentation, "\t")) {
                continue;
            }

            if ($content === '') {
                if ($raw === '' || !$strict) {
                    $lines[] = new Line($number, 0, '', true);

                    continue;
                }

                throw new InvalidToon($number, 'a line of only whitespace must not contain a tab');
            }

            $lines[] = new Line($number, self::depth($indentation, $indent, $strict, $number), $content, false);
        }

        return $lines;
    }

    /**
     * @param positive-int $number
     */
    private static function depth(string $indentation, int $indent, bool $strict, int $number): int
    {
        $spaces = substr_count($indentation, ' ');
        $tabs = \strlen($indentation) - $spaces;

        if (!$strict) {
            return $tabs + intdiv($spaces, $indent);
        }

        if ($tabs > 0) {
            throw new InvalidToon($number, 'indentation must not contain tabs');
        }

        if ($spaces % $indent !== 0) {
            throw new InvalidToon($number, \sprintf('indentation of %d spaces is not a multiple of %d', $spaces, $indent));
        }

        return intdiv($spaces, $indent);
    }

    private static function guardUtf8(string $document): void
    {
        if (preg_match('//u', $document) === 1) {
            return;
        }

        foreach (explode("\n", $document) as $index => $line) {
            if (preg_match('//u', $line) !== 1) {
                throw new InvalidToon($index + 1, 'ill-formed UTF-8');
            }
        }
    }
}
