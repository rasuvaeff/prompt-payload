<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\EncodedPayload;
use Rasuvaeff\PromptPayload\Internal\ToonDecoder;
use Rasuvaeff\PromptPayload\Notation;

/**
 * Reads an encoded block back by its notation, in the sorted array model
 * (the one form all three notations can be compared in).
 */
final class Readback
{
    public static function of(EncodedPayload $payload): mixed
    {
        return match ($payload->notation) {
            Notation::CompactJson => ArrayModel::sorted(json_decode($payload->text, associative: false, depth: 512, flags: JSON_THROW_ON_ERROR)),
            Notation::Toon => ArrayModel::sorted((new ToonDecoder())->decode($payload->text)),
            Notation::Csv => ArrayModel::sorted(self::csvRows($payload->text)),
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
}
