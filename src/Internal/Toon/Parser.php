<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

use Rasuvaeff\PromptPayload\InvalidToon;
use Rasuvaeff\PromptPayload\JsonObject;

/**
 * Recursive-descent TOON v4.4 decoder over prepared lines. Objects become
 * JsonObject, arrays lists, so `{}` and `[]` stay apart.
 *
 * @internal
 *
 * @psalm-type Json = JsonObject|list<mixed>|string|int|float|bool|null
 */
final class Parser
{
    private const string FIELD_STOPS = ",\t|{}";

    /** @var list<Line> */
    private array $lines = [];

    private int $position = 0;

    /** Whether the line being consumed lies inside a header span (§12). */
    private bool $inSpan = false;

    public function __construct(
        private readonly bool $strict,
        private readonly int $indent,
    ) {}

    /**
     * @return Json
     */
    public function parse(string $document): JsonObject|array|string|int|float|bool|null
    {
        $this->lines = Lines::prepare($document, $this->indent, $this->strict);
        $this->position = 0;
        $this->inSpan = false;

        $first = $this->peek();

        if (!$first instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line) {
            return JsonObject::fromPairs([]);
        }

        if ($first->depth !== 0) {
            throw new InvalidToon($first->number, 'the first line must not be indented');
        }

        $header = $this->header($first->content, $first->number);

        if ($header instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Header && $header->key === null) {
            $this->take();
            $value = $this->headerValue($header, $first->number, 1);
            $this->expectEnd();

            return $value;
        }

        if ($first->content === '[]') {
            $this->take();
            $this->expectEnd();

            return [];
        }

        if (!$header instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Header && Text::find($first->content, ':', 0) === null && $this->nonBlankCount() === 1) {
            return Text::value($first->content, $first->number);
        }

        $pairs = new Pairs($this->strict);
        $this->objectBody(0, $pairs);

        return $pairs->toObject();
    }

    private function objectBody(int $depth, Pairs $pairs): void
    {
        while (($line = $this->peek()) instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line && $line->depth >= $depth) {
            if ($line->depth > $depth) {
                throw new InvalidToon($line->number, 'line is indented deeper than its scope');
            }

            $this->take();
            [$key, $value] = $this->field($line->content, $line->number, $depth + 1);
            $pairs->add($key, $value, $line->number);
        }
    }

    /**
     * A field in object-field position; its scope's content stands at $content.
     *
     * @return array{string, Json}
     */
    private function field(string $text, int $number, int $content): array
    {
        $header = $this->header($text, $number);

        if ($header instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Header) {
            if ($header->key === null) {
                throw new InvalidToon($number, 'a keyless header is only valid at the root or as a list item');
            }

            return [$header->key, $this->headerValue($header, $number, $content)];
        }

        $colon = Text::find($text, ':', 0);

        if ($colon === null) {
            throw new InvalidToon($number, 'expected "key: value"');
        }

        $key = Text::key(trim(substr($text, 0, $colon), ' '), $number);
        $rest = trim(substr($text, $colon + 1), ' ');

        return [$key, match ($rest) {
            '' => $this->nestedObject($content),
            '[]' => [],
            default => Text::value($rest, $number),
        }];
    }

    private function nestedObject(int $content): JsonObject
    {
        $pairs = new Pairs($this->strict);
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $this->objectBody($depth, $pairs);
        }

        return $pairs->toObject();
    }

    /**
     * Content depth of a nested scope whose content should stand at $content,
     * or null when no line belongs to it. A deeper first line is a depth jump.
     */
    private function openScope(int $content): ?int
    {
        $line = $this->peek();

        if (!$line instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line || $line->depth < $content) {
            return null;
        }

        if ($line->depth > $content && $this->strict) {
            throw new InvalidToon($line->number, 'indentation jumps more than one level');
        }

        return $line->depth;
    }

    /**
     * @return JsonObject|list<mixed>
     */
    private function headerValue(Header $header, int $number, int $content): JsonObject|array
    {
        if ($header->fields !== null) {
            return $header->keyed ? $this->entries($header, $header->fields, $number, $content) : $this->rows($header, $header->fields, $number, $content);
        }

        if (trim($header->rest, ' ') !== '') {
            $values = array_map(static fn(string $token): mixed => Text::value($token, $number), Text::split($header->rest, $header->delimiter));
            $this->checkCount($header, \count($values), $number);

            return $values;
        }

        return $this->items($header, $number, $content);
    }

    /**
     * @return list<mixed>
     */
    private function items(Header $header, int $number, int $content): array
    {
        $items = [];
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $outer = $this->inSpan;

            while (($line = $this->peek()) instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                if (!$line->isListItem()) {
                    break;
                }

                $this->take();
                $this->inSpan = true;
                $items[] = $this->item($line, $depth);
            }

            $this->inSpan = $outer;
        }

        $this->checkCount($header, \count($items), $number);

        return $items;
    }

    /**
     * @return Json
     */
    private function item(Line $line, int $depth): JsonObject|array|string|int|float|bool|null
    {
        if ($line->content === '-') {
            return JsonObject::fromPairs([]);
        }

        $rest = $line->listItemRest();

        if ($rest === '[]') {
            return [];
        }

        $header = $this->header($rest, $line->number);

        if ($header instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Header && $header->key === null) {
            if ($header->fields !== null) {
                throw new InvalidToon($line->number, 'a keyless header with fields is only valid at the root');
            }

            return $this->headerValue($header, $line->number, $depth + 1);
        }

        if (!$header instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Header && Text::find($rest, ':', 0) === null) {
            return Text::value($rest, $line->number);
        }

        $pairs = new Pairs($this->strict);
        [$key, $value] = $this->field($rest, $line->number, $depth + 2);
        $pairs->add($key, $value, $line->number);
        $this->objectBody($depth + 1, $pairs);

        return $pairs->toObject();
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<JsonObject>
     */
    private function rows(Header $header, array $fields, int $number, int $content): array
    {
        $rows = [];
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $outer = $this->inSpan;

            while (($line = $this->peek()) instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                $first = Text::find($line->content, ':' . $header->delimiter, 0);

                if ($first !== null && $line->content[$first] === ':') {
                    break;
                }

                $this->take();
                $this->inSpan = true;
                $rows[] = $this->row($fields, Text::split($line->content, $header->delimiter), $line->number);
            }

            $this->inSpan = $outer;
        }

        $this->checkCount($header, \count($rows), $number);

        return $rows;
    }

    /**
     * @param list<Field> $fields
     */
    private function entries(Header $header, array $fields, int $number, int $content): JsonObject
    {
        $pairs = new Pairs($this->strict);
        $count = 0;
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $outer = $this->inSpan;

            while (($line = $this->peek()) instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                $colon = Text::find($line->content, ':', 0);

                if ($colon === null) {
                    throw new InvalidToon($line->number, 'an entry row needs "key: cells"');
                }

                $this->take();
                $this->inSpan = true;
                $rest = substr($line->content, $colon + 1);
                $cells = $rest === '' ? [] : Text::split($rest, $header->delimiter);
                $pairs->add(Text::key(trim(substr($line->content, 0, $colon), ' '), $line->number), $this->row($fields, $cells, $line->number), $line->number);
                ++$count;
            }

            $this->inSpan = $outer;
        }

        $this->checkCount($header, $count, $number);

        return $pairs->toObject();
    }

    /**
     * @param list<Field> $fields
     * @param list<string> $cells
     */
    private function row(array $fields, array $cells, int $number): JsonObject
    {
        if (\count($cells) !== Field::leafCount($fields)) {
            throw new InvalidToon($number, \sprintf('row has %d cells, the header declares %d', \count($cells), Field::leafCount($fields)));
        }

        $values = array_map(static fn(string $cell): mixed => Text::value($cell, $number), $cells);

        return $this->materialize($fields, $values, $number);
    }

    /**
     * @param list<Field> $fields
     * @param list<mixed> $values consumed from the front
     */
    private function materialize(array $fields, array &$values, int $number): JsonObject
    {
        $pairs = new Pairs($this->strict);

        foreach ($fields as $field) {
            $pairs->add($field->name, $field->children === null ? array_shift($values) : $this->materialize($field->children, $values, $number), $number);
        }

        return $pairs->toObject();
    }

    private function checkCount(Header $header, int $count, int $number): void
    {
        if ($this->strict && !$header->matches($count)) {
            throw new InvalidToon($number, \sprintf('header declares %s, found %d', $header->length, $count));
        }
    }

    /**
     * Parses an array-header line (§5.2, §6), or returns null for any other line.
     */
    private function header(string $text, int $number): ?Header
    {
        $bracket = Text::find($text, ':[', 0);

        if ($bracket === null || $text[$bracket] !== '[' || Text::find($text, ':', $bracket) === null) {
            return null;
        }

        $line = $number;
        $keyToken = substr($text, 0, $bracket);

        if ($keyToken !== '' && \in_array(substr($keyToken, -1), [' ', "\t"], strict: true)) {
            throw new InvalidToon($line, 'whitespace before a bracket segment');
        }

        if (preg_match('/\G(0|[1-9][0-9]*)(:?)([\t|]?)\]/', $text, $match, 0, $bracket + 1) !== 1) {
            throw new InvalidToon($line, 'malformed bracket segment');
        }

        /** @var non-empty-string $length */
        $length = $match[1];
        $keyed = $match[2] === ':';
        $delimiter = $match[3] === '' ? ',' : $match[3];
        $at = $bracket + 1 + \strlen($match[0]);
        $fields = null;

        if (($text[$at] ?? '') === '{') {
            $fields = $this->fields($text, $at, $delimiter, $line);
        }

        if (($text[$at] ?? '') !== ':') {
            throw new InvalidToon($line, 'expected ":" after the header');
        }

        if ($keyed && $fields === null) {
            throw new InvalidToon($line, 'a keyed header needs a field list');
        }

        $rest = substr($text, $at + 1);

        if ($fields !== null && trim($rest, ' ') !== '') {
            throw new InvalidToon($line, 'a header with fields carries no inline values');
        }

        return new Header(
            key: $keyToken === '' ? null : Text::key($keyToken, $line),
            length: $length,
            keyed: $keyed,
            delimiter: $delimiter,
            fields: $fields,
            rest: $rest,
        );
    }

    /**
     * A field list starting at the `{` at $at; leaves $at after its `}`.
     *
     *
     * @return list<Field>
     */
    private function fields(string $text, int &$at, string $delimiter, int $line): array
    {
        $fields = [];
        $names = [];
        ++$at;

        while (true) {
            $stop = Text::find($text, self::FIELD_STOPS, $at);

            if ($stop === null) {
                throw new InvalidToon($line, 'unmatched "{" in a field list');
            }

            $char = $text[$stop];

            if (!in_array($char, ['{', '}', $delimiter], strict: true)) {
                throw new InvalidToon($line, 'a field list uses a delimiter other than the header\'s');
            }

            $token = substr($text, $at, $stop - $at);
            $name = trim($token, ' ');

            if ($name === '') {
                throw new InvalidToon($line, 'empty field name');
            }

            $children = null;
            $at = $stop;

            if ($char === '{') {
                if ($token !== rtrim($token, " \t")) {
                    throw new InvalidToon($line, 'whitespace before a nested field group');
                }

                $children = $this->fields($text, $at, $delimiter, $line);
                $tail = Text::find($text, self::FIELD_STOPS, $at) ?? \strlen($text);

                if (trim(substr($text, $at, $tail - $at), ' ') !== '' || !\in_array($text[$tail] ?? '', ['}', $delimiter], strict: true)) {
                    throw new InvalidToon($line, 'malformed field list');
                }

                $at = $tail;
                $char = $text[$tail];
            }

            $decoded = Text::key($name, $line);

            if ($this->strict && \in_array($decoded, $names, strict: true)) {
                throw new InvalidToon($line, \sprintf('duplicate field "%s"', $decoded));
            }

            $names[] = $decoded;
            $fields[] = new Field($decoded, $children);
            ++$at;

            if ($char === '}') {
                return $fields;
            }
        }
    }

    private function peek(): ?Line
    {
        for ($i = $this->position; isset($this->lines[$i]); ++$i) {
            if (!$this->lines[$i]->blank) {
                return $this->lines[$i];
            }
        }

        return null;
    }

    private function take(): void
    {
        while ($this->lines[$this->position]->blank) {
            if ($this->inSpan && $this->strict) {
                throw new InvalidToon($this->lines[$this->position]->number, 'blank line inside an array or table');
            }

            ++$this->position;
        }

        ++$this->position;
    }

    private function expectEnd(): void
    {
        $line = $this->peek();

        if ($line instanceof \Rasuvaeff\PromptPayload\Internal\Toon\Line) {
            throw new InvalidToon($line->number, 'unexpected content after the document\'s root value');
        }
    }

    private function nonBlankCount(): int
    {
        return \count(array_filter($this->lines, static fn(Line $line): bool => !$line->blank));
    }
}
