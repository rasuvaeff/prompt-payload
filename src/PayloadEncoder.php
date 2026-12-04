<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * @api
 */
interface PayloadEncoder
{
    /**
     * @throws InvalidPayload when the value is outside the supported data model
     *                        or the notation cannot represent it
     */
    public function encode(mixed $payload): EncodedPayload;
}
