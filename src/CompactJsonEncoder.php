<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;

/**
 * Compact JSON without escaped Unicode or slashes; the baseline every other
 * notation is compared with. Number output does not depend on serialize_precision.
 *
 * @api
 */
final readonly class CompactJsonEncoder implements PayloadEncoder
{
    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $text = CompactJsonWriter::write(PayloadNormalizer::normalize($payload));

        return new EncodedPayload(
            text: $text,
            notation: Notation::CompactJson,
            formatHint: '',
            compactJsonBytes: \strlen($text),
        );
    }
}
