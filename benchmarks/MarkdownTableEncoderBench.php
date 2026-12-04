<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\MarkdownTableEncoder;
use Testo\Bench;

/**
 * The Markdown table encoder also writes the compact JSON baseline, so it walks
 * the rows twice. Cells are trimmed: a table cannot keep edge whitespace.
 */
final class MarkdownTableEncoderBench
{
    #[Bench(callables: ['json_encode' => [Tables::class, 'nativeJson']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return (new MarkdownTableEncoder())->encode(self::rows())->bytes;
    }

    /**
     * @return list<array<string, string>>
     */
    public static function rows(): array
    {
        static $rows = null;

        return $rows ??= array_map(static fn(array $row): array => array_map(trim(...), $row), Tables::strings());
    }
}
