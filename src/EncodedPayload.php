<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload;

/**
 * An encoded block with its size, compared with the compact JSON of the same value.
 *
 * @api
 */
final readonly class EncodedPayload
{
    /**
     * Bytes of `text` alone, without the format hint.
     *
     * @var int<0, max>
     */
    public int $bytes;

    /**
     * Physical lines of `text`; CRLF is one break, a final break adds no line.
     *
     * @var int<0, max>
     */
    public int $lines;

    /**
     * `100 * (bytes / compactJsonBytes - 1)`: negative when smaller than compact JSON.
     */
    public float $vsCompactJsonPercent;

    /**
     * @param string $formatHint short explanation of the notation for the prompt, placed before the block
     * @param int $compactJsonBytes bytes of the compact JSON of the same value, at least 1
     */
    public function __construct(
        public string $text,
        public Notation $notation,
        public string $formatHint,
        public int $compactJsonBytes,
    ) {
        if ($compactJsonBytes < 1) {
            throw new \InvalidArgumentException('Compact JSON size must be positive');
        }

        $this->bytes = \strlen($text);
        $this->lines = $this->countLines($text);
        $this->vsCompactJsonPercent = 100.0 * ((float) $this->bytes / (float) $compactJsonBytes - 1.0);
    }

    /**
     * @return int<0, max>
     */
    private function countLines(string $text): int
    {
        if ($text === '') {
            return 0;
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $text = str_ends_with($text, "\n") ? substr($text, 0, -1) : $text;

        return \count(explode("\n", $text));
    }
}
