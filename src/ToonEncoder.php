<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use HelgeSverre\Toon\EncodeOptions;
use HelgeSverre\Toon\SpecVersion;
use HelgeSverre\Toon\Toon;
use Rasuvaeff\PromptPayload\Internal\CompactJsonWriter;
use Rasuvaeff\PromptPayload\Internal\PayloadNormalizer;

/**
 * TOON, spec v4.4 (helgesverre/toon, always in V4_4 mode). Integral floats are
 * written as integers and -0.0 as 0; tables put each row's fields in header order.
 *
 * @api
 */
final readonly class ToonEncoder implements PayloadEncoder
{
    private const string HINT = 'TOON (indentation-based JSON): `key: value` pairs, `name[N]: a%1$sb` is a list of N values, `name[N]{f%1$sg}:` is a table of N rows with fields f and g, one %2$s-separated row per line.';

    /**
     * @param int $indent spaces per nesting level, 1 to 16
     */
    public function __construct(
        private ToonDelimiter $delimiter = ToonDelimiter::Comma,
        private int $indent = 2,
    ) {
        if ($indent < 1 || $indent > 16) {
            throw new \InvalidArgumentException('TOON indent must be between 1 and 16 spaces');
        }
    }

    #[\Override]
    public function encode(mixed $payload): EncodedPayload
    {
        $normalized = PayloadNormalizer::normalize($payload);
        $options = new EncodeOptions(indent: $this->indent, delimiter: $this->delimiter->value, version: SpecVersion::V4_4);

        return new EncodedPayload(
            text: Toon::encode(self::toLibrary($normalized), $options),
            notation: Notation::Toon,
            formatHint: $this->formatHint(),
            compactJsonBytes: \strlen(CompactJsonWriter::write($normalized)),
        );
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
