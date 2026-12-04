<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * Measures prompt text; the format selector keeps the smallest result.
 *
 * @api
 */
interface SizeMetric
{
    /**
     * @return int<0, max>
     */
    public function measure(string $text): int;
}
