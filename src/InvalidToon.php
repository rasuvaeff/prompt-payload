<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * A TOON document that does not decode: malformed syntax, a count or width
 * mismatch, a duplicate key or an indentation error (spec v4.4, §14).
 *
 * @api
 */
final class InvalidToon extends \InvalidArgumentException
{
    /**
     * @param int<0, max> $toonLine 1-based line of the document, 0 when the error is not tied to one line
     */
    public function __construct(
        public readonly int $toonLine,
        public readonly string $reason,
    ) {
        parent::__construct($toonLine === 0 ? \sprintf('Invalid TOON: %s', $reason) : \sprintf('Invalid TOON at line %d: %s', $toonLine, $reason));
    }
}
