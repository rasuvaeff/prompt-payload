<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * A JSON object: string keys in insertion order, including "0", "" and keys
 * a PHP array would turn into integers. Values are validated by the encoder.
 *
 * @api
 *
 * @implements \IteratorAggregate<string, mixed>
 */
final readonly class JsonObject implements \IteratorAggregate, \Countable
{
    /**
     * @param list<array{string, mixed}> $pairs
     */
    private function __construct(
        private array $pairs,
    ) {}

    /**
     * @param list<array{string, mixed}> $pairs
     *
     * @throws \InvalidArgumentException on a duplicate key
     */
    public static function fromPairs(array $pairs): self
    {
        $seen = [];

        foreach ($pairs as [$key]) {
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException(\sprintf('Duplicate key "%s"', $key));
            }

            $seen[$key] = true;
        }

        return new self($pairs);
    }

    /**
     * Integer keys of the array become their decimal strings.
     *
     * @param array<array-key, mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $pairs = [];

        foreach (array_keys($values) as $key) {
            $pairs[] = [(string) $key, $values[$key]];
        }

        return new self($pairs);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(static fn(array $pair): string => $pair[0], $this->pairs);
    }

    /**
     * @return list<array{string, mixed}>
     */
    public function pairs(): array
    {
        return $this->pairs;
    }

    public function has(string $key): bool
    {
        foreach ($this->pairs as $pair) {
            if ($pair[0] === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * The value under the key; a linear scan of the pairs.
     *
     * @throws \OutOfBoundsException when the key is absent
     */
    public function get(string $key): mixed
    {
        foreach ($this->pairs as $pair) {
            if ($pair[0] === $key) {
                return $pair[1];
            }
        }

        throw new \OutOfBoundsException(\sprintf('No key "%s"', $key));
    }

    /**
     * A plain PHP array, nested JsonObjects included. Lossy the PHP way: an
     * empty object becomes `[]` and keys like "0" become integers.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return array_combine(
            array_map(static fn(array $pair): string => $pair[0], $this->pairs),
            array_map(static fn(array $pair): mixed => self::plain($pair[1]), $this->pairs),
        );
    }

    #[\Override]
    public function count(): int
    {
        return \count($this->pairs);
    }

    /**
     * @return \Generator<string, mixed>
     */
    #[\Override]
    public function getIterator(): \Generator
    {
        foreach ($this->pairs as $pair) {
            yield $pair[0] => $pair[1];
        }
    }

    private static function plain(mixed $value): mixed
    {
        if ($value instanceof self) {
            return $value->toArray();
        }

        return \is_array($value) ? array_map(self::plain(...), $value) : $value;
    }
}
