<?php

declare(strict_types=1);

namespace voku\PhpDocFixer\Manual\Xml;

final class Edit
{
    public function __construct(
        public readonly int $offset,
        public readonly int $length,
        public readonly string $replacement
    ) {
    }

    public static function replace(Element $element, string $replacement): self
    {
        return new self($element->start, $element->end - $element->start, $replacement);
    }

    public static function replaceInner(Element $element, string $replacement): self
    {
        return new self($element->innerStart, $element->innerEnd - $element->innerStart, $replacement);
    }

    public static function insert(int $offset, string $text): self
    {
        return new self($offset, 0, $text);
    }
}
