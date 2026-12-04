<?php

declare(strict_types=1);

namespace Rasuvaeff\PromptPayload\Internal\Toon;

/**
 * A field entry of a header's field list; a nested field group when it has children.
 *
 * @internal
 */
final readonly class Field
{
    /**
     * @param list<Field>|null $children
     */
    public function __construct(
        public string $name,
        public ?array $children = null,
    ) {}

    /**
     * @param list<Field> $fields
     */
    public static function leafCount(array $fields): int
    {
        $count = 0;

        foreach ($fields as $field) {
            $count += $field->children === null ? 1 : self::leafCount($field->children);
        }

        return $count;
    }

    /**
     * Levels of nested objects one row of these fields decodes to.
     *
     * @param list<Field> $fields
     */
    public static function depth(array $fields): int
    {
        $deepest = 0;

        foreach ($fields as $field) {
            if ($field->children !== null) {
                $deepest = max($deepest, self::depth($field->children));
            }
        }

        return $deepest + 1;
    }
}
