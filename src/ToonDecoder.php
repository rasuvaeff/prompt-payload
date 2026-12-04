<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

use Rasuvaeff\PromptPayload\Internal\Toon\Parser;

/**
 * TOON v4.4 decoder (toon-spec: 4.4). Objects decode to JsonObject, arrays to
 * lists, so `{}` and `[]`, and `{"0": x}` and `[x]`, stay apart.
 *
 * Numbers: a token without fraction or exponent that fits a PHP int becomes an
 * int; every other number, including integers out of int range, becomes a float.
 *
 * @api
 */
final readonly class ToonDecoder
{
    /**
     * @param int $indent spaces per indentation level, at least 1
     *
     * @throws \InvalidArgumentException on an indent below 1
     */
    public function __construct(
        private bool $strict = true,
        private int $indent = 2,
    ) {
        if ($indent < 1) {
            throw new \InvalidArgumentException(\sprintf('Indent must be positive, got %d', $indent));
        }
    }

    /**
     * @throws InvalidToon
     */
    public function decode(string $toon): mixed
    {
        return (new Parser($this->strict, $this->indent))->parse($toon);
    }

    /**
     * Problems a validator reports (§13.3): trailing spaces on any line, then
     * the first decode error. An empty list means the document is valid.
     *
     * @return list<InvalidToon>
     */
    public function validate(string $toon): array
    {
        $problems = [];

        foreach (explode("\n", $toon) as $index => $line) {
            if (str_ends_with(rtrim($line, "\r"), ' ')) {
                $problems[] = new InvalidToon($index + 1, 'trailing spaces');
            }
        }

        try {
            $this->decode($toon);
        } catch (InvalidToon $error) {
            $problems[] = $error;
        }

        return $problems;
    }
}
