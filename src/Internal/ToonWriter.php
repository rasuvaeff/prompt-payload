<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal;

use Rasuvaeff\PromptPayload\Internal\Toon\Field;
use Rasuvaeff\PromptPayload\JsonObject;
use Rasuvaeff\PromptPayload\ToonDelimiter;

/**
 * Writes a normalized payload as TOON v4.4 (toon-spec: 4.4): forms follow from
 * the value's shape and position (§9), strings and keys are quoted exactly when
 * §7.2/§7.3 require it, numbers are canonical (§2).
 *
 * @internal
 */
final readonly class ToonWriter
{
    private const string HINT = 'TOON (indentation-based JSON): `key: value` pairs, `name[N]: a%1$sb` is a list of N values, `name[N]{f%1$sg}:` is a table of N rows with fields f and g, one %2$s-separated row per line.';

    private string $delimiter;

    /** The delimiter symbol a header declares: none for comma. */
    private string $symbol;

    private string $unit;

    /** @var array<string, string> §7.1 escapes for quoted strings and keys */
    private array $escapes;

    /**
     * @param int $indent spaces per nesting level, 1 to 16
     */
    public function __construct(
        private ToonDelimiter $documentDelimiter,
        int $indent,
    ) {
        if ($indent < 1 || $indent > 16) {
            throw new \InvalidArgumentException('TOON indent must be between 1 and 16 spaces');
        }

        $this->delimiter = $documentDelimiter->value;
        $this->symbol = $documentDelimiter === ToonDelimiter::Comma ? '' : $documentDelimiter->value;
        $this->unit = str_repeat(' ', $indent);
        $escapes = ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t'];

        foreach (range(0, 0x1F) as $code) {
            $escapes[\chr($code)] ??= \sprintf('\\u%04x', $code);
        }

        $this->escapes = $escapes;
    }

    public function write(mixed $normalized): string
    {
        return CompactJsonWriter::withShortestFloats(fn(): string => $this->document($normalized));
    }

    private function document(mixed $normalized): string
    {
        $lines = [];

        if ($normalized instanceof JsonObject) {
            $keyed = $this->keyedFields($normalized);

            if ($keyed !== null) {
                $this->keyedTable('', $normalized, $keyed, 0, $lines);
            } else {
                $this->objectFields($normalized, 0, $lines);
            }
        } elseif (\is_array($normalized)) {
            if ($normalized === []) {
                return '[]';
            }

            $this->array('', $normalized, 0, $lines, tabularAllowed: true);
        } else {
            $text = $this->primitive($normalized);

            return \is_string($normalized) && str_starts_with($normalized, "\u{FEFF}") && $text[0] !== '"' ? $this->quoted($normalized) : $text;
        }

        return implode("\n", $lines);
    }

    public function formatHint(): string
    {
        return \sprintf(self::HINT, $this->documentDelimiter->value, $this->documentDelimiter->describe());
    }

    /**
     * @param list<string> $lines
     */
    private function objectFields(JsonObject $object, int $depth, array &$lines): void
    {
        foreach ($object->pairs() as $pair) {
            $this->field($this->key($pair[0]), $pair[1], $depth, $lines);
        }
    }

    /**
     * @param list<string> $lines
     */
    private function field(string $key, mixed $value, int $depth, array &$lines): void
    {
        $indent = str_repeat($this->unit, $depth);

        if ($value instanceof JsonObject) {
            $keyed = $this->keyedFields($value);

            if ($keyed !== null) {
                $this->keyedTable($key, $value, $keyed, $depth, $lines);

                return;
            }

            $lines[] = $indent . $key . ':';
            $this->objectFields($value, $depth + 1, $lines);

            return;
        }

        if (\is_array($value)) {
            if ($value === []) {
                $lines[] = $indent . $key . ': []';

                return;
            }

            $this->array($key, $value, $depth, $lines, tabularAllowed: true);

            return;
        }

        $lines[] = $indent . $key . ': ' . $this->primitive($value);
    }

    /**
     * A non-empty array under a header at $depth; $line prefixes the header
     * (indentation, or a list-item marker). Tabular form only where allowed.
     *
     * @param array<mixed> $items
     * @param list<string> $lines
     */
    private function array(string $key, array $items, int $depth, array &$lines, bool $tabularAllowed, ?string $line = null): void
    {
        $line ??= str_repeat($this->unit, $depth);
        $length = '[' . \count($items) . $this->symbol . ']';

        if (self::allPrimitive($items)) {
            $lines[] = $line . $key . $length . ': ' . implode($this->delimiter, array_map($this->primitive(...), $items));

            return;
        }

        $fields = $tabularAllowed ? self::uniformFields($items) : null;

        if ($fields !== null) {
            $lines[] = $line . $key . $length . '{' . $this->fieldList($fields) . '}:';
            $rowIndent = str_repeat($this->unit, $depth + 1);

            foreach ($items as $index => $_) {
                $lines[] = $rowIndent . implode($this->delimiter, $this->cells($items[$index], $fields));
            }

            return;
        }

        $lines[] = $line . $key . $length . ':';

        foreach ($items as $index => $_) {
            $this->listItem($items[$index], $depth + 1, $lines);
        }
    }

    /**
     * @param list<string> $lines
     */
    private function listItem(mixed $item, int $depth, array &$lines): void
    {
        $marker = str_repeat($this->unit, $depth) . '- ';

        if ($item instanceof JsonObject) {
            if (\count($item) === 0) {
                $lines[] = rtrim($marker);

                return;
            }

            $first = \count($lines);
            $this->objectFields($item, $depth + 1, $lines);
            $lines[$first] = $marker . ltrim($lines[$first], ' ');

            return;
        }

        if (\is_array($item)) {
            if ($item === []) {
                $lines[] = $marker . '[0' . $this->symbol . ']:';

                return;
            }

            $this->array('', $item, $depth, $lines, tabularAllowed: false, line: $marker);

            return;
        }

        $lines[] = $marker . $this->primitive($item);
    }

    /**
     * @param list<Field> $fields
     * @param list<string> $lines
     */
    private function keyedTable(string $key, JsonObject $object, array $fields, int $depth, array &$lines): void
    {
        $lines[] = str_repeat($this->unit, $depth) . $key . '[' . \count($object) . ':' . $this->symbol . ']{' . $this->fieldList($fields) . '}:';
        $rowIndent = str_repeat($this->unit, $depth + 1);

        foreach ($object->pairs() as $pair) {
            $lines[] = $rowIndent . $this->key($pair[0]) . ': ' . implode($this->delimiter, $this->cells($pair[1], $fields));
        }
    }

    /**
     * Field structure of a keyed tabular object (§9.5), or null.
     *
     * @return list<Field>|null
     */
    private function keyedFields(JsonObject $object): ?array
    {
        if (\count($object) < 2) {
            return null;
        }

        return self::uniformFields(array_map(static fn(array $pair): mixed => $pair[1], $object->pairs()));
    }

    /**
     * Ordered field tree shared by every value: key => null for a primitive
     * column, key => subtree for a nested-uniform one; null when the values
     * are not uniform non-empty objects.
     *
     * @param array<mixed> $values
     *
     * @return list<Field>|null
     */
    private static function uniformFields(array $values): ?array
    {
        $first = reset($values);

        if (!$first instanceof JsonObject || \count($first) === 0) {
            return null;
        }

        $keys = $first->keys();
        $sorted = $keys;
        sort($sorted, SORT_STRING);
        /** @var array<string, list<array{string, mixed}>> $columns */
        $columns = [];

        foreach ($values as $index => $_) {
            $value = $values[$index];

            if (!$value instanceof JsonObject) {
                return null;
            }

            $own = $value->keys();
            sort($own, SORT_STRING);

            if ($own !== $sorted) {
                return null;
            }

            foreach ($value->pairs() as $pair) {
                $columns[$pair[0]][] = $pair;
            }
        }

        $fields = [];

        foreach ($keys as $key) {
            $column = array_map(static fn(array $pair): mixed => $pair[1], $columns[$key]);

            if (self::allPrimitive($column)) {
                $fields[] = new Field($key);

                continue;
            }

            $sub = self::uniformFields($column);

            if ($sub === null) {
                return null;
            }

            $fields[] = new Field($key, $sub);
        }

        return $fields;
    }

    /**
     * @param list<Field> $fields
     */
    private function fieldList(array $fields): string
    {
        $entries = [];

        foreach ($fields as $field) {
            $entries[] = $this->key($field->name) . ($field->children === null ? '' : '{' . $this->fieldList($field->children) . '}');
        }

        return implode($this->delimiter, $entries);
    }

    /**
     * Leaf values of one row in depth-first header order.
     *
     * @param list<Field> $fields
     *
     * @return list<string>
     */
    private function cells(mixed $object, array $fields): array
    {
        $values = [];

        if ($object instanceof JsonObject) {
            foreach ($object->pairs() as $pair) {
                $values[$pair[0]] = $pair;
            }
        }

        $cells = [];

        foreach ($fields as $field) {
            if ($field->children === null) {
                $cells[] = $this->primitive($values[$field->name][1] ?? null);
            } else {
                array_push($cells, ...$this->cells($values[$field->name][1] ?? null, $field->children));
            }
        }

        return $cells;
    }

    /**
     * @param array<mixed> $values
     */
    private static function allPrimitive(array $values): bool
    {
        foreach ($values as $index => $_) {
            if (\is_array($values[$index]) || $values[$index] instanceof JsonObject) {
                return false;
            }
        }

        return true;
    }

    private function primitive(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            \is_int($value) => (string) $value,
            \is_float($value) => $this->number($value),
            default => $this->string((string) $value),
        };
    }

    private function string(string $value): string
    {
        $needsQuotes = in_array($value, ['', 'true', 'false', 'null'], strict: true)
            || preg_match('/\A[ \t]|[ \t]\z|[:"\\\\\[\]{}\x00-\x1F]|\A[-#]|\A[+-]?[0-9]+(?:\.[0-9]+)?(?:e[+-]?[0-9]+)?\z/i', $value) === 1
            || str_contains($value, $this->delimiter);

        return $needsQuotes ? $this->quoted($value) : $value;
    }

    private function key(string $key): string
    {
        return preg_match('/\A[A-Za-z_][A-Za-z0-9_.]*\z/', $key) === 1 ? $key : $this->quoted($key);
    }

    private function quoted(string $value): string
    {
        return '"' . strtr($value, $this->escapes) . '"';
    }

    /**
     * Canonical decimal for 1e-6 <= |n| < 1e21 (and 0), exponent form outside,
     * with the fewest digits that round-trip.
     */
    private function number(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }

        $shortest = var_export($value, return: true);

        if (!str_contains($shortest, 'E')) {
            return str_ends_with($shortest, '.0') ? substr($shortest, 0, -2) : $shortest;
        }

        preg_match('/\A(-?)(\d+)(?:\.(\d+))?(?:E([+-]?\d+))?\z/i', $shortest, $m);
        $sign = $m[1];
        $digits = $m[2] . ($m[3] ?? '');
        $point = \strlen($m[2]) + (int) ($m[4] ?? 0);
        $trimmed = ltrim($digits, '0');
        $point -= \strlen($digits) - \strlen($trimmed);
        $digits = rtrim($trimmed, '0');
        $magnitude = $point - 1;

        if ($magnitude < -6 || $magnitude >= 21) {
            $mantissa = $digits[0] . (\strlen($digits) > 1 ? '.' . substr($digits, 1) : '');

            return $sign . $mantissa . 'e' . ($magnitude < 0 ? '-' : '+') . abs($magnitude);
        }

        if ($point <= 0) {
            return $sign . '0.' . str_repeat('0', -$point) . $digits;
        }

        if ($point >= \strlen($digits)) {
            return $sign . $digits . str_repeat('0', $point - \strlen($digits));
        }

        return $sign . substr($digits, 0, $point) . '.' . substr($digits, $point);
    }
}
