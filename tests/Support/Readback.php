<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\Notation;
use Rasuvaeff\PromptPayload\ToonDecoder;

/**
 * Reads an encoded block back by its notation, in the exact JSON model with
 * object keys sorted (tables write rows in header order).
 */
final class Readback
{
    public static function of(EncodedPayload $payload): mixed
    {
        return match ($payload->notation) {
            Notation::CompactJson => JsonModel::sorted(json_decode($payload->text, associative: false, depth: 512, flags: JSON_THROW_ON_ERROR)),
            Notation::Toon => JsonModel::sorted((new ToonDecoder())->decode($payload->text)),
            Notation::Csv => JsonModel::sorted(self::csvRows($payload->text)),
            Notation::MarkdownTable => JsonModel::sorted(self::markdownRows($payload->text)),
        };
    }

    /**
     * @return list<array<string, string|null>>
     */
    private static function csvRows(string $text): array
    {
        $handle = fopen('php://memory', 'w+b');
        \assert($handle !== false);
        fwrite($handle, $text);
        rewind($handle);
        $header = fgetcsv($handle, null, ',', '"', '');
        \assert(\is_array($header));
        $rows = [];

        while (($record = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = array_combine(array_map(strval(...), $header), $record);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<array<string, string>>
     */
    public static function markdownRows(string $text): array
    {
        $lines = explode("\n", $text);
        $header = self::markdownCells($lines[0]);
        $rows = [];

        foreach (\array_slice($lines, 2) as $line) {
            $rows[] = array_combine($header, self::markdownCells($line));
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function markdownCells(string $line): array
    {
        preg_match_all('/((?:\\\\.|[^|\\\\])*)\|/', substr($line, 1), $matches);

        return array_map(static fn(string $cell): string => preg_replace('/\\\\(.)/', '$1', $cell) ?? $cell, $matches[1]);
    }
}
