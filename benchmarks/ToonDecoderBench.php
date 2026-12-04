<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\ToonDecoder;
use Rasuvaeff\PromptPayload\ToonEncoder;
use Testo\Bench;

/**
 * Decoding the TOON table of the shared rows, against json_decode of their compact JSON.
 */
final class ToonDecoderBench
{
    #[Bench(callables: ['json_decode' => [self::class, 'nativeJsonDecode']], calls: 20, iterations: 10, tolerance: Tables::REPORT_ONLY)]
    public static function stringTable(): int
    {
        return \count((array) (new ToonDecoder())->decode(self::toon()));
    }

    public static function nativeJsonDecode(): int
    {
        return \count((array) json_decode((string) json_encode(Tables::strings()), associative: false, flags: JSON_THROW_ON_ERROR));
    }

    private static function toon(): string
    {
        static $toon = null;

        return $toon ??= (new ToonEncoder())->encode(Tables::strings())->text;
    }
}
