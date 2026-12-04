<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * @api
 */
final readonly class ByteSizeMetric implements SizeMetric
{
    #[\Override]
    public function measure(string $text): int
    {
        return \strlen($text);
    }
}
