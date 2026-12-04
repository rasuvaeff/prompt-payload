<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Tests\Support;

use Rasuvaeff\PromptPayload\InvalidPayload;

final class Failure
{
    public static function of(callable $call): InvalidPayload
    {
        try {
            $call();
        } catch (InvalidPayload $failure) {
            return $failure;
        }

        throw new \LogicException('InvalidPayload was not thrown');
    }
}
