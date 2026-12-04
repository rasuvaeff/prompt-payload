<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\CsvEncoder;
use Testo\Bench;

/**
 * The CSV encoder also writes the compact JSON baseline, so it walks the rows twice.
 */
final class CsvEncoderBench
{
    #[Bench(callables: ['json_encode' => [Tables::class, 'nativeJson']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return (new CsvEncoder())->encode(Tables::strings())->bytes;
    }
}
