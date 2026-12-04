<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\ToonEncoder;
use Testo\Bench;

/**
 * Normalization, conversion to stdClass for the library, the library's own
 * encode, and the compact JSON baseline.
 */
final class ToonEncoderBench
{
    #[Bench(callables: ['json_encode' => [Tables::class, 'nativeJson']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return (new ToonEncoder())->encode(Tables::strings())->bytes;
    }
}
