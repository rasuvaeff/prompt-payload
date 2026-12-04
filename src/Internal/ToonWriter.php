<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use HelgeSverre\Toon\EncodeOptions;
use HelgeSverre\Toon\SpecVersion;
use HelgeSverre\Toon\Toon;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\ToonDelimiter;

/**
 * Writes a normalized payload as TOON v4.4 through helgesverre/toon.
 *
 * @internal
 */
final readonly class ToonWriter
{
    private const string HINT = 'TOON (indentation-based JSON): `key: value` pairs, `name[N]: a%1$sb` is a list of N values, `name[N]{f%1$sg}:` is a table of N rows with fields f and g, one %2$s-separated row per line.';

    private EncodeOptions $options;

    /**
     * @param int $indent spaces per nesting level, 1 to 16
     */
    public function __construct(
        private ToonDelimiter $delimiter,
        int $indent,
    ) {
        if ($indent < 1 || $indent > 16) {
            throw new \InvalidArgumentException('TOON indent must be between 1 and 16 spaces');
        }

        $this->options = new EncodeOptions(indent: $indent, delimiter: $delimiter->value, version: SpecVersion::V4_4);
    }

    public function write(mixed $normalized): string
    {
        return Toon::encode(self::toLibrary($normalized), $this->options);
    }

    public function formatHint(): string
    {
        return \sprintf(self::HINT, $this->delimiter->value, $this->delimiter->describe());
    }

    /**
     * The library reads objects through their public properties, so a JsonObject
     * handed over as is would be written as `{}`. The array cast keeps "0", ""
     * and NUL-led keys, which property assignment cannot.
     */
    private static function toLibrary(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::toLibrary(...), $value);
        }

        if ($value instanceof JsonObject) {
            return (object) array_combine(
                $value->keys(),
                array_map(static fn(array $pair): mixed => self::toLibrary($pair[1]), $value->pairs()),
            );
        }

        return $value;
    }
}
