<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\MarkdownTableWriter;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;

/**
 * A GitHub-flavored Markdown table for a table of strings: a non-empty list of
 * non-empty objects with the same columns in the same order and only string
 * values. Written compactly (`|a|b|`, delimiter row `|-|-|`), cells verbatim
 * except `\` and `|`, which get a backslash. Line breaks, control characters
 * and leading or trailing whitespace are refused, since a table would lose them.
 *
 * @api
 */
final readonly class MarkdownTableEncoder implements PayloadEncoder
{
    public const string FORMAT_HINT = 'Markdown table: the first row is the header, every value is a string, \| is a literal pipe and \\\\ a literal backslash.';

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);
        $text = MarkdownTableWriter::render($normalized);

        if ($text instanceof InvalidPayload) {
            throw $text;
        }

        return new EncodedPayload(
            text: $text,
            notation: Notation::MarkdownTable,
            formatHint: self::FORMAT_HINT,
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
    }
}
