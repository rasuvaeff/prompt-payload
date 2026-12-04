<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

use Rasuvaeff\PromptPayload\InvalidToon;

/**
 * Cursor over the prepared lines of a document (§12), in the order the spec
 * prescribes: byte-order mark, CR, trailing spaces, comment lines, blank
 * lines; then indentation to depth. Lines are prepared one at a time, so a
 * large document is never held as a second copy.
 *
 * @internal
 */
final class Lines
{
    private int $offset = 0;

    private int $number = 0;

    private readonly string $document;

    private readonly int $length;

    public function __construct(
        string $document,
        private readonly int $indent,
        private readonly bool $strict,
    ) {
        $this->document = str_starts_with($document, "\u{FEFF}") ? substr($document, 3) : $document;
        $this->length = \strlen($this->document);
    }

    /**
     * The next line that is not a comment, blank ones included; null at the end.
     */
    public function next(): ?Line
    {
        while ($this->offset <= $this->length) {
            $end = strpos($this->document, "\n", $this->offset);
            $end = $end === false ? $this->length : $end;
            $raw = substr($this->document, $this->offset, $end - $this->offset);
            $this->offset = $end + 1;
            ++$this->number;

            if (preg_match('//u', $raw) !== 1) {
                throw new InvalidToon($this->number, 'ill-formed UTF-8');
            }

            if (str_ends_with($raw, "\r")) {
                $raw = substr($raw, 0, -1);
            }

            $raw = rtrim($raw, ' ');
            $content = ltrim($raw, " \t");
            $indentation = substr($raw, 0, \strlen($raw) - \strlen($content));

            if ($content !== '' && $content[0] === '#' && !str_contains($indentation, "\t")) {
                continue;
            }

            if ($content !== '') {
                return new Line($this->number, $this->depth($indentation), $content, blank: false);
            }

            if ($raw !== '' && $this->strict) {
                throw new InvalidToon($this->number, 'a line of only whitespace must not contain a tab');
            }

            return new Line($this->number, 0, '', blank: true);
        }

        return null;
    }

    private function depth(string $indentation): int
    {
        $spaces = substr_count($indentation, ' ');
        $tabs = \strlen($indentation) - $spaces;

        if (!$this->strict) {
            return $tabs + intdiv($spaces, $this->indent);
        }

        if ($tabs > 0) {
            throw new InvalidToon($this->number, 'indentation must not contain tabs');
        }

        if ($spaces % $this->indent !== 0) {
            throw new InvalidToon($this->number, \sprintf('indentation of %d spaces is not a multiple of %d', $spaces, $this->indent));
        }

        return intdiv($spaces, $this->indent);
    }
}
