<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\CsvWriter;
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
        $text = CsvWriter::render($normalized);

        if ($text instanceof InvalidPayload) {
            throw $text;
        }

        return new EncodedPayload(
            text: $text,
            notation: Notation::Csv,
            formatHint: self::FORMAT_HINT,
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
    }
}
