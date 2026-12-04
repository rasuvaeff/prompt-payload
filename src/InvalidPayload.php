<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * @api
 */
final class InvalidPayload extends \InvalidArgumentException
{
    /**
     * @param non-empty-string $path JSON path of the offending value, `$` for the root
     */
    public function __construct(
        public readonly string $path,
        public readonly string $reason,
    ) {
        parent::__construct(\sprintf('Invalid payload at %s: %s', $path, $reason));
    }
}
