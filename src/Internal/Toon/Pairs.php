<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Sibling keys of one decoded object (§14.3). Non-strict: last write wins,
 * the key keeps the position of its first occurrence (§14.4).
 *
 * @internal
 */
final class Pairs
{
    /** @var array<int, array{string, mixed}> */
    private array $pairs = [];

    /** @var array<string, int> */
    private array $index = [];

    public function __construct(
        private readonly bool $strict,
    ) {}

    public function add(string $key, mixed $value, int $line): void
    {
        $at = $this->index[$key] ?? null;

        if ($at === null) {
            $this->index[$key] = \count($this->pairs);
            $this->pairs[] = [$key, $value];

            return;
        }

        if ($this->strict) {
            throw new InvalidToon(Text::lineOf($line), \sprintf('duplicate key "%s"', $key));
        }

        $this->pairs[$at] = [$key, $value];
    }

    public function toObject(): JsonObject
    {
        return JsonObject::fromPairs(array_values($this->pairs));
    }
}
