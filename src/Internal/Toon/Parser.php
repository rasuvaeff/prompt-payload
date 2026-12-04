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
    /** The nesting the encoders accept (PayloadNormalizer::MAX_DEPTH). */
    private const int MAX_DEPTH = 512;

    private const string FIELD_STOPS = ",\t|{}";

    private Lines $cursor;

    /** The next non-blank line, once peeked. */
    private ?Line $ahead = null;

    /** Number of the first blank line skipped on the way to $ahead. */
    private ?int $blank = null;

    private bool $ended = false;

    /** Containers open around the value being read. */
    private int $level = 0;

    /** Whether the line being consumed lies inside a header span (§12). */
    private bool $inSpan = false;

    public function __construct(
        private readonly bool $strict,
        private readonly int $indent,
    ) {
        $this->cursor = new Lines('', $indent, $strict);
    }

    /**
     * @return Json
     */
    public function parse(string $document): JsonObject|array|string|int|float|bool|null
    {
        $this->cursor = new Lines($document, $this->indent, $this->strict);
        $this->ahead = null;
        $this->blank = null;
        $this->ended = false;
        $this->inSpan = false;
        $this->level = 0;

        $first = $this->peek();

        if (!$first instanceof Line) {
            return JsonObject::fromPairs([]);
        }

        if ($first->depth !== 0) {
            throw new InvalidToon($first->number, 'the first line must not be indented');
        }

        $header = $this->header($first->content, $first->number);

        if ($header instanceof Header && $header->key === null) {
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

        if (!$header instanceof Header && Text::find($first->content, ':', 0) === null) {
            $this->take();

            if ($this->peek() instanceof Line) {
                throw new InvalidToon($first->number, 'expected "key: value"');
            }

            return Text::value($first->content, $first->number);
        }

        $pairs = new Pairs($this->strict);
        $this->enter($first->number, 1);
        $this->objectBody(0, $pairs);

        return $pairs->toObject();
    }

    private function objectBody(int $depth, Pairs $pairs): void
    {
        while (($line = $this->peek()) instanceof Line && $line->depth >= $depth) {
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

        if ($header instanceof Header) {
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
            '' => $this->nestedObject($content, $number),
            '[]' => $this->emptyArray($number),
            default => Text::value($rest, $number),
        }];
    }

    private function nestedObject(int $content, int $number): JsonObject
    {
        $pairs = new Pairs($this->strict);
        $depth = $this->openScope($content);
        $this->enter($number, 1);

        if ($depth !== null) {
            $this->objectBody($depth, $pairs);
        }

        --$this->level;

        return $pairs->toObject();
    }

    /**
     * @return list<never>
     */
    private function emptyArray(int $number): array
    {
        $this->enter($number, 1);
        --$this->level;

        return [];
    }

    /**
     * Opens $containers nested containers at once, the last $containers - 1 of
     * them closed again by the caller's own accounting (rows of a table).
     */
    private function enter(int $number, int $containers): void
    {
        if ($this->level + $containers > self::MAX_DEPTH) {
            throw new InvalidToon($number, \sprintf('nesting is deeper than %d levels', self::MAX_DEPTH));
        }

        ++$this->level;
    }

    /**
     * Content depth of a nested scope whose content should stand at $content,
     * or null when no line belongs to it. A deeper first line is a depth jump.
     */
    private function openScope(int $content): ?int
    {
        $line = $this->peek();

        if (!$line instanceof Line || $line->depth < $content) {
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
        $this->enter($number, $header->fields === null ? 1 : 1 + Field::depth($header->fields));
        $value = $this->headerContent($header, $number, $content);
        --$this->level;

        return $value;
    }

    /**
     * @return JsonObject|list<mixed>
     */
    private function headerContent(Header $header, int $number, int $content): JsonObject|array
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

            while (($line = $this->peek()) instanceof Line && $line->depth >= $depth) {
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
            $this->emptyArray($line->number);

            return JsonObject::fromPairs([]);
        }

        $rest = $line->listItemRest();

        if ($rest === '[]') {
            return $this->emptyArray($line->number);
        }

        $header = $this->header($rest, $line->number);

        if ($header instanceof Header && $header->key === null) {
            if ($header->fields !== null) {
                throw new InvalidToon($line->number, 'a keyless header with fields is only valid at the root');
            }

            return $this->headerValue($header, $line->number, $depth + 1);
        }

        if (!$header instanceof Header && Text::find($rest, ':', 0) === null) {
            return Text::value($rest, $line->number);
        }

        $pairs = new Pairs($this->strict);
        $this->enter($line->number, 1);
        [$key, $value] = $this->field($rest, $line->number, $depth + 2);
        $pairs->add($key, $value, $line->number);
        $this->objectBody($depth + 1, $pairs);
        --$this->level;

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
        $leaves = Field::leafCount($fields);
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $outer = $this->inSpan;

            while (($line = $this->peek()) instanceof Line && $line->depth >= $depth) {
                if ($line->depth > $depth) {
                    throw new InvalidToon($line->number, 'line is indented deeper than its scope');
                }

                $first = Text::find($line->content, ':' . $header->delimiter, 0);

                if ($first !== null && $line->content[$first] === ':') {
                    break;
                }

                $this->take();
                $this->inSpan = true;
                $rows[] = $this->row($fields, $leaves, Text::split($line->content, $header->delimiter), $line->number);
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
        $leaves = Field::leafCount($fields);
        $depth = $this->openScope($content);

        if ($depth !== null) {
            $outer = $this->inSpan;

            while (($line = $this->peek()) instanceof Line && $line->depth >= $depth) {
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
                $pairs->add(Text::key(trim(substr($line->content, 0, $colon), ' '), $line->number), $this->row($fields, $leaves, $cells, $line->number), $line->number);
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
    private function row(array $fields, int $leaves, array $cells, int $number): JsonObject
    {
        if (\count($cells) !== $leaves) {
            throw new InvalidToon($number, \sprintf('row has %d cells, the header declares %d', \count($cells), $leaves));
        }

        $next = 0;

        return $this->materialize($fields, $cells, $next, $number);
    }

    /**
     * @param list<Field> $fields
     * @param list<string> $cells read from $next on
     */
    private function materialize(array $fields, array $cells, int &$next, int $number): JsonObject
    {
        $pairs = new Pairs($this->strict);

        foreach ($fields as $field) {
            $pairs->add($field->name, $field->children === null ? Text::value($cells[$next++], $number) : $this->materialize($field->children, $cells, $next, $number), $number);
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

            if (!\in_array($char, ['{', '}', $delimiter], strict: true)) {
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

            if ($this->strict && isset($names[$decoded])) {
                throw new InvalidToon($line, \sprintf('duplicate field "%s"', $decoded));
            }

            $names[$decoded] = true;
            $fields[] = new Field($decoded, $children);
            ++$at;

            if ($char === '}') {
                return $fields;
            }
        }
    }

    private function peek(): ?Line
    {
        if (!$this->ahead instanceof Line && !$this->ended) {
            $line = $this->cursor->next();

            while ($line instanceof Line && $line->blank) {
                $this->blank ??= $line->number;
                $line = $this->cursor->next();
            }

            $this->ahead = $line;
            $this->ended = !$line instanceof Line;
        }

        return $this->ahead;
    }

    /**
     * Consumes the peeked line, with the blank lines before it.
     */
    private function take(): void
    {
        if ($this->blank !== null && $this->inSpan && $this->strict) {
            throw new InvalidToon($this->blank, 'blank line inside an array or table');
        }

        $this->blank = null;
        $this->ahead = null;
    }

    private function expectEnd(): void
    {
        $line = $this->peek();

        if ($line instanceof Line) {
            throw new InvalidToon($line->number, 'unexpected content after the document\'s root value');
        }
    }
}
