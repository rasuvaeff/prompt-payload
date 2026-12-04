<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\Path;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;

/**
 * RFC 4180 CSV for a table of strings: a non-empty list of non-empty objects
 * with the same columns in the same order and only string values. The first
 * record is the header, records are separated by CRLF, an empty field is
 * quoted. Other values are refused so that every cell reads back as written.
 *
 * @api
 */
final readonly class CsvEncoder implements PayloadEncoder
{
    public const string FORMAT_HINT = 'CSV (RFC 4180): the first row is the header, every value is a string.';

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);

        return new EncodedPayload(
            text: $this->table($normalized),
            notation: Notation::Csv,
            formatHint: self::FORMAT_HINT,
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
    }

    private function table(mixed $rows): string
    {
        if (!\is_array($rows) || $rows === []) {
            throw new InvalidPayload(Path::ROOT, 'CSV needs a non-empty list of objects');
        }

        $header = null;
        $records = [];

        foreach (array_values($rows) as $index => $row) {
            $rowPath = Path::index(Path::ROOT, $index);

            if (!$row instanceof JsonObject) {
                throw new InvalidPayload($rowPath, 'a CSV row must be an object');
            }

            $header ??= $this->header($row, $rowPath);

            if ($row->keys() !== $header) {
                throw new InvalidPayload($rowPath, 'a CSV row must have the columns of the first row, in the same order');
            }

            $records[] = $this->record($row, $rowPath);
        }

        return implode("\r\n", [$this->line($header), ...$records]);
    }

    /**
     * @param non-empty-string $rowPath
     *
     * @return list<string>
     */
    private function header(JsonObject $row, string $rowPath): array
    {
        if (\count($row) === 0) {
            throw new InvalidPayload($rowPath, 'a CSV row must have at least one column');
        }

        foreach ($row->keys() as $name) {
            if ($this->hasForbiddenControl($name)) {
                throw new InvalidPayload(Path::key($rowPath, $name), 'a CSV column name may contain no control character other than CR and LF');
            }
        }

        return $row->keys();
    }

    /**
     * @param non-empty-string $rowPath
     */
    private function record(JsonObject $row, string $rowPath): string
    {
        $cells = [];

        foreach ($row->pairs() as [$name, $cell]) {
            if (!\is_string($cell)) {
                throw new InvalidPayload(Path::key($rowPath, $name), \sprintf('a CSV cell must be a string, %s given', get_debug_type($cell)));
            }

            if ($this->hasForbiddenControl($cell)) {
                throw new InvalidPayload(Path::key($rowPath, $name), 'a CSV cell may contain no control character other than CR and LF');
            }

            $cells[] = $cell;
        }

        return $this->line($cells);
    }

    /**
     * @param list<string> $fields
     */
    private function line(array $fields): string
    {
        return implode(',', array_map($this->field(...), $fields));
    }

    private function field(string $value): string
    {
        if ($value !== '' && strpbrk($value, ",\"\r\n") === false) {
            return $value;
        }

        return '"' . str_replace('"', '""', $value) . '"';
    }

    private function hasForbiddenControl(string $value): bool
    {
        return preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
    }
}
