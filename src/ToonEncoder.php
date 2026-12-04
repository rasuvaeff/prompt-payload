<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;

/**
 * TOON, spec v4.4 (helgesverre/toon, always in V4_4 mode). Integral floats are
 * written as integers and -0.0 as 0; tables put each row's fields in header order.
 *
 * @api
 */
final readonly class ToonEncoder implements PayloadEncoder
{
    private ToonWriter $writer;

    /**
     * @param int $indent spaces per nesting level, 1 to 16
     *
     * @throws \InvalidArgumentException on an indent outside 1..16
     */
    public function __construct(
        ToonDelimiter $delimiter = ToonDelimiter::Comma,
        int $indent = 2,
    ) {
        $this->writer = new ToonWriter($delimiter, $indent);
    }

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);

        return new EncodedPayload(
            text: $this->writer->write($normalized),
            notation: Notation::Toon,
            formatHint: $this->writer->formatHint(),
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
    }

    public function formatHint(): string
    {
        return $this->writer->formatHint();
    }
}
