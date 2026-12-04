<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use HelgeSverre\Toon\DecodeOptions;
use HelgeSverre\Toon\Exceptions\DecodeException;
use HelgeSverre\Toon\SpecVersion;
use HelgeSverre\Toon\Toon;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * TOON v4.4 decoder over helgesverre/toon, for round-trip and conformance tests.
 *
 * The dependency decodes objects into PHP arrays, so an empty object comes back
 * as `[]` and an object whose keys are "0", "1", … as a list: those collapse here
 * too. Every other object becomes a JsonObject with string keys.
 *
 * @internal
 */
final readonly class ToonDecoder
{
    public function __construct(
        private bool $strict = true,
        private int $indent = 2,
    ) {}

    /**
     * @throws DecodeException
     */
    public function decode(string $toon): mixed
    {
        return self::fromLibrary(Toon::decode($toon, new DecodeOptions(indent: $this->indent, strict: $this->strict, version: SpecVersion::V4_4)));
    }

    private static function fromLibrary(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::fromLibrary(...), $value);
        }

        return JsonObject::fromArray(array_map(self::fromLibrary(...), $value));
    }
}
