<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

/**
 * A parsed array or keyed header (§6). The length stays a digit string:
 * a length too large for an int still forms a header whose count is unmet.
 *
 * @internal
 */
final readonly class Header
{
    /**
     * @param non-empty-string $length
     * @param list<Field>|null $fields
     */
    public function __construct(
        public ?string $key,
        public string $length,
        public bool $keyed,
        public string $delimiter,
        public ?array $fields,
        public string $rest,
    ) {}

    public function matches(int $count): bool
    {
        return (string) $count === $this->length;
    }
}
