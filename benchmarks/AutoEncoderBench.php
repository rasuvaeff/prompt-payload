<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\AutoEncoder;
use Testo\Bench;

/**
 * The price of trying every notation: Auto picks CSV for this table, so it is
 * compared with encoding to CSV directly.
 */
final class AutoEncoderBench
{
    #[Bench(callables: ['explicit CSV' => [Tables::class, 'explicitCsv']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return (new AutoEncoder())->encode(Tables::strings())->bytes;
    }
}
