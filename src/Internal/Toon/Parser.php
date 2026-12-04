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
    private const string DELIMITERS = ",\t|";

    /** @var list<Line> */
    private array $lines = [];

    private int $position = 0;

    /** Header spans that have consumed their first line and are still open. */
    private int $openSpans = 0;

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
        $this->openSpans = 0;

        $first = $this->peek();

        if ($first === null) {
            return JsonObject::fromPairs([]);
        }

        if ($first->depth !== 0) {
            throw new InvalidToon($first->number, 'the first line must not be indented');
        }

        $header = $this->header($first->content, $first->number);

        if ($header !== null && $header->key === null) {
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

        if ($header === null && Text::find($first->content, ':') === null && $this->nonBlankCount() === 1) {
            $this->take();

            return Text::value($first->content, $first->number);
        }

        $pairs = new Pairs($this->strict);
        $this->objectBody(0, $pairs);
        $this->expectEnd();

        return $pairs->toObject();
    }

    private function objectBody(int $depth, Pairs $pairs): void
    {
        while (($line = $this->peek()) !== null && $line->depth >= $depth) {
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

        if ($header !== null) {
            if ($header->key === null) {
                throw new InvalidToon(Text::lineOf($number), 'a keyless header is only valid at the root or as a list item');
            }

            return [$header->key, $this->headerValue($header, $number, $content)];
        }

        $colon = Text::find($text, ':');

        if ($colon === null) {
            throw new InvalidToon(Text::lineOf($number), 'expected "key: value"');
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

        if ($line === null || $line->depth < $content) {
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
        if ($header->keyed) {
            return $this->entries($header, $number, $content);
        }

        if ($header->fields !== null) {
            return $this->rows($header, $number, $content);
        }

        if ($header->rest !== '') {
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
            $spanned = false;

            while (($line = $this->peek()) !== null && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                if (!$line->isListItem()) {
                    break;
                }

                $this->take();
                $this->openSpans += $spanned ? 0 : 1;
                $spanned = true;
                $items[] = $this->item($line, $depth);
            }

            $this->openSpans -= $spanned ? 1 : 0;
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

        if ($header !== null && $header->key === null) {
            if ($header->fields !== null) {
                throw new InvalidToon($line->number, 'a keyless header with fields is only valid at the root');
            }

            return $this->headerValue($header, $line->number, $depth + 1);
        }

        if ($header === null && Text::find($rest, ':') === null) {
            return Text::value($rest, $line->number);
        }

        $pairs = new Pairs($this->strict);
        [$key, $value] = $this->field($rest, $line->number, $depth + 2);
        $pairs->add($key, $value, $line->number);
        $this->objectBody($depth + 1, $pairs);

        return $pairs->toObject();
    }

    /**
     * @return list<JsonObject>
     */
    private function rows(Header $header, int $number, int $content): array
    {
        \assert($header->fields !== null);
        $rows = [];
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $spanned = false;

            while (($line = $this->peek()) !== null && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                $colon = Text::find($line->content, ':');

                if ($colon !== null) {
                    $delimiter = Text::find($line->content, $header->delimiter);

                    if ($delimiter === null || $delimiter > $colon) {
                        break;
                    }
                }

                $this->take();
                $this->openSpans += $spanned ? 0 : 1;
                $spanned = true;
                $rows[] = $this->row($header->fields, Text::split($line->content, $header->delimiter), $line->number);
            }

            $this->openSpans -= $spanned ? 1 : 0;
        }

        $this->checkCount($header, \count($rows), $number);

        return $rows;
    }

    private function entries(Header $header, int $number, int $content): JsonObject
    {
        \assert($header->fields !== null);
        $pairs = new Pairs($this->strict);
        $count = 0;
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $spanned = false;

            while (($line = $this->peek()) !== null && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                $colon = Text::find($line->content, ':');

                if ($colon === null) {
                    throw new InvalidToon($line->number, 'an entry row needs "key: cells"');
                }

                $this->take();
                $this->openSpans += $spanned ? 0 : 1;
                $spanned = true;
                $rest = trim(substr($line->content, $colon + 1), ' ');
                $cells = $rest === '' ? [] : Text::split($rest, $header->delimiter);
                $pairs->add(Text::key(trim(substr($line->content, 0, $colon), ' '), $line->number), $this->row($header->fields, $cells, $line->number), $line->number);
                ++$count;
            }

            $this->openSpans -= $spanned ? 1 : 0;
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
            throw new InvalidToon(Text::lineOf($number), \sprintf('row has %d cells, the header declares %d', \count($cells), Field::leafCount($fields)));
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
            throw new InvalidToon(Text::lineOf($number), \sprintf('header declares %s, found %d', $header->length, $count));
        }
    }

    /**
     * Parses an array-header line (§5.2, §6), or returns null for any other line.
     */
    private function header(string $text, int $number): ?Header
    {
        $colon = Text::find($text, ':');
        $bracket = Text::find($text, '[');

        if ($colon === null || $bracket === null || $bracket > $colon) {
            return null;
        }

        $line = Text::lineOf($number);
        $keyToken = substr($text, 0, $bracket);

        if ($keyToken !== '' && \in_array(substr($keyToken, -1), [' ', "\t"], true)) {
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

        $rest = trim(substr($text, $at + 1), ' ');

        if ($fields !== null && $rest !== '') {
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
     * @param int<0, max> $at
     * @param int<0, max> $line
     *
     * @return list<Field>
     */
    private function fields(string $text, int &$at, string $delimiter, int $line): array
    {
        $fields = [];
        $seen = [];
        ++$at;

        while (true) {
            $stop = Text::find($text, self::DELIMITERS . '{}', $at);

            if ($stop === null) {
                throw new InvalidToon($line, 'unmatched "{" in a field list');
            }

            $char = $text[$stop];

            if ($char !== '{' && $char !== '}' && $char !== $delimiter) {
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
                $tail = Text::find($text, self::DELIMITERS . '{}', $at) ?? \strlen($text);

                if (trim(substr($text, $at, $tail - $at), ' ') !== '' || !\in_array($text[$tail] ?? '', ['}', $delimiter], true)) {
                    throw new InvalidToon($line, 'malformed field list');
                }

                $at = $tail;
                $char = $text[$tail];
            }

            $decoded = Text::key($name, $line);

            if (isset($seen[$decoded]) && $this->strict) {
                throw new InvalidToon($line, \sprintf('duplicate field "%s"', $decoded));
            }

            $seen[$decoded] = true;
            $fields[] = new Field($decoded, $children);
            ++$at;

            if ($char === '}') {
                return $fields;
            }
        }
    }

    private function peek(): ?Line
    {
        for ($i = $this->position, $count = \count($this->lines); $i < $count; ++$i) {
            if (!$this->lines[$i]->blank) {
                return $this->lines[$i];
            }
        }

        return null;
    }

    private function take(): void
    {
        while ($this->lines[$this->position]->blank) {
            if ($this->openSpans > 0 && $this->strict) {
                throw new InvalidToon($this->lines[$this->position]->number, 'blank line inside an array or table');
            }

            ++$this->position;
        }

        ++$this->position;
    }

    private function expectEnd(): void
    {
        $line = $this->peek();

        if ($line !== null) {
            throw new InvalidToon($line->number, 'unexpected content after the document\'s root value');
        }
    }

    private function nonBlankCount(): int
    {
        return \count(array_filter($this->lines, static fn(Line $line): bool => !$line->blank));
    }
}
