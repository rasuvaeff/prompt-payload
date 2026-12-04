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
 * With $scalarsAsText, numbers, booleans and null are written as their compact
 * JSON text (`42`, `1.5`, `true`, `null`): the table stays readable, the type
 * of those cells is lost. AutoEncoder never uses this mode.
 *
 * @api
 */
final readonly class CsvEncoder implements PayloadEncoder
{
    public const string FORMAT_HINT = 'CSV (RFC 4180): the first row is the header, every value is a string.';

    public const string SCALARS_AS_TEXT_HINT = 'CSV (RFC 4180): the first row is the header; numbers, true, false and null are written as plain text.';

    public function __construct(
        private bool $scalarsAsText = false,
    ) {}

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);
        $text = CsvWriter::render($normalized, $this->scalarsAsText);

        if ($text instanceof InvalidPayload) {
            throw $text;
        }

        return new EncodedPayload(
            text: $text,
            notation: Notation::Csv,
            formatHint: $this->scalarsAsText ? self::SCALARS_AS_TEXT_HINT : self::FORMAT_HINT,
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
    }
}
