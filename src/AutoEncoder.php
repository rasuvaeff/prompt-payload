<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\CsvWriter;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;
use Rasuvaeff\PromptPayload\Internal\ToonWriter;

/**
 * Encodes the payload in every notation that can hold it and keeps the one
 * whose format hint and block together measure smallest. Compact JSON and
 * TOON take any supported value, CSV only a table of strings, so a valid
 * payload always has a result. On a tie: compact JSON, then TOON, then CSV.
 *
 * @api
 */
final readonly class AutoEncoder implements PayloadEncoder
{
    private SizeMetric $metric;

    private ToonWriter $toon;

    /**
     * @param int $toonIndent spaces per TOON nesting level, 1 to 16
     *
     * @throws \InvalidArgumentException on a TOON indent outside 1..16
     */
    public function __construct(
        ?SizeMetric $metric = null,
        ToonDelimiter $toonDelimiter = ToonDelimiter::Comma,
        int $toonIndent = 2,
    ) {
        $this->metric = $metric ?? new ByteSizeMetric();
        $this->toon = new ToonWriter($toonDelimiter, $toonIndent);
    }

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);
        $json = CompactJsonWriter::write($normalized);
        $best = new EncodedPayload(text: $json, notation: Notation::CompactJson, formatHint: '', compactJsonBytes: \strlen($json));
        $bestSize = $this->size($best);

        $toon = new EncodedPayload(
            text: $this->toon->write($normalized),
            notation: Notation::Toon,
            formatHint: $this->toon->formatHint(),
            compactJsonBytes: \strlen($json),
        );

        $toonSize = $this->size($toon);

        if ($toonSize < $bestSize) {
            $best = $toon;
            $bestSize = $toonSize;
        }

        $csv = CsvWriter::render($normalized);

        if ($csv instanceof InvalidPayload) {
            return $best;
        }

        $csv = new EncodedPayload(text: $csv, notation: Notation::Csv, formatHint: CsvEncoder::FORMAT_HINT, compactJsonBytes: \strlen($json));

        return $this->size($csv) < $bestSize ? $csv : $best;
    }

    /**
     * The format hint goes into the prompt on its own line before the block,
     * so it is measured with them.
     *
     * @return int<0, max>
     */
    private function size(EncodedPayload $payload): int
    {
        return $this->metric->measure($payload->formatHint === '' ? $payload->text : $payload->formatHint . "\n" . $payload->text);
    }
}
