<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\CompactJsonEncoder;
use Testo\Bench;

final class CompactJsonEncoderBench
{
    #[Bench(callables: ['json_encode' => [Tables::class, 'nativeJson']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return (new CompactJsonEncoder())->encode(Tables::strings())->bytes;
    }
}
