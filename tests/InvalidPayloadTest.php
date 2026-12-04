<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests;

use Rasuvaeff\PromptPayload\InvalidPayload;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(InvalidPayload::class)]
final class InvalidPayloadTest
{
    public function carriesPathAndReason(): void
    {
        $failure = new InvalidPayload('$.rows[2].name', 'a CSV cell must be a string, int given');

        Assert::same($failure->path, '$.rows[2].name');
        Assert::same($failure->reason, 'a CSV cell must be a string, int given');
        Assert::same($failure->getMessage(), 'Invalid payload at $.rows[2].name: a CSV cell must be a string, int given');
        Assert::instanceOf($failure, \InvalidArgumentException::class);
    }
}
