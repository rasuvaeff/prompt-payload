<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\ByteSizeMetric;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(ByteSizeMetric::class)]
final class ByteSizeMetricTest
{
    public function countsBytesNotCharacters(): void
    {
        Assert::same((new ByteSizeMetric())->measure(''), 0);
        Assert::same((new ByteSizeMetric())->measure('Жa😀'), 7);
    }
}
