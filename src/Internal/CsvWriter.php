<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\InvalidPayload;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Writes a normalized table of strings as RFC 4180 CSV, or returns why the
 * value is not such a table, so the format selector can skip CSV without
 * paying for an exception. With $scalarsAsText, a number, boolean or null cell
 * is written as its compact JSON text.
 *
 * @internal
 */
final readonly class CsvWriter
{
    public static function render(mixed $rows, bool $scalarsAsText = false): string|InvalidPayload
    {
        return $scalarsAsText
            ? CompactJsonWriter::withShortestFloats(static fn(): string|InvalidPayload => self::table($rows, scalarsAsText: true))
            : self::table($rows, scalarsAsText: false);
    }

    private static function table(mixed $rows, bool $scalarsAsText): string|InvalidPayload
    {
        if (!\is_array($rows) || $rows === []) {
            return new InvalidPayload(Path::ROOT, 'CSV needs a non-empty list of objects');
        }

        $header = null;
        $lines = [];

        foreach (array_values($rows) as $index => $row) {
            $rowPath = Path::index(Path::ROOT, $index);

            if (!$row instanceof JsonObject) {
                return new InvalidPayload($rowPath, 'a CSV row must be an object');
            }

            if ($header === null) {
                $header = self::header($row, $rowPath);

                if ($header instanceof InvalidPayload) {
                    return $header;
                }

                $lines[] = self::line($header);
            }

            if ($row->keys() !== $header) {
                return new InvalidPayload($rowPath, 'a CSV row must have the columns of the first row, in the same order');
            }

            $record = self::record($row, $rowPath, $scalarsAsText);

            if ($record instanceof InvalidPayload) {
                return $record;
            }

            $lines[] = $record;
        }

        return implode("\r\n", $lines);
    }

    /**
     * @param non-empty-string $rowPath
     *
     * @return list<string>|InvalidPayload
     */
    private static function header(JsonObject $row, string $rowPath): array|InvalidPayload
    {
        if (\count($row) === 0) {
            return new InvalidPayload($rowPath, 'a CSV row must have at least one column');
        }

        foreach ($row->keys() as $name) {
            if (self::hasForbiddenControl($name)) {
                return new InvalidPayload(Path::key($rowPath, $name), 'a CSV column name may contain no control character other than CR and LF');
            }
        }

        return $row->keys();
    }

    /**
     * @param non-empty-string $rowPath
     */
    private static function record(JsonObject $row, string $rowPath, bool $scalarsAsText): string|InvalidPayload
    {
        $cells = [];

        foreach ($row->pairs() as $pair) {
            $cell = $pair[1];

            if ($scalarsAsText && ($cell === null || \is_int($cell) || \is_float($cell) || \is_bool($cell))) {
                $cell = CompactJsonWriter::scalar($cell);
            }

            if (!\is_string($cell)) {
                return new InvalidPayload(Path::key($rowPath, $pair[0]), \sprintf('a CSV cell must be a string, %s given', get_debug_type($cell)));
            }

            if (self::hasForbiddenControl($cell)) {
                return new InvalidPayload(Path::key($rowPath, $pair[0]), 'a CSV cell may contain no control character other than CR and LF');
            }

            $cells[] = $cell;
        }

        return self::line($cells);
    }

    /**
     * @param list<string> $fields
     */
    private static function line(array $fields): string
    {
        return implode(',', array_map(self::field(...), $fields));
    }

    private static function field(string $value): string
    {
        if ($value !== '' && strpbrk($value, ",\"\r\n") === false) {
            return $value;
        }

        return '"' . str_replace('"', '""', $value) . '"';
    }

    private static function hasForbiddenControl(string $value): bool
    {
        return preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
    }
}
