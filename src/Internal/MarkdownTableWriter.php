<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Writes a normalized table of strings as a GitHub-flavored Markdown table,
 * or returns why the value is not such a table. Cells are written verbatim
 * except `\` and `|`, which get a backslash; a cell that a Markdown table
 * cannot hold as written (a line break, a control character, leading or
 * trailing whitespace) is refused.
 *
 * @internal
 */
final readonly class MarkdownTableWriter
{
    public static function render(mixed $rows): string|InvalidPayload
    {
        if (!\is_array($rows) || $rows === []) {
            return new InvalidPayload(Path::ROOT, 'a Markdown table needs a non-empty list of objects');
        }

        $header = null;
        $lines = [];

        foreach (array_values($rows) as $index => $row) {
            $rowPath = Path::index(Path::ROOT, $index);

            if (!$row instanceof JsonObject) {
                return new InvalidPayload($rowPath, 'a table row must be an object');
            }

            if ($header === null) {
                $header = $row->keys();

                if ($header === []) {
                    return new InvalidPayload($rowPath, 'a table row must have at least one column');
                }

                foreach ($header as $name) {
                    if (!self::fits($name)) {
                        return new InvalidPayload(Path::key($rowPath, $name), 'a Markdown column name may contain no line break, control character or edge whitespace');
                    }
                }

                $lines[] = self::line($header);
                $lines[] = str_repeat('|-', \count($header)) . '|';
            }

            if ($row->keys() !== $header) {
                return new InvalidPayload($rowPath, 'a table row must have the columns of the first row, in the same order');
            }

            $cells = [];

            foreach ($row->pairs() as $pair) {
                if (!\is_string($pair[1])) {
                    return new InvalidPayload(Path::key($rowPath, $pair[0]), \sprintf('a Markdown cell must be a string, %s given', get_debug_type($pair[1])));
                }

                if (!self::fits($pair[1])) {
                    return new InvalidPayload(Path::key($rowPath, $pair[0]), 'a Markdown cell may contain no line break, control character or edge whitespace');
                }

                $cells[] = $pair[1];
            }

            $lines[] = self::line($cells);
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $cells
     */
    private static function line(array $cells): string
    {
        return '|' . implode('|', array_map(static fn(string $cell): string => strtr($cell, ['\\' => '\\\\', '|' => '\|']), $cells)) . '|';
    }

    private static function fits(string $value): bool
    {
        return preg_match('/[\x00-\x1F\x7F]|\A[ \t]|[ \t]\z/', $value) !== 1;
    }
}
