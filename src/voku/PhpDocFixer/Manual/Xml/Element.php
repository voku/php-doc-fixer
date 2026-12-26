<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Xml;

/**
 * An XML element with its position in the file, so that it is possible to change exactly these bytes.
 */
final class Element
{
    public int $innerEnd;

    public int $end;

    /**
     * @var array<int, Element>
     */
    public array $children = [];

    /**
     * @param array<string, string> $attributes
     */
    public function __construct(
        public readonly string $name,
        public readonly array $attributes,
        public readonly int $start,
        public readonly int $innerStart,
        public readonly ?Element $parent
    ) {
        $this->innerEnd = $innerStart;
        $this->end = $innerStart;
    }

    /**
     * @return array<int, Element>
     */
    public function childrenNamed(string ...$names): array
    {
        return \array_values(\array_filter($this->children, static fn (Element $child): bool => \in_array($child->name, $names, true)));
    }

    public function firstChild(string $name): ?Element
    {
        return $this->childrenNamed($name)[0] ?? null;
    }

    /**
     * @return array<int, Element> In the order of the file.
     */
    public function descendantsNamed(string ...$names): array
    {
        $found = [];
        foreach ($this->children as $child) {
            if (\in_array($child->name, $names, true)) {
                $found[] = $child;
            }
            \array_push($found, ...$child->descendantsNamed(...$names));
        }

        return $found;
    }

    public function closest(string ...$names): ?Element
    {
        $element = $this;
        while ($element !== null && !\in_array($element->name, $names, true)) {
            $element = $element->parent;
        }

        return $element;
    }
}
