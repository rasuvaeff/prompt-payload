<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

/**
 * One prepared line (§12): comment lines are already removed, trailing
 * spaces stripped. A blank line keeps its number for the header-span check.
 *
 * @internal
 */
final readonly class Line
{
    /**
     * @param positive-int $number 1-based line of the document
     */
    public function __construct(
        public int $number,
        public int $depth,
        public string $content,
        public bool $blank,
    ) {}

    public function isListItem(): bool
    {
        return $this->content === '-' || str_starts_with($this->content, '- ');
    }

    /**
     * The text after the list-item marker and its spaces.
     */
    public function listItemRest(): string
    {
        return ltrim(substr($this->content, 1), ' ');
    }
}
