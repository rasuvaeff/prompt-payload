<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Benchmarks;

use Rasuvaeff\PromptPayload\CsvEncoder;

final class Tables
{
    /** Timing is reported, not gated: shared CI runners are too noisy for a threshold. */
    public const float REPORT_ONLY = 1_000_000.0;

    /**
     * 500 rows of six string columns, Cyrillic text included.
     *
     * @return list<array<string, string>>
     */
    public static function strings(): array
    {
        static $rows = null;

        if ($rows === null) {
            $rows = [];

            for ($index = 0; $index < 500; ++$index) {
                $rows[] = [
                    'id' => (string) $index,
                    'author' => 'user' . ($index % 37),
                    'created' => \sprintf('2026-12-%02d 10:%02d', 1 + $index % 28, $index % 60),
                    'title' => 'Матч ' . $index . ', "вечер"',
                    'text' => str_repeat('Сообщение болельщика номер ' . $index . '. ', 3),
                    'status' => $index % 3 === 0 ? 'visible' : 'hidden',
                ];
            }
        }

        return $rows;
    }

    public static function explicitCsv(): int
    {
        return (new CsvEncoder())->encode(self::strings())->bytes;
    }

    /**
     * The native floor every encoder pays at least: json_encode() of the same rows.
     */
    public static function nativeJson(): int
    {
        return \strlen(json_encode(self::strings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
